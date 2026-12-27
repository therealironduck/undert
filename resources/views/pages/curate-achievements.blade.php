<?php

use App\Enums\AchievementType;
use App\Enums\DedicatedGame;
use App\Games\AchievementCatalog;
use App\Games\CuratedAchievement;
use App\Models\Achievement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Curate achievements'])] class extends Component
{
    private const int MAX_RESULTS = 8;

    #[Locked]
    public DedicatedGame $game;

    #[Url(as: 'achievement')]
    public string $name = '';

    /** Which achievements the queue goes through: open, skipped or all. */
    #[Url(as: 'show')]
    public string $filter = 'open';

    public ?int $weight = null;

    public ?AchievementType $type = null;

    /** @var list<string> */
    #[Locked]
    public array $requires = [];

    public string $hint = '';

    public string $wikiUrl = '';

    public string $jumpSearch = '';

    public string $dependencySearch = '';

    #[Locked]
    public string $status = '';

    /** The tool writes to the repository, so it must never answer outside the local environment. */
    public function boot(): void
    {
        abort_unless(app()->environment('local'), 404);
    }

    public function mount(): void
    {
        if ($this->catalog->find($this->name) !== null) {
            $this->open($this->name);
        } elseif ($this->catalog->all() !== []) {
            $first = collect($this->catalog->all())->first($this->isInQueue(...)) ?? $this->catalog->all()[0];
            $this->open($first->name);
        }
    }

    #[Computed]
    public function catalog(): AchievementCatalog
    {
        return AchievementCatalog::load($this->game);
    }

    #[Computed]
    public function achievement(): ?CuratedAchievement
    {
        return $this->catalog->find($this->name);
    }

    #[Computed]
    public function position(): int
    {
        return (int) array_find_key($this->catalog->all(), fn (CuratedAchievement $achievement): bool => $achievement->name === $this->name);
    }

    #[Computed]
    public function reviewedCount(): int
    {
        return collect($this->catalog->all())->filter(fn (CuratedAchievement $achievement): bool => $achievement->isReviewed())->count();
    }

    /** @return list<CuratedAchievement> */
    #[Computed]
    public function skipped(): array
    {
        return array_values(array_filter($this->catalog->all(), fn (CuratedAchievement $achievement): bool => $achievement->skipped));
    }

    /** @return list<CuratedAchievement> */
    #[Computed]
    public function jumpResults(): array
    {
        return $this->search($this->jumpSearch, []);
    }

    /** @return list<CuratedAchievement> */
    #[Computed]
    public function dependencyResults(): array
    {
        return $this->search($this->dependencySearch, [$this->name, ...$this->requires]);
    }

    /**
     * The synced achievements with the icons of everything on screen.
     *
     * @return Collection<int, Achievement>
     */
    #[Computed]
    public function icons(): Collection
    {
        $names = [$this->name, ...$this->requires, ...array_column([...$this->jumpResults, ...$this->dependencyResults, ...($this->filter === 'skipped' ? $this->skipped : [])], 'name')];

        return Achievement::query()
            ->whereRelation('steamGame', 'app_id', $this->game->appId())
            ->whereIn('name', $names)
            ->get();
    }

    public function open(string $name): void
    {
        $achievement = $this->catalog->find($name);

        abort_if($achievement === null, 404);

        $this->name = $achievement->name;
        $this->weight = $achievement->weight;
        $this->type = $achievement->type;
        $this->requires = $achievement->requires;
        $this->hint = $achievement->hint ?? '';
        $this->wikiUrl = $achievement->wikiUrl ?? '';
        $this->reset('jumpSearch', 'dependencySearch', 'status');
        $this->resetErrorBag();
        unset($this->achievement, $this->position, $this->icons, $this->jumpResults, $this->dependencyResults);
    }

    /** Leaves the current achievement when it is not part of the chosen list. */
    public function updatedFilter(): void
    {
        unset($this->icons);

        if ($this->achievement !== null && ! $this->isInQueue($this->achievement)) {
            $this->next();
        }
    }

    /** Sets the achievement aside for good, or brings it back. Everything else that was saved for it stays. */
    public function skip(bool $isSkipped = true): void
    {
        $current = $this->catalog->find($this->name);

        abort_if($current === null, 404);

        $this->catalog->replace($current->withSkipped($isSkipped));
        $this->catalog->save();
        unset($this->reviewedCount, $this->skipped, $this->achievement, $this->icons);

        if ($isSkipped) {
            $this->next();
        }

        $this->status = $isSkipped ? 'Skipped '.$current->displayName.'.' : $current->displayName.' is no longer skipped.';
    }

    /** Opens the next achievement of the queue and starts over at the end. */
    public function next(): void
    {
        $achievements = $this->catalog->all();
        $following = [...array_slice($achievements, $this->position + 1), ...array_slice($achievements, 0, $this->position)];
        $next = array_find($following, $this->isInQueue(...));

        if ($next !== null) {
            $this->open($next->name);
        }
    }

    /** Always goes back by one, so a saved achievement can still be corrected. */
    public function previous(): void
    {
        $achievements = $this->catalog->all();

        $this->open($achievements[max(0, $this->position - 1)]->name);
    }

    public function addDependency(string $name): void
    {
        $this->resetErrorBag('requires');

        if (in_array($name, $this->requires, true)) {
            return;
        }

        $problem = $this->catalog->dependencyProblem($this->name, [...$this->requires, $name]);

        if ($problem !== null) {
            $this->addError('requires', $problem);

            return;
        }

        $this->requires[] = $name;
        $this->reset('dependencySearch');
        unset($this->dependencyResults, $this->icons);
    }

    public function removeDependency(string $name): void
    {
        $this->resetErrorBag('requires');
        $this->requires = array_values(array_filter($this->requires, fn (string $required): bool => $required !== $name));
        unset($this->dependencyResults, $this->icons);
    }

    public function save(): void
    {
        $this->hint = trim($this->hint);
        $this->wikiUrl = trim($this->wikiUrl);
        $this->validate([
            'weight' => ['nullable', 'integer', Rule::in(array_keys(CuratedAchievement::WEIGHTS))],
            'type' => ['required_with:weight'],
            'hint' => ['string', 'max:1000'],
            'wikiUrl' => ['nullable', 'string', 'max:1000', 'url:https'],
        ], ['type.required_with' => 'Choose whether it is active or passive.'], attributes: ['wikiUrl' => 'wiki link']);

        $current = $this->catalog->find($this->name);

        abort_if($current === null, 404);

        // Another tab may have saved a dependency in the meantime that would now be circular.
        $problem = $this->catalog->dependencyProblem($this->name, $this->requires);

        if ($problem !== null) {
            $this->addError('requires', $problem);

            return;
        }

        $this->catalog->replace(new CuratedAchievement(
            $current->name,
            $current->displayName,
            $current->description,
            $current->hidden,
            $this->weight,
            $this->requires,
            $this->hint === '' ? null : $this->hint,
            $this->wikiUrl === '' ? null : $this->wikiUrl,
            // A weight is the decision that skipping had put off.
            $current->skipped && $this->weight === null,
            $this->type,
        ));
        $this->catalog->save();
        $hasWeight = $this->weight !== null;
        unset($this->reviewedCount, $this->skipped, $this->achievement);

        $this->next();
        $this->status = 'Saved '.$current->displayName.($hasWeight ? '.' : ' without a weight, so it is never rolled.');
    }

    private function isInQueue(CuratedAchievement $achievement): bool
    {
        return match ($this->filter) {
            'all' => true,
            'skipped' => $achievement->skipped,
            default => ! $achievement->isReviewed() && ! $achievement->skipped,
        };
    }

    /**
     * @param  list<string>  $excludedNames
     * @return list<CuratedAchievement>
     */
    private function search(string $search, array $excludedNames): array
    {
        $search = trim($search);

        if ($search === '') {
            return [];
        }

        return collect($this->catalog->all())
            ->filter(fn (CuratedAchievement $achievement): bool => ! in_array($achievement->name, $excludedNames, true)
                && ($achievement->name === ltrim($search, '#') || mb_stripos($achievement->displayName, $search) !== false))
            ->take(self::MAX_RESULTS)
            ->values()
            ->all();
    }
};
?>

