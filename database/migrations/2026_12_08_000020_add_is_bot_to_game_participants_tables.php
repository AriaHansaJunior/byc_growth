<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('werewolf_participants') && !Schema::hasColumn('werewolf_participants', 'is_bot')) {
            Schema::table('werewolf_participants', function (Blueprint $table) {
                $table->boolean('is_bot')->default(false)->after('participant_type')->index();
            });
        }

        if (Schema::hasTable('undercover_room_players') && !Schema::hasColumn('undercover_room_players', 'is_bot')) {
            Schema::table('undercover_room_players', function (Blueprint $table) {
                $table->boolean('is_bot')->default(false)->after('nickname')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('werewolf_participants') && Schema::hasColumn('werewolf_participants', 'is_bot')) {
            Schema::table('werewolf_participants', function (Blueprint $table) {
                $table->dropColumn('is_bot');
            });
        }

        if (Schema::hasTable('undercover_room_players') && Schema::hasColumn('undercover_room_players', 'is_bot')) {
            Schema::table('undercover_room_players', function (Blueprint $table) {
                $table->dropColumn('is_bot');
            });
        }
    }
};
