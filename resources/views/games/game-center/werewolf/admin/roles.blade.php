@extends('layouts.admin')

@section('title', 'Werewolf Character Roles (Moderator) — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Role Directory</span>
        <h1>Character Roles</h1>
        <p>Complete reference for all 4 Core Roles and 7 Optional Roles.</p>
    </div>
</div>
@endsection

@section('content')
    @include('games.game-center.werewolf.partials.roles-content', [
        'backRoute' => 'werewolf.admin.index',
        'howToPlayRoute' => 'werewolf.admin.how-to-play',
        'coreRoles' => $coreRoles,
        'optionalRoles' => $optionalRoles,
    ])
@endsection
