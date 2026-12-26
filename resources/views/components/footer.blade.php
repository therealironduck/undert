<footer class="border-t border-rule">
    <div class="container-page flex flex-col gap-2 py-3 text-sm text-muted">
        <div class="flex flex-wrap items-center justify-between gap-x-6">
            <nav aria-label="Legal" class="flex flex-wrap items-center gap-x-6">
                @foreach (['legal-notice' => 'Legal Notice', 'privacy-policy' => 'Privacy Policy'] as $routeName => $label)
                    <a href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @endif @class(['flex min-h-10 items-center pointer-coarse:min-h-11', 'text-ink' => request()->routeIs($routeName), 'hover:text-ink active:text-ink-2' => ! request()->routeIs($routeName)])>{{ $label }}</a>
                @endforeach
            </nav>
            <p>Copyright © {{ now()->year > 2026 ? '2026 - '.now()->year : '2026' }} Jordan Kniest</p>
        </div>
        <p>undert is not affiliated with or endorsed by Valve or Steam. All Steam data is provided "as is", without warranty of any kind.</p>
    </div>
</footer>
