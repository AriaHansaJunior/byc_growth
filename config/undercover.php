<?php

return [
    'heartbeat_interval_seconds' => (int) env('UNDERCOVER_HEARTBEAT_INTERVAL', 10),
    'disconnect_timeout_seconds' => (int) env('UNDERCOVER_DISCONNECT_TIMEOUT', 30),
    'member_lobby_poll_seconds' => (int) env('UNDERCOVER_MEMBER_POLL', 4),
    'admin_lobby_poll_seconds' => (int) env('UNDERCOVER_ADMIN_POLL', 3),
    'max_nickname_length' => 24,
    'clue_turn_duration_seconds' => (int) env('UNDERCOVER_CLUE_TURN_DURATION', 30),
    'discussion_duration_seconds' => (int) env('UNDERCOVER_DISCUSSION_DURATION', 60),
    'voting_duration_seconds' => (int) env('UNDERCOVER_VOTING_DURATION', 60),
    'reveal_countdown_seconds' => (int) env('UNDERCOVER_REVEAL_COUNTDOWN', 10),
    'round_transition_seconds' => (int) env('UNDERCOVER_ROUND_TRANSITION', 6),
    'revenger_duration_seconds' => (int) env('UNDERCOVER_REVENGER_DURATION', 30),
    'mr_white_guess_duration_seconds' => (int) env('UNDERCOVER_MR_WHITE_GUESS_DURATION', 30),

    /*
    |--------------------------------------------------------------------------
    | Room Lifecycle & Data Retention (UC-OQ-03 — Resolved)
    |--------------------------------------------------------------------------
    */
    'retention' => [
        'waiting_room_ttl_hours' => (int) env('UNDERCOVER_WAITING_ROOM_TTL_HOURS', 6),
        'active_room_inactivity_hours' => (int) env('UNDERCOVER_ACTIVE_ROOM_INACTIVITY_HOURS', 24),
        'expired_grace_period_days' => (int) env('UNDERCOVER_EXPIRED_GRACE_PERIOD_DAYS', 7),
        'completed_games_retain_count' => (int) env('UNDERCOVER_COMPLETED_GAMES_RETAIN_COUNT', 20),
        'completed_games_retain_days' => (int) env('UNDERCOVER_COMPLETED_GAMES_RETAIN_DAYS', 30),
    ],
];
