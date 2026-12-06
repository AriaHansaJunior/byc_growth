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
        Schema::create('werewolf_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('werewolf_rooms')->cascadeOnDelete();
            $table->string('nickname', 60);
            $table->string('device_token_hash', 64);
            $table->string('participant_type', 20)->default('player');
            $table->string('connection_status', 20)->default('connected');
            $table->string('participation_status', 20)->default('alive');
            $table->string('current_faction', 20)->nullable();
            $table->boolean('is_alpha_converted')->default(false);
            $table->timestamp('converted_at')->nullable();
            $table->string('elimination_reason', 60)->nullable();
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamp('eliminated_at')->nullable();
            $table->timestamp('kicked_at')->nullable();
            $table->timestamps();

            $table->unique(['room_id', 'nickname'], 'ww_participants_room_nick_unique');
            $table->unique(['room_id', 'device_token_hash'], 'ww_participants_room_token_unique');
            $table->index(['room_id', 'participant_type', 'participation_status'], 'ww_participants_state_idx');
            $table->index(['room_id', 'connection_status'], 'ww_participants_conn_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('werewolf_participants');
    }
};
