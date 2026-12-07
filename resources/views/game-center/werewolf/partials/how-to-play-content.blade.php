<div class="ww-page ww-theme">
    <header class="ww-hero-card ww-hero-card--compact">
        <h1 class="ww-title">How to Play Werewolf</h1>
        <p class="ww-lead" style="margin-bottom: 0;">
            A step-by-step guide from joining a room to uncovering the hidden Werewolves. Designed for physical group gatherings using individual mobile devices.
        </p>
    </header>

    {{-- Visual Phase Flow Summary --}}
    <section class="ww-flow-strip" aria-label="Game Phase Overview">
        <div class="ww-flow-node">
            <span class="ww-flow-tag">Setup</span>
            <strong>Join &amp; Role Reveal</strong>
        </div>
        <span class="ww-flow-arrow" aria-hidden="true">&rarr;</span>
        <div class="ww-flow-node">
            <span class="ww-flow-tag">Pre-Night 1</span>
            <strong>Cupid (Optional)</strong>
        </div>
        <span class="ww-flow-arrow" aria-hidden="true">&rarr;</span>
        <div class="ww-flow-node ww-flow-node--night">
            <span class="ww-flow-tag">Night</span>
            <strong>Secret Role Actions</strong>
        </div>
        <span class="ww-flow-arrow" aria-hidden="true">&rarr;</span>
        <div class="ww-flow-node ww-flow-node--day">
            <span class="ww-flow-tag">Day</span>
            <strong>Discuss &amp; Secret Vote</strong>
        </div>
        <span class="ww-flow-arrow" aria-hidden="true">&rarr;</span>
        <div class="ww-flow-node">
            <span class="ww-flow-tag">Resolution</span>
            <strong>Eliminate &amp; Check Win</strong>
        </div>
    </section>

    {{-- 12 Numbered Flowchart Steps --}}
    <section class="ww-steps-flowchart" aria-label="Detailed How to Play Steps">
        @foreach($steps as $step)
            <div class="ww-flow-step">
                <div class="ww-flow-marker" aria-hidden="true">
                    <span class="ww-flow-line ww-flow-line--top @if($loop->first) is-hidden @endif"></span>
                    <span class="ww-step-num">{{ $step['number'] }}</span>
                    <span class="ww-flow-line ww-flow-line--bottom @if($loop->last) is-hidden @endif"></span>
                </div>
                <article class="ww-step-card">
                    <div class="ww-step-head">
                        <h2>{{ $step['title'] }}</h2>
                    </div>
                    <p class="ww-step-summary">{{ $step['summary'] }}</p>
                    <ul class="ww-step-list">
                        @foreach($step['points'] as $point)
                            <li>{{ $point }}</li>
                        @endforeach
                    </ul>
                </article>
            </div>
        @endforeach
    </section>

    {{-- Anti-Cheating Presentation Visual --}}
    <section class="ww-anticheat-box" aria-label="Anti-Cheating Screen Design">
        <div class="ww-anticheat-header">
            <h2>How Private Screens Protect Secret Roles</h2>
            <p>
                During general Night and Day narration, every player sees the exact same neutral instructions. When a specific role wakes up, only that role's device reveals action controls.
            </p>
        </div>

        <div class="ww-anticheat-grid">
            <div class="ww-screen-mock ww-screen-mock--neutral">
                <span class="ww-mock-label">Inactive Players' Devices</span>
                <strong>"Night has fallen. All players, close your eyes."</strong>
                <p>Identical neutral waiting screen. Zero hints about which role is currently acting.</p>
            </div>

            <div class="ww-screen-mock ww-screen-mock--active">
                <span class="ww-mock-label">Active Role Device Only</span>
                <strong>Private Action Controls Unlocked</strong>
                <p>Only the active role (e.g., Werewolves, Witch, Doctor, Seer, Sorcerer, or Cupid) sees its target selection screen—then returns to the neutral screen once submitted.</p>
            </div>
        </div>
    </section>
</div>
