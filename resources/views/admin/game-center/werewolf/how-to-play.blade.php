@extends('layouts.admin')

@section('title', 'How to Play Werewolf (Moderator) — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Moderator Guide</span>
        <h1>How to Play Werewolf</h1>
        <p>Official player &amp; moderator lifecycle reference for BYC Growth Werewolf.</p>
    </div>
    <div class="admin-header-actions">
        <a href="{{ route('werewolf.admin.index') }}" class="button button-ghost" style="border: 1px solid var(--line);">
            &larr; Back to Werewolf
        </a>
    </div>
</div>
@endsection

@section('content')
    @include('game-center.werewolf.partials.how-to-play-content', [
        'backRoute' => 'werewolf.admin.index',
        'rolesRoute' => 'werewolf.admin.roles',
    ])
@endsection
