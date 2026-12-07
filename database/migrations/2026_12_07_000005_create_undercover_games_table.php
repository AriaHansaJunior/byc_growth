<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('undercover_rooms')->cascadeOnDelete();
            $table->unsignedInteger('game_number');
            $table->string('status', 24)->default('setup');
            $table->unsignedSmallInteger('total_players');
            $table->foreignId('word_pair_id')->nullable()->constrained('undercover_word_pairs')->nullOnDelete();
            $table->string('word_selection_mode', 20)->default('random');
            $table->string('civilian_word_snapshot', 100);
            $table->string('undercover_word_snapshot', 100);
            $table->string('word_category_snapshot', 60);
            $table->string('word_difficulty_snapshot', 20);
            $table->string('word_source_snapshot', 20);
            $table->json('configuration_snapshot');
            $table->unsignedSmallInteger('current_round_number')->default(0);
            $table->string('current_phase', 32)->default('setup');
            $table->unsignedBigInteger('winning_result_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['room_id', 'game_number'], 'uc_games_room_num_uq');
            $table->index(['room_id', 'status'], 'uc_games_room_status_idx');
            $table->index(['room_id', 'word_pair_id'], 'uc_games_room_wp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('undercover_games');
    }
};
