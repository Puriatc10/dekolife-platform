@props([
    'paginator',
    'itemLabel' => 'مورد',
])

@if ($paginator->hasPages() || $paginator->total() > 0)
    @php
        $from = $paginator->firstItem() ?? 0;
        $to = $paginator->lastItem() ?? 0;
        $total = $paginator->total();
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
    @endphp
    <nav aria-label="صفحه‌بندی" class="dk-pagination">
        <p class="m-0 text-xs text-neutral-600 tabular-nums">
            @if ($total > 0)
                نمایش {{ \App\Shared\PersianFormat::number($from) }} تا {{ \App\Shared\PersianFormat::number($to) }} از {{ \App\Shared\PersianFormat::number($total) }} {{ $itemLabel }}
            @else
                {{ \App\Shared\PersianFormat::number(0) }} {{ $itemLabel }}
            @endif
        </p>

        @if ($paginator->hasPages())
            <div class="flex items-center gap-2">
                @if ($paginator->onFirstPage())
                    <span class="dk-btn dk-btn-secondary dk-btn-sm opacity-50 cursor-not-allowed" aria-disabled="true">
                        <x-ui.icon name="chevron-right" :size="16" />
                        <span>قبلی</span>
                    </span>
                @else
                    <a class="dk-btn dk-btn-secondary dk-btn-sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                        <x-ui.icon name="chevron-right" :size="16" />
                        <span>قبلی</span>
                    </a>
                @endif

                <span class="px-2 text-xs font-semibold text-neutral-800 tabular-nums">
                    صفحهٔ {{ \App\Shared\PersianFormat::number($current) }} از {{ \App\Shared\PersianFormat::number($last) }}
                </span>

                @if ($paginator->hasMorePages())
                    <a class="dk-btn dk-btn-secondary dk-btn-sm" href="{{ $paginator->nextPageUrl() }}" rel="next">
                        <span>بعدی</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </a>
                @else
                    <span class="dk-btn dk-btn-secondary dk-btn-sm opacity-50 cursor-not-allowed" aria-disabled="true">
                        <span>بعدی</span>
                        <x-ui.icon name="chevron-left" :size="16" />
                    </span>
                @endif
            </div>
        @endif
    </nav>
@endif
