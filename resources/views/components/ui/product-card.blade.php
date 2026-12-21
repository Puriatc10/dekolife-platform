@props([
    'product',
    'price' => null,
    'available' => null,
    'compareUrl' => null,
    'titleTag' => 'h3',
])

@php
    $image = $product->relationLoaded('media') ? $product->primaryImage() : null;
    [$imageWidth, $imageHeight] = $image ? $image->dimensions(320) : [320, 320];
    $hasDiscount = $price !== null && $price->isDiscounted();
    $headingTag = in_array($titleTag, ['h2', 'h3', 'h4'], true) ? $titleTag : 'h3';
@endphp

<article {{ $attributes->merge(['class' => 'dk-product-card']) }}>
    <a class="dk-product-thumb" href="{{ route('catalog.product', $product->slug) }}">
        @if ($image)
            <img
                src="{{ $image->thumbUrl() }}"
                alt="{{ $image->alt ?? $product->name }}"
                loading="lazy"
                decoding="async"
                width="{{ $imageWidth }}"
                height="{{ $imageHeight }}"
            >
        @else
            <div class="flex h-full w-full items-center justify-center text-neutral-400">
                <x-ui.icon name="package" :size="36" />
            </div>
        @endif
        @if ($hasDiscount)
            <span class="dk-badge dk-badge-accent absolute top-2.5 end-2.5 shadow-[var(--shadow-1)]">
                {{ \App\Shared\PersianFormat::percent($price->discountPercent) }}
            </span>
        @endif
    </a>

    <div class="flex flex-1 flex-col gap-2 p-3.5">
        <div class="flex items-center justify-between gap-2 text-xs text-neutral-600">
            <span class="truncate">{{ $product->brand?->name_fa ?? 'بدون برند' }}</span>
            @if ($product->rating_count > 0)
                <span class="inline-flex shrink-0 items-center gap-1 font-semibold text-accent-700" aria-label="امتیاز {{ \App\Shared\PersianFormat::decimal((float) $product->rating_avg) }} از ۵">
                    <x-ui.icon name="star" :size="13" />
                    <span class="tabular-nums">{{ \App\Shared\PersianFormat::decimal((float) $product->rating_avg) }}</span>
                </span>
            @endif
        </div>

        <a href="{{ route('catalog.product', $product->slug) }}" class="no-underline hover:text-brand-700">
            <{{ $headingTag }} class="m-0 line-clamp-2 min-h-[2.9rem] text-sm font-semibold leading-snug text-neutral-900">
                {{ $product->name }}
            </{{ $headingTag }}>
        </a>

        <div class="mt-auto pt-2">
            @if ($price === null)
                <span class="text-xs text-neutral-600">قیمت تعیین نشده است.</span>
            @else
                <x-ui.price
                    :amount="$price->finalAmount"
                    :original-amount="$hasDiscount ? $price->amount : null"
                    :discount-percent="$hasDiscount ? $price->discountPercent : null"
                />
            @endif
        </div>

        <div class="flex items-center justify-between gap-2 border-t border-neutral-200 pt-2.5">
            @if ($available !== null)
                <x-ui.badge
                    :status="$available > 0 ? 'in_stock' : 'out_of_stock'"
                    class="px-2 py-0.5 text-[11px]"
                />
            @else
                <span class="text-[11px] font-medium text-neutral-600">مشاهده کالا</span>
            @endif

            @if ($compareUrl)
                <a href="{{ $compareUrl }}" class="inline-flex items-center gap-1 text-xs font-medium text-neutral-600 no-underline hover:text-brand-700">
                    <x-ui.icon name="plus" :size="13" />
                    <span>مقایسه</span>
                </a>
            @endif
        </div>
    </div>
</article>
