<?php

namespace App\Models\Undercover;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class UndercoverWordPair extends Model
{
    protected $table = 'undercover_word_pairs';

    protected $fillable = [
        'civilian_word',
        'undercover_word',
        'category',
        'difficulty',
        'source_type',
        'created_by_user_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $pair): void {
            $civ = mb_strtolower(trim((string) $pair->civilian_word));
            $uc = mb_strtolower(trim((string) $pair->undercover_word));

            if ($civ === '' || $uc === '') {
                throw new InvalidArgumentException('Both civilian_word and undercover_word must be non-empty.');
            }

            if ($civ === $uc) {
                throw new InvalidArgumentException('civilian_word and undercover_word cannot be identical after normalization.');
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function games(): HasMany
    {
        return $this->hasMany(UndercoverGame::class, 'word_pair_id');
    }
}
