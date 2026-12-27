<?php

declare(strict_types=1);

namespace App\Games;

use App\Enums\AchievementType;

/**
 * An achievement as Steam describes it, with everything that was set by hand in the curation tool.
 */
final readonly class CuratedAchievement
{
    /** Every weight with its name in the curation tool. A weight of 6 is rolled six times as often as a weight of 1. */
    public const array WEIGHTS = [
        1 => 'Quality 0',
        2 => 'Quality 1',
        3 => 'Quality 2',
        4 => 'Quality 3',
        5 => 'Quality 4',
        6 => 'Rigging',
    ];

    /**
     * @param  int|null  $weight  How often it is rolled, one of the WEIGHTS. It is never rolled without a weight.
     * @param  list<string>  $requires  The API names of the achievements that have to be unlocked first.
     * @param  bool  $skipped  Set aside in the curation tool. It is never rolled, even with a weight.
     * @param  AchievementType|null  $type  Decides which slots it can be rolled into. It is never rolled without a type.
     */
    public function __construct(
        public string $name,
        public string $displayName,
        public ?string $description = null,
        public bool $hidden = false,
        public ?int $weight = null,
        public array $requires = [],
        public ?string $hint = null,
        public ?string $wikiUrl = null,
        public bool $skipped = false,
        public ?AchievementType $type = null,
    ) {}

    /** Only reviewed achievements can be rolled. */
    public function isReviewed(): bool
    {
        return $this->weight !== null && $this->type !== null && ! $this->skipped;
    }

    public function withSkipped(bool $skipped): self
    {
        return clone($this, ['skipped' => $skipped]);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        /** @var array{name: string, display_name: string, description: ?string, hidden: bool, weight: ?int, requires: list<string>, hint: ?string, wiki_url: ?string, skipped?: bool, type?: ?string} $data */
        return new self(
            $data['name'],
            $data['display_name'],
            $data['description'],
            $data['hidden'],
            $data['weight'],
            $data['requires'],
            $data['hint'],
            $data['wiki_url'],
            $data['skipped'] ?? false,
            AchievementType::tryFrom($data['type'] ?? ''),
        );
    }

    /** @return array{name: string, display_name: string, description: ?string, hidden: bool, weight: ?int, requires: list<string>, hint: ?string, wiki_url: ?string, skipped: bool, type: ?string} */
    public function toArray(): array
    {
        return [
            'name'         => $this->name,
            'display_name' => $this->displayName,
            'description'  => $this->description,
            'hidden'       => $this->hidden,
            'weight'       => $this->weight,
            'requires'     => $this->requires,
            'hint'         => $this->hint,
            'wiki_url'     => $this->wikiUrl,
            'skipped'      => $this->skipped,
            'type'         => $this->type?->value,
        ];
    }
}
