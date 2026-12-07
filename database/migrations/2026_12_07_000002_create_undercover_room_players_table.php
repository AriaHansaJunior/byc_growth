<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_room_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('undercover_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nickname', 60);
            $table->string('device_token_hash', 64);
            $table->string('participation_status', 20)->default('active');
            $table->timestamp('joined_at');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            $table->unique(['room_id', 'nickname'], 'uc_rp_room_nick_uq');
            $table->unique(['room_id', 'device_token_hash'], 'uc_rp_room_token_uq');
            $table->index(['room_id', 'participation_status'], 'uc_rp_room_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_room_players');
    }
};
