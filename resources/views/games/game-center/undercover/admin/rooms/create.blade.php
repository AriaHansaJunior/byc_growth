@extends('layouts.admin')

@section('title', 'Create UNDERCOVER Room — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">UNDERCOVER Host</span>
        <h1>Create Room &amp; Game Configuration</h1>
        <p>Configure player count, base roles, special modifiers, and the word pair for Game #1.</p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <form action="{{ route('undercover.admin.rooms.store') }}" method="POST" id="uc-room-create-form" style="display: flex; flex-direction: column; gap: 1.35rem;">
        @csrf

        {{-- Brand Header --}}
        <section class="uc-hero-banner">
            <div>
                <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
                <h2 class="uc-section-title" style="margin-top: 0.25rem;">New Room Setup</h2>
                <p class="uc-body-text" style="margin-top: 0.35rem;">
                    The Host moderates the game and does not count toward player capacity.
                </p>
            </div>
        </section>

        @if ($errors->any())
            <div class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;" role="alert">
                <strong>Invalid configuration:</strong>
                <ul style="margin: 0.4rem 0 0 1.2rem;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 1. Total Players & Base Roles --}}
        <section class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">1 • BASE ROLES</span>
                    <h3 class="uc-section-title" style="margin-top: 0.2rem;">Player Count &amp; Base Roles</h3>
                </div>
                <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap;">
                    <span id="uc-base-status-badge" class="uc-badge uc-badge--teal">Valid</span>
                    <button type="button" id="btn-uc-apply-recommended" class="uc-btn uc-btn--secondary" style="min-height: 36px; padding: 0.35rem 0.85rem; font-size: 0.82rem;">
                        Use Recommended
                    </button>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.9rem;">
                <div>
                    <label for="uc-total-players" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Total Players (Min 3)</label>
                    <input id="uc-total-players" name="total_players" type="number" min="3" max="50" required value="{{ old('total_players', 6) }}" class="uc-input">
                </div>
                <div>
                    <label for="uc-role-civilian" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Civilian (Min 2)</label>
                    <input id="uc-role-civilian" name="civilian" type="number" min="2" max="50" required value="{{ old('civilian', $defaultRecommended['civilian']) }}" class="uc-input">
                </div>
                <div>
                    <label for="uc-role-undercover" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Undercover (Min 1)</label>
                    <input id="uc-role-undercover" name="undercover" type="number" min="1" max="50" required value="{{ old('undercover', $defaultRecommended['undercover']) }}" class="uc-input">
                </div>
                <div>
                    <label for="uc-role-mrwhite" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Mr. White (Min 0)</label>
                    <input id="uc-role-mrwhite" name="mr_white" type="number" min="0" max="50" required value="{{ old('mr_white', $defaultRecommended['mr_white']) }}" class="uc-input">
                </div>
            </div>
            <p class="uc-caption" style="margin-top: 0.65rem;">
                Recommendations are optional. Ensure Civilian + Undercover + Mr. White equals Total Players.
            </p>
        </section>

        {{-- 2. Special Role Modifiers --}}
        <section class="uc-panel uc-panel--ivory">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow" style="color: var(--uc-indigo);">2 • SPECIAL MODIFIERS (MAX 1 PER PLAYER)</span>
                    <h3 class="uc-section-title" style="margin-top: 0.2rem;">Special Role Modifiers</h3>
                </div>
                <span id="uc-modifier-slots-badge" class="uc-badge uc-badge--indigo">Slots: 0 / 6 (Remaining: 6)</span>
            </div>

            <div class="uc-modifier-grid">
                <div class="uc-role-card uc-role-card--joyfool">
                    <label for="uc-mod-joyfool" class="uc-card-title">Joy Fool</label>
                    <span class="uc-caption">Civilian only (max Civilian)</span>
                    <input id="uc-mod-joyfool" name="joy_fool" type="number" min="0" value="{{ old('joy_fool', 0) }}" class="uc-input">
                </div>
                <div class="uc-role-card uc-role-card--mrmeme">
                    <label for="uc-mod-mrmeme" class="uc-card-title">Mr. Meme</label>
                    <span class="uc-caption">Civilian / Undercover only</span>
                    <input id="uc-mod-mrmeme" name="mr_meme" type="number" min="0" value="{{ old('mr_meme', 0) }}" class="uc-input">
                </div>
                <div class="uc-role-card uc-role-card--lovers">
                    <span class="uc-card-title">Lovers (1 Pair)</span>
                    <span class="uc-caption">Uses 2 player slots</span>
                    <label style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.4rem; cursor: pointer; font-weight: 600;">
                        <input id="uc-mod-lovers" name="lovers_enabled" type="checkbox" value="1" @checked(old('lovers_enabled')) style="width: 18px; height: 18px;">
                        <span>Enable Lovers</span>
                    </label>
                </div>
                <div class="uc-role-card uc-role-card--revenger">
                    <label for="uc-mod-revenger" class="uc-card-title">Revenger</label>
                    <span class="uc-caption">Any Base Role</span>
                    <input id="uc-mod-revenger" name="revenger" type="number" min="0" value="{{ old('revenger', 0) }}" class="uc-input">
                </div>
                <div class="uc-role-card uc-role-card--ghost">
                    <label for="uc-mod-ghost" class="uc-card-title">Ghost</label>
                    <span class="uc-caption">Any Base Role</span>
                    <input id="uc-mod-ghost" name="ghost" type="number" min="0" value="{{ old('ghost', 0) }}" class="uc-input">
                </div>
            </div>

            <div id="uc-client-validation-box" hidden style="margin-top: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-rose-soft); border: 1px solid var(--uc-rose-border); color: #6E232B; font-size: 0.88rem;"></div>
        </section>

        {{-- 2b. Automatic Phase Countdown Timers --}}
        <section class="uc-panel">
            <span class="uc-eyebrow" style="color: var(--uc-teal);">AUTO-PACING TIMERS</span>
            <h3 class="uc-section-title" style="margin: 0.2rem 0 0.35rem;">Automatic Countdown Settings</h3>
            <p class="uc-caption" style="margin-bottom: 1rem;">
                Phases advance automatically when the timer reaches 0 (or immediately once everyone votes). You can still skip ahead anytime as Host.
            </p>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.85rem;">
                <div>
                    <label for="uc-timer-clue" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Clue Turn (seconds)</label>
                    <input id="uc-timer-clue" name="clue_turn_seconds" type="number" min="10" max="120" value="{{ old('clue_turn_seconds', config('undercover.clue_turn_duration_seconds', 30)) }}" class="uc-input">
                    <span class="uc-caption" style="font-size: 0.78rem;">Per speaker (10–120s)</span>
                </div>
                <div>
                    <label for="uc-timer-discussion" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Discussion Phase (seconds)</label>
                    <input id="uc-timer-discussion" name="discussion_seconds" type="number" min="15" max="300" value="{{ old('discussion_seconds', config('undercover.discussion_duration_seconds', 60)) }}" class="uc-input">
                    <span class="uc-caption" style="font-size: 0.78rem;">Open talk before vote (15–300s)</span>
                </div>
                <div>
                    <label for="uc-timer-voting" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Private Voting (seconds)</label>
                    <input id="uc-timer-voting" name="voting_seconds" type="number" min="15" max="120" value="{{ old('voting_seconds', config('undercover.voting_duration_seconds', 60)) }}" class="uc-input">
                    <span class="uc-caption" style="font-size: 0.78rem;">Auto-resolves early if all vote</span>
                </div>
            </div>
        </section>

        {{-- 3. Word Pair Selection --}}
        <section class="uc-panel">
            <span class="uc-eyebrow">3 • WORD PAIR</span>
            <h3 class="uc-section-title" style="margin: 0.2rem 0 0.85rem;">Word Pair Selection</h3>

            <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem;">
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer; font-weight: 700;">
                    <input type="radio" name="word_selection_mode" value="manual" @checked(old('word_selection_mode', 'manual') === 'manual')>
                    <span>Manual Selection</span>
                </label>
                <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer; font-weight: 700;">
                    <input type="radio" name="word_selection_mode" value="random" @checked(old('word_selection_mode') === 'random')>
                    <span>Random Selection</span>
                </label>
            </div>

            {{-- Manual Panel --}}
            @php
                $selectedPairId = (int) old('word_pair_id', $activeWordPairs->first()?->id ?? 0);
            @endphp
            <div id="uc-manual-word-panel" @if(old('word_selection_mode', 'manual') !== 'manual') hidden @endif>
                <input type="hidden" id="uc-word-pair-id" name="word_pair_id" value="{{ $selectedPairId }}">
                <div class="uc-word-picker" id="uc-word-picker">
                    <div class="uc-word-picker__filters">
                        <div class="uc-word-picker__search-wrap">
                            <label for="uc-manual-search" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Search Word Pair</label>
                            <input
                                type="text"
                                id="uc-manual-search"
                                class="uc-input"
                                autocomplete="off"
                                placeholder="Type word or category to search..."
                                aria-label="Search word pair"
                                aria-expanded="false"
                                aria-controls="uc-manual-picker-list"
                            >
                            <div class="uc-word-picker__dropdown" id="uc-manual-picker-list" role="listbox" aria-label="Search Results" hidden>
                                @foreach ($activeWordPairs as $pair)
                                    <button
                                        type="button"
                                        class="uc-word-picker__item {{ $selectedPairId === $pair->id ? 'is-selected' : '' }}"
                                        data-id="{{ $pair->id }}"
                                        data-civ="{{ $pair->civilian_word }}"
                                        data-uc="{{ $pair->undercover_word }}"
                                        data-cat="{{ $pair->category }}"
                                        data-diff="{{ strtolower($pair->difficulty) }}"
                                        data-diff-label="{{ ucfirst($pair->difficulty) }}"
                                    >
                                        <span class="uc-word-picker__item-words">{{ $pair->civilian_word }} vs {{ $pair->undercover_word }}</span>
                                        <span class="uc-word-picker__item-meta">{{ $pair->category }} &bull; {{ ucfirst($pair->difficulty) }}</span>
                                    </button>
                                @endforeach
                                <div class="uc-word-picker__empty" id="uc-manual-picker-empty" hidden>No matching word pairs found.</div>
                            </div>
                        </div>
                        <div>
                            <label for="uc-manual-filter-cat" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Category</label>
                            <select id="uc-manual-filter-cat" class="uc-input" aria-label="Filter category">
                                <option value="">All Categories</option>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat }}">{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="uc-manual-filter-diff" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Difficulty</label>
                            <select id="uc-manual-filter-diff" class="uc-input" aria-label="Filter difficulty">
                                <option value="">All Difficulties</option>
                                <option value="easy">Easy</option>
                                <option value="medium">Medium</option>
                                <option value="hard">Hard</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Random Panel --}}
            <div id="uc-random-word-panel" class="uc-random-grid" @if(old('word_selection_mode', 'manual') === 'manual') hidden @endif>
                <input type="hidden" name="previewed_word_pair_id" id="uc-previewed-word-pair-id" value="{{ old('previewed_word_pair_id') }}">
                <div>
                    <label for="uc-random-category" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Filter Category</label>
                    <select id="uc-random-category" name="word_category" class="uc-input">
                        <option value="">All Categories</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}" @selected(old('word_category') === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="uc-random-difficulty" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Filter Difficulty</label>
                    <select id="uc-random-difficulty" name="word_difficulty" class="uc-input">
                        <option value="">All Difficulties</option>
                        <option value="easy" @selected(old('word_difficulty') === 'easy')>Easy</option>
                        <option value="medium" @selected(old('word_difficulty') === 'medium')>Medium</option>
                        <option value="hard" @selected(old('word_difficulty') === 'hard')>Hard</option>
                    </select>
                </div>
                <div>
                    <button type="button" id="btn-uc-preview-random" class="uc-btn uc-btn--secondary" style="width: 100%;">
                        Preview Random Pool
                    </button>
                </div>
            </div>

            <div id="uc-word-preview-box" class="uc-word-pair-card uc-word-pair-card--selected" style="margin-top: 1rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                    <span id="uc-preview-meta" class="uc-badge uc-badge--teal">Preview Word Pair</span>
                    <span id="uc-preview-notice" class="uc-caption"></span>
                </div>
                <div class="uc-word-pair-words">
                    <strong id="uc-preview-civ">-</strong>
                    <span class="uc-word-pair-vs">VS</span>
                    <strong id="uc-preview-uc">-</strong>
                </div>
            </div>
        </section>

        {{-- Submit --}}
        <div style="display: flex; justify-content: flex-end; gap: 0.75rem; flex-wrap: wrap;">
            <a href="{{ route('undercover.admin.index') }}" class="uc-btn uc-btn--secondary">Cancel</a>
            <button type="submit" id="btn-uc-submit-create-room" class="uc-btn uc-btn--teal">
                Create Room &amp; Save
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const totalInput = document.getElementById('uc-total-players');
    const civInput = document.getElementById('uc-role-civilian');
    const ucInput = document.getElementById('uc-role-undercover');
    const mwInput = document.getElementById('uc-role-mrwhite');
    const jfInput = document.getElementById('uc-mod-joyfool');
    const mmInput = document.getElementById('uc-mod-mrmeme');
    const loversInput = document.getElementById('uc-mod-lovers');
    const revInput = document.getElementById('uc-mod-revenger');
    const ghostInput = document.getElementById('uc-mod-ghost');
    const baseBadge = document.getElementById('uc-base-status-badge');
    const slotBadge = document.getElementById('uc-modifier-slots-badge');
    const errorBox = document.getElementById('uc-client-validation-box');
    const submitBtn = document.getElementById('btn-uc-submit-create-room');

    function validateLive() {
        const total = parseInt(totalInput.value || 0, 10);
        const civ = parseInt(civInput.value || 0, 10);
        const uc = parseInt(ucInput.value || 0, 10);
        const mw = parseInt(mwInput.value || 0, 10);
        const jf = parseInt(jfInput.value || 0, 10);
        const mm = parseInt(mmInput.value || 0, 10);
        const lovers = loversInput.checked ? 2 : 0;
        const rev = parseInt(revInput.value || 0, 10);
        const ghost = parseInt(ghostInput.value || 0, 10);

        const errors = [];
        if (total < 3) errors.push('Minimum total players is 3.');
        if (civ < 2) errors.push('Minimum Civilian count is 2.');
        if (uc < 1) errors.push('Minimum Undercover count is 1.');
        if (mw < 0) errors.push('Mr. White cannot be negative.');
        if (civ + uc + mw !== total) errors.push(`Role sum (${civ + uc + mw}) must equal Total Players (${total}).`);

        const usedSlots = jf + mm + lovers + rev + ghost;
        const remaining = total - usedSlots;
        slotBadge.textContent = `Slots: ${usedSlots} / ${total} (Remaining: ${remaining})`;

        if (jf > civ) errors.push('Joy Fool cannot exceed Civilian count.');
        if (jf + mm > civ + uc) errors.push('Joy Fool + Mr. Meme cannot exceed Civilian + Undercover.');
        if (usedSlots > total) errors.push(`Total modifier slots (${usedSlots}) exceed Total Players (${total}).`);

        if (errors.length === 0) {
            baseBadge.textContent = `Valid (${total}/${total})`;
            baseBadge.className = 'uc-badge uc-badge--teal';
            errorBox.hidden = true;
            errorBox.textContent = '';
            submitBtn.disabled = false;
        } else {
            baseBadge.textContent = 'Needs Adjustment';
            baseBadge.className = 'uc-badge uc-badge--rose';
            errorBox.hidden = false;
            errorBox.textContent = errors.join(' ');
            submitBtn.disabled = true;
        }
    }

    document.getElementById('btn-uc-apply-recommended').addEventListener('click', function () {
        const n = parseInt(totalInput.value || 6, 10);
        if (n < 3 || n > 12) {
            errorBox.hidden = false;
            errorBox.textContent = 'Recommended presets are available for 3–12 players. For 13+ players, please configure roles manually.';
            return;
        }
        let recUc = 1, recMw = 0;
        if (n === 3 || n === 4) { recUc = 1; recMw = 0; }
        else if (n <= 6) { recUc = 1; recMw = 1; }
        else if (n <= 10) { recUc = 2; recMw = 1; }
        else { recUc = 3; recMw = 1; }
        civInput.value = n - recUc - recMw;
        ucInput.value = recUc;
        mwInput.value = recMw;
        validateLive();
    });

    [totalInput, civInput, ucInput, mwInput, jfInput, mmInput, loversInput, revInput, ghostInput].forEach(el => {
        el.addEventListener('input', validateLive);
        el.addEventListener('change', validateLive);
    });

    // Word Pair mode switching & preview
    const manualPanel = document.getElementById('uc-manual-word-panel');
    const randomPanel = document.getElementById('uc-random-word-panel');
    const pairIdInput = document.getElementById('uc-word-pair-id');
    const pickerList = document.getElementById('uc-manual-picker-list');
    const manualSearch = document.getElementById('uc-manual-search');
    const manualFilterCat = document.getElementById('uc-manual-filter-cat');
    const manualFilterDiff = document.getElementById('uc-manual-filter-diff');
    const previewCiv = document.getElementById('uc-preview-civ');
    const previewUc = document.getElementById('uc-preview-uc');
    const previewMeta = document.getElementById('uc-preview-meta');
    const previewNotice = document.getElementById('uc-preview-notice');
    const previewedIdInput = document.getElementById('uc-previewed-word-pair-id');
    const randomCatSelect = document.getElementById('uc-random-category');
    const randomDiffSelect = document.getElementById('uc-random-difficulty');

    function clearRandomPreview() {
        previewedIdInput.value = '';
    }

    randomCatSelect.addEventListener('change', clearRandomPreview);
    randomDiffSelect.addEventListener('change', clearRandomPreview);

    function updateManualPreview() {
        const selectedId = pairIdInput.value;
        const selectedBtn = pickerList?.querySelector(`.uc-word-picker__item[data-id="${selectedId}"]`)
            || pickerList?.querySelector('.uc-word-picker__item');
        if (!selectedBtn) return;
        pairIdInput.value = selectedBtn.dataset.id;
        pickerList.querySelectorAll('.uc-word-picker__item').forEach((btn) => {
            btn.classList.toggle('is-selected', btn === selectedBtn);
        });
        previewCiv.textContent = selectedBtn.dataset.civ || '-';
        previewUc.textContent = selectedBtn.dataset.uc || '-';
        previewMeta.textContent = `Manual • ${selectedBtn.dataset.cat} (${selectedBtn.dataset.diffLabel})`;
        previewNotice.textContent = '';
    }

    function filterManualPicker() {
        if (!pickerList) return;
        const q = (manualSearch?.value || '').trim().toLowerCase();
        const cat = manualFilterCat?.value || '';
        const diff = manualFilterDiff?.value || '';
        let visibleCount = 0;
        pickerList.querySelectorAll('.uc-word-picker__item').forEach((btn) => {
            const hay = `${btn.dataset.civ} ${btn.dataset.uc} ${btn.dataset.cat}`.toLowerCase();
            const okQ = !q || hay.includes(q);
            const okCat = !cat || btn.dataset.cat === cat;
            const okDiff = !diff || btn.dataset.diff === diff;
            const show = okQ && okCat && okDiff;
            btn.hidden = !show;
            if (show) visibleCount++;
        });
        const emptyEl = document.getElementById('uc-manual-picker-empty');
        if (emptyEl) emptyEl.hidden = visibleCount > 0;
    }

    function openPickerDropdown() {
        if (!pickerList) return;
        filterManualPicker();
        pickerList.hidden = false;
        if (manualSearch) manualSearch.setAttribute('aria-expanded', 'true');
    }

    function closePickerDropdown() {
        if (!pickerList) return;
        pickerList.hidden = true;
        if (manualSearch) manualSearch.setAttribute('aria-expanded', 'false');
    }

    if (pickerList) {
        pickerList.addEventListener('click', function (e) {
            const btn = e.target.closest('.uc-word-picker__item');
            if (!btn) return;
            pairIdInput.value = btn.dataset.id;
            updateManualPreview();
            if (manualSearch) {
                manualSearch.value = `${btn.dataset.civ} vs ${btn.dataset.uc}`;
            }
            closePickerDropdown();
        });
    }
    if (manualSearch) {
        manualSearch.addEventListener('focus', () => {
            manualSearch.select();
            openPickerDropdown();
        });
        manualSearch.addEventListener('input', openPickerDropdown);
    }
    if (manualFilterCat) {
        manualFilterCat.addEventListener('change', openPickerDropdown);
    }
    if (manualFilterDiff) {
        manualFilterDiff.addEventListener('change', openPickerDropdown);
    }
    document.addEventListener('click', function (e) {
        const picker = document.getElementById('uc-word-picker');
        if (picker && !picker.contains(e.target)) {
            closePickerDropdown();
        }
    });

    function applyWordMode(mode) {
        const isManual = mode === 'manual';
        manualPanel.hidden = !isManual;
        randomPanel.hidden = isManual;
        if (isManual) {
            updateManualPreview();
        } else {
            previewCiv.textContent = 'Randomly selected on creation';
            previewUc.textContent = 'Matches category & difficulty filter';
            previewMeta.textContent = 'Random Selection';
            previewNotice.textContent = '';
        }
    }

    document.querySelectorAll('input[name="word_selection_mode"]').forEach(radio => {
        radio.addEventListener('change', function () {
            applyWordMode(this.value);
        });
    });

    document.getElementById('btn-uc-preview-random').addEventListener('click', async function () {
        const res = await fetch("{{ route('undercover.admin.rooms.preview-random-word') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': "{{ csrf_token() }}",
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                word_category: document.getElementById('uc-random-category').value,
                word_difficulty: document.getElementById('uc-random-difficulty').value
            })
        });
        const data = await res.json();
        if (data.success) {
            previewedIdInput.value = data.word_pair.id;
            previewCiv.textContent = data.word_pair.civilian_word;
            previewUc.textContent = data.word_pair.undercover_word;
            previewMeta.textContent = `Random Preview • ${data.word_pair.category} (${data.word_pair.difficulty})`;
            previewNotice.textContent = data.notice || 'Active candidate found (will be used on save).';
        } else {
            previewedIdInput.value = '';
            previewCiv.textContent = '-';
            previewUc.textContent = '-';
            previewMeta.textContent = 'No Match';
            previewNotice.textContent = data.message || 'No active word pairs found.';
        }
    });

    validateLive();
    const checkedMode = document.querySelector('input[name="word_selection_mode"]:checked')?.value || 'manual';
    applyWordMode(checkedMode);
});
</script>
@endsection
