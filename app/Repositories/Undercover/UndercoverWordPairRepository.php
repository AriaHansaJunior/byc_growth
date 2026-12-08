<?php

namespace App\Repositories\Undercover;

use App\Models\Undercover\UndercoverWordPair;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
            ->when($category !== null && $category !== '', fn ($q) => $q->where('category', $category))
            ->when($difficulty !== null && $difficulty !== '', fn ($q) => $q->where('difficulty', $difficulty))
            ->get();
    }

    public function findActiveById(int $id): ?UndercoverWordPair
    {
        return UndercoverWordPair::query()
            ->where('id', $id)
            ->where('is_active', true)
            ->first();
    }

    public function distinctCategories(): array
    {
        return UndercoverWordPair::query()
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();
    }

    public function paginateForAdmin(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $source = $filters['source_type'] ?? null;
        $difficulty = $filters['difficulty'] ?? null;
        $category = $filters['category'] ?? null;
        $status = $filters['status'] ?? null;

        return UndercoverWordPair::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('civilian_word', 'like', "%{$search}%")
                        ->orWhere('undercover_word', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
                });
            })
            ->when(in_array($source, ['built_in', 'custom'], true), fn ($q) => $q->where('source_type', $source))
            ->when(in_array($difficulty, ['easy', 'medium', 'hard'], true), fn ($q) => $q->where('difficulty', $difficulty))
            ->when($category !== null && $category !== '', fn ($q) => $q->where('category', $category))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByRaw("CASE WHEN source_type = 'custom' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
