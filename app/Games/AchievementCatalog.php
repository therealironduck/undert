<?php

declare(strict_types=1);

namespace App\Games;

use App\Enums\DedicatedGame;
use App\Steam\SteamAchievementDto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * The curated achievements of a dedicated game, stored in a JSON file that is part of the repository.
 *
 * API names can be numeric strings, which PHP turns into integers when they are used as array keys. So the
 * achievements are kept as a list, and names are only used as keys to look something up.
 */
final class AchievementCatalog
{
    /** @param list<CuratedAchievement> $achievements */
    private function __construct(private readonly DedicatedGame $game, private array $achievements) {}

    public static function load(DedicatedGame $game): self
    {
        if (! self::disk()->exists($game->achievementsPath())) {
            return new self($game, []);
        }

        /** @var list<array<string, mixed>> $entries */
        $entries = json_decode((string) self::disk()->get($game->achievementsPath()), true, flags: JSON_THROW_ON_ERROR);

        return new self($game, array_map(CuratedAchievement::fromArray(...), $entries));
    }

    /** @return list<CuratedAchievement> */
    public function all(): array
    {
        return $this->achievements;
    }

    public function find(string $name): ?CuratedAchievement
    {
        return array_find($this->achievements, fn (CuratedAchievement $achievement): bool => $achievement->name === $name);
    }

    /**
     * Reviewed achievements that a player with these unlocks can work on right now.
     *
     * @param  array<string>  $unlockedNames
     * @return list<CuratedAchievement>
     */
    public function available(array $unlockedNames): array
    {
        $unlocked = array_fill_keys($unlockedNames, true);

        return array_values(array_filter(
            $this->achievements,
            fn (CuratedAchievement $achievement): bool => $achievement->weight !== null
                && ! $achievement->skipped
                && ! isset($unlocked[$achievement->name])
                && array_all($achievement->requires, fn (string $name): bool => isset($unlocked[$name])),
        ));
    }

    /**
     * Explains why an achievement cannot require these others, or returns null when it can.
     *
     * @param  list<string>  $requires
     */
    public function dependencyProblem(string $name, array $requires): ?string
    {
        $achievements = [];

        foreach ($this->achievements as $achievement) {
            $achievements[$achievement->name] = $achievement;
        }

        $visited = [];
        $open = $requires;

        while ($open !== []) {
            $required = array_pop($open);

            if ($required === $name) {
                return 'An achievement cannot depend on itself, not even through others.';
            }

            if (! isset($achievements[$required])) {
                return 'The required achievement "'.$required.'" does not exist.';
            }

            if (! isset($visited[$required])) {
                $visited[$required] = true;
                array_push($open, ...$achievements[$required]->requires);
            }
        }

        return null;
    }

    public function replace(CuratedAchievement $replacement): void
    {
        $this->achievements = array_map(
            fn (CuratedAchievement $achievement): CuratedAchievement => $achievement->name === $replacement->name ? $replacement : $achievement,
            $this->achievements,
        );
    }

    /**
     * Takes over Steam's list and texts, and keeps everything that was set by hand.
     *
     * @param  array<SteamAchievementDto>  $steamAchievements
     */
    public function syncWithSteam(array $steamAchievements): void
    {
        $this->achievements = array_values(array_map(function (SteamAchievementDto $steamAchievement): CuratedAchievement {
            $current = $this->find($steamAchievement->name);

            return new CuratedAchievement(
                $steamAchievement->name,
                $steamAchievement->displayName,
                $steamAchievement->description,
                $steamAchievement->hidden,
                $current?->weight,
                $current->requires ?? [],
                $current?->hint,
                $current?->wikiUrl,
                $current->skipped ?? false,
            );
        }, $steamAchievements));
    }

    /** @throws InvalidArgumentException when a dependency is missing or circular */
    public function validate(): void
    {
        foreach ($this->achievements as $achievement) {
            $problem = $this->dependencyProblem($achievement->name, $achievement->requires);

            if ($problem !== null) {
                throw new InvalidArgumentException($achievement->displayName.' ('.$achievement->name.'): '.$problem);
            }
        }
    }

    /** @throws InvalidArgumentException when a dependency is missing or circular */
    public function save(): void
    {
        $this->validate();

        $json = json_encode(
            array_map(fn (CuratedAchievement $achievement): array => $achievement->toArray(), $this->achievements),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        // Moving the finished file into place never leaves half a file behind.
        $temporaryPath = $this->game->achievementsPath().'.tmp';
        self::disk()->put($temporaryPath, $json."\n");
        self::disk()->move($temporaryPath, $this->game->achievementsPath());
    }

    private static function disk(): Filesystem
    {
        return Storage::disk('games');
    }
}
