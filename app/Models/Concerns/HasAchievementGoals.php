<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Games\AchievementCatalog;
use App\Games\WeightedPicker;
use App\Models\Achievement;
use App\Models\AchievementGoal;
use App\Models\SteamGame;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * The achievements a player works on in a dedicated game. The game does not have to be in focus.
 *
 * @phpstan-type Goal array{slot: int, achievement: Achievement, isUnlocked: bool, hint: ?string, wikiUrl: ?string}
 */
trait HasAchievementGoals
{
    public const int MAX_ACHIEVEMENT_GOALS = 3;

    /** @return HasMany<AchievementGoal, $this> */
    public function achievementGoals(): HasMany
    {
        return $this->hasMany(AchievementGoal::class);
    }

    public function ownsDedicatedGame(DedicatedGame $dedicatedGame): bool
    {
        return $this->steamGames()->where('app_id', $dedicatedGame->appId())->exists();
    }

    /** The owned game with this player's progress, or a 404 when it is not in the library. */
    public function dedicatedSteamGame(DedicatedGame $dedicatedGame): SteamGame
    {
        $game = $this->steamGames()
            ->withAchievementProgress($this)
            ->where('app_id', $dedicatedGame->appId())
            ->first();

        abort_if($game === null, 404);

        return $game;
    }

    /** @return array<int, Goal> */
    public function goalsIn(DedicatedGame $dedicatedGame): array
    {
        $catalog = AchievementCatalog::load($dedicatedGame);
        $goals = $this->fittingGoals($dedicatedGame, $catalog);
        $unlockedIds = $this->achievements()
            ->whereKey($goals->pluck('achievement_id'))
            ->wherePivot('achieved', true)
            ->pluck('achievements.id');

        return $goals->map(function (AchievementGoal $goal) use ($unlockedIds, $catalog): array {
            $curated = $catalog->find($goal->achievement->name);

            return [
                'slot'        => $goal->slot,
                'achievement' => $goal->achievement,
                'isUnlocked'  => $unlockedIds->contains($goal->achievement_id),
                'hint'        => $curated?->hint,
                'wikiUrl'     => $curated?->wikiUrl,
            ];
        })->values()->all();
    }

    /**
     * The slots, filled or not, that have an achievement of their type left to roll that is not a goal already.
     *
     * @return list<int>
     */
    public function rollableGoalSlots(DedicatedGame $dedicatedGame): array
    {
        $weights = $this->rollableWeights($dedicatedGame);

        return array_values(array_filter(
            range(1, self::MAX_ACHIEVEMENT_GOALS),
            fn (int $slot): bool => $weights[AchievementType::forSlot($slot)->value] !== [],
        ));
    }

    /** Fills every empty slot, or only the given one, as far as there are achievements the player can unlock now. */
    public function rollMissingGoals(DedicatedGame $dedicatedGame, ?int $onlySlot = null): void
    {
        DB::transaction(function () use ($dedicatedGame, $onlySlot): void {
            self::query()->lockForUpdate()->findOrFail($this->id);
            $game = $this->dedicatedSteamGame($dedicatedGame);
            $this->deleteMisplacedGoals($dedicatedGame, $game);
            $weights = $this->rollableWeights($dedicatedGame);
            $takenSlots = $this->achievementGoals()
                ->where('steam_game_id', $game->id)
                ->get()
                ->map(fn (AchievementGoal $goal): int => $goal->slot)
                ->all();

            foreach (array_diff(range(1, self::MAX_ACHIEVEMENT_GOALS), $takenSlots) as $slot) {
                if ($onlySlot !== null && $slot !== $onlySlot) {
                    continue;
                }

                $type = AchievementType::forSlot($slot)->value;

                if ($weights[$type] === []) {
                    continue;
                }

                $achievementId = new WeightedPicker()->pick($weights[$type]);
                unset($weights[$type][$achievementId]);

                $this->achievementGoals()->create([
                    'steam_game_id'  => $game->id,
                    'achievement_id' => $achievementId,
                    'slot'           => $slot,
                ]);
            }
        });
    }

    /**
     * Replaces one goal with another of the same type and never picks a current goal again.
     * Does nothing when the slot no longer holds the achievement the player was looking at.
     */
    public function rerollGoal(DedicatedGame $dedicatedGame, int $slot, int $seenAchievementId): void
    {
        DB::transaction(function () use ($dedicatedGame, $slot, $seenAchievementId): void {
            self::query()->lockForUpdate()->findOrFail($this->id);
            $game = $this->dedicatedSteamGame($dedicatedGame);
            $this->deleteMisplacedGoals($dedicatedGame, $game);
            $weights = $this->rollableWeights($dedicatedGame)[AchievementType::forSlot($slot)->value];

            if ($weights === []) {
                return;
            }

            $this->achievementGoals()
                ->where('steam_game_id', $game->id)
                ->where('slot', $slot)
                ->where('achievement_id', $seenAchievementId)
                ->update(['achievement_id' => new WeightedPicker()->pick($weights)]);
        });
    }

    /**
     * The goals whose type still belongs in their slot. Any other slot counts as empty.
     *
     * @return Collection<int, AchievementGoal>
     */
    private function fittingGoals(DedicatedGame $dedicatedGame, AchievementCatalog $catalog): Collection
    {
        return $this->achievementGoals()
            ->with('achievement')
            ->whereRelation('steamGame', 'app_id', $dedicatedGame->appId())
            ->orderBy('slot')
            ->get()
            ->filter(fn (AchievementGoal $goal): bool => $catalog->find($goal->achievement->name)?->type === AchievementType::forSlot($goal->slot));
    }

    /** Frees the slots and achievements of goals that were rolled before their type was set or changed. */
    private function deleteMisplacedGoals(DedicatedGame $dedicatedGame, SteamGame $game): void
    {
        $this->achievementGoals()
            ->where('steam_game_id', $game->id)
            ->whereKeyNot($this->fittingGoals($dedicatedGame, AchievementCatalog::load($dedicatedGame))->modelKeys())
            ->delete();
    }

    /**
     * The weights of all achievements that can be rolled, by type and achievement ID.
     * Nothing can be rolled while Steam's answer is pending, because it can change what is unlocked.
     *
     * @return array{active: array<int, int<1, max>>, passive: array<int, int<1, max>>}
     */
    private function rollableWeights(DedicatedGame $dedicatedGame): array
    {
        $game = $this->dedicatedSteamGame($dedicatedGame);
        $weights = [AchievementType::Active->value => [], AchievementType::Passive->value => []];

        if ($game->pivot->achievements_fetched_at === null) {
            return $weights;
        }

        $catalog = AchievementCatalog::load($dedicatedGame);
        $goalIds = $this->fittingGoals($dedicatedGame, $catalog)->pluck('achievement_id');
        $unlockedNames = [];
        $lockedIds = [];

        foreach ($this->achievements()->where('achievements.steam_game_id', $game->id)->get() as $achievement) {
            if ($achievement->pivot->achieved) {
                $unlockedNames[] = $achievement->name;
            } elseif (! $goalIds->contains($achievement->id)) {
                $lockedIds[$achievement->name] = $achievement->id;
            }
        }

        foreach ($catalog->available($unlockedNames) as $achievement) {
            if ($achievement->type !== null && isset($lockedIds[$achievement->name])) {
                $weights[$achievement->type->value][$lockedIds[$achievement->name]] = max(1, (int) $achievement->weight);
            }
        }

        return $weights;
    }
}
