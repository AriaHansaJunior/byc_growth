<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_eliminations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('round_id')->constrained('undercover_rounds')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('undercover_game_participants')->cascadeOnDelete();
            $table->string('elimination_cause', 32);
            $table->foreignId('triggered_by_participant_id')->nullable()->constrained('undercover_game_participants')->nullOnDelete();
            $table->foreignId('source_action_id')->nullable()->constrained('undercover_actions')->nullOnDelete();
            $table->unsignedSmallInteger('elimination_sequence')->default(1);
            $table->boolean('is_direct_vote_elimination')->default(false);
            $table->boolean('joy_fool_bonus_eligible')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_id', 'participant_id'], 'uc_elim_game_part_uq');
            $table->index(['game_id', 'round_id', 'elimination_sequence'], 'uc_elim_seq_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_eliminations');
    }
};
