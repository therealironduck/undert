<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steam_games', function (Blueprint $table): void {
            $table->string('landscape_image', 1024)->nullable();
            $table->timestamp('landscape_image_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('steam_games', function (Blueprint $table): void {
            $table->dropColumn(['landscape_image', 'landscape_image_checked_at']);
        });
    }
};
