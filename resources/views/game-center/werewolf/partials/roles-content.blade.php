<div class="ww-page ww-theme">
    <div class="ww-subnav">
        <a href="{{ route($backRoute) }}" class="button button-ghost ww-back-btn">
            &larr; Back to Werewolf
        </a>
        <a href="{{ route($howToPlayRoute) }}" class="button button-primary ww-nav-action">
            Read How to Play &rarr;
        </a>
    </div>

    <header class="ww-hero-card ww-hero-card--compact">
        <div class="ww-hero-badge-row">
            <span class="ww-badge">11 Official Roles</span>
            <span class="ww-badge ww-badge--maroon">4 Core &bull; 7 Optional</span>
            <span class="ww-badge ww-badge--muted">Tap or Click to Flip</span>
        </div>
        <h1 class="ww-title">Werewolf Character Roles</h1>
        <p class="ww-lead" style="margin-bottom: 0;">
            Tap, click, or press Enter/Space on any character card to flip it and inspect its abilities, faction rules, and special limitations.
        </p>
    </header>

    {{-- Core Roles --}}
    <section class="ww-roles-section" aria-label="Core Roles">
        <div class="ww-section-heading">
            <span class="ww-badge">Mandatory</span>
            <h2>Core Roles (4)</h2>
            <p>Every Werewolf room includes at least one of each Core Role.</p>
        </div>

        <div class="ww-roles-grid">
            @foreach($coreRoles as $role)
                @include('game-center.werewolf.partials.role-flip-card', ['role' => $role])
            @endforeach
        </div>
    </section>

    {{-- Optional Roles --}}
    <section class="ww-roles-section" aria-label="Optional Roles">
        <div class="ww-section-heading">
            <span class="ww-badge ww-badge--maroon">Configurable</span>
            <h2>Optional Roles (7)</h2>
            <p>Admin Moderators may enable these roles when configuring a custom room.</p>
        </div>

        <div class="ww-roles-grid">
            @foreach($optionalRoles as $role)
                @include('game-center.werewolf.partials.role-flip-card', ['role' => $role])
            @endforeach
        </div>
    </section>
</div>
