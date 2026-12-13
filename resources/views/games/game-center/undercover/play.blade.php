@extends('layouts.app')

@section('title', "Game Room {$roomCode} — UNDERCOVER")

@section('content')
<div class="uc-page uc-theme" style="max-width: 980px; margin: 0 auto; padding: 18px 0 40px;">
    <div style="display: flex; flex-direction: column; gap: 20px;">
        <section class="uc-hero-banner">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER</span>
                    <h1 class="uc-display-title" style="margin-top: 0.25rem;" id="uc-play-round-title">Round -</h1>
                    <p class="uc-body-text" style="margin-top: 0.35rem;">
                        A Social Deduction Game by BYC GROWTH • Room <span class="uc-room-code" style="font-size: 1.05rem;">{{ $roomCode }}</span>
                    </p>
                </div>
                <div style="display: flex; gap: 0.65rem; flex-wrap: wrap; align-items: center;">
                    <span class="uc-badge uc-badge--amber" id="uc-play-phase-badge">Memuat...</span>
                    <a href="{{ route('undercover.member.card', ['roomCode' => $roomCode]) }}" class="uc-btn uc-btn--secondary">Lihat Kartu Saya</a>
                </div>
            </div>
        </section>

        <div id="uc-play-error" hidden class="uc-panel" style="border-color: var(--uc-rose); background: var(--uc-rose-soft); color: #6E232B;">
            <strong id="uc-play-error-text">Sesi tidak valid.</strong>
        </div>

        {{-- Mr. Meme Private Turn Instruction (Only shown to Mr. Meme on their Clue turn) --}}
        <section id="uc-mrmeme-banner" hidden class="uc-panel" style="border-color: var(--uc-teal); background: var(--uc-teal-soft);">
            <div style="display: flex; align-items: center; gap: 0.85rem;">
                <img src="{{ asset('assets/images/undercover/modifiers/mr-meme.svg') }}" alt="Mr. Meme" width="44" height="44">
                <div>
                    <span class="uc-eyebrow">GILIRAN ANDA • MR. MEME</span>
                    <h2 class="uc-card-title" style="margin-top: 0.15rem;">Gunakan Gestur &amp; Ekspresi Saja!</h2>
                    <p class="uc-body-text" style="margin-top: 0.2rem;">
                        Anda tidak boleh berbicara selama Clue Phase. Sampaikan petunjuk kata Anda melalui gerakan tubuh atau ekspresi wajah.
                    </p>
                </div>
            </div>
        </section>

        {{-- Discussion Phase Banner --}}
        <section id="uc-discussion-banner" hidden class="uc-panel uc-panel--ivory">
            <span class="uc-eyebrow" style="color: var(--uc-indigo);">DISCUSSION PHASE</span>
            <h2 class="uc-section-title" style="margin-top: 0.25rem;">Diskusi Terbuka Sedang Berlangsung</h2>
            <p id="uc-discussion-text" class="uc-body-text" style="margin-top: 0.35rem;">
                Diskusikan petunjuk secara langsung dengan pemain lain di ruangan. Mr. Meme boleh berbicara normal selama fase diskusi. Host akan mengakhiri diskusi saat siap menuju Voting.
            </p>
        </section>

        {{-- Private Voting Panel (S9) --}}
        <section id="uc-voting-panel" hidden class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow" id="uc-voting-eyebrow">PRIVATE VOTING</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;" id="uc-voting-title">Pilih Kandidat</h2>
                </div>
                <span class="uc-badge uc-badge--amber" id="uc-voting-timer-badge">60s</span>
            </div>

            <div id="uc-voting-message" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-teal-soft); border: 1px solid var(--uc-teal-border); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <div id="uc-voting-candidates" class="uc-vote-grid"></div>
        </section>

        {{-- Private Revenger Retaliation Panel (S10) --}}
        <section id="uc-revenger-panel" hidden class="uc-panel" style="border-color: var(--uc-amber-border, #f59e0b);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">REVENGER RETALIATION • S10</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">Pilih 1 Pemain untuk Dibalas</h2>
                    <p class="uc-body-text" style="margin-top: 0.25rem;">Anda adalah Revenger yang tereliminasi. Pilih 1 pemain yang masih hidup dalam waktu 30 detik.</p>
                </div>
                <span class="uc-badge uc-badge--amber" id="uc-revenger-timer-badge">30s</span>
            </div>
            <div id="uc-revenger-message" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-teal-soft); border: 1px solid var(--uc-teal-border); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <div id="uc-revenger-targets" class="uc-vote-grid"></div>
        </section>

        {{-- Private Mr. White Guessing Panel (S11) --}}
        <section id="uc-mr-white-guess-panel" hidden class="uc-panel" style="border-color: var(--uc-indigo, #4f46e5);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER • MR. WHITE</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">Anda adalah Mr. White (Tereliminasi)</h2>
                    <p class="uc-body-text" style="margin-top: 0.25rem;">Tebak <strong>Civilian Word</strong> dalam waktu 30 detik. Jika benar, tim Mr. White langsung menang!</p>
                </div>
                <span class="uc-badge uc-badge--amber" id="uc-mr-white-timer-badge">30s</span>
            </div>
            <div id="uc-mr-white-guess-message" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-teal-soft); border: 1px solid var(--uc-teal-border); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <form id="uc-mr-white-guess-form" style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
                <input type="text" id="uc-mr-white-guess-input" maxlength="120" required placeholder="Ketik tebakan Civilian Word..." class="uc-input" style="flex: 1 1 220px; min-height: 44px; padding: 0.6rem 0.85rem; border-radius: 10px; border: 1.5px solid var(--uc-border);">
                <button type="submit" id="uc-mr-white-guess-submit" class="uc-btn uc-btn--primary">Submit Guess</button>
            </form>
        </section>

        {{-- General Guessing Status for Other Players (S11) --}}
        <section id="uc-mr-white-other-banner" hidden class="uc-panel uc-panel--ivory">
            <span class="uc-eyebrow">MR. WHITE GUESSING • S11</span>
            <h2 class="uc-section-title" style="margin-top: 0.25rem;">Mr. White Sedang Menebak Kata</h2>
            <p id="uc-mr-white-other-text" class="uc-body-text" style="margin-top: 0.35rem;">Menunggu Mr. White yang tereliminasi menyelesaikan kesempatan menebak (maksimal 30 detik).</p>
        </section>

        {{-- Final Victory / Draw Announcement (S11) --}}
        <section id="uc-victory-panel" hidden class="uc-panel" style="border-color: var(--uc-teal-border);">
            <span class="uc-eyebrow" id="uc-victory-eyebrow">GAME SELESAI • S11</span>
            <h2 class="uc-section-title" style="margin-top: 0.25rem;" id="uc-victory-title">Hasil Kemenangan</h2>
            <p class="uc-body-text" style="margin-top: 0.35rem;" id="uc-victory-condition"></p>
            <div id="uc-victory-winners" style="display: flex; gap: 0.45rem; flex-wrap: wrap; margin-top: 0.75rem;"></div>
        </section>

        {{-- Final Scoreboard & Room Leaderboard (S12) --}}
        <section id="uc-scoring-panel" hidden class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.85rem;">
                <div>
                    <span class="uc-eyebrow">BYC GROWTH • UNDERCOVER • SCOREBOARD</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;">Skor Game &amp; Room Leaderboard</h2>
                </div>
                <span class="uc-badge uc-badge--indigo" id="uc-my-total-score-badge">Skor Kumulatif: 0</span>
            </div>
            <div id="uc-scoring-notice" hidden style="margin-bottom: 0.85rem; padding: 0.75rem 1rem; border-radius: 10px; background: var(--uc-amber-soft, #fef3c7); border: 1px solid var(--uc-amber-border, #f59e0b); color: var(--uc-navy-midnight); font-size: 0.9rem;"></div>
            <div id="uc-my-award-summary" style="margin-bottom: 1rem;"></div>
            <div id="uc-game-awards-list" style="margin-bottom: 1rem;"></div>
            <h3 class="uc-section-title" style="font-size: 1rem; margin-bottom: 0.5rem;">Room Leaderboard</h3>
            <div id="uc-room-leaderboard-list" style="overflow-x: auto;"></div>
        </section>

        {{-- Public Elimination & Role Reveal Panel (S10) --}}
        <section id="uc-elimination-reveal-panel" hidden class="uc-panel">
            <div style="margin-bottom: 0.85rem;">
                <span class="uc-eyebrow">PUBLIC ROLE REVEAL • S10</span>
                <h2 class="uc-section-title" style="margin-top: 0.2rem;">Pemain Tereliminasi</h2>
            </div>
            <div id="uc-elimination-list" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.75rem;"></div>
        </section>

        {{-- Speaking Order & Current Speaker --}}
        <section id="uc-play-content" class="uc-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <span class="uc-eyebrow">SPEAKING ORDER</span>
                    <h2 class="uc-section-title" style="margin-top: 0.2rem;" id="uc-current-speaker-title">Menunggu Round...</h2>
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
    let pollTimer = null;

    if (!token) {
        contentBox.hidden = true;
        errorBox.hidden = false;
        errorText.textContent = 'Token perangkat tidak ditemukan.';
        return;
    }

    const phaseLabels = {
        role_reveal_completed: 'Siap Memulai Round 1',
        round_clue: 'Clue Phase',
        clue_completed: 'Clue Selesai • Menunggu Diskusi',
        discussion: 'Discussion Phase',
        ready_for_voting: 'Diskusi Selesai • Menunggu Voting',
        voting: 'Private Voting (Attempt 1)',
        revote: 'Revote Seri (Attempt 2)',
        ready_for_elimination: 'Kandidat Terpilih • Menunggu Eliminasi',
        elimination_cascade: 'Cascade Eliminasi (Revenger)',
        ready_for_victory_check: 'Eliminasi Selesai • Menunggu Evaluasi',
        mr_white_guessing: 'Mr. White Guessing (30s)',
        game_completed: 'Game Selesai',
        ready_for_next_round: 'Selesai Tanpa Eliminasi'
    };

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
            msgBox.textContent = data.message || 'Gagal mengirim tebakan.';
        }
    });

    function renderVictory(victory) {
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
                    otherText.textContent = 'Tebakan Anda salah. Menunggu proses evaluasi berikutnya.';
                } else if (victory.my_guess_status === 'timed_out') {
                    otherText.textContent = 'Waktu menebak Anda habis. Menunggu proses evaluasi berikutnya.';
                } else {
                    otherText.textContent = 'Menunggu Mr. White yang tereliminasi menyelesaikan kesempatan menebak (maksimal 30 detik).';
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
        if (result.is_draw) {
            vicTitle.textContent = 'Hasil: DRAW (Seri)';
            vicWinners.innerHTML = '<span class="uc-badge uc-badge--slate">Tidak ada tim pemenang</span>';
        } else {
            const label = (result.winning_factions || []).map(f => factionNames[f] || f).join(' + ');
            vicTitle.textContent = `Pemenang: ${label}`;
            vicWinners.innerHTML = (result.winner_nicknames || []).map(nick => `<span class="uc-badge uc-badge--teal">${nick}</span>`).join('');
        }
        vicCond.textContent = result.winning_condition || '';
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
        myBadge.textContent = `Skor Kumulatif: ${myRoomScore}`;

        if (scoring.scoring_status === 'pending_rule_uc_oq_06') {
            notice.hidden = false;
            notice.textContent = scoring.specification_gap || 'Skor Third Faction Lovers menunggu keputusan aturan UC-OQ-06.';
        } else if (scoring.scoring_status === 'pending_finalization') {
            notice.hidden = false;
            notice.textContent = 'Menunggu Host memfinalisasi skor Game ini.';
        } else {
            notice.hidden = true;
        }

        if (scoring.my_award) {
            myAwardEl.innerHTML = `
                <div class="uc-panel uc-panel--ivory">
                    <strong>Skor Anda pada Game Ini: +${scoring.my_award.total_points} poin</strong>
                    <span class="uc-caption" style="margin-left: 0.5rem;">(Base: +${scoring.my_award.base_points}, Joy Fool Bonus: +${scoring.my_award.joy_fool_bonus})</span>
                </div>
            `;
        } else {
            myAwardEl.innerHTML = '';
        }

        const awards = Array.isArray(scoring.game_awards) ? scoring.game_awards : [];
        if (awards.length > 0) {
            awardsEl.innerHTML = `
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                    <thead>
                        <tr style="border-bottom: 1.5px solid var(--uc-border);">
                            <th style="padding: 0.45rem;">Pemain</th>
                            <th style="padding: 0.45rem;">Role</th>
                            <th style="padding: 0.45rem;">Base</th>
                            <th style="padding: 0.45rem;">Joy Fool</th>
                            <th style="padding: 0.45rem;">Total</th>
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
            `;
        } else {
            awardsEl.innerHTML = '';
        }

        const lb = Array.isArray(scoring.leaderboard) ? scoring.leaderboard : [];
        if (lb.length > 0) {
            lbEl.innerHTML = `
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                    <thead>
                        <tr style="border-bottom: 1.5px solid var(--uc-border);">
                            <th style="padding: 0.45rem;">Rank</th>
                            <th style="padding: 0.45rem;">Pemain</th>
                            <th style="padding: 0.45rem;">Total Skor</th>
                            <th style="padding: 0.45rem;">Main</th>
                            <th style="padding: 0.45rem;">Menang</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${lb.map(r => `
                            <tr style="border-bottom: 1px solid var(--uc-border);">
                                <td style="padding: 0.45rem;">#${r.rank}</td>
                                <td style="padding: 0.45rem;"><strong>${r.nickname}</strong></td>
                                <td style="padding: 0.45rem;"><strong>${r.total_score}</strong></td>
                                <td style="padding: 0.45rem;">${r.games_played}</td>
                                <td style="padding: 0.45rem;">${r.games_won}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        } else {
            lbEl.innerHTML = '<p class="uc-caption">Belum ada skor pada Room ini.</p>';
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
            msgBox.textContent = data.message || 'Gagal mengirim suara.';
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
            msgBox.textContent = data.message || 'Gagal memilih target Revenger.';
        }
    }

    function renderElimination(elimination) {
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
                btn.innerHTML = `<strong>${t.nickname}</strong><span class="uc-caption">Pilih target balasan</span>`;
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
            direct_vote: 'Direct Vote',
            lovers_chain: 'Lovers Chain',
            revenger_chain: 'Revenger Chain'
        };
        const roleLabels = {
            civilian: 'Civilian',
            undercover: 'Undercover',
            mr_white: 'Mr. White'
        };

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
            eyebrow.textContent = `HASIL VOTING • ATTEMPT ${voting.attempt_number}`;
            timerBadge.textContent = 'Ditutup';
            timerBadge.className = 'uc-badge uc-badge--slate';
            msgBox.hidden = false;
            if (voting.outcome === 'selected') {
                title.textContent = `Kandidat Terpilih: ${voting.selected_nickname}`;
                msgBox.textContent = `Voting selesai (${voting.abstain_count} abstain). Menunggu proses eliminasi Host.`;
            } else {
                title.textContent = 'Tidak Ada Eliminasi';
                msgBox.textContent = `Voting selesai tanpa eliminasi (${voting.abstain_count} abstain).`;
            }
            return;
        }

        eyebrow.textContent = voting.is_revote ? 'REVOTE (ATTEMPT 2 — KANDIDAT SERI)' : 'FIRST VOTE (ATTEMPT 1)';
        title.textContent = voting.is_revote ? 'Pilih Salah Satu Kandidat Seri' : 'Pilih Kandidat Secara Privat';
        timerBadge.textContent = `${voting.seconds_remaining}s`;
        timerBadge.className = 'uc-badge uc-badge--amber';

        if (!voting.is_eligible_voter) {
            msgBox.hidden = false;
            msgBox.textContent = 'Anda tidak memiliki hak suara pada voting ini.';
            return;
        }

        if (voting.has_voted) {
            msgBox.hidden = false;
            msgBox.textContent = `Suara Anda telah terkirim (${voting.my_target_nickname}) dan tidak dapat diubah.`;
            return;
        }

        msgBox.hidden = true;
        voting.candidates.forEach(c => {
            if (c.is_self) return;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'uc-vote-card uc-vote-card--eligible ' + (voting.is_revote ? 'uc-vote-card--revote' : '');
            btn.innerHTML = `<strong>${c.nickname}</strong><span class="uc-caption">Klik untuk memilih</span>`;
            btn.addEventListener('click', () => submitVote(c.participant_id));
            grid.appendChild(btn);
        });
    }

    async function fetchPlayState() {
        if (document.hidden) return;
        try {
            const res = await fetch("{{ route('undercover.member.play-state', ['roomCode' => $roomCode]) }}", {
                headers: { 'Accept': 'application/json', 'X-Undercover-Token': token }
            });
            const data = await res.json();
            if (res.status === 401 || res.status === 403) {
                if (pollTimer) clearInterval(pollTimer);
                contentBox.hidden = true;
                errorBox.hidden = false;
                errorText.textContent = data.message || 'Akses ditolak.';
                return;
            }
            if (!res.ok || !data.success) return;

            document.getElementById('uc-play-round-title').textContent = data.round_number > 0 ? `Round ${data.round_number}` : 'Persiapan Round';
            document.getElementById('uc-play-phase-badge').textContent = phaseLabels[data.current_phase] || data.current_phase;
            document.getElementById('uc-my-identity-label').textContent = `Pemain: ${data.my_nickname}`;

            const memeBanner = document.getElementById('uc-mrmeme-banner');
            const discBanner = document.getElementById('uc-discussion-banner');
            const speakerTitle = document.getElementById('uc-current-speaker-title');
            const listEl = document.getElementById('uc-speaking-order-list');

            discBanner.hidden = data.current_phase !== 'discussion';
            if (data.current_phase === 'discussion') {
                const discText = document.getElementById('uc-discussion-text');
                if (data.my_participation_status === 'eliminated' && data.my_is_ghost_voter) {
                    discText.textContent = 'Anda telah tereliminasi sebagai Ghost: Anda tetap boleh berbicara dalam Discussion dan memberikan suara pada Voting berikutnya.';
                } else if (data.my_participation_status === 'eliminated') {
                    discText.textContent = 'Anda telah tereliminasi (non-Ghost): Anda tidak dapat berbicara dalam Discussion maupun memberikan suara pada Voting berikutnya.';
                } else {
                    discText.textContent = 'Diskusikan petunjuk secara langsung dengan pemain lain di ruangan. Mr. Meme boleh berbicara normal selama fase diskusi. Host akan mengakhiri diskusi saat siap menuju Voting.';
                }
            }
            renderVoting(data.voting);
            renderElimination(data.elimination);
            renderVictory(data.victory);
            renderScoring(data.scoring);

            if (!data.round) {
                memeBanner.hidden = true;
                speakerTitle.textContent = 'Menunggu Host memulai Round...';
                listEl.innerHTML = '';
                return;
            }

            memeBanner.hidden = !data.round.my_mr_meme_instruction;

            if (data.round.current_speaker_nickname) {
                speakerTitle.textContent = data.round.is_my_turn
                    ? `Giliran Anda (${data.round.current_speaker_nickname})!`
                    : `Pembicara Saat Ini: ${data.round.current_speaker_nickname}`;
            } else {
                speakerTitle.textContent = 'Semua giliran clue telah selesai';
            }

            listEl.innerHTML = data.round.speaking_order.map((item, idx) => {
                const badgeClass = item.status === 'completed'
                    ? 'uc-badge--teal'
                    : (item.status === 'current' ? 'uc-badge--amber' : 'uc-badge--slate');
                const badgeText = item.status === 'completed'
                    ? 'Selesai'
                    : (item.status === 'current' ? 'Berbicara' : 'Menunggu');
                const cardClass = item.status === 'current'
                    ? 'uc-vote-card uc-vote-card--selected'
                    : (item.status === 'completed' ? 'uc-vote-card uc-vote-card--submitted' : 'uc-vote-card');
                return `
                    <div class="${cardClass}">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem;">
                            <strong>#${idx + 1} ${item.nickname}${item.is_me ? ' (Kamu)' : ''}</strong>
                            <span class="uc-badge ${badgeClass}">${badgeText}</span>
                        </div>
                    </div>
                `;
            }).join('');
        } catch (e) {}
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) fetchPlayState();
    });

    fetchPlayState();
    pollTimer = setInterval(fetchPlayState, {{ $pollIntervalSeconds * 1000 }});
});
</script>
@endsection
