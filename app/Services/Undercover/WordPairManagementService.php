<?php

namespace App\Services\Undercover;

use App\Models\Undercover\UndercoverWordPair;
use App\Repositories\Undercover\UndercoverWordPairRepository;
use Illuminate\Validation\ValidationException;

class WordPairManagementService
{
    public function __construct(
        protected UndercoverWordPairRepository $wordPairs
    ) {
    }

    public function createCustomPair(array $data, ?int $createdByUserId = null): UndercoverWordPair
    {
        $payload = $this->normalizeAndValidatePayload($data);

        return $this->wordPairs->create([
            'civilian_word' => $payload['civilian_word'],
            'undercover_word' => $payload['undercover_word'],
            'category' => $payload['category'],
            'difficulty' => $payload['difficulty'],
            'source_type' => 'custom',
            'created_by_user_id' => $createdByUserId,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);
    }

    public function updateCustomPair(UndercoverWordPair $pair, array $data): UndercoverWordPair
    {
        if ($pair->source_type !== 'custom') {
            throw ValidationException::withMessages([
                'source_type' => 'Pasangan kata bawaan (built_in) tidak dapat diubah teksnya. Gunakan aktivasi/nonaktif jika diperlukan.',
            ]);
        }

        $payload = $this->normalizeAndValidatePayload($data);

        $pair->update([
            'civilian_word' => $payload['civilian_word'],
            'undercover_word' => $payload['undercover_word'],
            'category' => $payload['category'],
            'difficulty' => $payload['difficulty'],
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $pair->is_active,
        ]);

        return $pair->fresh();
    }

    public function setActiveStatus(UndercoverWordPair $pair, bool $isActive): UndercoverWordPair
    {
        $pair->update(['is_active' => $isActive]);

        return $pair->fresh();
    }

    /**
     * @return array{civilian_word: string, undercover_word: string, category: string, difficulty: string}
     */
    protected function normalizeAndValidatePayload(array $data): array
    {
        $civilian = trim((string) ($data['civilian_word'] ?? ''));
        $undercover = trim((string) ($data['undercover_word'] ?? ''));
        $category = trim((string) ($data['category'] ?? ''));
        $difficulty = trim((string) ($data['difficulty'] ?? 'medium'));

        $errors = [];

        if ($civilian === '') {
            $errors['civilian_word'][] = 'Civilian Word wajib diisi.';
        }

        if ($undercover === '') {
            $errors['undercover_word'][] = 'Undercover Word wajib diisi.';
        }

        if ($civilian !== '' && $undercover !== '' && mb_strtolower($civilian) === mb_strtolower($undercover)) {
            $errors['undercover_word'][] = 'Civilian Word dan Undercover Word tidak boleh sama.';
        }

        if ($category === '') {
            $errors['category'][] = 'Kategori wajib diisi.';
        }

        if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $errors['difficulty'][] = 'Difficulty harus easy, medium, atau hard.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'civilian_word' => $civilian,
            'undercover_word' => $undercover,
            'category' => $category,
            'difficulty' => $difficulty,
        ];
    }
}
