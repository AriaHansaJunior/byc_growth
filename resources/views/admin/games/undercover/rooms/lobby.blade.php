@extends('layouts.admin')

@section('title', "Host Lobby {$room->room_code} — UNDERCOVER")

@section('page-header')
<div class="admin-page-header">
    <div class="admin-header-title">
        <span class="eyebrow">UNDERCOVER Host • Live Lobby (S6)</span>
        <h1>Room Lobby: {{ $room->room_code }}</h1>
        <p>
            Pantau pemain yang bergabung dari perangkat masing-masing sebelum game dimulai.
        </p>
    </div>
</div>
@endsection

@section('content')
<div class="uc-page uc-theme" style="background: transparent;">
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        @if (session('success'))
            <div class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft);">
                <strong>Berhasil:</strong> {{ session('success') }}
            </div>
        @endif

        {{-- Hero Banner --}}
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.25rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH PRESENTS • UNDERCOVER HOST LOBBY</span>
                    <h2 class="uc-section-title" style="margin-top: 0.25rem;">
                        Room Code: <span class="uc-room-code" id="uc-admin-room-code">{{ $room->room_code }}</span>
                    </h2>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 0.75rem;">
                        <span class="uc-badge" style="background: rgba(57, 124, 120, 0.28); color: #DDF3F1;">Status: {{ ucfirst($room->status) }}</span>
                        <span class="uc-badge" style="background: rgba(255, 255, 255, 0.1); color: #EBD4A4;">Game #{{ $game->game_number }} ({{ ucfirst($game->status) }})</span>
                        <span id="uc-admin-capacity-badge" class="uc-badge" style="background: rgba(255, 255, 255, 0.12); color: #FAF9F5;">
                            {{ $lobbyPayload['joined_count'] }} / {{ $lobbyPayload['total_players'] }} Pemain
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
                                <input type="number" name="bot_count" min="1" max="15" value="1" aria-label="Jumlah Bot" style="width: 64px; min-height: 42px; padding: 0.35rem 0.5rem; border-radius: 10px; border: 1px solid rgba(255,255,255,0.28); background: rgba(255,255,255,0.12); color: #FAF9F5; font-weight: 700; text-align: center;">
                                <button type="submit" id="btn-uc-admin-add-bots" class="uc-btn uc-btn--secondary">+ Tambah Bot</button>
                            </form>
                        @endif
                    @endif
                    @if (!empty($hostLifecycle['can_close']))
                        <form action="{{ route('undercover.admin.rooms.close', $room) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" id="btn-uc-close-room" class="uc-btn uc-btn--secondary">Tutup Room</button>
                        </form>
                    @endif
                    <button type="button" id="btn-uc-admin-copy-code" class="uc-btn uc-btn--amber">Copy Room Code</button>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
                <strong>Gagal:</strong> {{ $errors->first() }}
            </div>
        @endif

        @if ($hostInspection)
            {{-- Host Full Inspection (S7 Role Assignments & Card Confirmation Progress) --}}
            <section class="uc-panel" id="uc-host-inspection-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">HOST VISIBILITY • S7 ROLE REVEAL</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">Role Assignment &amp; Konfirmasi Kartu</h3>
                    </div>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                        <span class="uc-badge uc-badge--indigo" id="uc-host-phase-badge">Phase: {{ $hostInspection['current_phase'] }}</span>
                        <span class="uc-badge {{ $hostInspection['all_confirmed'] ? 'uc-badge--teal' : 'uc-badge--amber' }}" id="uc-host-confirm-badge">
                            Confirmed: {{ $hostInspection['confirmed_count'] }} / {{ $hostInspection['total_players'] }}
                        </span>
                    </div>
                </div>

                @if ($hostInspection['lovers_pair'])
                    <div class="uc-lovers-notice" style="margin-bottom: 1rem;">
                        <strong>Lovers Pair:</strong> {{ $hostInspection['lovers_pair'][0] }} &amp; {{ $hostInspection['lovers_pair'][1] }}
                    </div>
                @endif

                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="border-bottom: 1.5px solid var(--uc-border);">
                                <th style="padding: 0.55rem 0.5rem;">Pemain</th>
                                <th style="padding: 0.55rem 0.5rem;">Base Role</th>
                                <th style="padding: 0.55rem 0.5rem;">Special Modifier</th>
                                <th style="padding: 0.55rem 0.5rem;">Konfirmasi Kartu</th>
                            </tr>
                        </thead>
                        <tbody id="uc-host-assignments-body">
                            @foreach ($hostInspection['participants'] as $part)
                                <tr style="border-bottom: 1px solid var(--uc-border);">
                                    <td style="padding: 0.6rem 0.5rem;"><strong>{{ $part['nickname'] }}</strong></td>
                                    <td style="padding: 0.6rem 0.5rem;">{{ ucwords(str_replace('_', ' ', $part['base_role'] ?? '-')) }}</td>
                                    <td style="padding: 0.6rem 0.5rem;">{{ $part['special_role'] ? ucwords(str_replace('_', ' ', $part['special_role'])) : '-' }}</td>
                                    <td style="padding: 0.6rem 0.5rem;">
                                        <span class="uc-badge {{ $part['is_confirmed'] ? 'uc-badge--teal' : 'uc-badge--amber' }}">
                                            {{ $part['is_confirmed'] ? 'Sudah Baca (' . $part['confirmed_at'] . ')' : 'Belum Konfirmasi' }}
                                        </span>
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
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">HOST ROUND CONTROL • S8</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Round {{ $hostRound['current_round_number'] > 0 ? $hostRound['current_round_number'] : '-' }} • {{ $hostRound['current_phase'] }}
                        </h3>
                    </div>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                        @if (in_array($hostRound['current_phase'], ['role_reveal_completed', 'ready_for_next_round'], true))
                            <form action="{{ route('undercover.admin.rooms.rounds.start', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-start-round" class="uc-btn uc-btn--teal">
                                    Start Round {{ $hostRound['current_round_number'] + 1 }}
                                </button>
                            </form>
                        @elseif ($hostRound['active_round'] && $hostRound['active_round']['current_phase'] === 'round_clue')
                            @if ($hostRound['active_round']['current_speaker_id'])
                                <form action="{{ route('undercover.admin.rooms.rounds.complete-turn', $room) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="expected_speaker_id" value="{{ $hostRound['active_round']['current_speaker_id'] }}">
                                    <button type="submit" id="btn-uc-complete-turn" class="uc-btn uc-btn--amber">
                                        Selesaikan Giliran: {{ $hostRound['active_round']['current_speaker_nickname'] }}
                                    </button>
                                </form>
                            @else
                                <form action="{{ route('undercover.admin.rooms.rounds.end-clue', $room) }}" method="POST">
                                    @csrf
                                    <button type="submit" id="btn-uc-end-clue" class="uc-btn uc-btn--primary">End Clue Phase</button>
                                </form>
                            @endif
                        @elseif ($hostRound['active_round'] && $hostRound['active_round']['current_phase'] === 'clue_completed')
                            <form action="{{ route('undercover.admin.rooms.rounds.start-discussion', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-start-discussion" class="uc-btn uc-btn--teal">Start Discussion</button>
                            </form>
                        @elseif ($hostRound['active_round'] && $hostRound['active_round']['current_phase'] === 'discussion')
                            <form action="{{ route('undercover.admin.rooms.rounds.end-discussion', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-end-discussion" class="uc-btn uc-btn--primary">End Discussion</button>
                            </form>
                        @elseif ($hostRound['current_phase'] === 'ready_for_voting')
                            <form action="{{ route('undercover.admin.rooms.voting.start', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-start-voting" class="uc-btn uc-btn--teal">Start Voting (60s)</button>
                            </form>
                        @elseif (in_array($hostRound['current_phase'], ['voting', 'revote'], true))
                            <form action="{{ route('undercover.admin.rooms.voting.close', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-close-voting" class="uc-btn uc-btn--amber">Tutup &amp; Hitung Voting</button>
                            </form>
                        @elseif ($hostRound['current_phase'] === 'ready_for_elimination')
                            <form action="{{ route('undercover.admin.rooms.eliminations.resolve', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-resolve-elimination" class="uc-btn uc-btn--amber">Proses Eliminasi &amp; Cascade</button>
                            </form>
                        @elseif ($hostRound['current_phase'] === 'ready_for_victory_check')
                            <form action="{{ route('undercover.admin.rooms.victory.evaluate', $room) }}" method="POST">
                                @csrf
                                <button type="submit" id="btn-uc-evaluate-victory" class="uc-btn uc-btn--teal">Cek Mr. White &amp; Evaluasi Kemenangan</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($hostRound['active_round'])
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 0.65rem;">
                        @foreach ($hostRound['active_round']['speaking_order'] as $idx => $sp)
                            <div class="uc-vote-card {{ $sp['status'] === 'current' ? 'uc-vote-card--selected' : ($sp['status'] === 'completed' ? 'uc-vote-card--submitted' : '') }}">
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
                        <span class="uc-eyebrow">HOST VOTING MONITOR • S9</span>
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
                                <span class="uc-badge uc-badge--teal">Suara: {{ $att['votes_cast'] }} / {{ $att['eligible_count'] }}</span>
                                <span class="uc-badge uc-badge--amber">Abstain: {{ $att['abstain_count'] }}</span>
                                @if ($att['status'] === 'active')
                                    <span class="uc-badge uc-badge--indigo">Sisa: {{ $att['seconds_remaining'] }}s</span>
                                @endif
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.75rem;">
                            <div>
                                <span class="uc-caption" style="font-weight: 700;">Perolehan Suara Kandidat:</span>
                                <ul style="margin: 0.35rem 0 0 1rem;">
                                    @foreach ($att['tally'] as $row)
                                        <li>{{ $row['nickname'] }}: <strong>{{ $row['votes'] }}</strong></li>
                                    @endforeach
                                </ul>
                            </div>
                            <div>
                                <span class="uc-caption" style="font-weight: 700;">Detail Pemilih (Host Only):</span>
                                <ul style="margin: 0.35rem 0 0 1rem;">
                                    @forelse ($att['voter_details'] as $vd)
                                        <li>{{ $vd['voter'] }} &rarr; {{ $vd['target'] }}</li>
                                    @empty
                                        <li class="uc-caption">Belum ada suara masuk.</li>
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
                        <span class="uc-eyebrow">HOST ELIMINATION &amp; CASCADE • S10</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Phase: {{ $hostElimination['current_phase'] ?? '-' }}
                        </h3>
                    </div>
                    @if (!empty($hostElimination['active_revenger']))
                        <span class="uc-badge uc-badge--amber">
                            Revenger Aktif: {{ $hostElimination['active_revenger']['actor_nickname'] }} ({{ $hostElimination['active_revenger']['seconds_remaining'] }}s)
                        </span>
                    @elseif (($hostElimination['pending_revenger_count'] ?? 0) > 0)
                        <span class="uc-badge uc-badge--slate">Antrian Revenger: {{ $hostElimination['pending_revenger_count'] }}</span>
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
                                        <span class="uc-badge uc-badge--amber">Mr. White (S11)</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="uc-caption">Belum ada pemain tereliminasi pada game ini.</p>
                @endif
            </section>
        @endif

        @if (!empty($hostVictory['guessing_queue']) || !empty($hostVictory['game_result']) || in_array($hostVictory['current_phase'] ?? null, ['ready_for_victory_check', 'mr_white_guessing', 'game_completed'], true))
            {{-- Host Mr. White Guessing & Victory Monitor (S11) --}}
            <section class="uc-panel" id="uc-host-victory-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">HOST MR. WHITE GUESSING &amp; VICTORY • S11</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Phase: {{ $hostVictory['current_phase'] ?? '-' }}
                        </h3>
                    </div>
                    <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                        <span class="uc-badge uc-badge--teal">Civilian Hidup: {{ $hostVictory['living_counts']['civilian'] ?? 0 }}</span>
                        <span class="uc-badge uc-badge--amber">Undercover Hidup: {{ $hostVictory['living_counts']['undercover'] ?? 0 }}</span>
                        <span class="uc-badge uc-badge--indigo">Mr. White Hidup: {{ $hostVictory['living_counts']['mr_white'] ?? 0 }}</span>
                        @if (!empty($hostVictory['lovers_status']['is_third_faction']))
                            <span class="uc-badge uc-badge--amber">Lovers Third Faction ({{ $hostVictory['lovers_status']['living_count'] ?? 0 }} hidup)</span>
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
                                        <span class="uc-badge uc-badge--slate">Tebakan: "{{ $gq['guess_raw'] }}" (dist={{ $gq['levenshtein_distance'] }})</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if (!empty($hostVictory['game_result']))
                    <div class="uc-panel uc-panel--ivory">
                        <strong>Hasil Akhir: {{ strtoupper($hostVictory['game_result']['result_type']) }}</strong>
                        <p class="uc-body-text" style="margin-top: 0.25rem;">{{ $hostVictory['game_result']['winning_condition'] }}</p>
                        <div style="display: flex; gap: 0.4rem; flex-wrap: wrap; margin-top: 0.5rem;">
                            @foreach ($hostVictory['game_result']['winner_nicknames'] as $wn)
                                <span class="uc-badge uc-badge--teal">{{ $wn }}</span>
                            @endforeach
                        </div>
                        @if (($hostScoring['scoring_status'] ?? null) === 'pending_finalization')
                            <form action="{{ route('undercover.admin.rooms.scoring.finalize', $room) }}" method="POST" style="margin-top: 0.85rem;">
                                @csrf
                                <button type="submit" id="btn-uc-finalize-scoring" class="uc-btn uc-btn--teal">Finalisasi Skor &amp; Update Leaderboard</button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        @if (!empty($hostScoring['leaderboard']) || !empty($hostScoring['game_awards']) || ($hostScoring['scoring_status'] ?? null) === 'pending_rule_uc_oq_06')
            {{-- Host Final Results & Room Leaderboard (S12) --}}
            <section class="uc-panel" id="uc-host-scoring-panel">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                    <div>
                        <span class="uc-eyebrow">FINAL SCOREBOARD &amp; ROOM LEADERBOARD • S12</span>
                        <h3 class="uc-section-title" style="margin-top: 0.2rem;">
                            Status Scoring: {{ $hostScoring['scoring_status'] ?? '-' }}
                        </h3>
                    </div>
                </div>

                @if (!empty($hostScoring['specification_gap']))
                    <div class="uc-panel uc-panel--ivory" style="margin-bottom: 1rem; border-color: var(--uc-amber-border, #f59e0b);">
                        <strong>Pending Rule (UC-OQ-06):</strong> {{ $hostScoring['specification_gap'] }}
                    </div>
                @endif

                @if (!empty($hostScoring['game_awards']))
                    <h4 class="uc-section-title" style="font-size: 1rem; margin-bottom: 0.5rem;">Per-Game Score Awards (Game #{{ $game->game_number }})</h4>
                    <div style="overflow-x: auto; margin-bottom: 1.25rem;">
                        <table style="width: 100%; border-collapse: collapse; text-align: left;">
                            <thead>
                                <tr style="border-bottom: 1.5px solid var(--uc-border);">
                                    <th style="padding: 0.5rem;">Pemain</th>
                                    <th style="padding: 0.5rem;">Base Role</th>
                                    <th style="padding: 0.5rem;">Base Points</th>
                                    <th style="padding: 0.5rem;">Joy Fool Bonus</th>
                                    <th style="padding: 0.5rem;">Total</th>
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
                @endif

                @if (!empty($hostScoring['leaderboard']))
                    <h4 class="uc-section-title" style="font-size: 1rem; margin-bottom: 0.5rem;">Cumulative Room Leaderboard</h4>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; text-align: left;">
                            <thead>
                                <tr style="border-bottom: 1.5px solid var(--uc-border);">
                                    <th style="padding: 0.5rem;">Rank</th>
                                    <th style="padding: 0.5rem;">Pemain</th>
                                    <th style="padding: 0.5rem;">Status</th>
                                    <th style="padding: 0.5rem;">Total Skor</th>
                                    <th style="padding: 0.5rem;">Main</th>
                                    <th style="padding: 0.5rem;">Menang</th>
                                    <th style="padding: 0.5rem;">Joy Fool</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($hostScoring['leaderboard'] as $lb)
                                    <tr style="border-bottom: 1px solid var(--uc-border);">
                                        <td style="padding: 0.5rem;">#{{ $lb['rank'] }}</td>
                                        <td style="padding: 0.5rem;"><strong>{{ $lb['nickname'] }}</strong></td>
                                        <td style="padding: 0.5rem;">{{ ucfirst($lb['participation_status']) }}</td>
                                        <td style="padding: 0.5rem;"><strong>{{ $lb['total_score'] }}</strong></td>
                                        <td style="padding: 0.5rem;">{{ $lb['games_played'] }}</td>
                                        <td style="padding: 0.5rem;">{{ $lb['games_won'] }}</td>
                                        <td style="padding: 0.5rem;">+{{ $lb['joy_fool_bonus_total'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        {{-- Player Roster --}}
        <section class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">MULTI-DEVICE ROSTER</span>
                    <h3 class="uc-section-title" style="margin-top: 0.2rem;">Daftar Pemain Room</h3>
                </div>
                <span class="uc-caption">Auto-refresh setiap {{ $lobbyPayload['poll_interval_seconds'] }} detik</span>
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 1.5px solid var(--uc-border);">
                            <th style="padding: 0.65rem 0.5rem;">Nickname</th>
                            <th style="padding: 0.65rem 0.5rem;">Koneksi</th>
                            <th style="padding: 0.65rem 0.5rem;">Keanggotaan</th>
                            <th style="padding: 0.65rem 0.5rem;">Bergabung</th>
                            <th style="padding: 0.65rem 0.5rem;">Aktif Terakhir</th>
                            <th style="padding: 0.65rem 0.5rem;">Aksi</th>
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
                                    Belum ada pemain yang bergabung. Bagikan kode {{ $room->room_code }} kepada peserta.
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
                <span class="uc-eyebrow">KONFIGURASI GAME #{{ $game->game_number }}</span>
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
                <span class="uc-eyebrow">HOST WORD PAIR SNAPSHOT</span>
                <h3 class="uc-section-title" style="margin: 0.25rem 0 0.85rem;">Pasangan Kata Terpilih</h3>
                <div class="uc-word-pair-card uc-word-pair-card--selected">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span class="uc-badge uc-badge--teal">{{ ucfirst($game->word_selection_mode) }} • {{ ucfirst($game->word_difficulty_snapshot) }}</span>
                        <span class="uc-caption">{{ $game->word_category_snapshot }}</span>
                    </div>
                    <div class="uc-word-pair-words">
                        <div><span class="uc-caption" style="display:block;font-size:0.7rem;">CIVILIAN</span><strong>{{ $game->civilian_word_snapshot }}</strong></div>
                        <span class="uc-word-pair-vs">VS</span>
                        <div><span class="uc-caption" style="display:block;font-size:0.7rem;">UNDERCOVER</span><strong>{{ $game->undercover_word_snapshot }}</strong></div>
                    </div>
                </div>
                <p class="uc-caption" style="margin-top: 0.75rem;">
                    Pengacakan role &amp; Start Game akan tersedia pada S7.
                </p>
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

    document.getElementById('btn-uc-admin-copy-code').addEventListener('click', async function () {
        await navigator.clipboard.writeText(roomCode);
        this.textContent = 'Copied!';
        setTimeout(() => { this.textContent = 'Copy Room Code'; }, 1600);
    });

    async function refreshHostLobby() {
        try {
            const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.success) return;

            capBadge.textContent = `${data.joined_count} / ${data.total_players} Pemain`;
            const startBtn = document.getElementById('btn-uc-admin-start-game');
            if (startBtn) {
                startBtn.textContent = `Start Game (${data.joined_count}/${data.total_players})`;
                startBtn.disabled = data.joined_count !== data.total_players;
            }
            if (data.host_inspection) {
                const phaseBadge = document.getElementById('uc-host-phase-badge');
                const confirmBadge = document.getElementById('uc-host-confirm-badge');
                const assignBody = document.getElementById('uc-host-assignments-body');
                if (phaseBadge) phaseBadge.textContent = `Phase: ${data.host_inspection.current_phase}`;
                if (confirmBadge) {
                    confirmBadge.textContent = `Confirmed: ${data.host_inspection.confirmed_count} / ${data.host_inspection.total_players}`;
                    confirmBadge.className = 'uc-badge ' + (data.host_inspection.all_confirmed ? 'uc-badge--teal' : 'uc-badge--amber');
                }
                if (assignBody) {
                    assignBody.innerHTML = data.host_inspection.participants.map(part => `
                        <tr style="border-bottom: 1px solid var(--uc-border);">
                            <td style="padding:0.6rem 0.5rem;"><strong>${part.nickname}</strong></td>
                            <td style="padding:0.6rem 0.5rem;">${(part.base_role || '-').replace(/_/g, ' ')}</td>
                            <td style="padding:0.6rem 0.5rem;">${part.special_role ? part.special_role.replace(/_/g, ' ') : '-'}</td>
                            <td style="padding:0.6rem 0.5rem;">
                                <span class="uc-badge ${part.is_confirmed ? 'uc-badge--teal' : 'uc-badge--amber'}">
                                    ${part.is_confirmed ? 'Sudah Baca (' + part.confirmed_at + ')' : 'Belum Konfirmasi'}
                                </span>
                            </td>
                        </tr>
                    `).join('');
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
        } catch (e) {}
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) refreshHostLobby();
    });

    setInterval(() => { if (!document.hidden) refreshHostLobby(); }, {{ $lobbyPayload['poll_interval_seconds'] * 1000 }});
});
</script>
@endsection
