@props(['focus'])

@php
    use App\Enums\AchievementProgressStatus;
@endphp

@if (! $focus['isWaitingForPartner'] && $focus['status'] === AchievementProgressStatus::Available && $focus['target'] !== null && $focus['remaining'] > ($focus['isTargetAchieved'] ? 0 : 1))
    <button type="button" wire:click="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" wire:loading.attr="aria-disabled" wire:target="rollAchievement({{ $focus['game']->id }}, {{ $focus['target']?->id ?? 'null' }})" aria-label="{{ $focus['isTargetAchieved'] ? 'Roll next achievement' : 'Reroll achievement' }} in {{ $focus['game']->name }}" @class(['btn', 'btn-primary' => $focus['isTargetAchieved']])>{{ $focus['isTargetAchieved'] ? 'Roll next achievement' : 'Reroll' }}</button>
@endif
