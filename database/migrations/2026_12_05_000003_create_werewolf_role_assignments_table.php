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
        Schema::create('werewolf_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('werewolf_rooms')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('werewolf_participants')->cascadeOnDelete();
            $table->string('assigned_role', 30);
            $table->string('original_role', 30);
            $table->string('original_faction', 20);
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('revealed_confirmed_at')->nullable();
            $table->json('role_state')->nullable();
            $table->timestamps();

            $table->unique('participant_id', 'ww_roles_participant_unique');
            $table->index(['room_id', 'assigned_role'], 'ww_roles_room_role_idx');
            $table->index(['room_id', 'original_faction'], 'ww_roles_room_faction_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('werewolf_role_assignments');
    }
};
