<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('steam_game_user')
            ->whereNull('focused_at')
            ->update([
                'achievement_total'       => null,
                'achievement_unlocked'    => null,
                'achievements_fetched_at' => null,
            ]);

        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->dropColumn('playtime_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->unsignedInteger('playtime_minutes')->nullable();
        });
    }
};
