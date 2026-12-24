<?php

use App\Jobs\FetchUserSteamGameAchievements;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->dropColumn(['achievement_total', 'achievement_unlocked']);
        });

        $focusedGames = DB::table('steam_game_user')->whereNotNull('focused_at');

        $focusedGames->update(['achievements_fetched_at' => null]);

        foreach ($focusedGames->get(['user_id', 'steam_game_id']) as $focusedGame) {
            if (is_int($focusedGame->user_id) && is_int($focusedGame->steam_game_id)) {
                FetchUserSteamGameAchievements::dispatch($focusedGame->user_id, $focusedGame->steam_game_id);
            }
        }
    }

    public function down(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->unsignedInteger('achievement_total')->nullable();
            $table->unsignedInteger('achievement_unlocked')->nullable();
        });
    }
};
