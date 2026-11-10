<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.signed-in-layout', ['title' => 'Dashboard · Undert'])] class extends Component {};
?>

<div class="flex flex-col gap-8">
    <div class="flex flex-col gap-2">
        <p class="font-mono text-xs uppercase tracking-widest text-neutral-400">Your games in focus</p>
        <h1 class="text-4xl font-bold tracking-tight text-white sm:text-6xl">Dashboard</h1>
    </div>

    <section class="rounded-2xl border border-neutral-800 bg-neutral-900 p-8 sm:p-12"
        aria-label="Dashboard placeholder">
        <p class="text-sm leading-relaxed text-neutral-400">Your dashboard is on its way.</p>
    </section>
</div>
