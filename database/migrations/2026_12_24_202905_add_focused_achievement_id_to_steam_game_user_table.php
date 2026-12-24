<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->foreignId('focused_achievement_id')->nullable()->constrained('achievements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('steam_game_user', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('focused_achievement_id');
        });
    }
};
