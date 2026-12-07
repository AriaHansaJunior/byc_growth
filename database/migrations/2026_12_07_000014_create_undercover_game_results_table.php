<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('undercover_game_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('undercover_games')->cascadeOnDelete();
            $table->string('result_type', 32);
            $table->json('winning_factions');
            $table->json('winner_participant_ids');
            $table->unsignedSmallInteger('final_round');
            $table->json('result_summary')->nullable();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique('game_id', 'uc_results_game_uq');
        });

        Schema::table('undercover_games', function (Blueprint $table) {
            $table->foreign('winning_result_id', 'uc_games_winning_res_fk')
                ->references('id')
                ->on('undercover_game_results')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('undercover_games', function (Blueprint $table) {
            $table->dropForeign('uc_games_winning_res_fk');
        });

        Schema::dropIfExists('undercover_game_results');
    }
};
