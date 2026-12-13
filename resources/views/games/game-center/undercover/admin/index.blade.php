@extends('layouts.admin')

@section('title', 'UNDERCOVER Host — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Interactive Gaming Arena</span>
        <h1>UNDERCOVER Host</h1>
        <p>Manage word pairs, create multi-game rooms, and host live sessions.</p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        {{-- Host Overview Banner --}}
        <section class="uc-hero-banner">
            <div>
                <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
                <h2 class="uc-section-title" style="margin-top: 0.35rem;">Host Control Hub</h2>
                <p class="uc-body-text" style="margin-top: 0.45rem;">
                    Configure Indonesian word pairs, set up multi-game rooms with custom roles, and moderate each round live.
                </p>
            </div>
        </section>

        {{-- Host Actions --}}
        <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.25rem;">
            <article class="uc-panel">
                <h3 class="uc-card-title">Create Room &amp; Setup</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1.1rem;">
                    Create a room with a 6-digit code, role distribution, special modifiers, and a word pair snapshot.
                </p>
                <a href="{{ route('undercover.admin.rooms.create') }}" class="uc-btn uc-btn--primary" id="btn-uc-admin-create-room">
                    Create Room
                </a>
            </article>

            <article class="uc-panel">
                <h3 class="uc-card-title">Word Pair Management</h3>
                <p class="uc-body-text" style="margin: 0.4rem 0 1.1rem;">
                    Browse built-in Indonesian word pairs by difficulty or create and manage custom pairs.
                </p>
                <a href="{{ route('undercover.admin.word-pairs.index') }}" class="uc-btn uc-btn--teal" id="btn-uc-admin-word-pairs">
                    Manage Word Pairs
                </a>
            </article>
        </section>
    </div>
</div>
@endsection
