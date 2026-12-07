<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_game_score_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('game_participant_id')->constrained('undercover_game_participants')->cascadeOnDelete();
            $table->foreignId('room_player_id')->constrained('undercover_room_players')->cascadeOnDelete();
            $table->integer('base_points')->default(0);
            $table->integer('joy_fool_bonus')->default(0);
            $table->integer('total_points')->default(0);
            $table->string('result_type', 32);
            $table->timestamp('awarded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_id', 'game_participant_id'], 'uc_gsa_game_part_uq');
            $table->index(['room_player_id', 'awarded_at'], 'uc_gsa_player_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_game_score_awards');
    }
};
