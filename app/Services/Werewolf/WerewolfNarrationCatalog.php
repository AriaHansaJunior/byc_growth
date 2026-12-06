<?php

namespace App\Services\Werewolf;

use App\Models\Werewolf\WerewolfRoom;

class WerewolfNarrationCatalog
{
    public const MIN_READING_SECONDS = 5;
    public const NIGHT_PREPARATION_SECONDS = 15;
    public const DAYBREAK_PREPARATION_SECONDS = 5;
    public const RESOLUTION_TRANSITION_SECONDS = 5;
    public const DEFAULT_VOTING_SECONDS = 90;

    /**
     * Calculate adaptive reading duration in seconds from word count (minimum 5s).
     */
    public function calculateReadingSeconds(string $text, int $minSeconds = self::MIN_READING_SECONDS): int
    {
        $words = str_word_count(strip_tags($text));
        $estimated = (int) ceil($words / 2.5);

        return max($minSeconds, $estimated);
    }

    /**
     * Return structured English narration & active-role gating metadata for a phase.
     */
    public function getScene(string $phase, int $round = 1): array
    {
        return match ($phase) {
            'cupid' => [
                'phase' => 'cupid',
                'admin_label' => 'Pre-Night 1 — Cupid Phase',
                'public_title' => 'Before the First Night',
                'public_description' => 'All players, keep your eyes closed and wait quietly while initial preparations take place.',
                'active_roles' => ['cupid'],
                'private_prompt' => 'Cupid, awaken quietly. Select two different players to bind as Lovers.',
            ],
            'night_intro', 'night_1' => [
                'phase' => 'night_intro',
                'admin_label' => "Night {$round} — Night Begins",
                'public_title' => 'Night Has Fallen',
                'public_description' => 'The village falls silent. All players, close your eyes and remain still. The night is beginning.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
            'night_werewolf' => [
                'phase' => 'night_werewolf',
                'admin_label' => "Night {$round} — Werewolf Turn",
                'public_title' => 'Deep Into the Night',
                'public_description' => 'The night continues. Keep your eyes closed, remain quiet, and wait for your turn.',
                'active_roles' => ['werewolf', 'alpha_wolf'],
                'private_prompt' => 'Werewolves, awaken. Discuss silently and agree on one victim.',
            ],
            'night_alpha_wolf' => [
                'phase' => 'night_alpha_wolf',
                'admin_label' => "Night {$round} — Alpha Wolf Decision",
                'public_title' => 'The Night Stirs',
                'public_description' => 'The night continues. Keep your eyes closed, remain quiet, and wait for your turn.',
                'active_roles' => ['alpha_wolf'],
                'private_prompt' => 'Alpha Wolf, your opportunity has arrived. Decide whether to use your conversion ability.',
            ],
            'night_witch' => [
                'phase' => 'night_witch',
                'admin_label' => "Night {$round} — Witch Turn",
                'public_title' => 'Shadows linger',
                'public_description' => 'The night continues. Keep your eyes closed, remain quiet, and wait for your turn.',
                'active_roles' => ['witch'],
                'private_prompt' => 'Witch, your potions are available. Choose carefully whether to use one.',
            ],
            'night_doctor' => [
                'phase' => 'night_doctor',
                'admin_label' => "Night {$round} — Doctor Turn",
                'public_title' => 'Silence Over the Village',
                'public_description' => 'The night continues. Keep your eyes closed, remain quiet, and wait for your turn.',
                'active_roles' => ['doctor'],
                'private_prompt' => 'Doctor, choose one player to protect tonight.',
            ],
            'night_seer' => [
                'phase' => 'night_seer',
                'admin_label' => "Night {$round} — Seer Turn",
                'public_title' => 'Beneath the Moonlight',
                'public_description' => 'The night continues. Keep your eyes closed, remain quiet, and wait for your turn.',
                'active_roles' => ['seer'],
                'private_prompt' => 'Seer, choose one player to inspect.',
            ],
            'night_sorcerer' => [
                'phase' => 'night_sorcerer',
                'admin_label' => "Night {$round} — Sorcerer Turn",
                'public_title' => 'The Final Watch',
                'public_description' => 'The night continues. Keep your eyes closed, remain quiet, and wait for your turn.',
                'active_roles' => ['sorcerer'],
                'private_prompt' => 'Sorcerer, choose one player and discover whether they are the Seer.',
            ],
            'night_resolution' => [
                'phase' => 'night_resolution',
                'admin_label' => "Night {$round} — Night Resolution",
                'public_title' => 'The Night Concludes',
                'public_description' => 'Keep your eyes closed for just a moment longer as the night events settle.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
            'daybreak' => [
                'phase' => 'daybreak',
                'admin_label' => "Day {$round} — Daybreak",
                'public_title' => 'Dawn Breaks',
                'public_description' => 'The night has passed. The villagers slowly open their eyes and gather in the town square.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
            'day_discussion' => [
                'phase' => 'day_discussion',
                'admin_label' => "Day {$round} — Daytime Discussion",
                'public_title' => "Day {$round} Discussion",
                'public_description' => 'Discuss carefully. Observe the behavior of others and share your suspicions.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
            'day_voting' => [
                'phase' => 'day_voting',
                'admin_label' => "Day {$round} — Voting Phase",
                'public_title' => "Day {$round} Voting",
                'public_description' => 'It is time to vote. Choose the player you believe should be eliminated.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
            'day_resolution' => [
                'phase' => 'day_resolution',
                'admin_label' => "Day {$round} — Voting Resolution",
                'public_title' => 'Votes Are Tallied',
                'public_description' => 'Voting has closed. The village awaits the outcome before nightfall returns.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
            default => [
                'phase' => $phase,
                'admin_label' => ucwords(str_replace('_', ' ', $phase)),
                'public_title' => 'Werewolf Match',
                'public_description' => 'Follow the moderator instructions on your screen.',
                'active_roles' => [],
                'private_prompt' => null,
            ],
        };
    }

    /**
     * Compute adaptive reading, preparation, decision, and transition seconds for a phase.
     */
    public function getPhaseTiming(WerewolfRoom $room, string $phase): array
    {
        $durations = $room->phase_durations ?? [];
        $scene = $this->getScene($phase, max(1, (int) $room->current_round));
        $reading = $this->calculateReadingSeconds($scene['public_title'] . ' ' . $scene['public_description']);

        $preparation = 0;
        $decision = 0;
        $transition = 0;

        switch ($phase) {
            case 'night_intro':
            case 'night_1':
                $preparation = self::NIGHT_PREPARATION_SECONDS;
                break;

            case 'cupid':
                $decision = max(1, (int) ($durations['cupid'] ?? WerewolfRoleTemplateService::DEFAULT_DURATIONS['cupid']));
                break;

            case 'night_werewolf':
            case 'night_witch':
            case 'night_doctor':
            case 'night_seer':
            case 'night_sorcerer':
                $decision = max(1, (int) ($durations['role_turn'] ?? WerewolfRoleTemplateService::DEFAULT_DURATIONS['role_turn']));
                break;

            case 'night_alpha_wolf':
                $decision = max(1, (int) ($durations['alpha_wolf'] ?? WerewolfRoleTemplateService::DEFAULT_DURATIONS['alpha_wolf']));
                break;

            case 'night_resolution':
            case 'day_resolution':
                $transition = self::RESOLUTION_TRANSITION_SECONDS;
                break;

            case 'daybreak':
                $preparation = self::DAYBREAK_PREPARATION_SECONDS;
                break;

            case 'day_discussion':
                $decision = max(1, (int) ($durations['discussion'] ?? WerewolfRoleTemplateService::DEFAULT_DURATIONS['discussion']));
                break;

            case 'day_voting':
                $decision = max(1, (int) ($durations['voting'] ?? self::DEFAULT_VOTING_SECONDS));
                break;
        }

        $total = $decision > 0
            ? max($reading, $decision)
            : ($reading + $preparation + $transition);

        return [
            'reading_seconds' => $reading,
            'preparation_seconds' => $preparation,
            'decision_seconds' => $decision,
            'transition_seconds' => $transition,
            'total_seconds' => max(self::MIN_READING_SECONDS, $total),
        ];
    }
}
