@extends('layouts.admin')

@section('title', 'Werewolf Character Roles (Moderator) — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Role Directory</span>
        <h1>Character Roles</h1>
        <p>Complete reference for all 4 Core Roles and 7 Optional Roles.</p>
    </div>
    <div class="admin-header-actions">
        <a href="{{ route('werewolf.admin.index') }}" class="button button-ghost" style="border: 1px solid var(--line);">
            &larr; Back to Werewolf
        </a>
    </div>
</div>
@endsection

@section('content')
    @include('game-center.werewolf.partials.roles-content', [
        'backRoute' => 'werewolf.admin.index',
        'howToPlayRoute' => 'werewolf.admin.how-to-play',
        'coreRoles' => $coreRoles,
        'optionalRoles' => $optionalRoles,
    ])
@endsection
