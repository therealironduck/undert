@php
    $pageName = $paginator->getPageName();
    $scrollToTop = "document.querySelector('body').scrollIntoView()";
@endphp

<div>
    @if ($paginator->hasPages())
        <nav aria-label="Pagination Navigation" class="flex flex-wrap items-center gap-1">
            <button type="button" wire:click="previousPage('{{ $pageName }}')" x-on:click="{{ $scrollToTop }}" wire:loading.attr="disabled" @disabled($paginator->onFirstPage()) class="btn">Previous</button>

            <div class="hidden items-center px-1 md:flex lg:gap-1">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-2 text-sm text-muted" aria-hidden="true">…</span>
                    @else
                        @foreach ($element as $page => $url)
                            <span wire:key="paginator-{{ $pageName }}-page{{ $page }}">
                                @if ($page === $paginator->currentPage())
                                    <span aria-current="page" class="flex min-h-10 min-w-9 lg:min-w-10 pointer-coarse:min-h-11 items-center justify-center rounded-control bg-paper-3 px-2 text-sm font-semibold tabular-nums">{{ $page }}</span>
                                @else
                                    <button type="button" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" x-on:click="{{ $scrollToTop }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}" class="flex min-h-10 min-w-9 lg:min-w-10 pointer-coarse:min-h-11 cursor-pointer items-center justify-center rounded-control px-1 lg:px-2 text-sm font-semibold text-muted tabular-nums hover:text-ink active:text-ink-2">{{ $page }}</button>
                                @endif
                            </span>
                        @endforeach
                    @endif
                @endforeach
            </div>

            <button type="button" wire:click="nextPage('{{ $pageName }}')" x-on:click="{{ $scrollToTop }}" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages()) class="btn">Next</button>
        </nav>
    @endif
</div>
