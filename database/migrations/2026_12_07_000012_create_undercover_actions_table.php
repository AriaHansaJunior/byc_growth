<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('round_id')->nullable()->constrained('undercover_rounds')->nullOnDelete();
            $table->foreignId('actor_participant_id')->nullable()->constrained('undercover_game_participants')->nullOnDelete();
            $table->string('action_type', 40);
            $table->foreignId('target_participant_id')->nullable()->constrained('undercover_game_participants')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['game_id', 'action_type', 'status'], 'uc_actions_game_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_actions');
    }
};
