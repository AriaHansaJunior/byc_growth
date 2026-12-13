<?php

namespace App\Http\Controllers\GameCenter\Undercover;

use App\Http\Controllers\Controller;
use App\Models\Undercover\UndercoverWordPair;
use App\Repositories\Undercover\UndercoverWordPairRepository;
use App\Services\Undercover\WordPairManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UndercoverWordPairController extends Controller
{
    public function __construct(
        protected UndercoverWordPairRepository $repository,
        protected WordPairManagementService $managementService
    ) {
    }

    public function index(Request $request): View
    {
        $filters = $request->only(['search', 'source_type', 'difficulty', 'category', 'status']);
        $wordPairs = $this->repository->paginateForAdmin($filters, 15);
        $categories = $this->repository->distinctCategories();

        $stats = [
            'total' => UndercoverWordPair::query()->count(),
            'built_in' => UndercoverWordPair::query()->where('source_type', 'built_in')->count(),
            'custom' => UndercoverWordPair::query()->where('source_type', 'custom')->count(),
            'active' => UndercoverWordPair::query()->where('is_active', true)->count(),
        ];

        return view('games.game-center.undercover.admin.word-pairs', [
            'wordPairs' => $wordPairs,
            'categories' => $categories,
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'civilian_word' => ['required', 'string', 'max:100'],
            'undercover_word' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:60'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
        ]);

        $adminId = Auth::guard('admin')->id() ?? Auth::id();
        $this->managementService->createCustomPair($validated, $adminId);

        return redirect()
            ->route('undercover.admin.word-pairs.index')
            ->with('success', 'Pasangan kata custom berhasil ditambahkan.');
    }

    public function update(Request $request, UndercoverWordPair $wordPair): RedirectResponse
    {
        $validated = $request->validate([
            'civilian_word' => ['required', 'string', 'max:100'],
            'undercover_word' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:60'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
        ]);

        $this->managementService->updateCustomPair($wordPair, $validated);

        return redirect()
            ->route('undercover.admin.word-pairs.index', $request->only(['search', 'source_type', 'difficulty', 'category', 'status', 'page']))
            ->with('success', 'Pasangan kata custom berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, UndercoverWordPair $wordPair): RedirectResponse
    {
        $updated = $this->managementService->setActiveStatus($wordPair, !$wordPair->is_active);
        $stateLabel = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('undercover.admin.word-pairs.index', $request->only(['search', 'source_type', 'difficulty', 'category', 'status', 'page']))
            ->with('success', "Pasangan kata {$updated->civilian_word} / {$updated->undercover_word} berhasil {$stateLabel}.");
    }
}
