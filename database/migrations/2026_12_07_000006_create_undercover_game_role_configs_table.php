<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_game_role_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->string('configuration_type', 20);
            $table->string('role_key', 32);
            $table->unsignedSmallInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['game_id', 'configuration_type', 'role_key'], 'uc_grc_game_type_role_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_game_role_configs');
    }
};
