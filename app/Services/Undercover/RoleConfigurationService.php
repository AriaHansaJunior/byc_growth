<?php

namespace App\Services\Undercover;

use Illuminate\Validation\ValidationException;

class RoleConfigurationService
{
    /**
     * Validate and normalize Base Role & Special Modifier configuration.
     *
     * @return array{
     *     total_players: int,
     *     base_roles: array{civilian: int, undercover: int, mr_white: int},
     *     modifiers: array{joy_fool: int, revenger: int, lovers_enabled: bool, ghost: int, mr_meme: int},
     *     total_modifier_slots: int
     * }
     */
    public function validateAndNormalize(array $input): array
    {
        $totalPlayers = (int) ($input['total_players'] ?? 0);
        $civilian = (int) ($input['civilian'] ?? 0);
        $undercover = (int) ($input['undercover'] ?? 0);
        $mrWhite = (int) ($input['mr_white'] ?? 0);

        $joyFool = (int) ($input['joy_fool'] ?? 0);
        $revenger = (int) ($input['revenger'] ?? 0);
        $loversEnabled = filter_var($input['lovers_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $ghost = (int) ($input['ghost'] ?? 0);
        $mrMeme = (int) ($input['mr_meme'] ?? 0);

        $errors = [];

        if ($totalPlayers < 3) {
            $errors['total_players'][] = 'Jumlah pemain minimal 3 orang.';
        }

        if ($civilian < 2) {
            $errors['civilian'][] = 'Jumlah Civilian minimal 2 orang.';
        }

        if ($undercover < 1) {
            $errors['undercover'][] = 'Jumlah Undercover minimal 1 orang.';
        }

        if ($mrWhite < 0) {
            $errors['mr_white'][] = 'Jumlah Mr. White tidak boleh negatif.';
        }

        if ($civilian + $undercover + $mrWhite !== $totalPlayers) {
            $errors['total_players'][] = 'Total Civilian + Undercover + Mr. White harus sama persis dengan jumlah pemain.';
        }

        foreach (['joy_fool' => $joyFool, 'revenger' => $revenger, 'ghost' => $ghost, 'mr_meme' => $mrMeme] as $key => $qty) {
            if ($qty < 0) {
                $errors[$key][] = 'Jumlah special modifier tidak boleh negatif.';
            }
        }

        if ($joyFool > $civilian) {
            $errors['joy_fool'][] = 'Joy Fool hanya dapat diberikan kepada Civilian dan tidak boleh melebihi jumlah Civilian.';
        }

        $civPlusUc = $civilian + $undercover;
        if ($mrMeme > $civPlusUc) {
            $errors['mr_meme'][] = 'Mr. Meme hanya dapat diberikan kepada Civilian atau Undercover.';
        }

        if ($joyFool + $mrMeme > $civPlusUc) {
            $errors['mr_meme'][] = 'Gabungan Joy Fool dan Mr. Meme tidak boleh melebihi total Civilian + Undercover.';
        }

        $loversSlots = $loversEnabled ? 2 : 0;
        $totalModifierSlots = $joyFool + $revenger + $loversSlots + $ghost + $mrMeme;

        if ($totalModifierSlots > $totalPlayers) {
            $errors['modifiers'][] = "Total slot modifier ({$totalModifierSlots}) melebihi jumlah pemain ({$totalPlayers}). Setiap pemain maksimal 1 modifier.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'total_players' => $totalPlayers,
            'base_roles' => [
                'civilian' => $civilian,
                'undercover' => $undercover,
                'mr_white' => $mrWhite,
            ],
            'modifiers' => [
                'joy_fool' => $joyFool,
                'revenger' => $revenger,
                'lovers_enabled' => $loversEnabled,
                'ghost' => $ghost,
                'mr_meme' => $mrMeme,
            ],
            'total_modifier_slots' => $totalModifierSlots,
        ];
    }

    /**
     * Advisory composition strictly matching the S0 specification table (3–12 players).
     * Returns null outside 3–12 so no unapproved formula is invented.
     *
     * @return array{civilian: int, undercover: int, mr_white: int}|null
     */
    public function recommendedComposition(int $totalPlayers): ?array
    {
        if ($totalPlayers < 3 || $totalPlayers > 12) {
            return null;
        }

        if ($totalPlayers === 3) {
            return ['civilian' => 2, 'undercover' => 1, 'mr_white' => 0];
        }

        if ($totalPlayers === 4) {
            return ['civilian' => 3, 'undercover' => 1, 'mr_white' => 0];
        }

        if ($totalPlayers <= 6) {
            return ['civilian' => $totalPlayers - 2, 'undercover' => 1, 'mr_white' => 1];
        }

        if ($totalPlayers <= 10) {
            return ['civilian' => $totalPlayers - 3, 'undercover' => 2, 'mr_white' => 1];
        }

        return [
            'civilian' => $totalPlayers - 4,
            'undercover' => 3,
            'mr_white' => 1,
        ];
    }
}
