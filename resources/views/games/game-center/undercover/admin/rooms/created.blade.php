@extends('layouts.admin')

@section('title', 'Room Created — UNDERCOVER Host')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">UNDERCOVER Host</span>
        <h1>Room Created</h1>
        <p>
            Share the 6-digit Room Code with players. This room supports multiple consecutive games.
        </p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        @if (session('success'))
            <div class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft); color: var(--uc-navy-midnight);">
                <strong>Success:</strong> {{ session('success') }}
                @if (session('word_notice'))
                    <div style="margin-top: 0.35rem;">{{ session('word_notice') }}</div>
                @endif
            </div>
        @endif

        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.5rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
                    <h2 class="uc-section-title" style="margin-top: 0.3rem;">Room Code: <span class="uc-room-code" id="uc-created-room-code">{{ $room->room_code }}</span></h2>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 0.75rem;">
                        <span class="uc-badge" style="background: rgba(57, 124, 120, 0.28); color: #DDF3F1;">Room Status: {{ ucfirst($room->status) }}</span>
                        <span class="uc-badge" style="background: rgba(255, 255, 255, 0.1); color: #EBD4A4;">Game #{{ $game->game_number }}: {{ ucfirst($game->status) }}</span>
                        <span class="uc-badge" style="background: rgba(255, 255, 255, 0.1); color: #FAF9F5;">Players: {{ $game->total_players }}</span>
                    </div>
                </div>
                <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    <a href="{{ route('undercover.admin.rooms.lobby', $room) }}" id="btn-uc-open-host-lobby" class="uc-btn uc-btn--teal">
                        Open Host Lobby
                    </a>
                    <button type="button" id="btn-uc-copy-room-code" class="uc-btn uc-btn--amber">
                        Copy Room Code
                    </button>
                </div>
            </div>
        </section>

        <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem;">
            <article class="uc-panel">
                <span class="uc-eyebrow">GAME #{{ $game->game_number }} CONFIGURATION</span>
                <h3 class="uc-section-title" style="margin: 0.25rem 0 0.85rem;">Role &amp; Modifiers</h3>
                <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.5rem;">
                    @foreach ($game->roleConfigs as $cfg)
                        <li style="display: flex; justify-content: space-between; padding: 0.45rem 0; border-bottom: 1px solid var(--uc-border);">
                            <span>{{ ucwords(str_replace('_', ' ', $cfg->role_key)) }} <small class="uc-caption">({{ $cfg->configuration_type === 'base_role' ? 'Base' : 'Modifier' }})</small></span>
                            <strong>{{ $cfg->quantity }}</strong>
                        </li>
                    @endforeach
                </ul>
            </article>

            <article class="uc-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.85rem;">
                    <div>
                        <span class="uc-eyebrow">WORD PAIR SNAPSHOT</span>
                        <h3 class="uc-section-title" style="margin: 0.25rem 0 0;">Host Word Reference</h3>
                    </div>
                    <button type="button" id="btn-uc-toggle-created-words" class="uc-btn uc-btn--secondary" style="min-height: 36px; padding: 0.35rem 0.85rem; font-size: 0.82rem;" aria-expanded="false">
                        Reveal Words
                    </button>
                </div>
                <div class="uc-word-pair-card uc-word-pair-card--selected">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                        <span class="uc-badge uc-badge--teal">{{ ucfirst($game->word_selection_mode) }} • {{ ucfirst($game->word_difficulty_snapshot) }}</span>
                        <span class="uc-caption">{{ $game->word_category_snapshot }}</span>
                    </div>
                    <div id="uc-created-words-masked" style="padding: 0.9rem; border-radius: 10px; background: var(--uc-warm-white); border: 1px dashed var(--uc-border); text-align: center;">
                        <span class="uc-caption" style="display: block; font-weight: 700;">Hidden to prevent accidental leaks while sharing the Room Code.</span>
                        <span class="uc-caption" style="display: block; margin-top: 0.2rem; letter-spacing: 0.14em;">•••••• &nbsp;VS&nbsp; ••••••</span>
                    </div>
                    <div id="uc-created-words-revealed" class="uc-word-pair-words" hidden>
                        <div>
                            <span class="uc-caption" style="display: block; font-size: 0.7rem;">CIVILIAN WORD</span>
                            <strong>{{ $game->civilian_word_snapshot }}</strong>
                        </div>
                        <span class="uc-word-pair-vs">VS</span>
                        <div>
                            <span class="uc-caption" style="display: block; font-size: 0.7rem;">UNDERCOVER WORD</span>
                            <strong>{{ $game->undercover_word_snapshot }}</strong>
                        </div>
                    </div>
                </div>
            </article>
        </section>
    </div>
</div>

<script>
document.getElementById('btn-uc-copy-room-code')?.addEventListener('click', async function () {
    const code = document.getElementById('uc-created-room-code')?.textContent?.trim();
    if (!code) return;
    await navigator.clipboard.writeText(code);
    this.textContent = 'Copied!';
    setTimeout(() => { this.textContent = 'Copy Room Code'; }, 1800);
});

document.getElementById('btn-uc-toggle-created-words')?.addEventListener('click', function () {
    const masked = document.getElementById('uc-created-words-masked');
    const revealed = document.getElementById('uc-created-words-revealed');
    if (!masked || !revealed) return;
    const isHidden = revealed.hidden;
    revealed.hidden = !isHidden;
    masked.hidden = isHidden;
    this.textContent = isHidden ? 'Hide Words' : 'Reveal Words';
    this.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
});
</script>
@endsection
