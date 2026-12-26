@props(['user'])

@if ($user->avatar)
    <img src="{{ $user->avatarUrl() }}" alt="" width="48" height="48" loading="lazy" {{ $attributes->class(['size-12 shrink-0 rounded-image bg-paper-3 object-cover']) }}>
@else
    <span {{ $attributes->class(['flex size-12 shrink-0 items-center justify-center rounded-image bg-paper-3 font-semibold']) }} aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
@endif
