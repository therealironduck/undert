@props(['title' => config('app.name'), 'livewire' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0a0a0a">

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <title>{{ $title }}</title>

        @fonts
        @vite('resources/css/app.css')
        @if ($livewire)
            @vite('resources/js/echo.js')
            @livewireStyles
        @endif
    </head>
    <body {{ $attributes->class(['min-h-screen bg-neutral-950 font-sans text-neutral-100 antialiased']) }}>
        {{ $slot }}
        @if ($livewire)
            @livewireScripts
        @endif
    </body>
</html>
