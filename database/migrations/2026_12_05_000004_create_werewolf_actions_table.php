<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('werewolf_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('werewolf_rooms')->cascadeOnDelete();
            $table->foreignId('actor_participant_id')->constrained('werewolf_participants')->cascadeOnDelete();
            $table->foreignId('target_participant_id')->nullable()->constrained('werewolf_participants')->nullOnDelete();
            $table->string('action_type', 40);
            $table->string('phase', 40);
            $table->unsignedSmallInteger('round_number')->default(1);
            $table->unsignedTinyInteger('revote_attempt')->default(0);
            $table->unsignedTinyInteger('vote_weight')->default(1);
            $table->string('status', 20)->default('submitted');
            $table->string('result', 60)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();

            $table->index(['room_id', 'phase', 'round_number', 'action_type'], 'ww_actions_room_phase_idx');
            $table->index(['room_id', 'actor_participant_id', 'round_number'], 'ww_actions_actor_idx');
            $table->index(['room_id', 'target_participant_id'], 'ww_actions_target_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('werewolf_actions');
    }
};
