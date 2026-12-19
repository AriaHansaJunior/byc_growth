@extends('layouts.admin')

@section('title', "Host Lobby {$room->room_code} — UNDERCOVER")

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">UNDERCOVER Host • Live Lobby</span>
        <h1>Room Lobby: {{ $room->room_code }}</h1>
        <p>Monitor connected players from their devices before starting the game.</p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        @if (session('success'))
            <div class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft);">
                <strong>Success:</strong> {{ session('success') }}
            </div>
        @endif

        {{-- Hero Banner --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.25rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER HOST LOBBY</span>
                    <h2 class="uc-section-title" style="margin-top: 0.25rem;">
                        Room Code: <span class="uc-room-code" id="uc-admin-room-code">{{ $room->room_code }}</span>
                    </h2>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 0.75rem;">
                        <span class="uc-badge" style="background: rgba(57, 124, 120, 0.28); color: #DDF3F1;">Status: {{ ucfirst($room->status) }}</span>
                        <span class="uc-badge" style="background: rgba(255, 255, 255, 0.1); color: #EBD4A4;">Game #{{ $game->game_number }} ({{ ucfirst($game->status) }})</span>
                        <span id="uc-admin-capacity-badge" class="uc-badge" style="background: rgba(255, 255, 255, 0.12); color: #FAF9F5;">
                            {{ $lobbyPayload['joined_count'] }} / {{ $lobbyPayload['total_players'] }} Players
                        </span>
                    </div>
                </div>
                <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    @if ($game->status === 'setup' && !in_array($room->status, ['closed', 'expired'], true))
                        <form action="{{ route('undercover.admin.rooms.start', $room) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" id="btn-uc-admin-start-game" class="uc-btn uc-btn--teal"
                                @disabled($lobbyPayload['joined_count'] !== $lobbyPayload['total_players'])>
                                Start Game ({{ $lobbyPayload['joined_count'] }}/{{ $lobbyPayload['total_players'] }})
                            </button>
                        </form>
                        @if ($room->status === 'waiting')
                            <form action="{{ route('undercover.admin.rooms.add-bots', $room) }}" method="POST" style="display: inline-flex; align-items: center; gap: 0.45rem;">
                                @csrf
                                <input type="number" name="bot_count" min="1" max="15" value="1" aria-label="Bot count" style="width: 64px; min-height: 42px; padding: 0.35rem 0.5rem; border-radius: 10px; border: 1px solid rgba(255,255,255,0.28); background: rgba(255,255,255,0.12); color: #FAF9F5; font-weight: 700; text-align: center;">
                                <button type="submit" id="btn-uc-admin-add-bots" class="uc-btn uc-btn--secondary">Add Bot</button>
                            </form>
                        @endif
                    @endif
                    @if ($game->status === 'completed' && !in_array($room->status, ['closed', 'expired'], true))
                        <form action="{{ route('undercover.admin.rooms.rematch', $room) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" id="btn-uc-admin-rematch" class="uc-btn uc-btn--teal">
                                Rematch (Game #{{ $game->game_number + 1 }})
                            </button>
                        </form>
                        <form action="{{ route('undercover.admin.rooms.close', $room) }}" method="POST" style="display: inline;">
                            @csrf
                            <input type="hidden" name="redirect_to" value="game_center">
                            <button type="submit" id="btn-uc-close-room-new" class="uc-btn uc-btn--secondary">Close Game</button>
                        </form>
                    @elseif (!empty($hostLifecycle['can_close']))
                        <form action="{{ route('undercover.admin.rooms.close', $room) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" id="btn-uc-close-room" class="uc-btn uc-btn--secondary">Close Room</button>
                        </form>
                    @endif
                    <button type="button" id="btn-uc-admin-copy-code" class="uc-btn uc-btn--amber">Copy Room Code</button>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
                <strong>Error:</strong> {{ $errors->first() }}
            </div>
        @endif

        @if ($hostInspection)
            {{-- Host Full Inspection (Role Assignments & Card Confirmation Progress) --}}
            <section class="uc-panel" id="uc-host-inspection-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">HOST VISIBILITY • ROLE REVEAL</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">Role Assignment &amp; Card Confirmation</h3>
                    </div>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center;">
                        <span class="uc-badge uc-badge--indigo" id="uc-host-phase-badge">Phase: {{ $hostInspection['current_phase'] }}</span>
                        <span class="uc-badge {{ $hostInspection['all_confirmed'] ? 'uc-badge--teal' : 'uc-badge--amber' }}" id="uc-host-confirm-badge">
                            Confirmed: {{ $hostInspection['confirmed_count'] }} / {{ $hostInspection['total_players'] }}
                        </span>
                        <button type="button" id="btn-uc-toggle-all-roles" class="uc-role-toggle-all-btn">
                            Show All Roles
                        </button>
                    </div>
                </div>

                @if ($hostInspection['lovers_pair'])
                    <div class="uc-lovers-notice" id="uc-host-lovers-notice" style="margin-bottom: 1rem;">
                        <strong>Lovers Pair:</strong>
                        <span id="uc-host-lovers-masked" class="uc-secret-pill">Hidden</span>
                        <span id="uc-host-lovers-revealed" hidden>{{ $hostInspection['lovers_pair'][0] }} &amp; {{ $hostInspection['lovers_pair'][1] }}</span>
                    </div>
                @endif

                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="border-bottom: 1.5px solid var(--uc-border);">
                                <th style="padding: 0.55rem 0.5rem;">Player</th>
                                <th style="padding: 0.55rem 0.5rem;">Base Role</th>
                                <th style="padding: 0.55rem 0.5rem;">Special Modifier</th>
                                <th style="padding: 0.55rem 0.5rem;">Card Confirmation</th>
                                <th style="padding: 0.55rem 0.5rem;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="uc-host-assignments-body">
                            @foreach ($hostInspection['participants'] as $part)
                                <tr style="border-bottom: 1px solid var(--uc-border);">
                                    <td style="padding: 0.6rem 0.5rem;"><strong>{{ $part['nickname'] }}</strong></td>
                                    <td style="padding: 0.6rem 0.5rem;"><span class="uc-secret-pill">Hidden</span></td>
                                    <td style="padding: 0.6rem 0.5rem;"><span class="uc-secret-pill">Hidden</span></td>
                                    <td style="padding: 0.6rem 0.5rem;">
                                        <span class="uc-badge {{ $part['is_confirmed'] ? 'uc-badge--teal' : 'uc-badge--amber' }}">
                                            {{ $part['is_confirmed'] ? 'Confirmed (' . $part['confirmed_at'] . ')' : 'Pending' }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.6rem 0.5rem;">
                                        <button type="button" class="uc-reveal-btn" data-uc-toggle-role="{{ $part['nickname'] }}">Show</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($hostRound)
            {{-- Host Round & Clue Management (S8) --}}
            <section class="uc-panel" id="uc-host-round-panel">
                <div class="uc-round-control-head">
                    <div class="uc-round-control-title">
                        <span class="uc-eyebrow">HOST ROUND CONTROL • AUTO-PACED</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Round {{ $hostRound['current_round_number'] > 0 ? $hostRound['current_round_number'] : '-' }} • {{ ucwords(str_replace('_', ' ', $hostRound['current_phase'])) }}
                        </h3>
                    </div>
                    <div class="uc-round-control-actions">
                        @if ($hostRound['phase_seconds_remaining'] !== null && in_array($hostRound['current_phase'], ['role_reveal_completed', 'round_clue', 'discussion', 'ready_for_next_round'], true))
                            <span class="uc-badge uc-badge--amber" id="uc-host-phase-timer" data-deadline="{{ $hostRound['phase_deadline_at'] }}" style="font-size: 0.9rem;">
                                Auto-next in {{ $hostRound['phase_seconds_remaining'] }}s
                            </span>
                        @endif
                        @if (in_array($hostRound['current_phase'], ['role_reveal_completed', 'ready_for_next_round'], true))
                            <form action="{{ route('undercover.admin.rooms.rounds.start', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-start-round" class="uc-btn uc-btn--teal">
                                    Start Round {{ $hostRound['current_round_number'] + 1 }} Now
                                </button>
                            </form>
                        @elseif ($hostRound['active_round'] && $hostRound['active_round']['current_phase'] === 'round_clue')
                            @if ($hostRound['active_round']['current_speaker_id'])
                                <form action="{{ route('undercover.admin.rooms.rounds.complete-turn', $room) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="expected_speaker_id" value="{{ $hostRound['active_round']['current_speaker_id'] }}">
                                    <button type="submit" id="btn-uc-complete-turn" class="uc-btn uc-btn--amber">
                                        Skip Turn: {{ $hostRound['active_round']['current_speaker_nickname'] }}
                                    </button>
                                </form>
                            @else
                                <form action="{{ route('undercover.admin.rooms.rounds.end-clue', $room) }}" method="POST">
                                    @csrf
                                    <button type="submit" id="btn-uc-end-clue" class="uc-btn uc-btn--primary">Start Discussion Now</button>
                                </form>
                            @endif
                        @elseif ($hostRound['active_round'] && $hostRound['active_round']['current_phase'] === 'clue_completed')
                            <form action="{{ route('undercover.admin.rooms.rounds.start-discussion', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-start-discussion" class="uc-btn uc-btn--teal">Start Discussion Now</button>
                            </form>
                        @elseif ($hostRound['active_round'] && $hostRound['active_round']['current_phase'] === 'discussion')
                            <form action="{{ route('undercover.admin.rooms.rounds.end-discussion', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-end-discussion" class="uc-btn uc-btn--primary">Skip Discussion to Voting</button>
                            </form>
                        @elseif ($hostRound['current_phase'] === 'ready_for_voting')
                            <form action="{{ route('undercover.admin.rooms.voting.start', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-start-voting" class="uc-btn uc-btn--teal">Open Voting Now</button>
                            </form>
                        @elseif (in_array($hostRound['current_phase'], ['voting', 'revote'], true))
                            <form action="{{ route('undercover.admin.rooms.voting.close', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-close-voting" class="uc-btn uc-btn--amber">Close Voting &amp; Tally Now</button>
                            </form>
                        @elseif ($hostRound['current_phase'] === 'ready_for_elimination')
                            <form action="{{ route('undercover.admin.rooms.eliminations.resolve', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-resolve-elimination" class="uc-btn uc-btn--amber">Resolve Elimination Now</button>
                            </form>
                        @elseif ($hostRound['current_phase'] === 'ready_for_victory_check')
                            <form action="{{ route('undercover.admin.rooms.victory.evaluate', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-evaluate-victory" class="uc-btn uc-btn--teal">Evaluate Victory Now</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($hostRound['active_round'])
                    <div class="uc-speaking-grid">
                        @foreach ($hostRound['active_round']['speaking_order'] as $idx => $sp)
                            <div class="uc-vote-card uc-speaking-card {{ $sp['status'] === 'current' ? 'uc-vote-card--selected' : ($sp['status'] === 'completed' ? 'uc-vote-card--submitted' : '') }}">
                                <strong>#{{ $idx + 1 }} {{ $sp['nickname'] }}</strong>
                                <div style="display: flex; gap: 0.35rem; flex-wrap: wrap;">
                                    <span class="uc-badge {{ $sp['status'] === 'completed' ? 'uc-badge--teal' : ($sp['status'] === 'current' ? 'uc-badge--amber' : 'uc-badge--slate') }}">
                                        {{ ucfirst($sp['status']) }}
                                    </span>
                                    @if ($sp['is_mr_meme'])
                                        <span class="uc-badge uc-badge--indigo">Mr. Meme</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if ($hostVoting)
            {{-- Host Voting Inspection Panel (S9) --}}
            <section class="uc-panel" id="uc-host-voting-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">HOST VOTING MONITOR</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Round {{ $hostVoting['round_number'] }} • Attempt {{ $hostVoting['voting_attempt'] }} ({{ $hostVoting['current_phase'] }})
                        </h3>
                    </div>
                </div>

                @foreach ($hostVoting['attempts'] as $att)
                    <div class="uc-panel uc-panel--ivory" style="margin-bottom: 0.85rem;">
                        <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.65rem;">
                            <strong>Attempt {{ $att['attempt_number'] }} ({{ ucfirst($att['status']) }})</strong>
                            <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                <span class="uc-badge uc-badge--teal">Votes: {{ $att['votes_cast'] }} / {{ $att['eligible_count'] }}</span>
                                <span class="uc-badge uc-badge--amber">Abstain: {{ $att['abstain_count'] }}</span>
                                @if ($att['status'] === 'active')
                                    <span class="uc-badge uc-badge--indigo">Remaining: {{ $att['seconds_remaining'] }}s</span>
                                @endif
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.75rem;">
                            <div>
                                <span class="uc-caption" style="font-weight: 700;">Candidate Vote Tally:</span>
                                <ul style="margin: 0.35rem 0 0 1rem;">
                                    @foreach ($att['tally'] as $row)
                                        <li>{{ $row['nickname'] }}: <strong>{{ $row['votes'] }}</strong></li>
                                    @endforeach
                                </ul>
                            </div>
                            <div>
                                <span class="uc-caption" style="font-weight: 700;">Voter Details (Host Only):</span>
                                <ul style="margin: 0.35rem 0 0 1rem;">
                                    @forelse ($att['voter_details'] as $vd)
                                        <li>{{ $vd['voter'] }} &rarr; {{ $vd['target'] }}</li>
                                    @empty
                                        <li class="uc-caption">No votes cast yet.</li>
                                    @endforelse
                                </ul>
                            </div>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        @if (!empty($hostElimination['eliminations']) || ($hostElimination['active_revenger'] ?? null) || ($hostRound && in_array($hostRound['current_phase'], ['ready_for_elimination', 'elimination_cascade', 'ready_for_victory_check'], true)))
            {{-- Host Elimination & Cascade Monitor (S10) --}}
            <section class="uc-panel" id="uc-host-elimination-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">HOST ELIMINATION &amp; CASCADE</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Phase: {{ $hostElimination['current_phase'] ?? '-' }}
                        </h3>
                    </div>
                    @if (!empty($hostElimination['active_revenger']))
                        <span class="uc-badge uc-badge--amber">
                            Active Revenger: {{ $hostElimination['active_revenger']['actor_nickname'] }} ({{ $hostElimination['active_revenger']['seconds_remaining'] }}s)
                        </span>
                    @elseif (($hostElimination['pending_revenger_count'] ?? 0) > 0)
                        <span class="uc-badge uc-badge--slate">Revenger Queue: {{ $hostElimination['pending_revenger_count'] }}</span>
                    @endif
                </div>

                @if (!empty($hostElimination['eliminations']))
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.65rem;">
                        @foreach ($hostElimination['eliminations'] as $elim)
                            <div class="uc-vote-card uc-vote-card--submitted">
                                <strong>#{{ $elim['elimination_sequence'] }} {{ $elim['nickname'] }}</strong>
                                <div style="display: flex; gap: 0.35rem; flex-wrap: wrap; margin-top: 0.35rem;">
                                    <span class="uc-badge uc-badge--indigo">{{ $elim['base_role'] }}</span>
                                    @if ($elim['special_role'])
                                        <span class="uc-badge uc-badge--amber">{{ $elim['special_role'] }}</span>
                                    @endif
                                    <span class="uc-badge uc-badge--slate">{{ $elim['elimination_cause'] }}</span>
                                    @if ($elim['joy_fool_bonus_eligible'])
                                        <span class="uc-badge uc-badge--teal">Joy Fool Eligible</span>
                                    @endif
                                    @if ($elim['mr_white_eliminated'])
                                        <span class="uc-badge uc-badge--amber">Mr. White Guess</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="uc-caption">No players eliminated in this game yet.</p>
                @endif
            </section>
        @endif

        @if (!empty($hostVictory['guessing_queue']) || !empty($hostVictory['game_result']) || in_array($hostVictory['current_phase'] ?? null, ['ready_for_victory_check', 'mr_white_guessing', 'game_completed'], true))
            {{-- Host Mr. White Guessing & Victory Monitor (S11) --}}
            <section class="uc-panel" id="uc-host-victory-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">MR. WHITE GUESSING &amp; VICTORY</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Phase: {{ $hostVictory['current_phase'] ?? '-' }}
                        </h3>
                    </div>
                    <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                        <span class="uc-badge uc-badge--teal">Living Civilians: {{ $hostVictory['living_counts']['civilian'] ?? 0 }}</span>
                        <span class="uc-badge uc-badge--amber">Living Undercovers: {{ $hostVictory['living_counts']['undercover'] ?? 0 }}</span>
                        <span class="uc-badge uc-badge--indigo">Living Mr. White: {{ $hostVictory['living_counts']['mr_white'] ?? 0 }}</span>
                        @if (!empty($hostVictory['lovers_status']['is_third_faction']))
                            <span class="uc-badge uc-badge--amber">Lovers Third Faction ({{ $hostVictory['lovers_status']['living_count'] ?? 0 }} alive)</span>
                        @endif
                    </div>
                </div>

                @if (!empty($hostVictory['guessing_queue']))
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 0.65rem; margin-bottom: 1rem;">
                        @foreach ($hostVictory['guessing_queue'] as $gq)
                            <div class="uc-vote-card {{ $gq['status'] === 'active' ? 'uc-vote-card--selected' : 'uc-vote-card--submitted' }}">
                                <strong>Seq #{{ $gq['elimination_sequence'] }} • {{ $gq['actor_nickname'] }}</strong>
                                <div style="display: flex; gap: 0.35rem; flex-wrap: wrap; margin-top: 0.35rem;">
                                    <span class="uc-badge uc-badge--indigo">{{ strtoupper($gq['status']) }}</span>
                                    @if ($gq['status'] === 'active')
                                        <span class="uc-badge uc-badge--amber">{{ $gq['seconds_remaining'] }}s</span>
                                    @endif
                                    @if ($gq['guess_raw'])
                                        <span class="uc-badge uc-badge--slate">Guess: "{{ $gq['guess_raw'] }}" (dist={{ $gq['levenshtein_distance'] }})</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if (!empty($hostVictory['game_result']))
                    <div class="uc-panel uc-panel--ivory">
                        <strong>Final Result: {{ strtoupper($hostVictory['game_result']['result_type']) }}</strong>
                        <p class="uc-body-text" style="margin-top: 0.25rem;">{{ $hostVictory['game_result']['winning_condition'] }}</p>
                        <div style="display: flex; gap: 0.4rem; flex-wrap: wrap; margin-top: 0.5rem;">
                            @foreach ($hostVictory['game_result']['winner_nicknames'] as $wn)
                                <span class="uc-badge uc-badge--teal">{{ $wn }}</span>
                            @endforeach
                        </div>
                        @if (($hostScoring['scoring_status'] ?? null) === 'pending_finalization')
                            <form action="{{ route('undercover.admin.rooms.scoring.finalize', $room) }}" method="POST" style="margin-top: 0.85rem;">
                                @csrf
                                <button type="submit" id="btn-uc-finalize-scoring" class="uc-btn uc-btn--teal">Finalize Score &amp; Update Leaderboard</button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        @if (!empty($hostScoring['leaderboard']) || !empty($hostScoring['game_awards']) || ($hostScoring['scoring_status'] ?? null) === 'pending_rule_uc_oq_06')
            {{-- Host Final Results & Room Leaderboard --}}
            <section class="uc-panel" id="uc-host-scoring-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">FINAL SCOREBOARD &amp; ROOM LEADERBOARD</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Scoring Status: {{ $hostScoring['scoring_status'] ?? '-' }}
                        </h3>
                    </div>
                </div>

                @if (!empty($hostScoring['specification_gap']))
                    <div class="uc-panel uc-panel--ivory" style="margin-bottom: 1rem; border-color: var(--uc-amber-border, #f59e0b);">
                        <strong>Pending Rule (UC-OQ-06):</strong> {{ $hostScoring['specification_gap'] }}
                    </div>
                @endif

                <div class="uc-score-split">
                    @if (!empty($hostScoring['game_awards']))
                        <div class="uc-score-card--pergame">
                            <div class="uc-score-card-head">
                                <h4>Per-Game Score Awards (Game #{{ $game->game_number }})</h4>
                                <span class="uc-badge uc-badge--slate">This Match Only</span>
                            </div>
                            <div style="overflow-x: auto;">
                                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                                    <thead>
                                        <tr style="border-bottom: 1.5px solid var(--uc-border);">
                                            <th style="padding: 0.5rem;">Player</th>
                                            <th style="padding: 0.5rem;">Base Role</th>
                                            <th style="padding: 0.5rem;">Base Points</th>
                                            <th style="padding: 0.5rem;">Joy Fool Bonus</th>
                                            <th style="padding: 0.5rem;">Match Points</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($hostScoring['game_awards'] as $aw)
                                            <tr style="border-bottom: 1px solid var(--uc-border);">
                                                <td style="padding: 0.5rem;"><strong>{{ $aw['nickname'] }}</strong></td>
                                                <td style="padding: 0.5rem;">{{ $aw['award_classification'] ?? $aw['base_role'] }}</td>
                                                <td style="padding: 0.5rem;">+{{ $aw['base_points'] }}</td>
                                                <td style="padding: 0.5rem;">+{{ $aw['joy_fool_bonus'] }}</td>
                                                <td style="padding: 0.5rem;"><strong>+{{ $aw['total_points'] }}</strong></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if (!empty($hostScoring['leaderboard']))
                        <div class="uc-score-card--cumulative">
                            <div class="uc-score-card-head">
                                <h4>Cumulative Room Leaderboard</h4>
                                <span class="uc-badge uc-badge--teal">Overall Standings</span>
                            </div>
                            <div style="overflow-x: auto;">
                                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                                    <thead>
                                        <tr style="border-bottom: 1.5px solid var(--uc-teal-border);">
                                            <th style="padding: 0.55rem 0.5rem;">Rank</th>
                                            <th style="padding: 0.55rem 0.5rem;">Player</th>
                                            <th style="padding: 0.55rem 0.5rem;">Status</th>
                                            <th style="padding: 0.55rem 0.5rem;">Total Score</th>
                                            <th style="padding: 0.55rem 0.5rem;">Played</th>
                                            <th style="padding: 0.55rem 0.5rem;">Won</th>
                                            <th style="padding: 0.55rem 0.5rem;">Joy Fool</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($hostScoring['leaderboard'] as $lb)
                                            <tr style="border-bottom: 1px solid rgba(57, 124, 120, 0.16);">
                                                <td style="padding: 0.55rem 0.5rem;">
                                                    <span class="uc-rank-pill {{ (int) $lb['rank'] === 1 ? 'is-top1' : '' }}">#{{ $lb['rank'] }}</span>
                                                </td>
                                                <td style="padding: 0.55rem 0.5rem;"><strong>{{ $lb['nickname'] }}</strong></td>
                                                <td style="padding: 0.55rem 0.5rem;">{{ ucfirst($lb['participation_status']) }}</td>
                                                <td style="padding: 0.55rem 0.5rem;"><span class="uc-score-total-pill">{{ $lb['total_score'] }}</span></td>
                                                <td style="padding: 0.55rem 0.5rem;">{{ $lb['games_played'] }}</td>
                                                <td style="padding: 0.55rem 0.5rem;">{{ $lb['games_won'] }}</td>
                                                <td style="padding: 0.55rem 0.5rem;">+{{ $lb['joy_fool_bonus_total'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        {{-- Player Roster --}}
        <section class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">MULTI-DEVICE ROSTER</span>
                    <h3 class="uc-section-title" style="margin-top: 0.2rem;">Room Players</h3>
                </div>
                <span class="uc-caption">Auto-refreshes every {{ $lobbyPayload['poll_interval_seconds'] }}s</span>
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 1.5px solid var(--uc-border);">
                            <th style="padding: 0.65rem 0.5rem;">Nickname</th>
                            <th style="padding: 0.65rem 0.5rem;">Connection</th>
                            <th style="padding: 0.65rem 0.5rem;">Status</th>
                            <th style="padding: 0.65rem 0.5rem;">Joined</th>
                            <th style="padding: 0.65rem 0.5rem;">Last Active</th>
                            <th style="padding: 0.65rem 0.5rem;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="uc-admin-roster-body">
                        @forelse ($lobbyPayload['players'] as $player)
                            <tr style="border-bottom: 1px solid var(--uc-border);">
                                <td style="padding: 0.7rem 0.5rem;">
                                    <strong>{{ $player['nickname'] }}</strong>
                                    @if (!empty($player['is_bot']))
                                        <span class="uc-badge uc-badge--indigo" style="margin-left: 0.35rem;">BOT</span>
                                    @endif
                                </td>
                                <td style="padding: 0.7rem 0.5rem;">
                                    <span class="uc-badge {{ $player['is_online'] ? 'uc-badge--teal' : 'uc-badge--slate' }}">
                                        {{ $player['is_online'] ? 'Online' : 'Disconnected' }}
                                    </span>
                                </td>
                                <td style="padding: 0.7rem 0.5rem;">{{ ucfirst($player['participation_status']) }}</td>
                                <td style="padding: 0.7rem 0.5rem;">{{ $player['joined_at'] ?? '-' }}</td>
                                <td style="padding: 0.7rem 0.5rem;">{{ $player['last_activity_at'] ?? '-' }}</td>
                                <td style="padding: 0.7rem 0.5rem;">
                                    @if ($player['participation_status'] === 'active')
                                        <form action="{{ route('undercover.admin.rooms.kick', ['room' => $room, 'player' => $player['id']]) }}" method="POST" style="display: inline;">
                                            @csrf
                                            <button type="submit" class="uc-btn uc-btn--secondary" style="min-height: 34px; padding: 0.25rem 0.7rem; font-size: 0.8rem;">Kick</button>
                                        </form>
                                    @else
                                        <span class="uc-caption">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="padding: 1.25rem 0.5rem; text-align: center;" class="uc-caption">
                                    No players have joined yet. Share code {{ $room->room_code }} with participants.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Host Config & Word Pair Reference --}}
        <section style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem;">
            <article class="uc-panel">
                <span class="uc-eyebrow">GAME #{{ $game->game_number }} CONFIGURATION</span>
                <h3 class="uc-section-title" style="margin: 0.25rem 0 0.85rem;">Role &amp; Modifiers</h3>
                <ul style="list-style: none; padding: 0; margin: 0;">
                    @foreach ($game->roleConfigs as $cfg)
                        <li style="display: flex; justify-content: space-between; padding: 0.45rem 0; border-bottom: 1px solid var(--uc-border);">
                            <span>{{ ucwords(str_replace('_', ' ', $cfg->role_key)) }}</span>
                            <strong>{{ $cfg->quantity }}</strong>
                        </li>
                    @endforeach
                </ul>
            </article>

            <article class="uc-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.85rem;">
                    <div>
                        <span class="uc-eyebrow">HOST WORD PAIR SNAPSHOT</span>
                        <h3 class="uc-section-title" style="margin: 0.25rem 0 0;">Selected Word Pair</h3>
                    </div>
                    <button type="button" id="btn-uc-toggle-lobby-words" class="uc-btn uc-btn--secondary" style="min-height: 36px; padding: 0.35rem 0.85rem; font-size: 0.82rem;" aria-expanded="false">
                        Reveal Words
                    </button>
                </div>
                <div class="uc-word-pair-card uc-word-pair-card--selected">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                        <span class="uc-badge uc-badge--teal">{{ ucfirst($game->word_selection_mode) }} • {{ ucfirst($game->word_difficulty_snapshot) }}</span>
                        <span class="uc-caption">{{ $game->word_category_snapshot }}</span>
                    </div>
                    <div id="uc-lobby-words-masked" style="padding: 0.9rem; border-radius: 10px; background: var(--uc-warm-white); border: 1px dashed var(--uc-border); text-align: center;">
                        <span class="uc-caption" style="display: block; font-weight: 700;">Hidden to keep words secret while sharing the Lobby screen.</span>
                        <span class="uc-caption" style="display: block; margin-top: 0.2rem; letter-spacing: 0.14em;">•••••• &nbsp;VS&nbsp; ••••••</span>
                    </div>
                    <div id="uc-lobby-words-revealed" class="uc-word-pair-words" hidden>
                        <div><span class="uc-caption" style="display:block;font-size:0.7rem;">CIVILIAN</span><strong>{{ $game->civilian_word_snapshot }}</strong></div>
                        <span class="uc-word-pair-vs">VS</span>
                        <div><span class="uc-caption" style="display:block;font-size:0.7rem;">UNDERCOVER</span><strong>{{ $game->undercover_word_snapshot }}</strong></div>
                    </div>
                </div>
            </article>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roomCode = @json($room->room_code);
    const statusUrl = @json(route('undercover.admin.rooms.lobby-status', $room));
    const kickBase = @json(url('/admin/games/undercover/rooms/' . $room->id . '/players'));
    const csrfToken = @json(csrf_token());
    const capBadge = document.getElementById('uc-admin-capacity-badge');
    const tbody = document.getElementById('uc-admin-roster-body');
    const hostTimerBadge = document.getElementById('uc-host-phase-timer');
    const initialPhaseSig = @json(
        ($hostRound['current_phase'] ?? $game->current_phase) . '|' .
        ($hostRound['current_round_number'] ?? $game->current_round_number) . '|' .
        ($hostRound['active_round']['current_speaker_id'] ?? '') . '|' .
        ($hostVoting['voting_attempt'] ?? '')
    );

    if (hostTimerBadge && hostTimerBadge.dataset.deadline) {
        const deadlineMs = Date.parse(hostTimerBadge.dataset.deadline);
        if (!Number.isNaN(deadlineMs)) {
            setInterval(() => {
                const left = Math.max(0, Math.ceil((deadlineMs - Date.now()) / 1000));
                hostTimerBadge.textContent = left > 0 ? `Auto-next in ${left}s` : 'Advancing...';
                if (left === 0) {
                    refreshHostLobby();
                }
            }, 1000);
        }
    }

    document.getElementById('btn-uc-admin-copy-code').addEventListener('click', async function () {
        await navigator.clipboard.writeText(roomCode);
        this.textContent = 'Copied!';
        setTimeout(() => { this.textContent = 'Copy Room Code'; }, 1600);
    });

    const assignBody = document.getElementById('uc-host-assignments-body');
    const toggleAllRolesBtn = document.getElementById('btn-uc-toggle-all-roles');
    const loversMaskedEl = document.getElementById('uc-host-lovers-masked');
    const loversRevealedEl = document.getElementById('uc-host-lovers-revealed');
    let latestInspectionParticipants = @json($hostInspection['participants'] ?? []);
    const revealedRoleStorageKey = `uc_host_revealed_${roomCode}`;
    const revealedNicknames = new Set();
    try {
        const saved = JSON.parse(window.sessionStorage.getItem(revealedRoleStorageKey) || '[]');
        if (Array.isArray(saved)) saved.forEach(n => revealedNicknames.add(String(n)));
    } catch {}

    function persistRevealedRoles() {
        try {
            window.sessionStorage.setItem(revealedRoleStorageKey, JSON.stringify(Array.from(revealedNicknames)));
        } catch {}
    }

    function formatRoleLabel(val) {
        if (!val) return '-';
        return String(val).replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
    }

    function escapeHtml(text) {
        return String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderInspectionAssignments() {
        if (!assignBody || !Array.isArray(latestInspectionParticipants)) return;
        const allNames = latestInspectionParticipants.map(p => String(p.nickname || ''));
        const allRevealed = allNames.length > 0 && allNames.every(n => revealedNicknames.has(n));

        if (toggleAllRolesBtn) {
            toggleAllRolesBtn.textContent = allRevealed ? 'Hide All Roles' : 'Show All Roles';
            toggleAllRolesBtn.classList.toggle('is-active', allRevealed);
        }
        if (loversMaskedEl && loversRevealedEl) {
            loversMaskedEl.hidden = allRevealed;
            loversRevealedEl.hidden = !allRevealed;
        }

        assignBody.innerHTML = latestInspectionParticipants.map(part => {
            const nick = String(part.nickname || '');
            const isRevealed = revealedNicknames.has(nick);
            const baseRoleHtml = isRevealed
                ? escapeHtml(formatRoleLabel(part.base_role))
                : '<span class="uc-secret-pill">Hidden</span>';
            const specialRoleHtml = isRevealed
                ? escapeHtml(formatRoleLabel(part.special_role))
                : '<span class="uc-secret-pill">Hidden</span>';

            return `
                <tr style="border-bottom: 1px solid var(--uc-border);">
                    <td style="padding:0.6rem 0.5rem;"><strong>${escapeHtml(nick)}</strong></td>
                    <td style="padding:0.6rem 0.5rem;">${baseRoleHtml}</td>
                    <td style="padding:0.6rem 0.5rem;">${specialRoleHtml}</td>
                    <td style="padding:0.6rem 0.5rem;">
                        <span class="uc-badge ${part.is_confirmed ? 'uc-badge--teal' : 'uc-badge--amber'}">
                            ${part.is_confirmed ? 'Confirmed (' + escapeHtml(part.confirmed_at || '') + ')' : 'Pending'}
                        </span>
                    </td>
                    <td style="padding:0.6rem 0.5rem;">
                        <button type="button" class="uc-reveal-btn ${isRevealed ? 'is-revealed' : ''}" data-uc-toggle-role="${escapeHtml(nick)}">
                            ${isRevealed ? 'Hide' : 'Show'}
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    if (toggleAllRolesBtn) {
        toggleAllRolesBtn.addEventListener('click', () => {
            const allNames = (latestInspectionParticipants || []).map(p => String(p.nickname || ''));
            const allRevealed = allNames.length > 0 && allNames.every(n => revealedNicknames.has(n));
            if (allRevealed) {
                revealedNicknames.clear();
            } else {
                allNames.forEach(n => revealedNicknames.add(n));
            }
            persistRevealedRoles();
            renderInspectionAssignments();
        });
    }

    if (assignBody) {
        assignBody.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-uc-toggle-role]');
            if (!btn) return;
            const nick = String(btn.getAttribute('data-uc-toggle-role') || '');
            if (!nick) return;
            if (revealedNicknames.has(nick)) {
                revealedNicknames.delete(nick);
            } else {
                revealedNicknames.add(nick);
            }
            persistRevealedRoles();
            renderInspectionAssignments();
        });
        renderInspectionAssignments();
    }

    document.getElementById('btn-uc-toggle-lobby-words')?.addEventListener('click', function () {
        const masked = document.getElementById('uc-lobby-words-masked');
        const revealed = document.getElementById('uc-lobby-words-revealed');
        if (!masked || !revealed) return;
        const isHidden = revealed.hidden;
        revealed.hidden = !isHidden;
        masked.hidden = isHidden;
        this.textContent = isHidden ? 'Hide Words' : 'Reveal Words';
        this.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
    });

    let inFlightHostLobby = false;
    let consecutiveHostErrors = 0;
    let hostPollTimer = null;
    const baseHostPollMs = Math.max(4000, {{ $lobbyPayload['poll_interval_seconds'] * 1000 }});

    function scheduleHostLobbyPoll() {
        if (hostPollTimer) clearTimeout(hostPollTimer);
        if (document.hidden) return;
        const jitter = Math.floor(Math.random() * 1200);
        const backoff = consecutiveHostErrors > 0 ? Math.min(20000, consecutiveHostErrors * 4500) : 0;
        hostPollTimer = setTimeout(() => {
            hostPollTimer = null;
            if (!document.hidden) refreshHostLobby();
        }, baseHostPollMs + jitter + backoff);
    }

    async function refreshHostLobby() {
        if (document.hidden || inFlightHostLobby) return;
        inFlightHostLobby = true;
        try {
            const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                if (res.status >= 500 || res.status === 429) {
                    consecutiveHostErrors = Math.min(5, consecutiveHostErrors + 1);
                }
                return;
            }
            consecutiveHostErrors = 0;

            // Automatically reload Host view when auto-progression advances phase, round, or speaker
            if (data.host_round) {
                const liveSig = [
                    data.host_round.current_phase || '',
                    data.host_round.current_round_number || 0,
                    data.host_round.active_round ? (data.host_round.active_round.current_speaker_id || '') : '',
                    data.host_voting ? (data.host_voting.voting_attempt || '') : ''
                ].join('|');
                if (liveSig !== initialPhaseSig) {
                    window.location.reload();
                    return;
                }
            }

            capBadge.textContent = `${data.joined_count} / ${data.total_players} Players`;
            const startBtn = document.getElementById('btn-uc-admin-start-game');
            if (startBtn) {
                startBtn.textContent = `Start Game (${data.joined_count}/${data.total_players})`;
                startBtn.disabled = data.joined_count !== data.total_players;
            }
            if (data.host_inspection) {
                const phaseBadge = document.getElementById('uc-host-phase-badge');
                const confirmBadge = document.getElementById('uc-host-confirm-badge');
                if (phaseBadge) phaseBadge.textContent = `Phase: ${data.host_inspection.current_phase}`;
                if (confirmBadge) {
                    confirmBadge.textContent = `Confirmed: ${data.host_inspection.confirmed_count} / ${data.host_inspection.total_players}`;
                    confirmBadge.className = 'uc-badge ' + (data.host_inspection.all_confirmed ? 'uc-badge--teal' : 'uc-badge--amber');
                }
                if (Array.isArray(data.host_inspection.participants)) {
                    latestInspectionParticipants = data.host_inspection.participants;
                    renderInspectionAssignments();
                }
            }
            if (!data.players.length) return;

            tbody.innerHTML = data.players.map(p => `
                <tr style="border-bottom: 1px solid var(--uc-border);">
                    <td style="padding: 0.7rem 0.5rem;">
                        <strong>${p.nickname}</strong>
                        ${p.is_bot ? '<span class="uc-badge uc-badge--indigo" style="margin-left:0.35rem;">BOT</span>' : ''}
                    </td>
                    <td style="padding: 0.7rem 0.5rem;">
                        <span class="uc-badge ${p.is_online ? 'uc-badge--teal' : 'uc-badge--slate'}">${p.is_online ? 'Online' : 'Disconnected'}</span>
                    </td>
                    <td style="padding: 0.7rem 0.5rem;">${p.participation_status}</td>
                    <td style="padding: 0.7rem 0.5rem;">${p.joined_at || '-'}</td>
                    <td style="padding: 0.7rem 0.5rem;">${p.last_activity_at || '-'}</td>
                    <td style="padding: 0.7rem 0.5rem;">
                        ${p.participation_status === 'active'
                            ? `<form action="${kickBase}/${p.id}/kick" method="POST" style="display:inline;"><input type="hidden" name="_token" value="${csrfToken}"><button type="submit" class="uc-btn uc-btn--secondary" style="min-height:34px;padding:0.25rem 0.7rem;font-size:0.8rem;">Kick</button></form>`
                            : '<span class="uc-caption">-</span>'}
                    </td>
                </tr>
            `).join('');
        } catch (e) {
            consecutiveHostErrors = Math.min(5, consecutiveHostErrors + 1);
        } finally {
            inFlightHostLobby = false;
            scheduleHostLobbyPoll();
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            if (hostPollTimer) { clearTimeout(hostPollTimer); hostPollTimer = null; }
        } else {
            refreshHostLobby();
        }
    });

    scheduleHostLobbyPoll();
});
</script>
@endsection
