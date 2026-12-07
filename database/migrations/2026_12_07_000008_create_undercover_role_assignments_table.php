<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('game_participant_id')->constrained('undercover_game_participants')->cascadeOnDelete();
            $table->string('base_role', 24);
            $table->string('special_role', 24)->nullable();
            $table->string('assigned_word', 100)->nullable();
            $table->json('original_assignment')->nullable();
            $table->timestamps();

            $table->unique('game_participant_id', 'uc_ra_participant_uq');
            $table->unique(['game_id', 'game_participant_id'], 'uc_ra_game_part_uq');
            $table->index(['game_id', 'base_role'], 'uc_ra_game_role_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_role_assignments');
    }
};
