<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_room_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('undercover_rooms')->cascadeOnDelete();
            $table->foreignId('room_player_id')->constrained('undercover_room_players')->cascadeOnDelete();
            $table->integer('total_score')->default(0);
            $table->unsignedInteger('games_played')->default(0);
            $table->unsignedInteger('games_won')->default(0);
            $table->unsignedInteger('joy_fool_bonus_total')->default(0);
            $table->timestamps();

            $table->unique(['room_id', 'room_player_id'], 'uc_rs_room_player_uq');
            $table->index(['room_id', 'total_score'], 'uc_rs_leaderboard_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_room_scores');
    }
};
