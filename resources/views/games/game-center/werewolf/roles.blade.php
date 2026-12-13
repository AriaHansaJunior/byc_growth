@extends('layouts.app')

@section('title', 'Werewolf Character Roles — BYC GROWTH')

@section('content')
    @include('games.game-center.werewolf.partials.roles-content', [
        'backRoute' => 'werewolf.member.index',
        'howToPlayRoute' => 'werewolf.member.how-to-play',
        'coreRoles' => $coreRoles,
        'optionalRoles' => $optionalRoles,
    ])
@endsection
