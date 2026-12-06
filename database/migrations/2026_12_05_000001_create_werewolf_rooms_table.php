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
        Schema::create('werewolf_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_code', 6)->unique();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('player_capacity');
            $table->unsignedSmallInteger('joined_players_count')->default(0);
            $table->string('status', 20)->default('waiting');
            $table->json('role_distribution');
            $table->json('enabled_optional_roles')->nullable();
            $table->json('phase_durations');
            $table->json('settings')->nullable();
            $table->string('current_phase', 40)->default('lobby');
            $table->unsignedSmallInteger('current_round')->default(0);
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('phase_deadline_at')->nullable();
            $table->boolean('is_paused')->default(false);
            $table->unsignedInteger('paused_remaining_seconds')->nullable();
            $table->unsignedBigInteger('state_version')->default(1);
            $table->json('state_data')->nullable();
            $table->string('winning_faction', 20)->nullable();
            $table->json('result_summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('status', 'ww_rooms_status_idx');
            $table->index(['status', 'completed_at'], 'ww_rooms_history_idx');
            $table->index('current_phase', 'ww_rooms_phase_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('werewolf_rooms');
    }
};
