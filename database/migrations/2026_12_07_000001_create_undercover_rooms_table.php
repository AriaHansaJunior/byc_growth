<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('room_code', 6)->unique();
            $table->string('status', 20)->default('waiting');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index('status', 'uc_rooms_status_idx');
            $table->index('last_activity_at', 'uc_rooms_activity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_rooms');
    }
};
