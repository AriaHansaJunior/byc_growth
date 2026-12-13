@extends('layouts.app')

@section('title', 'How to Play Werewolf — BYC GROWTH')

@section('content')
    @include('games.game-center.werewolf.partials.how-to-play-content', [
        'backRoute' => 'werewolf.member.index',
        'rolesRoute' => 'werewolf.member.roles',
    ])
@endsection
