<?php

namespace App\Services\Werewolf;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WerewolfRoleTemplateService
{
    public const MIN_PLAYERS = 7;

    public const MANDATORY_ROLES = [
        'werewolf',
        'villager',
        'seer',
        'doctor',
    ];

    public const OPTIONAL_ROLES = [
        'witch',
        'hunter',
        'cupid',
        'mayor',
        'alpha_wolf',
        'sorcerer',
        'minion',
    ];

    public const SINGLE_MAX_ROLES = [
        'witch',
        'hunter',
        'cupid',
        'alpha_wolf',
    ];

    public const GOOD_FACTION_ROLES = [
        'villager',
        'seer',
        'doctor',
        'witch',
        'hunter',
        'cupid',
        'mayor',
        'minion',
    ];

    public const EVIL_FACTION_ROLES = [
        'werewolf',
        'alpha_wolf',
        'sorcerer',
    ];

    public const DEFAULT_DURATIONS = [
        'role_turn' => 60,
        'alpha_wolf' => 60,
        'cupid' => 120,
        'discussion' => 300,
    ];

    /**
     * All 11 supported role keys in canonical order.
     */
    public function getAllRoleKeys(): array
    {
        return array_merge(self::MANDATORY_ROLES, self::OPTIONAL_ROLES);
    }

    /**
     * Generate the deterministic recommended initial role template using only the 4 mandatory roles.
     *
     * Formula:
     * - werewolf = floor(N / 4)
     * - doctor   = max(1, floor(N / 12))
     * - seer     = ceil(doctor * 1.5)
     * - villager = N - werewolf - doctor - seer
     *
     * @throws InvalidArgumentException
     */
    public function generateTemplate(int $playerCount): array
    {
        if ($playerCount < self::MIN_PLAYERS) {
            throw new InvalidArgumentException('Player count must be at least ' . self::MIN_PLAYERS . '.');
        }

        $werewolfCount = (int) floor($playerCount / 4);
        $doctorCount = (int) max(1, floor($playerCount / 12));
        $seerCount = (int) ceil($doctorCount * 1.5);
        $villagerCount = $playerCount - $werewolfCount - $doctorCount - $seerCount;

        // Defensive safety guard in case the formula is customized later
        if ($werewolfCount < 1) {
            $werewolfCount = 1;
        }
        if ($seerCount <= $doctorCount) {
            $seerCount = $doctorCount + 1;
        }
        $villagerCount = $playerCount - $werewolfCount - $doctorCount - $seerCount;
        if ($villagerCount < 1) {
            $deficit = 1 - $villagerCount;
            $reduceWerewolf = min($deficit, max(0, $werewolfCount - 1));
            $werewolfCount -= $reduceWerewolf;
            $villagerCount = $playerCount - $werewolfCount - $doctorCount - $seerCount;
        }

        $roles = [
            'werewolf' => $werewolfCount,
            'villager' => $villagerCount,
            'seer' => $seerCount,
            'doctor' => $doctorCount,
        ];

        foreach (self::OPTIONAL_ROLES as $optionalRole) {
            $roles[$optionalRole] = 0;
        }

        $factions = $this->calculateFactions($roles);

        return [
            'player_capacity' => $playerCount,
            'roles' => $roles,
            'good_count' => $factions['good'],
            'evil_count' => $factions['evil'],
            'total_allocated' => array_sum($roles),
        ];
    }

    /**
     * Calculate Good and Evil faction counts from a role distribution map.
     *
     * Note: Minion belongs to Good; Sorcerer and Alpha Wolf belong to Evil.
     */
    public function calculateFactions(array $roleDistribution): array
    {
        $good = 0;
        foreach (self::GOOD_FACTION_ROLES as $roleKey) {
            $good += max(0, (int) ($roleDistribution[$roleKey] ?? 0));
        }

        $evil = 0;
        foreach (self::EVIL_FACTION_ROLES as $roleKey) {
            $evil += max(0, (int) ($roleDistribution[$roleKey] ?? 0));
        }

        return [
            'good' => $good,
            'evil' => $evil,
        ];
    }

