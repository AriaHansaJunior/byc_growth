@php
    $isEvil = ($role['faction'] ?? 'Good') === 'Evil';
@endphp

<div
    class="ww-flip-card {{ $isEvil ? 'ww-flip-card--evil' : 'ww-flip-card--good' }}"
    role="button"
    tabindex="0"
    aria-pressed="false"
    aria-label="{{ $role['name'] }} ({{ $role['faction'] }} faction, {{ $role['category'] }}). Press Enter or click to flip for abilities and rules."
>
    <div class="ww-flip-inner">
        {{-- Front Side --}}
        <div class="ww-flip-face ww-flip-front">
            <div class="ww-card-top">
                <span class="ww-category-pill">{{ $role['category'] }}</span>
                <span class="ww-faction-pill {{ $isEvil ? 'is-evil' : 'is-good' }}">
                    {{ $role['faction'] }}
                </span>
            </div>

            <div class="ww-card-art">
                @include('game-center.werewolf.partials.role-illustration', ['roleKey' => $role['key']])
            </div>

            <div class="ww-card-bottom">
                <h3 class="ww-role-name">{{ $role['name'] }}</h3>
                <span class="ww-flip-hint">Tap or click to flip &rarr;</span>
            </div>
        </div>

        {{-- Back Side --}}
        <div class="ww-flip-face ww-flip-back">
            <div class="ww-back-header">
                <div>
                    <h3>{{ $role['name'] }}</h3>
                    <span class="ww-faction-pill {{ $isEvil ? 'is-evil' : 'is-good' }}">
                        {{ $role['faction'] }} Faction
                    </span>
                </div>
                <span class="ww-flip-hint">&larr; Flip back</span>
            </div>

            <p class="ww-role-desc">{{ $role['description'] }}</p>

            @if(!empty($role['limitations']))
                <div class="ww-back-tabs" role="tablist" aria-label="{{ $role['name'] }} details">
                    <button
                        type="button"
                        class="ww-back-tab is-active"
                        role="tab"
                        aria-selected="true"
                        data-tab-target="abilities"
                    >
                        Abilities
                    </button>
                    <button
                        type="button"
                        class="ww-back-tab"
                        role="tab"
                        aria-selected="false"
                        data-tab-target="limitations"
                    >
                        Rules &amp; Limits
                    </button>
                </div>
            @endif

            <div class="ww-role-details">
                <div class="ww-detail-block" data-tab-panel="abilities">
                    <h4>Abilities</h4>
                    <ul>
                        @foreach($role['abilities'] as $ability)
                            <li>{{ $ability }}</li>
                        @endforeach
                    </ul>
                </div>

                @if(!empty($role['limitations']))
                    <div class="ww-detail-block" data-tab-panel="limitations" hidden>
                        <h4>Rules &amp; Limitations</h4>
                        <ul>
                            @foreach($role['limitations'] as $limit)
                                <li>{{ $limit }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
