@extends('layouts.app')

@section('title', "Game Room {$roomCode} — UNDERCOVER")

@section('content')
<div class="uc-page uc-theme" style="max-width: 980px; margin: 0 auto; padding: 18px 0 40px;">
    <div style="display: flex; flex-direction: column; gap: 20px;">
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
                    <h1 class="uc-display-title" style="margin-top: 0.25rem;" id="uc-play-round-title">Preparing Round</h1>
                    <p class="uc-body-text" style="margin-top: 0.35rem;">
                        A Social Deduction Game by BYC GROWTH • Room <span class="uc-room-code" style="font-size: 1.05rem;">{{ $roomCode }}</span>
                    </p>
                </div>
                <div style="display: flex; gap: 0.65rem; flex-wrap: wrap; align-items: center;">
                    <span class="uc-badge uc-badge--amber" id="uc-play-phase-badge">Loading...</span>
                    <span class="uc-badge uc-badge--teal" id="uc-play-timer-badge" hidden>--s</span>
                    <a href="{{ route('undercover.member.card', ['roomCode' => $roomCode, 'peek' => 1]) }}" class="uc-btn uc-btn--secondary">View My Card</a>
                </div>
            </div>
        </section>

        <div id="uc-play-error" hidden class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
            <strong id="uc-play-error-text">Invalid session.</strong>
        </div>

        {{-- Starting Countdown Notice (only shown before Round 1 begins) --}}
        <section id="uc-pregame-banner" hidden class="uc-panel uc-panel--ivory">
            <span class="uc-eyebrow" style="color: var(--uc-teal);">GET READY</span>
            <h2 class="uc-section-title" style="margin-top: 0.2rem;" id="uc-pregame-title">Waiting for all players to confirm their cards...</h2>
            <p class="uc-body-text" style="margin-top: 0.3rem;" id="uc-pregame-desc">Round 1 will start automatically as soon as everyone is ready.</p>
        </section>

        {{-- Mr. Meme Private Turn Instruction (Only shown to Mr. Meme on their Clue turn) --}}
        <section id="uc-mrmeme-banner" hidden class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft);">
            <div style="display: flex; align-items: center; gap: 0.85rem;">
                <img src="{{ asset('assets/images/undercover/modifiers/mr-meme.svg') }}" alt="Mr. Meme" width="44" height="44">
                <div>
                    <span class="uc-eyebrow">YOUR TURN • MR. MEME</span>
                    <h2 class="uc-card-title" style="margin-top: 0.15rem;">Use Gestures &amp; Expressions Only!</h2>
                    <p class="uc-body-text" style="margin-top: 0.2rem;">
                        You may not speak during the Clue Phase. Give your clue using only body language or facial expressions.
                    </p>
                </div>
            </div>
        </section>

        {{-- Discussion Phase Banner --}}
        <section id="uc-discussion-banner" hidden class="uc-panel uc-panel--ivory">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                <span class="uc-eyebrow" style="color: var(--uc-indigo);">DISCUSSION PHASE</span>
                <span class="uc-badge uc-badge--amber" id="uc-discussion-timer-badge" hidden>60s</span>
            </div>
            <h2 class="uc-section-title" style="margin-top: 0.25rem;">Open Discussion in Progress</h2>
            <p id="uc-discussion-text" class="uc-body-text" style="margin-top: 0.35rem;">
                Discuss the clues openly with everyone in the room. Mr. Meme may speak normally during discussion. Voting opens automatically when the timer ends.
            </p>
        </section>

        {{-- Private Voting Panel --}}
        <section id="uc-voting-panel" hidden class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow" id="uc-voting-eyebrow">PRIVATE VOTING</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;" id="uc-voting-title">Choose a Candidate</h2>
                </div>
                <span class="uc-badge uc-badge--amber" id="uc-voting-timer-badge">60s</span>
            </div>

            <div id="uc-voting-message" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-teal-soft); border: 1px solid var(--uc-teal-border); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <div id="uc-voting-candidates" class="uc-vote-grid"></div>
        </section>

        {{-- Private Revenger Retaliation Panel --}}
        <section id="uc-revenger-panel" hidden class="uc-panel" style="border-color: var(--uc-amber-border, #f59e0b);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">REVENGER RETALIATION</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">Choose 1 Player to Take Down</h2>
                    <p class="uc-body-text" style="margin-top: 0.25rem;">You were eliminated as the Revenger. Select 1 living player within 30 seconds.</p>
                </div>
                <span class="uc-badge uc-badge--amber" id="uc-revenger-timer-badge">30s</span>
            </div>
            <div id="uc-revenger-message" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-teal-soft); border: 1px solid var(--uc-teal-border); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <div id="uc-revenger-targets" class="uc-vote-grid"></div>
        </section>

        {{-- Private Mr. White Guessing Panel --}}
        <section id="uc-mr-white-guess-panel" hidden class="uc-panel" style="border-color: var(--uc-indigo, #4f46e5);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER • MR. WHITE</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">You are Mr. White (Eliminated)</h2>
                    <p class="uc-body-text" style="margin-top: 0.25rem;">Guess the <strong>Civilian Word</strong> within 30 seconds. If you get it right, Mr. White wins immediately!</p>
                </div>
                <span class="uc-badge uc-badge--amber" id="uc-mr-white-timer-badge">30s</span>
            </div>
            <div id="uc-mr-white-guess-message" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-teal-soft); border: 1px solid var(--uc-teal-border); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <form id="uc-mr-white-guess-form" style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
                <input type="text" id="uc-mr-white-guess-input" maxlength="120" required placeholder="Type your Civilian Word guess..." class="uc-input" style="flex: 1 1 220px; min-height: 44px; padding: 0.6rem 0.85rem; border-radius: 10px; border: 1.5px solid var(--uc-border);">
                <button type="submit" id="uc-mr-white-guess-submit" class="uc-btn uc-btn--primary">Submit Guess</button>
            </form>
        </section>

        {{-- General Guessing Status for Other Players --}}
        <section id="uc-mr-white-other-banner" hidden class="uc-panel uc-panel--ivory">
            <span class="uc-eyebrow">MR. WHITE GUESSING</span>
            <h2 class="uc-section-title" style="margin-top: 0.25rem;">Mr. White Is Guessing the Word</h2>
            <p id="uc-mr-white-other-text" class="uc-body-text" style="margin-top: 0.35rem;">Waiting for the eliminated Mr. White to finish guessing (up to 30 seconds).</p>
        </section>

        {{-- Final Victory / Draw Announcement --}}
        <section id="uc-victory-panel" hidden class="uc-panel" style="border-color: var(--uc-teal-border);">
            <span class="uc-eyebrow" id="uc-victory-eyebrow">MATCH COMPLETED</span>
            <h2 class="uc-section-title" style="margin-top: 0.25rem;" id="uc-victory-title">Match Result</h2>
            <p class="uc-body-text" style="margin-top: 0.35rem;" id="uc-victory-condition"></p>
            <div id="uc-victory-winners" style="display: flex; gap: 0.45rem; flex-wrap: wrap; margin-top: 0.75rem;"></div>
            <div id="uc-postgame-actions" style="display: flex; flex-wrap: wrap; gap: 0.65rem; margin-top: 1.1rem;">
                <button type="button" id="btn-uc-rejoin-rematch" class="uc-btn uc-btn--teal" disabled>
                    Rejoin (Waiting for Host Rematch...)
                </button>
                <button type="button" id="btn-uc-leave-match" class="uc-btn uc-btn--secondary">
                    Leave the Match
                </button>
            </div>
        </section>

        {{-- Final Scoreboard & Room Leaderboard --}}
        <section id="uc-scoring-panel" hidden class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.85rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER • SCOREBOARD</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">Game Score &amp; Room Leaderboard</h2>
                </div>
                <span class="uc-badge uc-badge--indigo" id="uc-my-total-score-badge">Total Score: 0</span>
            </div>
            <div id="uc-scoring-notice" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-amber-soft, #fef3c7); border: 1px solid var(--uc-amber-border, #f59e0b); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <div id="uc-my-award-summary" style="margin-bottom: 1rem;"></div>
            <div class="uc-score-split">
                <div id="uc-game-awards-list"></div>
                <div class="uc-score-card--cumulative">
                    <div class="uc-score-card-head">
                        <h4>Cumulative Room Leaderboard</h4>
                        <span class="uc-badge uc-badge--teal">Overall Standings</span>
                    </div>
                    <div id="uc-room-leaderboard-list" style="overflow-x: auto;"></div>
                </div>
            </div>
        </section>

        {{-- Public Elimination & Role Reveal Panel --}}
        <section id="uc-elimination-reveal-panel" hidden class="uc-panel">
            <div style="margin-bottom: 0.85rem;">
                <span class="uc-eyebrow">PUBLIC ROLE REVEAL</span>
                <h2 class="uc-section-title" style="margin-top: 0.2rem;">Eliminated Players</h2>
            </div>
            <div id="uc-elimination-list" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.75rem;"></div>
        </section>

        {{-- Speaking Order & Current Speaker (strictly hidden when no active round or when match ends) --}}
        <section id="uc-play-content" hidden class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">SPEAKING ORDER</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;" id="uc-current-speaker-title">Clue Phase</h2>
                </div>
                <span class="uc-caption" id="uc-my-identity-label"></span>
            </div>

            <div id="uc-speaking-order-list" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 0.75rem;"></div>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roomCode = @json($roomCode);
    const token = localStorage.getItem('uc_device_token_' + roomCode);
    const errorBox = document.getElementById('uc-play-error');
    const errorText = document.getElementById('uc-play-error-text');
    const contentBox = document.getElementById('uc-play-content');
    const pregameBanner = document.getElementById('uc-pregame-banner');
    const pregameTitle = document.getElementById('uc-pregame-title');
    const pregameDesc = document.getElementById('uc-pregame-desc');
    const heroTimerBadge = document.getElementById('uc-play-timer-badge');
    const discTimerBadge = document.getElementById('uc-discussion-timer-badge');
    const rejoinRematchBtn = document.getElementById('btn-uc-rejoin-rematch');
    const leaveMatchBtn = document.getElementById('btn-uc-leave-match');
    const lobbyUrl = @json(route('undercover.member.lobby', ['roomCode' => $roomCode]));
    const joinIndexUrl = @json(route('game.center'));
    let pollTimer = null;

    if (rejoinRematchBtn) {
        rejoinRematchBtn.addEventListener('click', () => {
            window.location.href = lobbyUrl;
        });
    }

    if (leaveMatchBtn) {
        leaveMatchBtn.addEventListener('click', async () => {
            try {
                await fetch("{{ route('undercover.member.leave', ['roomCode' => $roomCode]) }}", {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'X-Undercover-Token': token
                    }
                });
            } catch {}
            localStorage.removeItem('uc_device_token_' + roomCode);
            window.location.href = joinIndexUrl;
        });
    }
    let phaseDeadlineMs = null;
    let lastZeroSyncAt = 0;
    let zeroSyncTimer = null;
    let inFlightPlay = false;
    let consecutivePlayErrors = 0;
    let isMatchCompleted = false;
    const basePlayPollMs = Math.max(4000, {{ $pollIntervalSeconds * 1000 }});

    if (!token) {
        contentBox.hidden = true;
        errorBox.hidden = false;
        errorText.textContent = 'Device token not found. Please rejoin the room.';
        return;
    }

    const phaseLabels = {
        secret_card_reveal: 'Card Reveal',
        role_reveal_completed: 'Starting Round 1',
        round_clue: 'Clue Phase',
        clue_completed: 'Clues Complete',
        discussion: 'Discussion Phase',
        ready_for_voting: 'Opening Voting',
        voting: 'Private Voting (Attempt 1)',
        revote: 'Tie Revote (Attempt 2)',
        ready_for_elimination: 'Processing Elimination',
        elimination_cascade: 'Revenger Retaliation',
        ready_for_victory_check: 'Checking Outcome',
        mr_white_guessing: 'Mr. White Guessing (30s)',
        game_completed: 'Game Completed',
        ready_for_next_round: 'Next Round Starting'
    };

    setInterval(function () {
        if (phaseDeadlineMs === null) {
            heroTimerBadge.hidden = true;
            if (discTimerBadge) discTimerBadge.hidden = true;
            return;
        }
        const left = Math.max(0, Math.ceil((phaseDeadlineMs - Date.now()) / 1000));
        heroTimerBadge.hidden = false;
        heroTimerBadge.textContent = `${left}s`;
        if (discTimerBadge && !document.getElementById('uc-discussion-banner').hidden) {
            discTimerBadge.hidden = false;
            discTimerBadge.textContent = `${left}s`;
        }
        if (left === 0 && !document.hidden && zeroSyncTimer === null && !inFlightPlay && Date.now() - lastZeroSyncAt >= 4500) {
            lastZeroSyncAt = Date.now();
            zeroSyncTimer = setTimeout(() => {
                zeroSyncTimer = null;
                fetchPlayState();
            }, 450 + Math.floor(Math.random() * 2000));
        }
    }, 500);

    document.getElementById('uc-mr-white-guess-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const input = document.getElementById('uc-mr-white-guess-input');
        const msgBox = document.getElementById('uc-mr-white-guess-message');
        const res = await fetch("{{ route('undercover.member.mr-white.guess', ['roomCode' => $roomCode]) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Undercover-Token': token
            },
            body: JSON.stringify({ guess_word: input.value })
        });
        const data = await res.json();
        if (res.ok && data.success) {
            input.value = '';
            fetchPlayState();
        } else {
            msgBox.hidden = false;
            msgBox.textContent = data.message || 'Unable to submit guess.';
        }
    });

    function renderVictory(victory, gameNumber) {
        const guessPanel = document.getElementById('uc-mr-white-guess-panel');
        const guessTimer = document.getElementById('uc-mr-white-timer-badge');
        const otherBanner = document.getElementById('uc-mr-white-other-banner');
        const otherText = document.getElementById('uc-mr-white-other-text');
        const vicPanel = document.getElementById('uc-victory-panel');
        const vicTitle = document.getElementById('uc-victory-title');
        const vicCond = document.getElementById('uc-victory-condition');
        const vicWinners = document.getElementById('uc-victory-winners');

        const activeGuess = victory && victory.active_mr_white_guess ? victory.active_mr_white_guess : null;
        if (activeGuess && activeGuess.is_my_turn) {
            guessPanel.hidden = false;
            guessTimer.textContent = `${activeGuess.seconds_remaining}s`;
            otherBanner.hidden = true;
        } else {
            guessPanel.hidden = true;
            if (victory && victory.is_guessing_active) {
                otherBanner.hidden = false;
                if (victory.my_guess_status === 'wrong') {
                    otherText.textContent = 'Your guess was incorrect. Waiting for final evaluation.';
                } else if (victory.my_guess_status === 'timed_out') {
                    otherText.textContent = 'Your guessing time expired. Waiting for final evaluation.';
                } else {
                    otherText.textContent = 'Waiting for the eliminated Mr. White to finish guessing (up to 30 seconds).';
                }
            } else {
                otherBanner.hidden = true;
            }
        }

        const result = victory && victory.game_result ? victory.game_result : null;
        if (!result) {
            vicPanel.hidden = true;
            return;
        }

        vicPanel.hidden = false;
        const factionNames = {
            civilian: 'Civilian',
            undercover: 'Undercover',
            mr_white: 'Mr. White',
            lovers: 'Lovers (Third Faction)'
        };
        let label = 'Draw';
        if (result.is_draw) {
            vicTitle.textContent = 'Result: DRAW';
            vicWinners.innerHTML = '<span class="uc-badge uc-badge--slate">No winning team</span>';
        } else {
            label = (result.winning_factions || []).map(f => factionNames[f] || f).join(' + ');
            vicTitle.textContent = `Winner: ${label}`;
            vicWinners.innerHTML = (result.winner_nicknames || []).map(nick => `<span class="uc-badge uc-badge--teal">${nick}</span>`).join('');
        }
        vicCond.textContent = result.winning_condition || '';

        // Trigger Confetti (Win) or Screen Crack (Loss) once per game
        const fxKey = `uc_fx_result_${roomCode}_${gameNumber || 1}`;
        let alreadyShown = false;
        try {
            alreadyShown = Boolean(window.sessionStorage.getItem(fxKey));
            if (!alreadyShown) window.sessionStorage.setItem(fxKey, '1');
        } catch {}

        if (!alreadyShown && window.BYCGameEffects && typeof result.did_i_win === 'boolean') {
            if (result.did_i_win) {
                window.BYCGameEffects.launchConfetti('undercover', `${label} Wins!`, 'You won this Undercover match!');
            } else {
                window.BYCGameEffects.showScreenCrack('undercover', 'You Lost This Match', `Winner: ${label}. Check the scoreboard below!`);
            }
        }
    }

    function renderScoring(scoring) {
        const panel = document.getElementById('uc-scoring-panel');
        const notice = document.getElementById('uc-scoring-notice');
        const myBadge = document.getElementById('uc-my-total-score-badge');
        const myAwardEl = document.getElementById('uc-my-award-summary');
        const awardsEl = document.getElementById('uc-game-awards-list');
        const lbEl = document.getElementById('uc-room-leaderboard-list');

        if (!scoring || scoring.scoring_status === 'not_ready') {
            panel.hidden = true;
            return;
        }

        panel.hidden = false;
        const myRoomScore = scoring.my_room_score ? scoring.my_room_score.total_score : 0;
        myBadge.textContent = `Total Score: ${myRoomScore}`;

        if (scoring.scoring_status === 'pending_finalization') {
            notice.hidden = false;
            notice.textContent = 'Finalizing game scores...';
        } else {
            notice.hidden = true;
        }

        if (scoring.my_award) {
            myAwardEl.innerHTML = `
                <div class="uc-panel uc-panel--ivory">
                    <strong>Your Score This Game: +${scoring.my_award.total_points} pts</strong>
                    <span class="uc-caption" style="margin-left: 0.5rem;">(Base: +${scoring.my_award.base_points}, Joy Fool Bonus: +${scoring.my_award.joy_fool_bonus})</span>
                </div>
            `;
        } else {
            myAwardEl.innerHTML = '';
        }

        const awards = Array.isArray(scoring.game_awards) ? scoring.game_awards : [];
        if (awards.length > 0) {
            awardsEl.innerHTML = `
                <div class="uc-score-card--pergame">
                    <div class="uc-score-card-head">
                        <h4>Per-Game Score Awards</h4>
                        <span class="uc-badge uc-badge--slate">This Match Only</span>
                    </div>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                            <thead>
                                <tr style="border-bottom: 1.5px solid var(--uc-border);">
                                    <th style="padding: 0.45rem;">Player</th>
                                    <th style="padding: 0.45rem;">Role</th>
                                    <th style="padding: 0.45rem;">Base</th>
                                    <th style="padding: 0.45rem;">Joy Fool</th>
                                    <th style="padding: 0.45rem;">Match Points</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${awards.map(a => `
                                    <tr style="border-bottom: 1px solid var(--uc-border);">
                                        <td style="padding: 0.45rem;"><strong>${a.nickname}</strong></td>
                                        <td style="padding: 0.45rem;">${a.award_classification || a.base_role || '-'}</td>
                                        <td style="padding: 0.45rem;">+${a.base_points}</td>
                                        <td style="padding: 0.45rem;">+${a.joy_fool_bonus}</td>
                                        <td style="padding: 0.45rem;"><strong>+${a.total_points}</strong></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        } else {
            awardsEl.innerHTML = '';
        }

        const lb = Array.isArray(scoring.leaderboard) ? scoring.leaderboard : [];
        if (lb.length > 0) {
            lbEl.innerHTML = `
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                    <thead>
                        <tr style="border-bottom: 1.5px solid var(--uc-teal-border);">
                            <th style="padding: 0.45rem;">Rank</th>
                            <th style="padding: 0.45rem;">Player</th>
                            <th style="padding: 0.45rem;">Total Score</th>
                            <th style="padding: 0.45rem;">Played</th>
                            <th style="padding: 0.45rem;">Wins</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${lb.map(r => `
                            <tr style="border-bottom: 1px solid rgba(57, 124, 120, 0.16);">
                                <td style="padding: 0.45rem;"><span class="uc-rank-pill ${Number(r.rank) === 1 ? 'is-top1' : ''}">#${r.rank}</span></td>
                                <td style="padding: 0.45rem;"><strong>${r.nickname}</strong></td>
                                <td style="padding: 0.45rem;"><span class="uc-score-total-pill">${r.total_score}</span></td>
                                <td style="padding: 0.45rem;">${r.games_played}</td>
                                <td style="padding: 0.45rem;">${r.games_won}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        } else {
            lbEl.innerHTML = '<p class="uc-caption">No scores recorded in this Room yet.</p>';
        }
    }

    async function submitVote(targetId) {
        const res = await fetch("{{ route('undercover.member.vote', ['roomCode' => $roomCode]) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Undercover-Token': token
            },
            body: JSON.stringify({ target_participant_id: targetId })
        });
        const data = await res.json();
        if (res.ok && data.success) {
            fetchPlayState();
        } else {
            const msgBox = document.getElementById('uc-voting-message');
            msgBox.hidden = false;
            msgBox.textContent = data.message || 'Unable to submit your vote.';
        }
    }

    async function submitRevengerTarget(targetId) {
        const res = await fetch("{{ route('undercover.member.revenger.retaliate', ['roomCode' => $roomCode]) }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Undercover-Token': token
            },
            body: JSON.stringify({ target_participant_id: targetId })
        });
        const data = await res.json();
        if (res.ok && data.success) {
            fetchPlayState();
        } else {
            const msgBox = document.getElementById('uc-revenger-message');
            msgBox.hidden = false;
            msgBox.textContent = data.message || 'Unable to select Revenger target.';
        }
    }

    function renderElimination(elimination, gameNumber, isGameCompleted, myNickname) {
        const revPanel = document.getElementById('uc-revenger-panel');
        const revTimer = document.getElementById('uc-revenger-timer-badge');
        const revGrid = document.getElementById('uc-revenger-targets');
        const revMsg = document.getElementById('uc-revenger-message');

        const activeRev = elimination && elimination.active_revenger ? elimination.active_revenger : null;
        if (activeRev && activeRev.is_my_turn) {
            revPanel.hidden = false;
            revTimer.textContent = `${activeRev.seconds_remaining}s`;
            revMsg.hidden = true;
            revGrid.innerHTML = '';
            (activeRev.eligible_targets || []).forEach(t => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'uc-vote-card';
                btn.innerHTML = `<strong>${t.nickname}</strong><span class="uc-caption">Select retaliation target</span>`;
                btn.addEventListener('click', () => submitRevengerTarget(t.participant_id));
                revGrid.appendChild(btn);
            });
        } else {
            revPanel.hidden = true;
        }

        const revealPanel = document.getElementById('uc-elimination-reveal-panel');
        const elimList = document.getElementById('uc-elimination-list');
        const items = elimination && Array.isArray(elimination.eliminations) ? elimination.eliminations : [];

        if (items.length === 0) {
            revealPanel.hidden = true;
            elimList.innerHTML = '';
            return;
        }

        const causeLabels = {
            direct_vote: 'Eliminated by Vote',
            lovers_chain: 'Lovers Chain',
            revenger_chain: 'Revenger Retaliation'
        };
        const roleLabels = {
            civilian: 'Civilian',
            undercover: 'Undercover',
            mr_white: 'Mr. White'
        };

        // Trigger spotlight animation for the newest elimination if not yet shown
        if (!isGameCompleted && window.BYCGameEffects) {
            const newest = items[items.length - 1];
            const fxKey = `uc_fx_elim_${roomCode}_${gameNumber || 1}_${newest.elimination_sequence}_${newest.nickname}`;
            let seen = false;
            try {
                seen = Boolean(window.sessionStorage.getItem(fxKey));
                if (!seen) window.sessionStorage.setItem(fxKey, '1');
            } catch {}
            if (!seen) {
                const roleLabel = roleLabels[newest.base_role] || newest.base_role;
                const causeLabel = causeLabels[newest.elimination_cause] || newest.elimination_cause;
                const isMe = myNickname && String(newest.nickname || '').trim() === String(myNickname).trim();
                if (isMe && typeof window.BYCGameEffects.showFullScreenRoleEffect === 'function') {
                    window.BYCGameEffects.showFullScreenRoleEffect({
                        kind: 'undercover_eliminated',
                        eyebrow: `${causeLabel} • IDENTITY EXPOSED`,
                        headline: 'You Have Been Eliminated',
                        caption: `Your cover was blown! You were revealed as ${roleLabel}${newest.special_role ? ' (' + newest.special_role + ')' : ''}.`,
                    });
                } else {
                    window.BYCGameEffects.showEliminationBanner({
                        game: 'undercover',
                        kind: 'undercover_elim',
                        badge: `${causeLabel} • Revealed Role`,
                        headline: `${newest.nickname} Eliminated`,
                        caption: `${newest.nickname} was revealed as ${roleLabel}${newest.special_role ? ' (' + newest.special_role + ')' : ''}.`,
                    });
                }
            }
        }

        revealPanel.hidden = false;
        elimList.innerHTML = items.map(item => `
            <div class="uc-vote-card uc-vote-card--submitted">
                <strong>#${item.elimination_sequence} ${item.nickname}</strong>
                <div style="display: flex; gap: 0.35rem; flex-wrap: wrap; margin-top: 0.35rem;">
                    <span class="uc-badge uc-badge--indigo">${roleLabels[item.base_role] || item.base_role}</span>
                    ${item.special_role ? `<span class="uc-badge uc-badge--amber">${item.special_role}</span>` : ''}
                    <span class="uc-badge uc-badge--slate">${causeLabels[item.elimination_cause] || item.elimination_cause}</span>
                </div>
            </div>
        `).join('');
    }

    function renderVoting(voting) {
        const panel = document.getElementById('uc-voting-panel');
        const eyebrow = document.getElementById('uc-voting-eyebrow');
        const title = document.getElementById('uc-voting-title');
        const timerBadge = document.getElementById('uc-voting-timer-badge');
        const msgBox = document.getElementById('uc-voting-message');
        const grid = document.getElementById('uc-voting-candidates');

        if (!voting) {
            panel.hidden = true;
            return;
        }

        panel.hidden = false;
        grid.innerHTML = '';

        if (!voting.is_active) {
            eyebrow.textContent = `VOTING RESULT • ATTEMPT ${voting.attempt_number}`;
            timerBadge.textContent = 'Closed';
            timerBadge.className = 'uc-badge uc-badge--slate';
            msgBox.hidden = false;
            if (voting.outcome === 'selected') {
                title.textContent = `Selected Candidate: ${voting.selected_nickname}`;
                msgBox.textContent = `Voting closed (${voting.abstain_count} abstain). Processing elimination...`;
            } else {
                title.textContent = 'No Elimination';
                msgBox.textContent = `Voting closed with no elimination (${voting.abstain_count} abstain).`;
            }
            return;
        }

        eyebrow.textContent = voting.is_revote ? 'REVOTE (ATTEMPT 2 — TIED CANDIDATES)' : 'FIRST VOTE (ATTEMPT 1)';
        title.textContent = voting.is_revote ? 'Choose One of the Tied Candidates' : 'Cast Your Private Vote';
        timerBadge.textContent = `${voting.seconds_remaining}s`;
        timerBadge.className = 'uc-badge uc-badge--amber';

        if (!voting.is_eligible_voter) {
            msgBox.hidden = false;
            msgBox.textContent = 'You are not eligible to vote in this round.';
            return;
        }

        if (voting.has_voted) {
            msgBox.hidden = false;
            msgBox.textContent = `Your vote has been submitted (${voting.my_target_nickname}) and cannot be changed.`;
            return;
        }

        msgBox.hidden = true;
        voting.candidates.forEach(c => {
            if (c.is_self) return;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'uc-vote-card uc-vote-card--eligible ' + (voting.is_revote ? 'uc-vote-card--revote' : '');
            btn.innerHTML = `<strong>${c.nickname}</strong><span class="uc-caption">Tap to vote</span>`;
            btn.addEventListener('click', () => submitVote(c.participant_id));
            grid.appendChild(btn);
        });
    }

    function schedulePlayPoll(overrideMs = null) {
        if (pollTimer) clearTimeout(pollTimer);
        if (document.hidden) return;
        const base = overrideMs !== null ? overrideMs : (isMatchCompleted ? 8000 : basePlayPollMs);
        const jitter = Math.floor(Math.random() * 1400);
        const backoff = consecutivePlayErrors > 0 ? Math.min(20000, consecutivePlayErrors * 4500) : 0;
        pollTimer = setTimeout(() => {
            pollTimer = null;
            fetchPlayState();
        }, base + jitter + backoff);
    }

    async function fetchPlayState() {
        if (document.hidden || inFlightPlay) return;
        inFlightPlay = true;
        try {
            const res = await fetch("{{ route('undercover.member.play-state', ['roomCode' => $roomCode]) }}", {
                headers: { 'Accept': 'application/json', 'X-Undercover-Token': token }
            });
            const data = await res.json().catch(() => ({}));
            if (res.status === 401 || res.status === 403) {
                if (pollTimer) clearTimeout(pollTimer);
                contentBox.hidden = true;
                errorBox.hidden = false;
                errorText.textContent = data.message || 'Access denied.';
                return;
            }
            if (!res.ok || !data.success) {
                if (res.status >= 500 || res.status === 429) {
                    consecutivePlayErrors = Math.min(5, consecutivePlayErrors + 1);
                }
                return;
            }
            consecutivePlayErrors = 0;

            if (data.game_status === 'setup' && data.lobby_url) {
                if (rejoinRematchBtn) {
                    rejoinRematchBtn.disabled = false;
                    rejoinRematchBtn.textContent = 'Rejoin Lobby Now';
                }
                window.location.href = data.lobby_url;
                return;
            }

            const isCompleted = data.current_phase === 'game_completed' || data.game_status === 'completed';
            isMatchCompleted = isCompleted;

            document.getElementById('uc-play-round-title').textContent = data.round_number > 0 ? `Round ${data.round_number}` : 'Preparing Round 1';
            document.getElementById('uc-play-phase-badge').textContent = phaseLabels[data.current_phase] || data.current_phase;
            document.getElementById('uc-my-identity-label').textContent = `Player: ${data.my_nickname}`;

            if (!isCompleted && data.phase_deadline_at && ['role_reveal_completed', 'round_clue', 'discussion', 'ready_for_next_round'].includes(data.current_phase)) {
                phaseDeadlineMs = Date.parse(data.phase_deadline_at);
            } else {
                phaseDeadlineMs = null;
                heroTimerBadge.hidden = true;
            }

            const memeBanner = document.getElementById('uc-mrmeme-banner');
            const discBanner = document.getElementById('uc-discussion-banner');
            const speakerTitle = document.getElementById('uc-current-speaker-title');
            const listEl = document.getElementById('uc-speaking-order-list');

            // Pre-game banner ONLY shown before Round 1 starts (never stuck at bottom!)
            if (data.round_number === 0 && !isCompleted) {
                pregameBanner.hidden = false;
                if (data.current_phase === 'role_reveal_completed') {
                    pregameTitle.textContent = 'All Players Confirmed!';
                    pregameDesc.textContent = 'Round 1 is starting automatically in a few seconds...';
                } else {
                    pregameTitle.textContent = 'Waiting for all players to confirm their cards...';
                    pregameDesc.textContent = 'Round 1 will start automatically once everyone has read their secret card.';
                }
            } else {
                pregameBanner.hidden = true;
            }

            discBanner.hidden = data.current_phase !== 'discussion';
            if (data.current_phase === 'discussion') {
                const discText = document.getElementById('uc-discussion-text');
                if (data.my_participation_status === 'eliminated' && data.my_is_ghost_voter) {
                    discText.textContent = 'You were eliminated as a Ghost: you may still speak during Discussion and cast your vote in the upcoming Voting phase.';
                } else if (data.my_participation_status === 'eliminated') {
                    discText.textContent = 'You have been eliminated: you cannot speak during Discussion or vote in upcoming rounds.';
                } else {
                    discText.textContent = 'Discuss the clues openly with everyone in the room. Mr. Meme may speak normally during discussion. Voting opens automatically when the timer ends.';
                }
            }

            renderVoting(isCompleted ? null : data.voting);
            renderElimination(data.elimination, data.game_number, isCompleted, data.my_nickname);
            renderVictory(data.victory, data.game_number);
            renderScoring(data.scoring);

            // Strictly hide Speaking Order when no active round or when match has completed (fixes sticky waiting card bug!)
            if (!data.round || isCompleted) {
                memeBanner.hidden = true;
                contentBox.hidden = true;
                listEl.innerHTML = '';
                return;
            }

            contentBox.hidden = false;
            memeBanner.hidden = !data.round.my_mr_meme_instruction;

            if (data.round.current_speaker_nickname) {
                speakerTitle.textContent = data.round.is_my_turn
                    ? `Your Turn (${data.round.current_speaker_nickname})!`
                    : `Current Speaker: ${data.round.current_speaker_nickname}`;
            } else {
                speakerTitle.textContent = 'All clue turns completed';
            }

            listEl.innerHTML = data.round.speaking_order.map((item, idx) => {
                const badgeClass = item.status === 'completed'
                    ? 'uc-badge--teal'
                    : (item.status === 'current' ? 'uc-badge--amber' : 'uc-badge--slate');
                const badgeText = item.status === 'completed'
                    ? 'Done'
                    : (item.status === 'current' ? 'Speaking' : 'Waiting');
                const cardClass = item.status === 'current'
                    ? 'uc-vote-card uc-vote-card--selected'
                    : (item.status === 'completed' ? 'uc-vote-card uc-vote-card--submitted' : 'uc-vote-card');
                return `
                    <div class="${cardClass}">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem;">
                            <strong>#${idx + 1} ${item.nickname}${item.is_me ? ' (You)' : ''}</strong>
                            <span class="uc-badge ${badgeClass}">${badgeText}</span>
                        </div>
                    </div>
                `;
            }).join('');
        } catch (e) {
            consecutivePlayErrors = Math.min(5, consecutivePlayErrors + 1);
        } finally {
            inFlightPlay = false;
            schedulePlayPoll();
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
            if (zeroSyncTimer) { clearTimeout(zeroSyncTimer); zeroSyncTimer = null; }
        } else {
            fetchPlayState();
        }
    });

    fetchPlayState();
});
</script>
@endsection
