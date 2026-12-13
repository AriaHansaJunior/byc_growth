@extends('layouts.admin')

@section('title', 'How to Play Werewolf (Moderator) — BYC GROWTH')

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">Werewolf Moderator Guide</span>
        <h1>How to Play Werewolf</h1>
        <p>Official player &amp; moderator lifecycle reference for BYC Growth Werewolf.</p>
    </div>
</div>
@endsection

@section('content')
    @include('games.game-center.werewolf.partials.how-to-play-content', [
        'backRoute' => 'werewolf.admin.index',
        'rolesRoute' => 'werewolf.admin.roles',
    ])
@endsection
