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
        Schema::create('werewolf_event_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('werewolf_rooms')->cascadeOnDelete();
            $table->foreignId('actor_participant_id')->nullable()->constrained('werewolf_participants')->nullOnDelete();
            $table->foreignId('target_participant_id')->nullable()->constrained('werewolf_participants')->nullOnDelete();
            $table->string('event_type', 50);
            $table->string('phase', 40);
            $table->unsignedSmallInteger('round_number')->default(0);
            $table->string('visibility', 20)->default('admin_only');
            $table->string('visible_to_role', 30)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['room_id', 'visibility', 'round_number'], 'ww_logs_room_vis_idx');
            $table->index(['room_id', 'occurred_at'], 'ww_logs_room_time_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('werewolf_event_logs');
    }
};
