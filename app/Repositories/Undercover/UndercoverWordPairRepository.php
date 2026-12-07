<?php

namespace App\Repositories\Undercover;

use App\Models\Undercover\UndercoverWordPair;
use Illuminate\Database\Eloquent\Collection;

class UndercoverWordPairRepository
{
    public function create(array $attributes): UndercoverWordPair
    {
        return UndercoverWordPair::query()->create($attributes);
    }

    public function activeByFilter(?string $category = null, ?string $difficulty = null): Collection
    {
        return UndercoverWordPair::query()
            ->where('is_active', true)
            ->when($category !== null, fn ($q) => $q->where('category', $category))
            ->when($difficulty !== null, fn ($q) => $q->where('difficulty', $difficulty))
            ->get();
    }
}
