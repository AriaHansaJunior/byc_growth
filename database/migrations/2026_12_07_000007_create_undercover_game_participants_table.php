<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_game_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('room_player_id')->constrained('undercover_room_players')->cascadeOnDelete();
            $table->string('nickname_snapshot', 60);
            $table->string('participation_status', 20)->default('alive');
            $table->timestamp('eliminated_at')->nullable();
            $table->string('elimination_cause', 32)->nullable();
            $table->unsignedSmallInteger('elimination_round')->nullable();
            $table->boolean('is_ghost_voter')->default(false);
            $table->timestamps();

            $table->unique(['game_id', 'room_player_id'], 'uc_gp_game_player_uq');
            $table->index(['game_id', 'participation_status'], 'uc_gp_game_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_game_participants');
    }
};
