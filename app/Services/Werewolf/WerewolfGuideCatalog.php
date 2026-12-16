<?php

namespace App\Services\Werewolf;

class WerewolfGuideCatalog
{
    /**
     * Authoritative catalog of all 11 Werewolf roles (4 Core + 7 Optional).
     */
    public function getRoles(): array
    {
        return [
            [
                'key' => 'werewolf',
                'name' => 'Werewolf',
                'category' => 'Core Role',
                'is_core' => true,
                'faction' => 'Evil',
                'description' => 'A member of the hidden Werewolf faction who works with fellow Werewolves to eliminate one player each night.',
                'abilities' => [
                    'Participates in nighttime victim selection.',
                    'Discusses the intended victim offline with other Werewolves.',
                    'Each Werewolf submits their selected target through their own device.',
                    'The group must agree on one final target.',
                ],
                'limitations' => [
                    'Cannot target themselves or fellow Werewolves.',
                    'Voting is repeated if the result is tied.',
                    'May accidentally target Sorcerer or Minion because their identities are hidden.',
                ],
            ],
            [
                'key' => 'villager',
                'name' => 'Villager',
                'category' => 'Core Role',
                'is_core' => true,
                'faction' => 'Good',
                'description' => 'An ordinary member of the village who must identify and eliminate the Werewolves through discussion and daytime voting.',
                'abilities' => [
                    'Participates in daytime discussion.',
                    'Votes to eliminate one suspected player.',
                ],
                'limitations' => [
                    'Has no special nighttime action.',
                ],
            ],
            [
                'key' => 'seer',
                'name' => 'Seer',
                'category' => 'Core Role',
                'is_core' => true,
                'faction' => 'Good',
                'description' => 'A special village role capable of discovering whether another player belongs to the Werewolf faction.',
                'abilities' => [
                    'Inspects one player per night.',
                    'Receives only two possible results: Werewolf or Not a Werewolf.',
                    'Alpha Wolf is detected as Werewolf.',
                    'Minion and Sorcerer are detected as Not a Werewolf.',
                ],
                'limitations' => [
                    'Cannot inspect the same player twice.',
                    'Alpha-converted players are detected according to their conversion status at the time of inspection.',
                    'If no eligible target is selected before timeout, the system randomly selects an uninspected eligible player.',
                ],
            ],
            [
                'key' => 'doctor',
                'name' => 'Doctor',
                'category' => 'Core Role',
                'is_core' => true,
                'faction' => 'Good',
                'description' => 'A protector who prevents one selected player from being killed by a nighttime Werewolf attack.',
                'abilities' => [
                    'Protects exactly one player per night.',
                    'May protect themselves.',
                    'May protect the same player on consecutive nights.',
                ],
                'limitations' => [
                    'Multiple Doctors must agree on one protected target.',
                    'If no valid selection is made before timeout, the system selects a random target.',
                ],
            ],
            [
                'key' => 'witch',
                'name' => 'Witch',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Good',
                'description' => 'A village member possessing two one-time potions who acts after the Werewolves and can see tonight\'s attack target before deciding.',
                'abilities' => [
                    'Acts after the Werewolves choose their victim and sees who is attacked tonight (while Heal Potion is unused).',
                    'Heal Potion: one use per game; saves the Werewolf-attacked living player during the same night.',
                    'Death Potion: one use per game; eliminates another living player.',
                ],
                'limitations' => [
                    'Each Witch has 1 Heal Potion and 1 Death Potion for the entire match, permanently consumed after use.',
                    'Cannot use both potions during the same night.',
                    'May use Heal Potion to save themselves if attacked that night, but cannot revive an already eliminated player or use Death Potion on themselves.',
                    'Death Potion bypasses Doctor protection; if eliminated for any reason while Death Potion remains unused, the Witch may use it before final elimination.',
                ],
            ],
            [
                'key' => 'hunter',
                'name' => 'Hunter',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Good',
                'description' => 'A dangerous village member who can take another player down when eliminated.',
                'abilities' => [
                    'Can eliminate one other player upon death.',
                    'Applies regardless of the cause of elimination (Werewolf, Day vote, Witch poison, or Lovers chain).',
                ],
                'limitations' => [
                    'If multiple Hunters are eliminated in the same phase, each fires their final shot in turn.',
                    'If the selected target is a Lover, the partner is also eliminated.',
                    'Retaliation resolves before the final winner is determined.',
                ],
            ],
            [
                'key' => 'cupid',
                'name' => 'Cupid',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Good',
                'description' => 'A mysterious character who permanently belongs to the Good faction and binds two other players as Lovers.',
                'abilities' => [
                    'Acts before Night 1 (default 2-minute window; random 2 non-Cupid players on timeout).',
                    'Selects two different other players as Lovers (Cupid cannot select themselves).',
                    'Lovers receive a private notification knowing only each other\'s nicknames, not their roles or factions.',
                ],
                'limitations' => [
                    'Cupid always remains in the Good faction; with multiple Cupids, each binds one distinct pair of unpaired players.',
                    'Good + Good Lovers remain Good; Evil + Evil Lovers remain Evil.',
                    'Good + Evil Lovers form the independent Third Faction (Lovers), retain original roles/abilities, and win only as the final two living players.',
                    'If either Lover is eliminated for any reason, the other is eliminated as well (Cupid is not linked).',
                ],
            ],
            [
                'key' => 'mayor',
                'name' => 'Mayor',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Good',
                'description' => 'A hidden village leader whose influence can change the result of daytime voting.',
                'abilities' => [
                    'While hidden, their vote counts as two.',
                    'After publicly claiming the Mayor identity, their vote counts as four (announced to all players).',
                ],
                'limitations' => [
                    'The public claim is optional and can only be used once.',
                    'The system never automatically exposes the Mayor\'s identity.',
                ],
            ],
            [
                'key' => 'alpha_wolf',
                'name' => 'Alpha Wolf',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Evil',
                'description' => 'A powerful Werewolf capable of secretly converting a selected victim into another member of the Werewolf faction.',
                'abilities' => [
                    'Once per game, may convert the selected nighttime victim instead of eliminating them (60-second decision window).',
                    'Converted player remains alive, keeps their original role identity, and joins the Evil faction & Werewolf decisions.',
                    'Converted player gets a private infection notice; existing Werewolves are notified of the new member.',
                ],
                'limitations' => [
                    'Each Alpha Wolf has a one-time conversion; at most one conversion can happen per night.',
                    'If no decision is submitted within 60 seconds, conversion is skipped.',
                    'Good faction receives no conversion notice; public narration reports nobody died that night.',
                    'Conversion increases the Evil faction count; Seer result depends on inspection timing.',
                ],
            ],
            [
                'key' => 'sorcerer',
                'name' => 'Sorcerer',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Evil',
                'description' => 'A mysterious character who secretly searches for the Seer while remaining unknown to the Werewolves.',
                'abilities' => [
                    'Acts during the nighttime Sorcerer turn (after Seer).',
                    'Selects one player to guess whether they are the Seer and learns if the guess is correct.',
                ],
                'limitations' => [
                    'Cannot inspect the same player twice (random uninspected fallback on timeout).',
                    'Does not participate in Werewolf victim selection and is unknown to Werewolves.',
                    'Can be eliminated by Werewolves; Seer detects Sorcerer as Not a Werewolf.',
                ],
            ],
            [
                'key' => 'minion',
                'name' => 'Minion',
                'category' => 'Optional Role',
                'is_core' => false,
                'faction' => 'Good',
                'description' => 'An ordinary-looking villager who secretly knows the Werewolves and helps shield them from suspicion, while still counted as Good Faction.',
                'abilities' => [
                    'Immediately after receiving the Minion role, privately receives the nicknames of all Werewolves.',
                    'Uses this knowledge during daytime discussion to deflect suspicion away from the Werewolves and onto villagers.',
                ],
                'limitations' => [
                    'Still counted as a Good faction member and can be eliminated like an ordinary villager.',
                    'Werewolves do not know the Minion\'s identity, and Minion does not join night hunts.',
                    'Seer detects Minion as Not a Werewolf; Minion loses if the Werewolf faction wins.',
                ],
            ],
        ];
    }

