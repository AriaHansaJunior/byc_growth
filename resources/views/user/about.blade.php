@extends('layouts.app')

@section('title', 'About & Contact — BYC GROWTH')

@section('content')
<div class="page-shell">
    {{-- Community Profile Banner (Cornerstone Brand Cover + Centered BYC Growth Identity) --}}
    <section class="about-profile-banner" aria-label="BYC Growth Community Profile">
        <div class="about-cover-media">
            <img
                src="{{ asset('assets/images/cornerstone-logo-white.png') }}?v=2"
                alt="Cornerstone — Successful Bethany Families"
                class="about-cover-brand-logo"
                loading="eager"
            >
        </div>

        <div class="about-profile-body about-profile-body--centered">
            <div class="about-profile-emblem">
                <img src="{{ asset('assets/images/byc-logo.png') }}" alt="BYC Growth Emblem" loading="eager">
            </div>
            <span class="about-kicker" style="margin-bottom: 6px;">Who We Are &amp; Connect</span>
            <h1 class="about-profile-title">About BYC Growth</h1>
            <p class="about-profile-subtitle">
                Part of Successful Bethany Families &bull; East Java, Indonesia
            </p>
        </div>
    </section>

    {{-- Balanced 50:50 Bento Grid: Left (Location + Weekly Gathering) | Right (Contact Person) --}}
    <section class="about-overview-grid" aria-label="Location, Weekly Gathering, and Contact Information">
        {{-- Left Column: 2 Stacked Bento Cards --}}
        <div class="about-bento-left">
            <div class="about-bento-location">
                <span class="about-kicker">Location</span>
                <h2 class="about-location-city" style="margin: 0;">Gunung Anyar, Surabaya</h2>
            </div>

            <div class="about-gathering-plaque">
                <div class="about-gathering-plaque-copy">
                    <span class="about-kicker">Weekly Gathering</span>
                    <div class="about-gathering-time">Every Monday <br> 19:00 WIB</div>
                </div>

                <div class="about-gathering-botanical" aria-hidden="true">
                    <div class="about-botanical-ring"></div>
                    <img
                        src="{{ asset('assets/images/rooted-oak-engraving.svg') }}"
                        alt=""
                        class="about-botanical-tree"
                        loading="lazy"
                    >
                </div>
            </div>
        </div>

        {{-- Right Column: Contact Person (Interactive 2+1 Bento Grid) --}}
        <aside class="about-connect-card">
            <span class="about-kicker" style="margin-bottom: 0;">Contact Person</span>

            <div class="about-contact-bento">
                <a href="https://wa.me/6283857509420" target="_blank" rel="noopener noreferrer" class="about-contact-card">
                    <span class="about-channel-type">WhatsApp</span>
                    <span class="about-channel-value">+62 838-5750-9420</span>
                </a>

                <a href="https://www.instagram.com/bycgrowth?xtok=MXNzemZubG9xZHpkYw==" target="_blank" rel="noopener noreferrer" class="about-contact-card">
                    <span class="about-channel-type">Instagram</span>
                    <span class="about-channel-value">@bycgrowth</span>
                </a>

                <a href="mailto:bycgrowthbethany1@gmail.com" target="_blank" rel="noopener noreferrer" class="about-contact-card about-contact-card--wide">
                    <span class="about-channel-type">Email</span>
                    <span class="about-channel-value">bycgrowthbethany1@gmail.com</span>
                </a>
            </div>
        </aside>
    </section>

    {{-- Philosophy Showcase: The Meaning & Superhero Origin of BYC Growth --}}
    <section class="about-philosophy-card" data-reveal aria-label="Philosophy and Origin of BYC Growth">
        <div class="about-philosophy-grid">
            {{-- Character Visual Column --}}
            <div class="about-philosophy-visual">
                <div class="about-philosophy-figure-frame">
                    <div class="about-philosophy-aura" aria-hidden="true"></div>
                    <img
                        src="{{ asset('assets/images/groot-philosophy.png') }}"
                        alt="Groot — The Superhero Inspiration for BYC Growth"
                        class="about-philosophy-groot-img"
                        loading="lazy"
                    >
                </div>
                <div class="about-philosophy-tag">
                    <span class="about-philosophy-tag-quote">"We Are Groot"</span>
                    <span class="about-philosophy-tag-sub">Marvel's GOTG</span>
                </div>
            </div>

            {{-- Narrative & Spiritual Philosophy Column --}}
            <div class="about-philosophy-content">
                <span class="about-kicker">The Meaning &amp; Philosophy</span>
                <h2 class="about-philosophy-title">The Story Behind "Growth"</h2>
                <div class="about-philosophy-subtitle">
                    Inspired by Marvel’s Guardians of the Galaxy — A Journey of Sacrifice, Rebirth, and Rooted Strength in Christ.
                </div>

                <div class="about-philosophy-story">
                    <p>
                        The name <strong>Growth</strong> was born from a meaningful inspiration: <strong>Groot</strong>, the iconic tree-like hero from Marvel’s <em>Guardians of the Galaxy</em>. In a fateful battle to protect his companions from total destruction, Groot selflessly sacrificed his own body—wrapping his branches around his friends so they would survive. His adult form was shattered to pieces, but his journey did not end there.
                    </p>
                    <p>
                        From a single living twig placed in soil, he was reborn as a tender sapling—<strong>Baby Groot</strong>. With time, patient care, and perseverance, that tiny sprout took deep root and grew once again into a towering, mighty tree, standing just as strong as before.
                    </p>
                </div>

                <div class="about-philosophy-faith-bridge">
                    <div class="about-faith-quote-bar">
                        <span class="about-faith-icon">🌱</span>
                        <p>
                            Just like Groot, <strong>BYC Growth</strong> envisions every young believer flourishing through life's seasons: though we may face brokenness, trials, or fresh beginnings, we are called to <strong>grow and be deeply rooted in Jesus Christ</strong>. In our daily walk, our fellowship strives to reflect Christ’s love and become a lasting blessing to the world around us.
                        </p>
                    </div>
                </div>

                <div class="about-philosophy-pillars">
                    <div class="about-pillar-item">
                        <div class="about-pillar-number">01</div>
                        <div class="about-pillar-body">
                            <h4>Reborn by Grace</h4>
                            <p>No brokenness is final. God continually breathes new life into our roots, turning our trials into fresh beginnings.</p>
                        </div>
                    </div>

                    <div class="about-pillar-item">
                        <div class="about-pillar-number">02</div>
                        <div class="about-pillar-body">
                            <h4>Deeply Rooted in Christ</h4>
                            <p>True spiritual maturity takes time. Anchored in God's Word and authentic prayer, our faith stands firm against any storm.</p>
                        </div>
                    </div>

                    <div class="about-pillar-item">
                        <div class="about-pillar-number">03</div>
                        <div class="about-pillar-body">
                            <h4>A Blessing to Others</h4>
                            <p>Like a flourishing tree offering shade, our lives are called to mirror Christlike character and bring hope to our community.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