    /**
     * Validate and normalize a complete manual or template-based room configuration.
     *
     * @throws ValidationException
     */
    public function validateConfiguration(
        mixed $playerCapacityInput,
        array $roleCountsInput,
        array $enabledOptionalRolesInput,
        array $phaseDurationsInput
    ): array {
        $errors = [];

        // 1. Validate player capacity (positive integer >= 7, no arbitrary fixed max)
        $playerCapacity = $this->parsePositiveInteger($playerCapacityInput);
        if ($playerCapacity === null || $playerCapacity < self::MIN_PLAYERS) {
            $errors['player_capacity'][] = 'Total players must be a whole number of at least ' . self::MIN_PLAYERS . '.';
        }

        // 2. Validate enabled optional roles list
        $enabledOptionalRoles = [];
        foreach ($enabledOptionalRolesInput as $roleKey) {
            if (!is_string($roleKey) || !in_array($roleKey, self::OPTIONAL_ROLES, true)) {
                $errors['enabled_optional_roles'][] = "Invalid optional role selected: {$roleKey}.";
                continue;
            }
            if (!in_array($roleKey, $enabledOptionalRoles, true)) {
                $enabledOptionalRoles[] = $roleKey;
            }
        }

        // 3. Validate mandatory roles (each >= 1) and optional roles
        $normalizedRoles = [];
        foreach (self::MANDATORY_ROLES as $roleKey) {
            $count = $this->parseNonNegativeInteger($roleCountsInput[$roleKey] ?? null);
            if ($count === null || $count < 1) {
                $errors["roles.{$roleKey}"][] = ucwords(str_replace('_', ' ', $roleKey)) . ' must have at least 1 player.';
                $normalizedRoles[$roleKey] = 0;
            } else {
                $normalizedRoles[$roleKey] = $count;
            }
        }

        foreach (self::OPTIONAL_ROLES as $roleKey) {
            $isEnabled = in_array($roleKey, $enabledOptionalRoles, true);
            $rawCount = $roleCountsInput[$roleKey] ?? 0;
            $count = $this->parseNonNegativeInteger($rawCount);
            $label = ucwords(str_replace('_', ' ', $roleKey));

            if ($count === null) {
                $errors["roles.{$roleKey}"][] = "{$label} count must be a whole non-negative number.";
                $normalizedRoles[$roleKey] = 0;
                continue;
            }

            if (!$isEnabled) {
                if ($count > 0) {
                    $errors["roles.{$roleKey}"][] = "{$label} is not enabled, so its player count must be 0.";
                }
                $normalizedRoles[$roleKey] = 0;
                continue;
            }

            if ($count < 1) {
                $errors["roles.{$roleKey}"][] = "{$label} is enabled, so it must have at least 1 player.";
            }

            if (in_array($roleKey, self::SINGLE_MAX_ROLES, true) && $count > 1) {
                $errors["roles.{$roleKey}"][] = "{$label} is limited to at most 1 player per game.";
            }

            $normalizedRoles[$roleKey] = $count;
        }

        // 4. Seer must be strictly greater than Doctor
        if (($normalizedRoles['seer'] ?? 0) <= ($normalizedRoles['doctor'] ?? 0)) {
            $errors['roles.seer'][] = 'Seer count must be greater than Doctor count.';
        }

        // 5. Exact role allocation check
        $totalAllocated = array_sum($normalizedRoles);
        if ($playerCapacity !== null && $playerCapacity >= self::MIN_PLAYERS && $totalAllocated !== $playerCapacity) {
            $errors['role_allocation'][] = "Allocated roles ({$totalAllocated}) must match total players ({$playerCapacity}) exactly.";
        }

        // 6. Faction balance check (Good > Evil)
        $factions = $this->calculateFactions($normalizedRoles);
        if ($factions['good'] <= $factions['evil']) {
            $errors['factions'][] = "Good faction ({$factions['good']}) must be greater than Evil faction ({$factions['evil']}).";
        }

        // 7. Phase duration validation (positive integers in seconds)
        $normalizedDurations = [];
        foreach (self::DEFAULT_DURATIONS as $durationKey => $defaultSeconds) {
            $rawDuration = $phaseDurationsInput[$durationKey] ?? null;
            $parsed = $this->parsePositiveInteger($rawDuration);
            if ($parsed === null || $parsed < 1) {
                $label = ucwords(str_replace('_', ' ', $durationKey));
                $errors["phase_durations.{$durationKey}"][] = "{$label} duration must be a positive whole number of seconds.";
            } else {
                $normalizedDurations[$durationKey] = $parsed;
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'player_capacity' => $playerCapacity,
            'role_distribution' => $normalizedRoles,
            'enabled_optional_roles' => $enabledOptionalRoles,
            'phase_durations' => $normalizedDurations,
            'good_count' => $factions['good'],
            'evil_count' => $factions['evil'],
        ];
    }

    private function parsePositiveInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            $int = (int) trim($value);
            return $int > 0 ? $int : null;
        }
        return null;
    }

    private function parseNonNegativeInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }
        return null;
    }
}
