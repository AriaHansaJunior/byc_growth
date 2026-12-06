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
        Schema::create('werewolf_lovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('werewolf_rooms')->cascadeOnDelete();
            $table->foreignId('cupid_participant_id')->nullable()->constrained('werewolf_participants')->nullOnDelete();
            $table->foreignId('first_lover_id')->constrained('werewolf_participants')->cascadeOnDelete();
            $table->foreignId('second_lover_id')->constrained('werewolf_participants')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['room_id', 'first_lover_id'], 'ww_lovers_room_first_unique');
            $table->unique(['room_id', 'second_lover_id'], 'ww_lovers_room_second_unique');
            $table->index(['room_id', 'status'], 'ww_lovers_room_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('werewolf_lovers');
    }
};