    /**
     * Structured 12-section How to Play lifecycle guide.
     */
    public function getHowToPlaySteps(): array
    {
        return [
            [
                'number' => '01',
                'title' => 'Game Overview',
                'summary' => 'Werewolf is a real-life social deduction party game moderated automatically by the system. Players gather together physically while using their own devices for secret roles, night actions, and daytime votes.',
                'points' => [
                    'Admin acts as the non-playing Automated Moderator.',
                    'Two competing factions: Good (Villagers & allies) vs Evil (Werewolves, Alpha Wolf, Sorcerer).',
                    'Minimum 5 players per room; no BYC account login required.',
                ],
            ],
            [
                'number' => '02',
                'title' => 'Joining a Room',
                'summary' => 'Admin creates a custom room and shares the unique 6-digit room code with participants.',
                'points' => [
                    'Open Werewolf on your device, enter the 6-digit code, and choose a unique room nickname.',
                    'No account login is needed; your device token reconnects you automatically if disconnected.',
                    'Players wait in the lobby until the Admin starts the match. Late joiners after start enter as Spectators.',
                ],
            ],
            [
                'number' => '03',
                'title' => 'Role Reveal',
                'summary' => 'When the Admin starts the game, roles are randomly distributed and sent privately to each device.',
                'points' => [
                    'Tap to reveal your private role card, then confirm that you have read it.',
                    'You can hide and reopen your own card privately anytime; nobody can view another player\'s role.',
                    'If Minion is in play, Minion privately learns all Werewolf nicknames immediately after reveal.',
                ],
            ],
            [
                'number' => '04',
                'title' => 'Cupid Phase',
                'summary' => 'Runs once before Night 1 only when the optional Cupid role is enabled.',
                'points' => [
                    'All players close their eyes while Cupid selects two other players as Lovers (2-minute default window; random pairing on timeout).',
                    'Cupid cannot select themselves and always remains in the Good faction.',
                    'Lovers receive a private notice showing only each other\'s nicknames—not their roles or factions.',
                    'Good + Evil Lovers form the independent Third Faction while keeping their original roles and abilities.',
                ],
            ],
            [
                'number' => '05',
                'title' => 'Night Phase',
                'summary' => 'Night falls over the village. Every device displays the same general Night narration.',
                'points' => [
                    'All players physically close their eyes when instructed.',
                    'Only the currently active role sees private action controls on their device.',
                    'Inactive players remain on an identical neutral waiting screen to prevent peeking.',
                ],
            ],
            [
                'number' => '06',
                'title' => 'Nighttime Role Actions',
                'summary' => 'The system wakes roles in a strict sequence (default 60s per turn):',
                'points' => [
                    '1. Werewolves choose 1 victim together -> 2. Alpha Wolf decides whether to convert.',
                    '3. Witch may use Heal or Death -> 4. Doctor protects 1 player.',
                    '5. Seer inspects 1 player -> 6. Sorcerer guesses if 1 player is the Seer.',
                ],
            ],
            [
                'number' => '07',
                'title' => 'Daybreak',
                'summary' => 'Day has come. All players open their eyes as the system announces the public night outcome.',
                'points' => [
                    'Exact roles of eliminated players are never revealed publicly.',
                    'Alpha Wolf conversions are never announced to the Good faction—narration reports nobody died.',
                    'A quiet night without deaths does not necessarily mean nothing happened.',
                ],
            ],
            [
                'number' => '08',
                'title' => 'Discussion',
                'summary' => 'Discuss carefully. Observe every player\'s behavior and share your suspicions.',
                'points' => [
                    'Discussion happens face-to-face in real life (default duration: 5 minutes).',
                    'The Admin Moderator may shorten discussion and move directly to voting.',
                    'No role-specific discussion screens appear during this phase.',
                ],
            ],
            [
                'number' => '09',
                'title' => 'Voting',
                'summary' => 'Every living player submits one secret vote on their own device to eliminate a suspect.',
                'points' => [
                    'Voter identities are strictly secret; nobody sees who voted for whom.',
                    'Mayor votes carry weight: 2 votes while hidden, or 3 votes after a one-time public claim.',
                    'Results display nicknames and weighted totals sorted highest to lowest. Ties trigger a revote.',
                ],
            ],
            [
                'number' => '10',
                'title' => 'Elimination',
                'summary' => 'The eliminated player\'s nickname is marked as eliminated while their original role stays secret.',
                'points' => [
                    'Eliminated players cannot vote or perform actions, and may remain as Spectators.',
                    'Special abilities like Hunter retaliation, Witch final-potion trigger, or Lovers chain deaths resolve cleanly.',
                ],
            ],
            [
                'number' => '11',
                'title' => 'Winning Conditions',
                'summary' => 'Checked automatically after all eliminations, conversions, and special abilities resolve.',
                'points' => [
                    'Third Faction (Lovers) Wins: Cross-faction Lovers win if they are the exact final two living players.',
                    'Good Faction Wins: All Evil faction members are eliminated (Cupid always wins with Good).',
                    'Evil Faction Wins: Evil faction count becomes equal to or greater than Good faction count.',
                    'Good includes Villager, Seer, Doctor, Witch, Hunter, Cupid, Mayor, and Minion (note: Minion loses if Werewolves win).',
                ],
            ],
            [
                'number' => '12',
                'title' => 'Game History & Final Results',
                'summary' => 'Once a match concludes, the Final Result screen reveals the full story of the game.',
                'points' => [
                    'Displays winning faction, all player nicknames, original roles, elimination history, Day/Night chronology, and abilities used.',
                    'No scores or Team A / Team B points are used.',
                    'The 5 most recent completed games are retained for Admin review.',
                ],
            ],
        ];
    }
}
