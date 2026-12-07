<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('round_id')->constrained('undercover_rounds')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->foreignId('voter_participant_id')->constrained('undercover_game_participants')->cascadeOnDelete();
            $table->foreignId('target_participant_id')->nullable()->constrained('undercover_game_participants')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['round_id', 'attempt_number', 'voter_participant_id'], 'uc_votes_round_att_voter_uq');
            $table->index(['round_id', 'attempt_number', 'target_participant_id'], 'uc_votes_tally_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_votes');
    }
};
