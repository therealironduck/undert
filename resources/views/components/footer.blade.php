<footer class="border-t border-rule">
    <div class="container-page flex min-h-16 flex-wrap items-center justify-between gap-x-6 py-3 text-sm text-muted">
        <nav aria-label="Legal" class="flex flex-wrap items-center gap-x-6">
            @foreach (['legal-notice' => 'Legal Notice', 'privacy-policy' => 'Privacy Policy'] as $routeName => $label)
                <a href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @endif @class(['flex min-h-10 items-center pointer-coarse:min-h-11', 'text-ink' => request()->routeIs($routeName), 'hover:text-ink active:text-ink-2' => ! request()->routeIs($routeName)])>{{ $label }}</a>
            @endforeach
        </nav>
        <p>Copyright © {{ now()->year > 2026 ? '2026 - '.now()->year : '2026' }} Jordan Kniest</p>
    </div>
</footer>
