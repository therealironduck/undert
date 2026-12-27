<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DedicatedGame;
use App\Games\AchievementCatalog;
use App\Models\SteamGame;
use App\Steam\Steam;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

use function Laravel\Prompts\error;
use function Laravel\Prompts\outro;

#[Signature('app:games:import-achievements {game : The dedicated game, for example isaac}')]
#[Description('Write the achievements of a dedicated game from Steam to its JSON file and keep everything set by hand')]
class ImportGameAchievements extends Command
{
    public function handle(): int
    {
        $game = DedicatedGame::tryFrom((string) $this->argument('game'));

        if ($game === null) {
            error('Unknown game. Choose one of: '.implode(', ', array_column(DedicatedGame::cases(), 'value')));

            return self::FAILURE;
        }

        $steamAchievements = Steam::getGameAchievements(new SteamGame(['app_id' => $game->appId()])) ?? [];

        if ($steamAchievements === []) {
            error('Steam did not return any achievements.');

            return self::FAILURE;
        }

        $catalog = AchievementCatalog::load($game);
        $catalog->syncWithSteam($steamAchievements);

        try {
            $catalog->save();
        } catch (InvalidArgumentException $exception) {
            error($exception->getMessage());

            return self::FAILURE;
        }

        outro(count($steamAchievements).' achievements saved.');

        return self::SUCCESS;
    }
}
