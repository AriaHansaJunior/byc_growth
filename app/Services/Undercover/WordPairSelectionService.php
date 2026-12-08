<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverGame;
use App\Models\Undercover\UndercoverWordPair;
use App\Repositories\Undercover\UndercoverGameRepository;
use App\Repositories\Undercover\UndercoverWordPairRepository;
use Illuminate\Validation\ValidationException;

class WordPairSelectionService
{
    public function __construct(
        protected UndercoverWordPairRepository $wordPairs,
        protected UndercoverGameRepository $games
    ) {
    }

    /**
     * Manual selection: any active pair can be chosen regardless of room history.
     *
     * @return array{word_pair: UndercoverWordPair, selection_mode: string, pool_exhausted: bool, notice: string|null, snapshot: array<string, mixed>}
     */
    public function selectManual(int $wordPairId): array
    {
        $pair = $this->wordPairs->findActiveById($wordPairId);

        if (!$pair) {
            throw ValidationException::withMessages([
                'word_pair_id' => 'Pasangan kata tidak ditemukan atau sedang nonaktif.',
            ]);
        }

        return [
            'word_pair' => $pair,
            'selection_mode' => 'manual',
            'pool_exhausted' => false,
            'notice' => null,
            'snapshot' => $this->buildSnapshotPayload($pair, 'manual'),
        ];
    }

    /**
     * Random selection: filters by active status, category, and difficulty,
     * prioritizes unused pairs within the target Room, and notifies Host if pool is exhausted.
     *
     * @return array{word_pair: UndercoverWordPair, selection_mode: string, pool_exhausted: bool, notice: string|null, snapshot: array<string, mixed>}
     */
    public function selectRandom(int $roomId, ?string $category = null, ?string $difficulty = null): array
    {
        $candidates = $this->wordPairs->activeByFilter($category, $difficulty);

        if ($candidates->isEmpty()) {
            throw ValidationException::withMessages([
                'word_pair_id' => 'Tidak ada pasangan kata aktif yang memenuhi filter kategori dan tingkat kesulitan tersebut.',
            ]);
        }

        $usedIds = $this->games->usedWordPairIdsForRoom($roomId);
        $unused = $candidates->reject(fn (UndercoverWordPair $pair) => in_array($pair->id, $usedIds, true))->values();

        if ($unused->isNotEmpty()) {
            /** @var UndercoverWordPair $chosen */
            $chosen = $unused->random();

            return [
                'word_pair' => $chosen,
                'selection_mode' => 'random',
                'pool_exhausted' => false,
                'notice' => null,
                'snapshot' => $this->buildSnapshotPayload($chosen, 'random'),
            ];
        }

        /** @var UndercoverWordPair $reused */
        $reused = $candidates->random();

        return [
            'word_pair' => $reused,
            'selection_mode' => 'random',
            'pool_exhausted' => true,
            'notice' => 'Seluruh pasangan kata aktif pada filter ini sudah pernah digunakan di room ini. Sistem memilih ulang dari pasangan yang tersedia.',
            'snapshot' => $this->buildSnapshotPayload($reused, 'random'),
        ];
    }

    /**
     * Build immutable snapshot attributes for undercover_games.
     *
     * @return array<string, mixed>
     */
    public function buildSnapshotPayload(UndercoverWordPair $pair, string $selectionMode): array
    {
        return [
            'word_pair_id' => $pair->id,
            'word_selection_mode' => $selectionMode,
            'civilian_word_snapshot' => $pair->civilian_word,
            'undercover_word_snapshot' => $pair->undercover_word,
            'word_category_snapshot' => $pair->category,
            'word_difficulty_snapshot' => $pair->difficulty,
            'word_source_snapshot' => $pair->source_type,
        ];
    }

    /**
     * Apply snapshot to a Game once; refuses to overwrite an existing locked snapshot.
     */
    public function applySnapshotToGame(UndercoverGame $game, UndercoverWordPair $pair, string $selectionMode): UndercoverGame
    {
        if (trim((string) $game->civilian_word_snapshot) !== '' && trim((string) $game->undercover_word_snapshot) !== '') {
            throw ValidationException::withMessages([
                'word_pair_id' => 'Game ini sudah memiliki snapshot pasangan kata dan tidak dapat ditimpa.',
            ]);
        }

        $game->update($this->buildSnapshotPayload($pair, $selectionMode));

        return $game->fresh();
    }
}
