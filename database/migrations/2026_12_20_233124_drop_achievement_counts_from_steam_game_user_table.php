<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->dropColumn(['achievement_total', 'achievement_unlocked']);
        });
    }

    public function down(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->unsignedInteger('achievement_total')->nullable();
            $table->unsignedInteger('achievement_unlocked')->nullable();
        });
    }
};
