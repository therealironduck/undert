<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->unsignedInteger('playtime_minutes')->nullable();
            $table->timestamp('focused_at')->nullable();
            $table->unsignedInteger('achievement_total')->nullable();
            $table->unsignedInteger('achievement_unlocked')->nullable();
            $table->timestamp('achievements_fetched_at')->nullable();

            $table->index(['user_id', 'focused_at']);
        });
    }

    public function down(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'focused_at']);
            $table->dropColumn([
                'playtime_minutes',
                'focused_at',
                'achievement_total',
                'achievement_unlocked',
                'achievements_fetched_at',
            ]);
        });
    }
};
