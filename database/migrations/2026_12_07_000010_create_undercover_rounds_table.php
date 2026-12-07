<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->unsignedSmallInteger('round_number');
            $table->string('status', 24)->default('active');
            $table->string('current_phase', 32)->default('clues');
            $table->json('speaking_order');
            $table->foreignId('current_speaker_id')->nullable()->constrained('undercover_game_participants')->nullOnDelete();
            $table->unsignedSmallInteger('voting_attempt')->default(1);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['game_id', 'round_number'], 'uc_rounds_game_num_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_rounds');
    }
};
