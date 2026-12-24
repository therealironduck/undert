<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->boolean('achievements_fetch_failed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->dropColumn('achievements_fetch_failed');
        });
    }
};
