@extends('layouts.app')

@section('title', 'Game Center — BYC GROWTH')

@section('content')
<div class="game-center-hub">
    {{-- Game Center Hero --}}
    <section class="game-center-hero">
        <div class="game-center-hero-content">
            <span class="eyebrow">Interactive Gaming Arena</span>
            <h1>BYC Game Center</h1>
            <p>
                The central arena for BYC Growth fellowship games. Choose a challenge below to launch an active session, test team synergy, and celebrate every growth milestone together.
            </p>
            <div class="game-center-hero-actions">
                <button type="button" class="button button-secondary" id="btn-how-to-play">
                    Rules & How to Play
                </button>
            </div>
        </div>

        <div class="game-center-art-frame">
            <img src="{{ asset('assets/images/BYC_Growth.jpg') }}" alt="BYC Growth Team Games">
        </div>
    </section>

    {{-- Game Cards Grid --}}
    <section class="game-center-selection" id="game-selection">
        <div class="destinations-heading" style="margin-bottom: 32px;">
            <div>
                <span class="eyebrow" style="color: var(--forest);">Game Selection</span>
                <h2 style="color: var(--ink);">Choose Your Challenge</h2>
            </div>
            <p style="color: var(--muted);">Select a game below to launch. Each game is hosted live with real-time scoring and team competition.</p>
        </div>

        <div class="game-center-grid">
            @foreach($games as $game)
                @php
                    $routeExists = !empty($game['route']) && \Illuminate\Support\Facades\Route::has($game['route']);
                    $isAvailable = ($game['status'] ?? 'available') === 'available' && $routeExists;
                    $playUrl = $isAvailable ? route($game['route']) : '#';
                @endphp
                <article class="gc-card gc-card--{{ $game['theme'] ?? 'forest' }} {{ !$isAvailable ? 'gc-card--disabled' : '' }}" id="game-card-{{ $game['id'] }}">
                    <div class="gc-card-header">
                        <div class="gc-meta-tags">
                            <span class="gc-order-badge">Game {{ $game['order'] }}</span>
                            <span class="gc-category-tag">{{ $game['tag'] }}</span>
                        </div>
                        <div class="gc-icon-badge" aria-hidden="true">
                            {{ $game['icon'] }}
                        </div>
                    </div>

                    <div class="gc-card-body">
                        <h3 class="gc-card-title">{{ $game['title'] }}</h3>
                        <p class="gc-card-desc">{{ $game['description'] }}</p>
                    </div>

                    <div class="gc-card-footer">
                        @if($isAvailable)
                            <a href="{{ $playUrl }}" class="button button-primary gc-play-btn" id="btn-play-{{ $game['id'] }}">
                                Play Now
                            </a>
                        @else
                            <button type="button" class="button button-ghost gc-play-btn" disabled>
                                Coming Soon
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach

            {{-- Dedicated Isolated Werewolf Game Entry --}}
            <article class="gc-card gc-card--werewolf" id="game-card-werewolf">
                <div class="gc-card-header">
                    <div class="gc-meta-tags">
                        <span class="gc-order-badge">Game 03</span>
                        <span class="gc-category-tag">Social Deduction</span>
                    </div>
                    <div class="gc-icon-badge" aria-hidden="true">
                        <svg width="38" height="38" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M16 25L12 8L25 18L32 15L39 18L52 8L48 25L56 32L48 39L51 47L41 48L32 58L23 48L13 47L16 39L8 32L16 25Z" fill="#181216" stroke="#f4f7ee" stroke-width="2.2" stroke-linejoin="round"/>
                            <path d="M19 25L27 29L22 33L19 25Z" fill="#e63946"/>
                            <path d="M45 25L37 29L42 33L45 25Z" fill="#e63946"/>
                            <path d="M29 21L32 28L35 21" stroke="#9b4c5a" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M23 40L27 44L32 41L37 44L41 40" stroke="#f4f7ee" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M25 41L26.5 47L28.5 43M39 41L37.5 47L35.5 43" stroke="#f4f7ee" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                </div>

                <div class="gc-card-body">
                    <h3 class="gc-card-title">Werewolf</h3>
                    <p class="gc-card-desc">
                        Uncover hidden Werewolves in the dark forest, use secret night roles on your own device, and vote together by day.
                    </p>
                </div>

                <div class="gc-card-footer">
                    <a href="{{ route('werewolf.member.index') }}" class="button button-primary gc-play-btn" id="btn-play-werewolf">
                        Open Werewolf
                    </a>
                </div>
            </article>

            {{-- Dedicated Isolated Undercover Game Entry --}}
            <article class="gc-card gc-card--undercover" id="game-card-undercover">
                <div class="gc-card-header">
                    <div class="gc-meta-tags">
                        <span class="gc-order-badge">Game 04</span>
                        <span class="gc-category-tag">Social Deduction</span>
                    </div>
                    <div class="gc-icon-badge" aria-hidden="true">
                        <img src="{{ asset('assets/images/undercover/brand/mystery-emblem.svg') }}" alt="" width="34" height="34">
                    </div>
                </div>

                <div class="gc-card-body">
                    <h3 class="gc-card-title">Undercover</h3>
                    <p class="gc-card-desc">
                        Receive a secret word on your device, give spoken clues in real life, and spot who holds a different word or no word at all.
                    </p>
                </div>

                <div class="gc-card-footer">
                    <a href="{{ route('undercover.member.index') }}" class="button button-primary gc-play-btn" id="btn-play-undercover">
                        Open Undercover
                    </a>
                </div>
            </article>
        </div>
    </section>

    {{-- Overall Scoreboard --}}
    <section class="gc-scoreboard">
        <div class="gc-scoreboard-info">
            <span class="eyebrow">Overall Standings</span>
            <h2 style="margin: 0; font: 800 28px 'Manrope', sans-serif;">Team Scoreboard</h2>
            <p style="margin: 4px 0 0; color: var(--muted); font-size: 14px;">Combined cumulative scores across all games.</p>
        </div>

        @php
            $activeBoardTeams = $finalScores['teams'] ?? $teams ?? [];
            $teamCount = count($activeBoardTeams);
        @endphp

        <div class="gc-scoreboard-teams">
            @if($teamCount <= 3)
                <div class="gc-scoreboard-row">
                    @foreach($activeBoardTeams as $t)
                        @php
                            $tScore = $t['total_score'] ?? $t['score'] ?? 0;
                            $tColor = $t['color'] ?? '#284e3b';
                            $tTheme = in_array($t['code'] ?? '', ['red', 'blue', 'forest', 'gold', 'purple', 'teal']) ? $t['code'] : 'forest';
                        @endphp
                        <div class="team-score team-{{ $tTheme }}" style="--team-accent: {{ $tColor }};">
                            <span class="team-name">{{ $t['name'] }}</span>
                            <strong class="team-score-num">{{ $tScore }}</strong>
                        </div>
                    @endforeach
                </div>
            @else
                @php
                    $half = (int) ceil($teamCount / 2);
                    $row1 = array_slice($activeBoardTeams, 0, $half);
                    $row2 = array_slice($activeBoardTeams, $half);
                @endphp
                <div class="gc-scoreboard-row">
                    @foreach($row1 as $t)
                        @php
                            $tScore = $t['total_score'] ?? $t['score'] ?? 0;
                            $tColor = $t['color'] ?? '#284e3b';
                            $tTheme = in_array($t['code'] ?? '', ['red', 'blue', 'forest', 'gold', 'purple', 'teal']) ? $t['code'] : 'forest';
                        @endphp
                        <div class="team-score team-{{ $tTheme }}" style="--team-accent: {{ $tColor }};">
                            <span class="team-name">{{ $t['name'] }}</span>
                            <strong class="team-score-num">{{ $tScore }}</strong>
                        </div>
                    @endforeach
                </div>
                <div class="gc-scoreboard-row">
                    @foreach($row2 as $t)
                        @php
                            $tScore = $t['total_score'] ?? $t['score'] ?? 0;
                            $tColor = $t['color'] ?? '#284e3b';
                            $tTheme = in_array($t['code'] ?? '', ['red', 'blue', 'forest', 'gold', 'purple', 'teal']) ? $t['code'] : 'forest';
                        @endphp
                        <div class="team-score team-{{ $tTheme }}" style="--team-accent: {{ $tColor }};">
                            <span class="team-name">{{ $t['name'] }}</span>
                            <strong class="team-score-num">{{ $tScore }}</strong>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <a href="{{ route('game.final') }}" class="button button-ghost" style="white-space: nowrap;">
            View Final Results
        </a>
    </section>

    {{-- How to Play Modal --}}
    @include('partials.how-to-play')
</div>
@endsection
