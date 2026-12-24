<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('steam_game_id')->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('name');
            $table->boolean('hidden')->default(false);
            $table->text('description')->nullable();
            $table->text('icon');
            $table->text('icon_gray');
            $table->timestamps();

            $table->unique(['steam_game_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievements');
    }
};
