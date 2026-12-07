<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_lovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('first_participant_id')->constrained('undercover_game_participants')->cascadeOnDelete();
            $table->foreignId('second_participant_id')->constrained('undercover_game_participants')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique('game_id', 'uc_lovers_game_uq');
            $table->unique(['game_id', 'first_participant_id'], 'uc_lovers_first_uq');
            $table->unique(['game_id', 'second_participant_id'], 'uc_lovers_second_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_lovers');
    }
};