@php
    $iconUrl = fn (string $name): ?string => $this->icons->firstWhere('name', $name)?->iconUrl(true);
@endphp

<div class="flex flex-col gap-8">
    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div class="flex flex-col gap-1">
            <h1>{{ $game->label() }} achievements</h1>
            <p class="text-sm text-ink-2 tabular-nums">{{ $this->reviewedCount }} of {{ count($this->catalog->all()) }} reviewed</p>
            <p role="status" class="min-h-5 text-sm text-success">{{ $status }}</p>
        </div>
        <label class="flex items-center gap-3 text-sm">
            <span class="shrink-0 text-muted">Go through</span>
            <select wire:model.live="filter" class="field">
                <option value="open">Not reviewed yet</option>
                <option value="skipped">Skipped ({{ count($this->skipped) }})</option>
                <option value="all">All achievements</option>
            </select>
        </label>
    </div>

    @if ($this->achievement === null)
        <p class="text-ink-2">No achievements yet. Run <code>php artisan app:games:import-achievements {{ $game->value }}</code> first.</p>
    @else
        <div class="flex flex-col gap-2 lg:max-w-md">
            <input type="search" autocomplete="off" wire:model.live.debounce.250ms="jumpSearch" aria-label="Jump to an achievement" placeholder="Jump to a name or number" class="field">
            @if ($this->jumpResults !== [])
                <ul class="rounded-card border border-edge bg-paper-2 p-1.5">
                    @foreach ($this->jumpResults as $result)
                        <li wire:key="jump-{{ $result->name }}">
                            <button type="button" wire:click="open({{ Js::from($result->name) }})" class="flex w-full cursor-pointer items-center gap-3 rounded-image p-2 text-left text-sm hover:bg-paper-3 active:bg-rule">
                                <x-fallback-image :cover="[$iconUrl($result->name), asset('images/achievement-placeholder.svg')]" class="size-8 shrink-0 rounded-image bg-paper-3" />
                                <span class="min-w-0 flex-1 break-words">{{ $result->displayName }}</span>
                                <span class="text-muted tabular-nums">#{{ $result->name }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if ($filter === 'skipped')
            <section class="flex flex-col gap-3" aria-labelledby="skipped-title">
                <h2 id="skipped-title" class="text-xl">Skipped achievements</h2>
                @if ($this->skipped === [])
                    <p class="text-ink-2">Nothing is skipped.</p>
                @else
                    <ul class="grid max-h-80 gap-1 overflow-y-auto rounded-card border border-rule p-1.5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($this->skipped as $skippedAchievement)
                            <li wire:key="skipped-{{ $skippedAchievement->name }}">
                                <button type="button" wire:click="open({{ Js::from($skippedAchievement->name) }})" @if ($skippedAchievement->name === $name) aria-current="true" @endif @class(['flex w-full cursor-pointer items-center gap-3 rounded-image p-2 text-left text-sm hover:bg-paper-3 focus-visible:-outline-offset-2 active:bg-rule', 'bg-paper-3' => $skippedAchievement->name === $name])>
                                    <x-fallback-image :cover="[$iconUrl($skippedAchievement->name), asset('images/achievement-placeholder.svg')]" loading="lazy" class="size-8 shrink-0 rounded-image bg-paper-3" />
                                    <span class="min-w-0 flex-1 break-words">{{ $skippedAchievement->displayName }}</span>
                                    <span class="text-muted tabular-nums">#{{ $skippedAchievement->name }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        {{-- A number key sets the weight, and A or P the type, unless something is being typed. --}}
        <form wire:submit="save" wire:key="achievement-{{ $name }}" x-data x-on:keydown.window="if ($event.ctrlKey || $event.metaKey || $event.altKey || $event.target.closest('input, textarea, select')) { return } if (/^[1-{{ count(CuratedAchievement::WEIGHTS) }}]$/.test($event.key)) { $wire.weight = Number($event.key) } else if ($event.key === 'a') { $wire.type = 'active' } else if ($event.key === 'p') { $wire.type = 'passive' }" class="flex flex-col gap-8 rounded-card bg-paper-2 p-5 lg:p-10">
            <div class="flex items-start gap-5">
                <x-fallback-image :cover="[$iconUrl($name), asset('images/achievement-placeholder.svg')]" class="size-18 shrink-0 rounded-image bg-paper-3" />
                <div class="flex min-w-0 flex-col gap-1.5">
                    <p class="text-sm text-muted tabular-nums">#{{ $name }} · {{ $this->position + 1 }} of {{ count($this->catalog->all()) }}{{ $this->achievement->skipped ? ' · Skipped' : '' }}</p>
                    <h2 class="text-3xl break-words">{{ $this->achievement->displayName }}</h2>
                    <p class="max-w-prose text-ink-2">{{ $this->achievement->description ?? 'Steam has no description.' }}</p>
                </div>
            </div>

            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-semibold">Weight <span class="font-normal text-muted">(Rigging is rolled most often, none is never rolled; the number is also the key to press)</span></legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ([null, ...array_keys(CuratedAchievement::WEIGHTS)] as $option)
                        <button type="button" x-on:click="$wire.weight = {{ Js::from($option) }}" x-bind:aria-pressed="($wire.weight === {{ Js::from($option) }}).toString()" x-bind:class="{ 'btn-primary': $wire.weight === {{ Js::from($option) }} }" class="btn">@if ($option !== null)<span class="font-normal opacity-70 tabular-nums">{{ $option }}</span>@endif{{ $option === null ? 'None' : CuratedAchievement::WEIGHTS[$option] }}</button>
                    @endforeach
                </div>
                @error('weight')
                    <p role="alert" class="text-sm text-error">{{ $message }}</p>
                @enderror
            </fieldset>

            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-semibold">Type <span class="font-normal text-muted">(active is worked towards on purpose, passive is unlocked along the way; the letter is also the key to press)</span></legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (AchievementType::cases() as $option)
                        <button type="button" x-on:click="$wire.type = {{ Js::from($option) }}" x-bind:aria-pressed="($wire.type === {{ Js::from($option) }}).toString()" x-bind:class="{ 'btn-primary': $wire.type === {{ Js::from($option) }} }" class="btn"><span class="font-normal opacity-70">{{ $option->label()[0] }}</span>{{ $option->label() }}</button>
                    @endforeach
                </div>
                @error('type')
                    <p role="alert" class="text-sm text-error">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="flex flex-col gap-3">
                <label for="dependency-search" class="text-sm font-semibold">Required achievements <span class="font-normal text-muted">(all of them have to be unlocked first)</span></label>
                @if ($requires !== [])
                    <ul class="flex flex-wrap gap-2">
                        @foreach ($requires as $required)
                            <li wire:key="required-{{ $required }}" class="flex items-center gap-2 rounded-control border border-edge py-1 pl-2">
                                <x-fallback-image :cover="[$iconUrl($required), asset('images/achievement-placeholder.svg')]" class="size-6 shrink-0 rounded-image bg-paper-3" />
                                <span class="text-sm">{{ $this->catalog->find($required)?->displayName ?? $required }}</span>
                                <button type="button" wire:click="removeDependency({{ Js::from($required) }})" aria-label="Remove {{ $this->catalog->find($required)?->displayName ?? $required }}" class="btn btn-text btn-icon">×</button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <input id="dependency-search" type="search" autocomplete="off" wire:model.live.debounce.250ms="dependencySearch" x-on:keydown.enter.prevent placeholder="Search by name or number" class="field lg:max-w-md">
                @error('requires')
                    <p role="alert" class="text-sm text-error">{{ $message }}</p>
                @enderror
                @if ($this->dependencyResults !== [])
                    <ul class="rounded-card border border-edge bg-paper p-1.5 lg:max-w-md">
                        @foreach ($this->dependencyResults as $result)
                            <li wire:key="dependency-{{ $result->name }}">
                                <button type="button" wire:click="addDependency({{ Js::from($result->name) }})" class="flex w-full cursor-pointer items-center gap-3 rounded-image p-2 text-left text-sm hover:bg-paper-3 active:bg-rule">
                                    <x-fallback-image :cover="[$iconUrl($result->name), asset('images/achievement-placeholder.svg')]" class="size-8 shrink-0 rounded-image bg-paper-3" />
                                    <span class="min-w-0 flex-1 break-words">{{ $result->displayName }}</span>
                                    <span class="text-muted tabular-nums">#{{ $result->name }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="flex flex-col gap-2">
                <label for="hint" class="text-sm font-semibold">Hint <span class="font-normal text-muted">(how to unlock it)</span></label>
                <textarea id="hint" wire:model="hint" rows="3" class="field py-2 lg:max-w-2xl"></textarea>
                @error('hint')
                    <p role="alert" class="text-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-2">
                <label for="wiki-url" class="text-sm font-semibold">Wiki link</label>
                <input id="wiki-url" type="url" autocomplete="off" wire:model="wikiUrl" placeholder="https://" class="field lg:max-w-2xl">
                @error('wikiUrl')
                    <p role="alert" class="text-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="btn btn-primary">Save and next</button>
                @if ($this->achievement->skipped)
                    <button type="button" wire:key="unskip" wire:click="skip(false)" wire:loading.attr="disabled" wire:target="skip" class="btn">Stop skipping</button>
                @else
                    <button type="button" wire:key="skip" wire:click="skip" wire:loading.attr="disabled" wire:target="skip" class="btn">Skip</button>
                @endif
                <button type="button" wire:click="previous" @disabled($this->position === 0) class="btn">Previous</button>
                <button type="button" wire:click="next" class="btn">Next</button>
            </div>
        </form>
    @endif
</div>
