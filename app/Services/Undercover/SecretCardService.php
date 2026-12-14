<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverEventLog;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverGameParticipant;
use App\Models\Undercover\UndercoverLover;
use App\Models\Undercover\UndercoverRoom;
use App\Repositories\Undercover\UndercoverGameRepository;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SecretCardService
{
    public function __construct(
        protected UndercoverLobbyService $lobbyService,
        protected UndercoverGameRepository $games
    ) {
    }

    /**
     * Retrieve strictly the requesting player's own secret card (never exposes other players' roles/words).
     *
     * @return array<string, mixed>
     */
    public function getPrivateCardForPlayer(string $roomCode, ?string $rawToken): array
    {
        $auth = $this->lobbyService->authenticatePlayer($roomCode, $rawToken);
        $room = $auth['room'];
        $player = $auth['player'];
        $game = $auth['game'];

        if (!$game || !in_array($game->status, ['active', 'completed'], true)) {
            throw new HttpException(403, 'The game has not been started by the Host yet.');
        }

        $participant = UndercoverGameParticipant::query()
            ->with('roleAssignment')
            ->where('game_id', $game->id)
            ->where('room_player_id', $player->id)
            ->first();

        if (!$participant || !$participant->roleAssignment) {
            throw new HttpException(403, 'You do not have a secret card in this game.');
        }

        $assignment = $participant->roleAssignment;
        $baseRole = $assignment->base_role;
        $specialRole = $assignment->special_role;

        $loversPartnerNickname = null;
        if ($specialRole === 'lovers') {
            $lover = UndercoverLover::query()->where('game_id', $game->id)->first();
            if ($lover) {
                $partnerId = (int) $lover->first_participant_id === (int) $participant->id
                    ? $lover->second_participant_id
                    : $lover->first_participant_id;
                $partner = UndercoverGameParticipant::query()->find($partnerId);
                $loversPartnerNickname = $partner?->nickname_snapshot;
            }
        }

        $isMrWhite = $baseRole === 'mr_white';

        // Record private view event so confirmCardRead can enforce read-before-confirm
        $alreadyViewed = UndercoverEventLog::query()
            ->where('game_id', $game->id)
            ->where('actor_participant_id', $participant->id)
            ->where('event_type', 'card_viewed')
            ->exists();

        if (!$alreadyViewed) {
            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $game->id,
                'actor_participant_id' => $participant->id,
                'event_type' => 'card_viewed',
                'visibility' => 'participant_private',
                'metadata' => [],
                'created_at' => now(),
            ]);
        }

        $phaseDeadlineAt = $game->configuration_snapshot['phase_deadline_at'] ?? null;
        $phaseSecondsRemaining = null;
        if (is_string($phaseDeadlineAt) && $phaseDeadlineAt !== '') {
            try {
                $phaseSecondsRemaining = max(0, (int) now()->diffInSeconds(\Illuminate\Support\Carbon::parse($phaseDeadlineAt), false));
            } catch (\Throwable) {
                $phaseSecondsRemaining = null;
            }
        }

        return [
            'room_code' => $room->room_code,
            'game_number' => $game->game_number,
            'current_phase' => $game->current_phase,
            'phase_deadline_at' => $phaseDeadlineAt,
            'phase_seconds_remaining' => $phaseSecondsRemaining,
            'play_url' => route('undercover.member.play', ['roomCode' => $room->room_code]),
            'nickname' => $participant->nickname_snapshot,
            'card_type' => $isMrWhite ? 'mr_white' : 'word',
            'word' => $isMrWhite ? null : $assignment->assigned_word,
            'identity_notice' => $isMrWhite ? 'You are Mr. White. You do not receive a secret word. Listen carefully to other players\' clues!' : null,
            'special_role' => $specialRole,
            'special_role_label' => $specialRole ? ucwords(str_replace('_', ' ', $specialRole)) : null,
            'lovers_partner' => $loversPartnerNickname,
            'is_confirmed' => $participant->card_confirmed_at !== null,
            'confirmed_at' => $participant->card_confirmed_at?->toIso8601String(),
        ];
    }

    /**
     * Confirm that the player has read their secret card (idempotent).
     * Transitions game phase to role_reveal_completed once all participants confirm.
     *
     * @return array{confirmed: bool, all_confirmed: bool, current_phase: string}
     */
    public function confirmCardRead(string $roomCode, ?string $rawToken): array
    {
        $auth = $this->lobbyService->authenticatePlayer($roomCode, $rawToken);
        $room = $auth['room'];
        $player = $auth['player'];
        $game = $auth['game'];

        if (!$game || $game->status !== 'active') {
            throw new HttpException(403, 'Game belum dimulai oleh Host.');
        }

        return DB::transaction(function () use ($room, $player, $game): array {
            $lockedGame = UndercoverGame::query()
                ->where('id', $game->id)
                ->lockForUpdate()
                ->firstOrFail();

            $participant = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->where('room_player_id', $player->id)
                ->lockForUpdate()
                ->first();

            if (!$participant) {
                throw new HttpException(403, 'Peserta tidak terdaftar pada Game ini.');
            }

            $hasViewed = UndercoverEventLog::query()
                ->where('game_id', $lockedGame->id)
                ->where('actor_participant_id', $participant->id)
                ->where('event_type', 'card_viewed')
                ->exists();

            if (!$hasViewed) {
                throw new HttpException(422, 'Buka kartu rahasia Anda terlebih dahulu sebelum mengonfirmasi.');
            }

            if ($participant->card_confirmed_at === null) {
                $participant->update(['card_confirmed_at' => now()]);
            }

            $unconfirmedCount = UndercoverGameParticipant::query()
                ->where('game_id', $lockedGame->id)
                ->whereNull('card_confirmed_at')
                ->count();

            $allConfirmed = $unconfirmedCount === 0;

            if ($allConfirmed && $lockedGame->current_phase === 'secret_card_reveal') {
                $revealCountdown = max(3, (int) config('undercover.reveal_countdown_seconds', 10));
                $configSnap = is_array($lockedGame->configuration_snapshot) ? $lockedGame->configuration_snapshot : [];
                $configSnap['phase_deadline_at'] = now()->addSeconds($revealCountdown)->toIso8601String();
                $configSnap['phase_deadline_phase'] = 'role_reveal_completed';

                $lockedGame->update([
                    'current_phase' => 'role_reveal_completed',
                    'configuration_snapshot' => $configSnap,
                ]);

                $this->games->logEvent([
                    'room_id' => $room->id,
                    'game_id' => $lockedGame->id,
                    'event_type' => 'all_cards_confirmed',
                    'visibility' => 'public',
                    'metadata' => ['phase' => 'role_reveal_completed'],
                    'created_at' => now(),
                ]);
            }

            return [
                'confirmed' => true,
                'all_confirmed' => $allConfirmed,
                'current_phase' => $lockedGame->current_phase,
                'reveal_countdown_seconds' => (int) config('undercover.reveal_countdown_seconds', 10),
                'play_url' => route('undercover.member.play', ['roomCode' => $room->room_code]),
            ];
        });
    }

    /**
     * Build full Host-only inspection payload for initialized Game.
     *
     * @return array<string, mixed>|null
     */
    public function buildHostInspectionPayload(UndercoverRoom $room): ?array
    {
        $game = $room->games()->with(['participants.roleAssignment', 'lovers'])->orderByDesc('game_number')->first();
        if (!$game || $game->status === 'setup') {
            return null;
        }

        $participants = $game->participants->map(function (UndercoverGameParticipant $p) {
            return [
                'id' => $p->id,
                'nickname' => $p->nickname_snapshot,
                'base_role' => $p->roleAssignment?->base_role,
                'special_role' => $p->roleAssignment?->special_role,
                'is_confirmed' => $p->card_confirmed_at !== null,
                'confirmed_at' => $p->card_confirmed_at?->format('H:i:s'),
            ];
        })->values()->all();

        $loversPair = null;
        if ($game->lovers) {
            $first = $game->participants->firstWhere('id', $game->lovers->first_participant_id);
            $second = $game->participants->firstWhere('id', $game->lovers->second_participant_id);
            if ($first && $second) {
                $loversPair = [$first->nickname_snapshot, $second->nickname_snapshot];
            }
        }

        $confirmedCount = collect($participants)->where('is_confirmed', true)->count();

        return [
            'game_status' => $game->status,
            'current_phase' => $game->current_phase,
            'total_players' => $game->total_players,
            'assignments_count' => count($participants),
            'confirmed_count' => $confirmedCount,
            'all_confirmed' => $confirmedCount === count($participants) && count($participants) > 0,
            'civilian_word' => $game->civilian_word_snapshot,
            'undercover_word' => $game->undercover_word_snapshot,
            'lovers_pair' => $loversPair,
            'participants' => $participants,
        ];
    }
}
