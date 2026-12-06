<?php

namespace App\Services\Werewolf;

use App\Models\User;
use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WerewolfRoomCreationService
{
    public function __construct(
        protected WerewolfRoleTemplateService $templateService,
        protected WerewolfRoomRepository $roomRepository,
        protected WerewolfEventLogger $eventLogger
    ) {
    }

    /**
     * Validate configuration, generate a unique 6-digit room code, and persist the room atomically.
     */
    public function createRoom(User $admin, array $input): WerewolfRoom
    {
        $validated = $this->templateService->validateConfiguration(
            $input['player_capacity'] ?? null,
            is_array($input['roles'] ?? null) ? $input['roles'] : [],
            is_array($input['enabled_optional_roles'] ?? null) ? $input['enabled_optional_roles'] : [],
            is_array($input['phase_durations'] ?? null) ? $input['phase_durations'] : []
        );

        return DB::transaction(function () use ($admin, $validated) {
            $room = $this->createWithUniqueCode($admin, $validated);

            $this->eventLogger->log(
                $room,
                'room_created',
                'lobby',
                0,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                null,
                null,
                [
                    'player_capacity' => $validated['player_capacity'],
                    'good_count' => $validated['good_count'],
                    'evil_count' => $validated['evil_count'],
                    'enabled_optional_roles' => $validated['enabled_optional_roles'],
                ]
            );

            return $room;
        });
    }

    /**
     * Generate a cryptographically secure 6-digit numeric code preserving leading zeros.
     */
    public function generateSecureSixDigitCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function createWithUniqueCode(User $admin, array $validated): WerewolfRoom
    {
        $maxAttempts = 25;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $code = $this->generateSecureSixDigitCode();

            if ($this->roomRepository->findByCode($code) !== null) {
                continue;
            }

            try {
                return $this->roomRepository->create([
                    'room_code' => $code,
                    'created_by_user_id' => $admin->id,
                    'player_capacity' => $validated['player_capacity'],
                    'joined_players_count' => 0,
                    'status' => WerewolfRoom::STATUS_WAITING,
                    'role_distribution' => $validated['role_distribution'],
                    'enabled_optional_roles' => $validated['enabled_optional_roles'],
                    'phase_durations' => $validated['phase_durations'],
                    'settings' => [
                        'good_count' => $validated['good_count'],
                        'evil_count' => $validated['evil_count'],
                    ],
                    'current_phase' => 'lobby',
                    'current_round' => 0,
                    'is_paused' => false,
                    'state_version' => 1,
                ]);
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062 && $attempt < $maxAttempts) {
                    continue;
                }
                throw $e;
            }
        }

        throw new RuntimeException('Unable to allocate a unique 6-digit room code. Please try again.');
    }
}
