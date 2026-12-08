@extends('layouts.admin')

@section('title', 'UNDERCOVER Word Pair Catalog — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">UNDERCOVER Host • S4 Catalog</span>
        <h1>Word Pair Management</h1>
        <p>
            Kelola katalog pasangan kata bawaan Bahasa Indonesia dan pasangan kata custom untuk permainan UNDERCOVER.
        </p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        {{-- Top Banner & Stats --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH PRESENTS • UNDERCOVER</span>
                    <h2 class="uc-section-title" style="margin-top: 0.25rem;">Word Pair Catalog</h2>
                    <p class="uc-body-text" style="margin-top: 0.35rem;">
                        Total <strong>{{ $stats['total'] }}</strong> pasangan ({{ $stats['built_in'] }} built-in, {{ $stats['custom'] }} custom) • <strong>{{ $stats['active'] }}</strong> aktif.
                    </p>
                </div>
            </div>
        </section>

        {{-- Alerts --}}
        @if (session('success'))
            <div class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft); color: var(--uc-navy-midnight);">
                <strong>Berhasil:</strong> {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
                <strong>Validasi gagal:</strong>
                <ul style="margin: 0.4rem 0 0 1.2rem;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Create Custom Word Pair --}}
        <section class="uc-panel">
            <span class="uc-eyebrow">CUSTOM ENTRY</span>
            <h3 class="uc-section-title" style="margin: 0.2rem 0 0.85rem;">Tambah Pasangan Kata Custom</h3>

            <form action="{{ route('undercover.admin.word-pairs.store') }}" method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.85rem; align-items: end;">
                @csrf
                <div>
                    <label for="uc-new-civilian" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Civilian Word</label>
                    <input id="uc-new-civilian" name="civilian_word" type="text" maxlength="100" required value="{{ old('civilian_word') }}" placeholder="Contoh: Kopi" class="uc-input">
                </div>
                <div>
                    <label for="uc-new-undercover" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Undercover Word</label>
                    <input id="uc-new-undercover" name="undercover_word" type="text" maxlength="100" required value="{{ old('undercover_word') }}" placeholder="Contoh: Teh" class="uc-input">
                </div>
                <div>
                    <label for="uc-new-category" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Kategori</label>
                    <input id="uc-new-category" name="category" type="text" maxlength="60" required list="uc-category-list" value="{{ old('category') }}" placeholder="Makanan & Minuman" class="uc-input">
                    <datalist id="uc-category-list">
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}">
                        @endforeach
                    </datalist>
                </div>
                <div>
                    <label for="uc-new-difficulty" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Difficulty</label>
                    <select id="uc-new-difficulty" name="difficulty" class="uc-input">
                        <option value="easy" @selected(old('difficulty') === 'easy')>Easy</option>
                        <option value="medium" @selected(old('difficulty', 'medium') === 'medium')>Medium</option>
                        <option value="hard" @selected(old('difficulty') === 'hard')>Hard</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="uc-btn uc-btn--teal" id="btn-uc-create-word-pair" style="width: 100%;">
                        + Simpan Custom Pair
                    </button>
                </div>
            </form>
        </section>

        {{-- Search & Filters --}}
        <section class="uc-panel">
            <form action="{{ route('undercover.admin.word-pairs.index') }}" method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0.75rem; align-items: end;">
                <div>
                    <label for="uc-filter-search" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Cari Kata / Kategori</label>
                    <input id="uc-filter-search" name="search" type="text" value="{{ $filters['search'] ?? '' }}" placeholder="Cari kata..." class="uc-input">
                </div>
                <div>
                    <label for="uc-filter-source" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Source</label>
                    <select id="uc-filter-source" name="source_type" class="uc-input">
                        <option value="">Semua Source</option>
                        <option value="built_in" @selected(($filters['source_type'] ?? '') === 'built_in')>Built-in</option>
                        <option value="custom" @selected(($filters['source_type'] ?? '') === 'custom')>Custom</option>
                    </select>
                </div>
                <div>
                    <label for="uc-filter-difficulty" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Difficulty</label>
                    <select id="uc-filter-difficulty" name="difficulty" class="uc-input">
                        <option value="">Semua Difficulty</option>
                        <option value="easy" @selected(($filters['difficulty'] ?? '') === 'easy')>Easy</option>
                        <option value="medium" @selected(($filters['difficulty'] ?? '') === 'medium')>Medium</option>
                        <option value="hard" @selected(($filters['difficulty'] ?? '') === 'hard')>Hard</option>
                    </select>
                </div>
                <div>
                    <label for="uc-filter-category" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Kategori</label>
                    <select id="uc-filter-category" name="category" class="uc-input">
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}" @selected(($filters['category'] ?? '') === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="uc-filter-status" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Status</label>
                    <select id="uc-filter-status" name="status" class="uc-input">
                        <option value="">Semua Status</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                        <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                    </select>
                </div>
                <div style="display: flex; gap: 0.5rem;">
                    <button type="submit" class="uc-btn uc-btn--primary" style="flex: 1;">Filter</button>
                    <a href="{{ route('undercover.admin.word-pairs.index') }}" class="uc-btn uc-btn--secondary">Reset</a>
                </div>
            </form>
        </section>

        {{-- Catalog List --}}
        <section style="display: grid; grid-template-columns: repeat(auto-fill, minmax(310px, 1fr)); gap: 1rem;">
            @forelse ($wordPairs as $pair)
                <article class="uc-word-pair-card" style="{{ !$pair->is_active ? 'opacity: 0.72;' : '' }}">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                        <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                            <span class="uc-badge {{ $pair->source_type === 'custom' ? 'uc-badge--amber' : 'uc-badge--indigo' }}">
                                {{ $pair->source_type === 'custom' ? 'Custom' : 'Built-in' }}
                            </span>
                            <span class="uc-badge uc-badge--slate">{{ ucfirst($pair->difficulty) }}</span>
                            <span class="uc-badge {{ $pair->is_active ? 'uc-badge--teal' : 'uc-badge--rose' }}">
                                {{ $pair->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <span class="uc-caption">{{ $pair->category }}</span>
                    </div>

                    <div class="uc-word-pair-words">
                        <div>
                            <span class="uc-caption" style="display: block; font-size: 0.7rem;">CIVILIAN</span>
                            <strong>{{ $pair->civilian_word }}</strong>
                        </div>
                        <span class="uc-word-pair-vs">VS</span>
                        <div>
                            <span class="uc-caption" style="display: block; font-size: 0.7rem;">UNDERCOVER</span>
                            <strong>{{ $pair->undercover_word }}</strong>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-top: auto;">
                        <form action="{{ route('undercover.admin.word-pairs.toggle', $pair) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="search" value="{{ $filters['search'] ?? '' }}">
                            <input type="hidden" name="source_type" value="{{ $filters['source_type'] ?? '' }}">
                            <input type="hidden" name="difficulty" value="{{ $filters['difficulty'] ?? '' }}">
                            <input type="hidden" name="category" value="{{ $filters['category'] ?? '' }}">
                            <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
                            <button type="submit" class="uc-btn uc-btn--secondary" style="min-height: 36px; padding: 0.35rem 0.85rem; font-size: 0.82rem;">
                                {{ $pair->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>

                        @if ($pair->source_type === 'custom')
                            <details style="width: 100%; margin-top: 0.35rem;">
                                <summary class="uc-caption" style="cursor: pointer; font-weight: 700; color: var(--uc-indigo);">Edit Custom Pair</summary>
                                <form action="{{ route('undercover.admin.word-pairs.update', $pair) }}" method="POST" style="display: flex; flex-direction: column; gap: 0.5rem; margin-top: 0.6rem;">
                                    @csrf
                                    @method('PUT')
                                    <input name="civilian_word" type="text" required maxlength="100" value="{{ $pair->civilian_word }}" class="uc-input" style="height: 38px;">
                                    <input name="undercover_word" type="text" required maxlength="100" value="{{ $pair->undercover_word }}" class="uc-input" style="height: 38px;">
                                    <input name="category" type="text" required maxlength="60" value="{{ $pair->category }}" class="uc-input" style="height: 38px;">
                                    <select name="difficulty" class="uc-input" style="height: 38px;">
                                        <option value="easy" @selected($pair->difficulty === 'easy')>Easy</option>
                                        <option value="medium" @selected($pair->difficulty === 'medium')>Medium</option>
                                        <option value="hard" @selected($pair->difficulty === 'hard')>Hard</option>
                                    </select>
                                    <button type="submit" class="uc-btn uc-btn--primary" style="min-height: 36px; font-size: 0.82rem;">Simpan Perubahan</button>
                                </form>
                            </details>
                        @endif
                    </div>
                </article>
            @empty
                <div class="uc-panel" style="grid-column: 1 / -1; text-align: center;">
                    <p class="uc-body-text">Tidak ada pasangan kata yang cocok dengan filter saat ini.</p>
                </div>
            @endforelse
        </section>

        {{-- Pagination --}}
        @if ($wordPairs->hasPages())
            <div class="uc-panel">
                {{ $wordPairs->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
