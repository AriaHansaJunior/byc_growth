<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('undercover_game_participants', function (Blueprint $table) {
            $table->timestamp('card_confirmed_at')->nullable()->after('is_ghost_voter');
        });
    }

    public function down(): void
    {
        Schema::table('undercover_game_participants', function (Blueprint $table) {
            $table->dropColumn('card_confirmed_at');
        });
    }
};
