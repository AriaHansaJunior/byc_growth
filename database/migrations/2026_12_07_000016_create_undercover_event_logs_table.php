<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_event_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('undercover_rooms')->cascadeOnDelete();
            $table->foreignId('game_id')->nullable()->constrained('undercover_games')->cascadeOnDelete();
            $table->foreignId('round_id')->nullable()->constrained('undercover_rounds')->nullOnDelete();
            $table->foreignId('actor_participant_id')->nullable()->constrained('undercover_game_participants')->nullOnDelete();
            $table->string('event_type', 48);
            $table->string('visibility', 24)->default('public');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['room_id', 'game_id', 'visibility'], 'uc_events_scope_idx');
            $table->index('created_at', 'uc_events_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_event_logs');
    }
};
