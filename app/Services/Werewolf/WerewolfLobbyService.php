<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfEventLog;
use App\Models\Werewolf\WerewolfParticipant;
use App\Models\Werewolf\WerewolfRoleAssignment;
use App\Models\Werewolf\WerewolfRoom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WerewolfLobbyService
{
    public const HEARTBEAT_INTERVAL_SECONDS = 12;
    public const DISCONNECT_TIMEOUT_SECONDS = 60;
    public const ACTIVITY_TOUCH_THROTTLE_SECONDS = 10;
    public const MEMBER_WAITING_POLL_SECONDS = 5;
    public const ADMIN_LOBBY_POLL_SECONDS = 3;
    public const MAX_NICKNAME_LENGTH = 24;

    public function __construct(
        protected WerewolfParticipantRepository $participantRepository,
        protected WerewolfEventLogger $eventLogger,
        protected WerewolfModeratorService $moderatorService
    ) {
    }

    /**
     * Validate and normalize a guest nickname (supports Unicode, rejects HTML/control chars, max 24 chars).
     *
     * @throws ValidationException
     */
    public function validateNickname(mixed $rawNickname): string
    {
        if (!is_string($rawNickname)) {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname is required.'],
            ]);
        }

        $trimmed = trim($rawNickname);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname cannot be empty.'],
            ]);
        }

        if (mb_strlen($trimmed, 'UTF-8') > self::MAX_NICKNAME_LENGTH) {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname may not be longer than ' . self::MAX_NICKNAME_LENGTH . ' characters.'],
            ]);
        }

        if (
            preg_match('/[<>]/u', $trimmed) === 1
            || preg_match('/[\x00-\x1F\x7F]/u', $trimmed) === 1
            || strip_tags($trimmed) !== $trimmed
        ) {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname contains unsupported characters.'],
            ]);
        }

        return $trimmed;
    }

    /**
     * Generate a cryptographically secure 64-character device token.
     */
    public function generateRawDeviceToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Join a waiting/active Werewolf room or reconnect an existing device identity safely under row locking.
     *
     * @throws ValidationException
     */
    public function joinOrReconnect(mixed $rawRoomCode, mixed $rawNickname, ?string $rawDeviceToken = null): array
    {
        $roomCode = is_string($rawRoomCode) ? trim($rawRoomCode) : '';
        if (preg_match('/^\d{6}$/', $roomCode) !== 1) {
            throw ValidationException::withMessages([
                'room_code' => ['Room code must be exactly 6 digits.'],
            ]);
        }

        $deviceToken = is_string($rawDeviceToken) && trim($rawDeviceToken) !== ''
            ? trim($rawDeviceToken)
            : null;

        return DB::transaction(function () use ($roomCode, $rawNickname, $deviceToken) {
            /** @var WerewolfRoom|null $room */
            $room = WerewolfRoom::where('room_code', $roomCode)
                ->lockForUpdate()
                ->first();

            if ($room === null || !in_array($room->status, [WerewolfRoom::STATUS_WAITING, WerewolfRoom::STATUS_ACTIVE], true)) {
                throw ValidationException::withMessages([
                    'room_code' => ['Room is unavailable or cannot be joined.'],
                ]);
            }

            // Reconnection / idempotent double-submit check for existing device token in this room
            if ($deviceToken !== null) {
                $existing = $this->participantRepository->findByRawToken($room, $deviceToken);
                if ($existing !== null) {
                    $wasDisconnected = $existing->connection_status === WerewolfParticipant::CONN_DISCONNECTED;
                    $existing->connection_status = WerewolfParticipant::CONN_CONNECTED;
                    $existing->last_activity_at = now();
                    $existing->disconnected_at = null;
                    $existing->save();

                    if ($wasDisconnected) {
                        $room->state_version = ((int) $room->state_version) + 1;
                        $room->save();

                        $this->eventLogger->log(
                            $room,
                            'participant_reconnected',
                            $room->current_phase ?? 'lobby',
                            (int) $room->current_round,
                            WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                            $existing,
                            null,
                            null,
                            ['nickname' => $existing->nickname]
                        );
                    }

                    return [
                        'room' => $room->fresh(),
                        'participant' => $existing->fresh(),
                        'device_token' => $deviceToken,
                        'reconnected' => true,
                    ];
                }
            }

            // New guest registration
            $nickname = $this->validateNickname($rawNickname);

            $activePlayersCount = WerewolfParticipant::where('room_id', $room->id)
                ->players()
                ->count();

            if ($room->status === WerewolfRoom::STATUS_WAITING && $activePlayersCount >= $room->player_capacity) {
                throw ValidationException::withMessages([
                    'room_code' => ['Room is unavailable or cannot be joined.'],
                ]);
            }

            // Case-insensitive nickname uniqueness check inside the room
            $lowerNickname = mb_strtolower($nickname, 'UTF-8');
            $existingNicknames = WerewolfParticipant::where('room_id', $room->id)->pluck('nickname');
            foreach ($existingNicknames as $existingNick) {
                if (mb_strtolower((string) $existingNick, 'UTF-8') === $lowerNickname) {
                    throw ValidationException::withMessages([
                        'nickname' => ['That nickname is already taken in this room. Please choose another nickname.'],
                    ]);
                }
            }

            $issuedToken = $deviceToken ?? $this->generateRawDeviceToken();
            $participantType = $room->status === WerewolfRoom::STATUS_ACTIVE
                ? WerewolfParticipant::TYPE_SPECTATOR
                : WerewolfParticipant::TYPE_PLAYER;

            $participant = $this->participantRepository->createParticipant($room, [
                'nickname' => $nickname,
                'device_token_hash' => WerewolfParticipantRepository::hashDeviceToken($issuedToken),
                'participant_type' => $participantType,
                'connection_status' => WerewolfParticipant::CONN_CONNECTED,
                'participation_status' => WerewolfParticipant::STATUS_ALIVE,
                'joined_at' => now(),
                'last_activity_at' => now(),
            ]);

            if ($participantType === WerewolfParticipant::TYPE_PLAYER) {
                $room->joined_players_count = $activePlayersCount + 1;
            }
            $room->state_version = ((int) $room->state_version) + 1;
            $room->save();

            $this->eventLogger->log(
                $room,
                $participantType === WerewolfParticipant::TYPE_SPECTATOR ? 'spectator_joined' : 'participant_joined',
                $room->current_phase ?? 'lobby',
                (int) $room->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                $participant,
                null,
                null,
                [
                    'nickname' => $participant->nickname,
                    'participant_type' => $participantType,
                ]
            );

            return [
                'room' => $room->fresh(),
                'participant' => $participant,
                'device_token' => $issuedToken,
                'reconnected' => false,
            ];
        });
    }

    /**
     * Resolve an authenticated guest participant inside a room by raw device token.
     */
    public function resolveParticipant(string $roomCode, ?string $rawDeviceToken, bool $touchActivity = true): ?array
    {
        if (preg_match('/^\d{6}$/', $roomCode) !== 1 || !is_string($rawDeviceToken) || trim($rawDeviceToken) === '') {
            return null;
        }

        $room = WerewolfRoom::where('room_code', $roomCode)->first();
        if ($room === null) {
            return null;
        }

        $participant = $this->participantRepository->findByRawToken($room, trim($rawDeviceToken));
        if ($participant === null) {
            return null;
        }

        if ($touchActivity) {
            $this->touchParticipantActivity($room, $participant);
        }

        return [
            'room' => $room,
            'participant' => $participant,
        ];
    }

    /**
     * Lightweight throttled activity touch so active polling / voting never falsely disconnects a player.
     */
    public function touchParticipantActivity(WerewolfRoom $room, WerewolfParticipant $participant): void
    {
        $wasDisconnected = $participant->connection_status === WerewolfParticipant::CONN_DISCONNECTED;
        $needsTouch = $wasDisconnected
            || $participant->last_activity_at === null
            || $participant->last_activity_at->diffInSeconds(now()) >= self::ACTIVITY_TOUCH_THROTTLE_SECONDS;

        if (!$needsTouch) {
            return;
        }

        $participant->connection_status = WerewolfParticipant::CONN_CONNECTED;
        $participant->last_activity_at = now();
        $participant->disconnected_at = null;
        $participant->save();

        if ($wasDisconnected) {
            $room->state_version = ((int) $room->state_version) + 1;
            $room->save();

            $this->eventLogger->log(
                $room,
                'participant_reconnected',
                $room->current_phase ?? 'lobby',
                (int) $room->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                $participant,
                null,
                null,
                ['nickname' => $participant->nickname]
            );
        }
    }

    /**
     * Record a lightweight heartbeat for a participant and transition disconnected -> connected when returning.
     */
    public function recordHeartbeat(string $roomCode, string $rawDeviceToken): ?array
    {
        $resolved = $this->resolveParticipant($roomCode, $rawDeviceToken, false);
        if ($resolved === null) {
            return null;
        }

        /** @var WerewolfRoom $room */
        $room = $resolved['room'];
        /** @var WerewolfParticipant $participant */
        $participant = $resolved['participant'];

        $wasDisconnected = $participant->connection_status === WerewolfParticipant::CONN_DISCONNECTED;
        $participant->connection_status = WerewolfParticipant::CONN_CONNECTED;
        $participant->last_activity_at = now();
        $participant->disconnected_at = null;
        $participant->save();

        if ($wasDisconnected) {
            $room->state_version = ((int) $room->state_version) + 1;
            $room->save();

            $this->eventLogger->log(
                $room,
                'participant_reconnected',
                $room->current_phase ?? 'lobby',
                (int) $room->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                $participant,
                null,
                null,
                ['nickname' => $participant->nickname]
            );
        }

        return $this->buildMemberStatusPayload($room, $participant);
    }

    /**
     * Build the strictly scoped member waiting/status payload (never exposes other players or private data).
     */
    public function buildMemberStatusPayload(WerewolfRoom $room, WerewolfParticipant $participant): array
    {
        return [
            'room' => [
                'room_code' => $room->room_code,
                'status' => $room->status,
                'current_phase' => $room->current_phase,
                'state_version' => (int) $room->state_version,
            ],
            'self' => [
                'nickname' => $participant->nickname,
                'participant_type' => $participant->participant_type,
                'participation_status' => $participant->participation_status,
                'connection_status' => $participant->connection_status,
            ],
            'polling' => [
                'heartbeat_interval_seconds' => self::HEARTBEAT_INTERVAL_SECONDS,
                'waiting_poll_seconds' => self::MEMBER_WAITING_POLL_SECONDS,
            ],
        ];
    }

    /**
     * Mark stale participants as disconnected when heartbeat expires beyond DISCONNECT_TIMEOUT_SECONDS.
     */
    public function syncConnectionStatuses(WerewolfRoom $room): int
    {
        $cutoff = now()->subSeconds(self::DISCONNECT_TIMEOUT_SECONDS);

        $staleParticipants = WerewolfParticipant::where('room_id', $room->id)
            ->where('is_bot', false)
            ->where('connection_status', WerewolfParticipant::CONN_CONNECTED)
            ->where(function ($query) use ($cutoff) {
                $query->where('last_activity_at', '<', $cutoff)
                    ->orWhere(function ($sub) use ($cutoff) {
                        $sub->whereNull('last_activity_at')
                            ->where('joined_at', '<', $cutoff);
                    });
            })
            ->get();

        if ($staleParticipants->isEmpty()) {
            return 0;
        }

        foreach ($staleParticipants as $participant) {
            $participant->connection_status = WerewolfParticipant::CONN_DISCONNECTED;
            $participant->disconnected_at = now();
            $participant->save();

            $this->eventLogger->log(
                $room,
                'participant_disconnected',
                $room->current_phase ?? 'lobby',
                (int) $room->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                $participant,
                null,
                null,
                ['nickname' => $participant->nickname]
            );
        }

        $room->state_version = ((int) $room->state_version) + 1;
        $room->save();

        return $staleParticipants->count();
    }

    /**
     * Build the Admin Moderator lobby snapshot (syncs heartbeats first).
     */
    public function getAdminLobbySnapshot(WerewolfRoom $room): array
    {
        $this->syncConnectionStatuses($room);
        $room->refresh();

        $participants = WerewolfParticipant::where('room_id', $room->id)
            ->with('roleAssignment')
            ->orderBy('joined_at')
            ->orderBy('id')
            ->get();

        $playerCount = $participants->where('participant_type', WerewolfParticipant::TYPE_PLAYER)->count();
        $spectatorCount = $participants->where('participant_type', WerewolfParticipant::TYPE_SPECTATOR)->count();

        if ($room->status === WerewolfRoom::STATUS_WAITING && (int) $room->joined_players_count !== $playerCount) {
            $room->joined_players_count = $playerCount;
            $room->save();
        }

        $recentNotices = WerewolfEventLog::where('room_id', $room->id)
            ->whereIn('event_type', ['participant_disconnected', 'participant_reconnected', 'participant_kicked', 'bots_added', 'moderator_forced_elimination'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(function (WerewolfEventLog $log) {
                $nick = $log->metadata['nickname'] ?? 'A participant';
                $message = match ($log->event_type) {
                    'participant_disconnected' => "{$nick} is disconnected. Waiting for reconnection...",
                    'participant_reconnected' => "{$nick} reconnected.",
                    'participant_kicked' => "{$nick} was removed from the waiting lobby.",
                    'bots_added' => 'Added ' . (int) ($log->metadata['added_count'] ?? 1) . ' bot player(s) to the lobby.',
                    'moderator_forced_elimination' => "{$nick} was eliminated by the moderator.",
                    default => $log->event_type,
                };

                return [
                    'id' => (int) $log->id,
                    'event_type' => $log->event_type,
                    'message' => $message,
                    'occurred_at' => $log->occurred_at?->format('H:i:s'),
                ];
            })
            ->values()
            ->all();

        $rows = $participants->values()->map(function (WerewolfParticipant $p, int $idx) {
            $assignment = $p->roleAssignment;
            $baseRoleName = $assignment ? ucwords(str_replace('_', ' ', $assignment->assigned_role)) : null;
            $isConverted = (bool) $p->is_alpha_converted;
            $effectiveRoleName = $baseRoleName !== null
                ? ($isConverted ? "Werewolf (ex-{$baseRoleName})" : $baseRoleName)
                : null;
            $effectiveFactionRaw = $p->current_faction ?: ($assignment?->original_faction);
            $effectiveFaction = $effectiveFactionRaw ? ucfirst($effectiveFactionRaw) : null;

            return array_merge($p->toModeratorArray(), [
                'number' => $idx + 1,
                'joined_display' => $p->joined_at?->format('Y-m-d H:i:s') ?? '-',
                'assigned_role' => $assignment?->assigned_role,
                'role_name' => $effectiveRoleName,
                'original_role_name' => $baseRoleName,
                'original_faction' => $effectiveFaction,
                'is_alpha_converted' => $isConverted,
                'role_confirmed' => $assignment?->revealed_confirmed_at !== null,
                'confirmed_at' => $assignment?->revealed_confirmed_at?->format('H:i:s'),
            ]);
        })->all();

        $eligiblePlayers = $participants
            ->where('participant_type', WerewolfParticipant::TYPE_PLAYER)
            ->where('participation_status', WerewolfParticipant::STATUS_ALIVE);

        $assignmentsCount = WerewolfRoleAssignment::where('room_id', $room->id)->count();
        $confirmedCount = $eligiblePlayers->filter(fn (WerewolfParticipant $p) => $p->roleAssignment?->revealed_confirmed_at !== null)->count();
        $waitingNicknames = $eligiblePlayers
            ->filter(fn (WerewolfParticipant $p) => $p->roleAssignment !== null && $p->roleAssignment->revealed_confirmed_at === null)
            ->pluck('nickname')
            ->values()
            ->all();

        return [
            'room' => [
                'id' => (int) $room->id,
                'room_code' => $room->room_code,
                'status' => $room->status,
                'current_phase' => $room->current_phase,
                'player_capacity' => (int) $room->player_capacity,
                'joined_players_count' => $playerCount,
                'available_slots' => max(0, (int) $room->player_capacity - $playerCount),
                'spectators_count' => $spectatorCount,
                'can_start' => $room->status === WerewolfRoom::STATUS_WAITING && $playerCount === (int) $room->player_capacity,
                'role_distribution' => $room->role_distribution ?? [],
                'state_version' => (int) $room->state_version,
            ],
            'moderator' => $room->status === WerewolfRoom::STATUS_ACTIVE
                ? $this->moderatorService->buildAdminModeratorState($room)
                : null,
            'role_monitoring' => [
                'total_players' => $eligiblePlayers->count(),
                'total_assignments' => $assignmentsCount,
                'confirmed_count' => $confirmedCount,
                'waiting_count' => count($waitingNicknames),
                'waiting_nicknames' => $waitingNicknames,
            ],
            'participants' => $rows,
            'notices' => $recentNotices,
            'poll_seconds' => self::ADMIN_LOBBY_POLL_SECONDS,
        ];
    }

    /**
     * Kick a participant:
     * - Before game start (waiting): removes participant, frees slot, allows future rejoin.
     * - After game start (active): marks eliminated with moderator_kick, preserves role/history, does NOT free slot.
     */
    public function kickParticipant(WerewolfRoom $room, WerewolfParticipant $participant): array
    {
        return DB::transaction(function () use ($room, $participant) {
            $lockedRoom = WerewolfRoom::where('id', $room->id)->lockForUpdate()->firstOrFail();
            $lockedParticipant = WerewolfParticipant::where('id', $participant->id)
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->status === WerewolfRoom::STATUS_WAITING) {
                $nickname = $lockedParticipant->nickname;
                $wasPlayer = $lockedParticipant->participant_type === WerewolfParticipant::TYPE_PLAYER;

                $lockedParticipant->delete();

                $remainingPlayers = WerewolfParticipant::where('room_id', $lockedRoom->id)
                    ->players()
                    ->count();
                $lockedRoom->joined_players_count = $remainingPlayers;
                $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
                $lockedRoom->save();

                $this->eventLogger->log(
                    $lockedRoom,
                    'participant_kicked',
                    $lockedRoom->current_phase ?? 'lobby',
                    (int) $lockedRoom->current_round,
                    WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                    null,
                    null,
                    null,
                    [
                        'nickname' => $nickname,
                        'was_player' => $wasPlayer,
                        'stage' => 'waiting_lobby',
                    ]
                );

                return [
                    'mode' => 'removed_from_lobby',
                    'message' => "{$nickname} was removed from the waiting lobby.",
                ];
            }

            // After game start: mark eliminated, preserve role assignment & history, do NOT free slot
            $lockedParticipant->participation_status = WerewolfParticipant::STATUS_ELIMINATED;
            $lockedParticipant->elimination_reason = 'moderator_kick';
            $lockedParticipant->eliminated_at = now();
            $lockedParticipant->kicked_at = now();
            $lockedParticipant->save();

            $lockedRoom->state_version = ((int) $lockedRoom->state_version) + 1;
            $lockedRoom->save();

            $this->eventLogger->log(
                $lockedRoom,
                'moderator_forced_elimination',
                $lockedRoom->current_phase ?? 'active',
                (int) $lockedRoom->current_round,
                WerewolfEventLog::VISIBILITY_ADMIN_ONLY,
                null,
                $lockedParticipant,
                null,
                [
                    'nickname' => $lockedParticipant->nickname,
                    'elimination_reason' => 'moderator_kick',
                ]
            );

            return [
                'mode' => 'moderator_forced_elimination',
                'message' => "{$lockedParticipant->nickname} was marked as eliminated by moderator kick.",
            ];
        });
    }
}
