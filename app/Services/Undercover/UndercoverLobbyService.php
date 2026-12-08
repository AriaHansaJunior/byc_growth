<?php

namespace App\Services\Undercover;

use App\Exceptions\UndercoverRoomStatusException;
use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverRoom;
use App\Models\Undercover\UndercoverRoomPlayer;
use App\Models\User;
use App\Repositories\Undercover\UndercoverGameRepository;
use App\Repositories\Undercover\UndercoverRoomRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UndercoverLobbyService
{
    public const HEARTBEAT_INTERVAL_SECONDS = 10;
    public const DISCONNECT_TIMEOUT_SECONDS = 30;
    public const MEMBER_LOBBY_POLL_SECONDS = 4;
    public const ADMIN_LOBBY_POLL_SECONDS = 3;
    public const MAX_NICKNAME_LENGTH = 24;

    public function __construct(
        protected UndercoverRoomRepository $rooms,
        protected UndercoverGameRepository $games,
        protected RoomCreationService $roomCreationService
    ) {
    }

    public function heartbeatIntervalSeconds(): int
    {
        return (int) config('undercover.heartbeat_interval_seconds', self::HEARTBEAT_INTERVAL_SECONDS);
    }

    public function disconnectTimeoutSeconds(): int
    {
        return (int) config('undercover.disconnect_timeout_seconds', self::DISCONNECT_TIMEOUT_SECONDS);
    }

    public function memberLobbyPollSeconds(): int
    {
        return (int) config('undercover.member_lobby_poll_seconds', self::MEMBER_LOBBY_POLL_SECONDS);
    }

    public function adminLobbyPollSeconds(): int
    {
        return (int) config('undercover.admin_lobby_poll_seconds', self::ADMIN_LOBBY_POLL_SECONDS);
    }

    public function maxNicknameLength(): int
    {
        return (int) config('undercover.max_nickname_length', self::MAX_NICKNAME_LENGTH);
    }

    public function validateNickname(mixed $rawNickname): string
    {
        if (!is_string($rawNickname)) {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname wajib diisi.'],
            ]);
        }

        $trimmed = trim($rawNickname);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname tidak boleh kosong.'],
            ]);
        }

        $maxLen = $this->maxNicknameLength();
        if (mb_strlen($trimmed, 'UTF-8') > $maxLen) {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname maksimal ' . $maxLen . ' karakter.'],
            ]);
        }

        if (
            preg_match('/[<>]/u', $trimmed) === 1
            || preg_match('/[\x00-\x1F\x7F]/u', $trimmed) === 1
            || strip_tags($trimmed) !== $trimmed
        ) {
            throw ValidationException::withMessages([
                'nickname' => ['Nickname mengandung karakter yang tidak diizinkan.'],
            ]);
        }

        return $trimmed;
    }

    public function generateRawToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    public function isPlayerOnline(UndercoverRoomPlayer $player): bool
    {
        if ($player->is_bot && $player->participation_status === 'active') {
            return true;
        }

        if ($player->participation_status !== 'active' || $player->last_activity_at === null) {
            return false;
        }

        return $player->last_activity_at->greaterThanOrEqualTo(now()->subSeconds($this->disconnectTimeoutSeconds()));
    }

    /**
     * Join an Undercover Room with concurrency lock, or reconnect if device token is already active in this Room.
     *
     * @return array{room: UndercoverRoom, player: UndercoverRoomPlayer, raw_token: string, reconnected: bool}
     */
    public function joinRoom(string $roomCode, mixed $rawNickname, ?string $existingRawToken = null): array
    {
        $normalizedCode = trim($roomCode);
        if (preg_match('/^\d{6}$/', $normalizedCode) !== 1) {
            throw ValidationException::withMessages([
                'room_code' => ['Room Code harus terdiri dari 6 digit angka.'],
            ]);
        }

        $nickname = $this->validateNickname($rawNickname);

        return DB::transaction(function () use ($normalizedCode, $nickname, $existingRawToken): array {
            $room = UndercoverRoom::query()
                ->where('room_code', $normalizedCode)
                ->lockForUpdate()
                ->first();

            if (!$room) {
                throw ValidationException::withMessages([
                    'room_code' => ['Room tidak ditemukan. Periksa kembali Room Code Anda.'],
                ]);
            }

            if ($room->status === 'closed') {
                throw new UndercoverRoomStatusException(403, 'ROOM_CLOSED', 'Room ini telah ditutup oleh Host.');
            }

            if ($room->status === 'expired') {
                throw new UndercoverRoomStatusException(403, 'ROOM_EXPIRED', 'Room ini telah kedaluwarsa.');
            }

            $game = $room->games()->orderByDesc('game_number')->first();

            if ($room->status !== 'waiting' || !$game || $game->status !== 'setup') {
                throw ValidationException::withMessages([
                    'room_code' => ['Room ini tidak sedang menerima pemain baru.'],
                ]);
            }

            // Reconnect if existing device token already belongs to an active player in this Room
            if (is_string($existingRawToken) && trim($existingRawToken) !== '') {
                $existingHash = $this->hashToken(trim($existingRawToken));
                $existingPlayer = UndercoverRoomPlayer::query()
                    ->where('room_id', $room->id)
                    ->where('device_token_hash', $existingHash)
                    ->where('participation_status', 'active')
                    ->first();

                if ($existingPlayer) {
                    $existingPlayer->update(['last_activity_at' => now()]);
                    $room->update(['last_activity_at' => now()]);

                    return [
                        'room' => $room->fresh(),
                        'player' => $existingPlayer->fresh(),
                        'raw_token' => trim($existingRawToken),
                        'reconnected' => true,
                    ];
                }
            }

            // Capacity check under lock
            $activeCount = UndercoverRoomPlayer::query()
                ->where('room_id', $room->id)
                ->where('participation_status', 'active')
                ->count();

            if ($activeCount >= $game->total_players) {
                throw ValidationException::withMessages([
                    'room_code' => ['Room sudah penuh (' . $game->total_players . '/' . $game->total_players . ' pemain).'],
                ]);
            }

            // Nickname uniqueness within Room
            $nicknameExists = UndercoverRoomPlayer::query()
                ->where('room_id', $room->id)
                ->where('nickname', $nickname)
                ->exists();

            if ($nicknameExists) {
                throw ValidationException::withMessages([
                    'nickname' => ['Nickname tersebut sudah digunakan di Room ini. Pilih nickname lain.'],
                ]);
            }

            $rawToken = $this->generateRawToken();
            $tokenHash = $this->hashToken($rawToken);
            $now = now();

            $player = UndercoverRoomPlayer::query()->create([
                'room_id' => $room->id,
                'user_id' => null,
                'nickname' => $nickname,
                'device_token_hash' => $tokenHash,
                'participation_status' => 'active',
                'joined_at' => $now,
                'last_activity_at' => $now,
            ]);

            $this->rooms->ensureRoomScore($room->id, $player->id);
            $room->update(['last_activity_at' => $now]);

            $this->games->logEvent([
                'room_id' => $room->id,
                'game_id' => $game->id,
                'event_type' => 'player_joined',
                'visibility' => 'public',
                'metadata' => ['nickname' => $nickname],
                'created_at' => $now,
            ]);

            return [
                'room' => $room->fresh(),
                'player' => $player,
                'raw_token' => $rawToken,
                'reconnected' => false,
            ];
        });
    }

    /**
     * Authenticate a guest device token for a specific Room.
     *
     * @return array{room: UndercoverRoom, player: UndercoverRoomPlayer, game: UndercoverGame|null}
     */
    public function authenticatePlayer(string $roomCode, ?string $rawToken): array
    {
        $room = $this->rooms->findByCode(trim($roomCode));
        if (!$room) {
            throw new HttpException(404, 'Room tidak ditemukan.');
        }

        if ($room->status === 'closed') {
            throw new UndercoverRoomStatusException(403, 'ROOM_CLOSED', 'Room ini telah ditutup oleh Host.');
        }

        if ($room->status === 'expired') {
            throw new UndercoverRoomStatusException(403, 'ROOM_EXPIRED', 'Room ini telah kedaluwarsa.');
        }

        if (!is_string($rawToken) || trim($rawToken) === '') {
            throw new HttpException(403, 'Token perangkat diperlukan untuk mengakses Lobby ini.');
        }

        $player = UndercoverRoomPlayer::query()
            ->where('room_id', $room->id)
            ->where('device_token_hash', $this->hashToken(trim($rawToken)))
            ->where('participation_status', 'active')
            ->first();

        if (!$player) {
            throw new HttpException(403, 'Token perangkat tidak valid atau akses Anda ke Room ini sudah berakhir.');
        }

        $game = $room->games()->orderByDesc('game_number')->first();

        return [
            'room' => $room,
            'player' => $player,
            'game' => $game,
        ];
    }

    /**
     * Update player presence without altering identity, score, or game state.
     *
     * @return array{online: bool, last_activity_at: string}
     */
    public function heartbeat(string $roomCode, ?string $rawToken): array
    {
        $auth = $this->authenticatePlayer($roomCode, $rawToken);
        $now = now();

        $auth['player']->update(['last_activity_at' => $now]);
        $auth['room']->update(['last_activity_at' => $now]);

        return [
            'online' => true,
            'last_activity_at' => $now->toIso8601String(),
        ];
    }

    public function leaveRoom(string $roomCode, ?string $rawToken): void
    {
        $auth = $this->authenticatePlayer($roomCode, $rawToken);
        $room = $auth['room'];
        $player = $auth['player'];
        $game = $auth['game'];

        if ($room->status !== 'waiting' || ($game && $game->status !== 'setup')) {
            throw ValidationException::withMessages([
                'room' => ['Tidak dapat keluar dari Room saat permainan sudah berjalan.'],
            ]);
        }

        $now = now();
        $player->update([
            'participation_status' => 'left',
            'left_at' => $now,
            'device_token_hash' => $this->hashToken($this->generateRawToken()),
        ]);

        $this->games->logEvent([
            'room_id' => $room->id,
            'game_id' => $game?->id,
            'event_type' => 'player_left',
            'visibility' => 'public',
            'metadata' => ['nickname' => $player->nickname],
            'created_at' => $now,
        ]);
    }

    public function kickPlayer(User $host, UndercoverRoom $room, UndercoverRoomPlayer $player): void
    {
        $this->roomCreationService->assertHostOwnsRoom($host, $room);

        if ((int) $player->room_id !== (int) $room->id) {
            abort(404, 'Pemain tidak ditemukan di Room ini.');
        }

        if ($player->participation_status !== 'active') {
            throw ValidationException::withMessages([
                'player' => ['Pemain ini sudah tidak aktif di Room.'],
            ]);
        }

        $now = now();
        $player->update([
            'participation_status' => 'kicked',
            'left_at' => $now,
            'device_token_hash' => $this->hashToken($this->generateRawToken()),
        ]);

        $game = $room->games()->orderByDesc('game_number')->first();

        $this->games->logEvent([
            'room_id' => $room->id,
            'game_id' => $game?->id,
            'event_type' => 'player_kicked',
            'visibility' => 'host_only',
            'metadata' => ['nickname' => $player->nickname],
            'created_at' => $now,
        ]);
    }

    /**
     * Build public-safe Player Lobby payload (zero secret roles, zero words, zero token hashes).
     *
     * @return array<string, mixed>
     */
    public function buildPlayerLobbyPayload(UndercoverRoom $room, UndercoverRoomPlayer $currentPlayer): array
    {
        $game = $room->games()->orderByDesc('game_number')->first();
        $activePlayers = UndercoverRoomPlayer::query()
            ->where('room_id', $room->id)
            ->where('participation_status', 'active')
            ->orderBy('joined_at')
            ->get();

        return [
            'room_code' => $room->room_code,
            'room_status' => $room->status,
            'game_number' => $game?->game_number ?? 1,
            'game_status' => $game?->status ?? 'setup',
            'current_phase' => $game?->current_phase ?? 'setup',
            'card_url' => route('undercover.member.card', ['roomCode' => $room->room_code]),
            'max_players' => $game?->total_players ?? 0,
            'joined_count' => $activePlayers->count(),
            'me' => [
                'id' => $currentPlayer->id,
                'nickname' => $currentPlayer->nickname,
                'is_online' => $this->isPlayerOnline($currentPlayer),
            ],
            'players' => $activePlayers->map(fn (UndercoverRoomPlayer $p) => [
                'id' => $p->id,
                'nickname' => $p->nickname,
                'is_bot' => (bool) $p->is_bot,
                'is_online' => $this->isPlayerOnline($p),
                'is_me' => $p->id === $currentPlayer->id,
            ])->values()->all(),
            'poll_interval_seconds' => $this->memberLobbyPollSeconds(),
            'heartbeat_interval_seconds' => $this->heartbeatIntervalSeconds(),
        ];
    }

    /**
     * Build Host Lobby payload (non-player Host visibility, still no S7 role assignments).
     *
     * @return array<string, mixed>
     */
    public function buildHostLobbyPayload(UndercoverRoom $room): array
    {
        $game = $room->games()->with('roleConfigs')->orderByDesc('game_number')->first();
        $allPlayers = UndercoverRoomPlayer::query()
            ->where('room_id', $room->id)
            ->orderBy('joined_at')
            ->get();

        $activeCount = $allPlayers->where('participation_status', 'active')->count();

        return [
            'room_code' => $room->room_code,
            'room_status' => $room->status,
            'game_number' => $game?->game_number ?? 1,
            'game_status' => $game?->status ?? 'setup',
            'total_players' => $game?->total_players ?? 0,
            'joined_count' => $activeCount,
            'players' => $allPlayers->map(fn (UndercoverRoomPlayer $p) => [
                'id' => $p->id,
                'nickname' => $p->nickname,
                'is_bot' => (bool) $p->is_bot,
                'participation_status' => $p->participation_status,
                'is_online' => $this->isPlayerOnline($p),
                'joined_at' => $p->joined_at?->format('H:i:s'),
                'last_activity_at' => $p->last_activity_at?->format('H:i:s'),
                'left_at' => $p->left_at?->format('H:i:s'),
            ])->values()->all(),
            'poll_interval_seconds' => $this->adminLobbyPollSeconds(),
        ];
    }
}
