@props([
    'amount',
    'originalAmount' => null,
    'discountPercent' => null,
    'unit' => true,
    'size' => 'md',
])

@php
    $intAmount = $amount instanceof \App\Shared\Money ? $amount->toToman() : (int) $amount;
    $intOriginal = $originalAmount instanceof \App\Shared\Money ? $originalAmount->toToman() : ($originalAmount !== null ? (int) $originalAmount : null);
    $sizeClass = match ($size) {
        'lg' => 'text-xl md:text-2xl',
        'sm' => 'text-sm',
        default => 'text-base',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex flex-col gap-0.5']) }}>
    @if ($intOriginal !== null && $discountPercent !== null && (int) $discountPercent > 0)
        <span class="inline-flex items-center gap-1.5">
            <span class="dk-price-strike" data-amount="{{ number_format($intOriginal) }}">{{ \App\Shared\PersianFormat::number($intOriginal) }}</span>
            <span class="dk-badge dk-badge-accent px-1.5 py-0.5 text-[11px]">{{ \App\Shared\PersianFormat::percent((int) $discountPercent) }}</span>
        </span>
    @endif
    <span class="dk-price-amount {{ $sizeClass }}" data-amount="{{ number_format($intAmount) }}">
        {{ \App\Shared\PersianFormat::number($intAmount) }}@if ($unit)&nbsp;<span class="dk-price-unit">تومان</span>@endif
    </span>
</span>
