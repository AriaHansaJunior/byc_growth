<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clean up partial index if a previous failed run created it
        $hasIndex = collect(DB::select("SHOW INDEX FROM undercover_game_participants WHERE Key_name = 'uc_gp_game_id_id_uq'"))->isNotEmpty();
        if ($hasIndex) {
            Schema::table('undercover_game_participants', function ($table) {
                $table->dropUnique('uc_gp_game_id_id_uq');
            });
        }

        // Database-level enforcement for self-voting prohibition (INSERT & UPDATE)
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_votes_no_self_vote_ins');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_votes_no_self_vote_upd');

        DB::unprepared("
            CREATE TRIGGER trg_uc_votes_no_self_vote_ins
            BEFORE INSERT ON undercover_votes
            FOR EACH ROW
            BEGIN
                IF NEW.target_participant_id IS NOT NULL AND NEW.voter_participant_id = NEW.target_participant_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Self-voting is not allowed.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_uc_votes_no_self_vote_upd
            BEFORE UPDATE ON undercover_votes
            FOR EACH ROW
            BEGIN
                IF NEW.target_participant_id IS NOT NULL AND NEW.voter_participant_id = NEW.target_participant_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Self-voting is not allowed.';
                END IF;
            END
        ");

        // Database-level enforcement for Lovers: distinct participants & same game_id (INSERT & UPDATE)
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_lovers_validate_ins');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_lovers_validate_upd');

        DB::unprepared("
            CREATE TRIGGER trg_uc_lovers_validate_ins
            BEFORE INSERT ON undercover_lovers
            FOR EACH ROW
            BEGIN
                DECLARE first_game_id BIGINT UNSIGNED;
                DECLARE second_game_id BIGINT UNSIGNED;

                IF NEW.first_participant_id = NEW.second_participant_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Lovers must be two different participants.';
                END IF;

                SELECT game_id INTO first_game_id FROM undercover_game_participants WHERE id = NEW.first_participant_id LIMIT 1;
                SELECT game_id INTO second_game_id FROM undercover_game_participants WHERE id = NEW.second_participant_id LIMIT 1;

                IF first_game_id IS NULL OR second_game_id IS NULL OR first_game_id <> NEW.game_id OR second_game_id <> NEW.game_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Both Lovers participants must belong to the same game.';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_uc_lovers_validate_upd
            BEFORE UPDATE ON undercover_lovers
            FOR EACH ROW
            BEGIN
                DECLARE first_game_id BIGINT UNSIGNED;
                DECLARE second_game_id BIGINT UNSIGNED;

                IF NEW.first_participant_id = NEW.second_participant_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Lovers must be two different participants.';
                END IF;

                SELECT game_id INTO first_game_id FROM undercover_game_participants WHERE id = NEW.first_participant_id LIMIT 1;
                SELECT game_id INTO second_game_id FROM undercover_game_participants WHERE id = NEW.second_participant_id LIMIT 1;

                IF first_game_id IS NULL OR second_game_id IS NULL OR first_game_id <> NEW.game_id OR second_game_id <> NEW.game_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Both Lovers participants must belong to the same game.';
                END IF;
            END
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_votes_no_self_vote_ins');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_votes_no_self_vote_upd');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_lovers_validate_ins');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_uc_lovers_validate_upd');
    }
};
