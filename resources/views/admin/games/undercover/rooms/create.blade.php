@extends('layouts.admin')

@section('title', 'Create UNDERCOVER Room — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">UNDERCOVER Host • S5 Setup</span>
        <h1>Create Room &amp; Game Configuration</h1>
        <p>
            Konfigurasi jumlah pemain, komposisi Base Role, Special Role Modifiers, dan Word Pair untuk Game #1.
        </p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <form action="{{ route('undercover.admin.rooms.store') }}" method="POST" id="uc-room-create-form" style="display: flex; flex-direction: column; gap: 1.35rem;">
        @csrf

        {{-- Brand Header --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH PRESENTS • UNDERCOVER</span>
                    <h2 class="uc-section-title" style="margin-top: 0.25rem;">Setup Room Baru (Non-Player Host)</h2>
                    <p class="uc-body-text" style="margin-top: 0.35rem;">
                        Host tidak dihitung sebagai pemain dan tidak menerima kartu kata.
                    </p>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;" role="alert">
                <strong>Konfigurasi tidak valid:</strong>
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
                    <h3 class="uc-section-title" style="margin-top: 0.2rem;">Jumlah Pemain &amp; Base Role</h3>
                </div>
                <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap;">
                    <span id="uc-base-status-badge" class="uc-badge uc-badge--teal">Valid</span>
                    <button type="button" id="btn-uc-apply-recommended" class="uc-btn uc-btn--secondary" style="min-height: 36px; padding: 0.35rem 0.85rem; font-size: 0.82rem;">
                        Gunakan Rekomendasi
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
                Rekomendasi bersifat saran saja. Admin bebas menyesuaikan komposisi selama Civilian + Undercover + Mr. White = Total Players.
            </p>
        </section>

        {{-- 2. Special Role Modifiers --}}
        <section class="uc-panel uc-panel--ivory">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow" style="color: var(--uc-indigo);">2 • SPECIAL MODIFIERS (MAX 1 PER PLAYER)</span>
                    <h3 class="uc-section-title" style="margin-top: 0.2rem;">Special Role Modifiers</h3>
                </div>
                <span id="uc-modifier-slots-badge" class="uc-badge uc-badge--indigo">Slot: 0 / 6 (Sisa: 6)</span>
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
                    <span class="uc-caption">Memakai 2 slot pemain</span>
                    <label style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.4rem; cursor: pointer; font-weight: 600;">
                        <input id="uc-mod-lovers" name="lovers_enabled" type="checkbox" value="1" @checked(old('lovers_enabled')) style="width: 18px; height: 18px;">
                        <span>Aktifkan Lovers</span>
                    </label>
                </div>
                <div class="uc-role-card uc-role-card--revenger">
                    <label for="uc-mod-revenger" class="uc-card-title">Revenger</label>
                    <span class="uc-caption">Semua Base Role</span>
                    <input id="uc-mod-revenger" name="revenger" type="number" min="0" value="{{ old('revenger', 0) }}" class="uc-input">
                </div>
                <div class="uc-role-card uc-role-card--ghost">
                    <label for="uc-mod-ghost" class="uc-card-title">Ghost</label>
                    <span class="uc-caption">Semua Base Role</span>
                    <input id="uc-mod-ghost" name="ghost" type="number" min="0" value="{{ old('ghost', 0) }}" class="uc-input">
                </div>
            </div>

            <div id="uc-client-validation-box" hidden style="margin-top: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-rose-soft); border: 1px solid var(--uc-rose-border); color: #6E232B; font-size: 0.88rem;"></div>
        </section>

        {{-- 3. Word Pair Selection (S4 Integration) --}}
        <section class="uc-panel">
            <span class="uc-eyebrow">3 • WORD PAIR (S4 INTEGRATION)</span>
            <h3 class="uc-section-title" style="margin: 0.2rem 0 0.85rem;">Pemilihan Pasangan Kata</h3>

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
            <div id="uc-manual-word-panel">
                <label for="uc-word-pair-id" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.35rem;">Pilih Pasangan Kata Aktif</label>
                <select id="uc-word-pair-id" name="word_pair_id" class="uc-input">
                    @foreach ($activeWordPairs as $pair)
                        <option value="{{ $pair->id }}"
                            data-civ="{{ $pair->civilian_word }}"
                            data-uc="{{ $pair->undercover_word }}"
                            data-cat="{{ $pair->category }}"
                            data-diff="{{ ucfirst($pair->difficulty) }}"
                            @selected((int) old('word_pair_id') === $pair->id)>
                            {{ $pair->civilian_word }} vs {{ $pair->undercover_word }} — {{ $pair->category }} ({{ ucfirst($pair->difficulty) }} • {{ $pair->source_type === 'custom' ? 'Custom' : 'Built-in' }})
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Random Panel --}}
            <div id="uc-random-word-panel" hidden style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.85rem; align-items: end;">
                <input type="hidden" name="previewed_word_pair_id" id="uc-previewed-word-pair-id" value="{{ old('previewed_word_pair_id') }}">
                <div>
                    <label for="uc-random-category" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Filter Kategori</label>
                    <select id="uc-random-category" name="word_category" class="uc-input">
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}" @selected(old('word_category') === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="uc-random-difficulty" class="uc-caption" style="display: block; font-weight: 700; margin-bottom: 0.3rem;">Filter Difficulty</label>
                    <select id="uc-random-difficulty" name="word_difficulty" class="uc-input">
                        <option value="">Semua Difficulty</option>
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
            <a href="{{ route('undercover.admin.index') }}" class="uc-btn uc-btn--secondary">Batal</a>
            <button type="submit" id="btn-uc-submit-create-room" class="uc-btn uc-btn--teal">
                Buat Room &amp; Simpan Konfigurasi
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
        if (total < 3) errors.push('Total pemain minimal 3.');
        if (civ < 2) errors.push('Civilian minimal 2.');
        if (uc < 1) errors.push('Undercover minimal 1.');
        if (mw < 0) errors.push('Mr. White tidak boleh negatif.');
        if (civ + uc + mw !== total) errors.push(`Total role (${civ + uc + mw}) harus sama dengan Total Players (${total}).`);

        const usedSlots = jf + mm + lovers + rev + ghost;
        const remaining = total - usedSlots;
        slotBadge.textContent = `Slot: ${usedSlots} / ${total} (Sisa: ${remaining})`;

        if (jf > civ) errors.push('Joy Fool tidak boleh melebihi Civilian.');
        if (jf + mm > civ + uc) errors.push('Gabungan Joy Fool + Mr. Meme tidak boleh melebihi Civilian + Undercover.');
        if (usedSlots > total) errors.push(`Total slot modifier (${usedSlots}) melebihi Total Players (${total}).`);

        if (errors.length === 0) {
            baseBadge.textContent = `Valid (${total}/${total})`;
            baseBadge.className = 'uc-badge uc-badge--teal';
            errorBox.hidden = true;
            errorBox.textContent = '';
            submitBtn.disabled = false;
        } else {
            baseBadge.textContent = 'Perlu Penyesuaian';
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
            errorBox.textContent = 'Tabel rekomendasi S0 tersedia untuk 3–12 pemain. Untuk 13+ pemain, silakan atur komposisi secara manual.';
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
    const pairSelect = document.getElementById('uc-word-pair-id');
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
        const opt = pairSelect.options[pairSelect.selectedIndex];
        if (!opt) return;
        previewCiv.textContent = opt.dataset.civ || '-';
        previewUc.textContent = opt.dataset.uc || '-';
        previewMeta.textContent = `Manual • ${opt.dataset.cat} (${opt.dataset.diff})`;
        previewNotice.textContent = '';
    }

    document.querySelectorAll('input[name="word_selection_mode"]').forEach(radio => {
        radio.addEventListener('change', function () {
            const isManual = this.value === 'manual';
            manualPanel.hidden = !isManual;
            randomPanel.hidden = isManual;
            if (isManual) {
                updateManualPreview();
            } else {
                previewCiv.textContent = 'Dipilih acak saat Room dibuat';
                previewUc.textContent = 'Sesuai filter kategori & difficulty';
                previewMeta.textContent = 'Random Selection';
                previewNotice.textContent = '';
            }
        });
    });

    pairSelect.addEventListener('change', updateManualPreview);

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
            previewNotice.textContent = data.notice || 'Kandidat aktif ditemukan (akan dipakai saat disimpan).';
        } else {
            previewedIdInput.value = '';
            previewCiv.textContent = '-';
            previewUc.textContent = '-';
            previewMeta.textContent = 'Filter Kosong';
            previewNotice.textContent = data.message || 'Tidak ada pasangan kata aktif.';
        }
    });

    validateLive();
    updateManualPreview();
});
</script>
@endsection
