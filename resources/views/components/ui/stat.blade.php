@props([
    'label',
    'value',
    'icon' => 'bar-chart',
    'tone' => 'brand',
    'href' => null,
    'hint' => null,
])

@php
    $iconBg = match ($tone) {
        'accent' => 'bg-accent-100 text-accent-800',
        'success' => 'bg-[var(--color-success-bg)] text-[var(--color-success-text)]',
        'warning' => 'bg-[var(--color-warning-bg)] text-[var(--color-warning-text)]',
        'info' => 'bg-[var(--color-info-bg)] text-[var(--color-info-text)]',
        default => 'bg-brand-50 text-brand-700',
    };
    $displayValue = is_int($value) ? \App\Shared\PersianFormat::number($value) : $value;
    $rawAttr = is_int($value) ? number_format($value) : null;
@endphp

@if ($href)
    <a href="{{ $href }}" class="dk-card flex items-start justify-between gap-3 p-4 no-underline transition hover:border-brand-300 hover:shadow-[var(--shadow-2)]">
@else
    <div class="dk-card flex items-start justify-between gap-3 p-4">
@endif
        <div class="min-w-0 flex-1">
            <div class="text-xs font-medium leading-snug text-neutral-600">{{ $label }}</div>
            <div class="mt-1 font-extrabold leading-snug text-neutral-900 tabular-nums {{ is_int($value) ? 'text-2xl' : 'text-lg xl:text-xl' }}" @if ($rawAttr !== null) data-value="{{ $rawAttr }}" @endif>{{ $displayValue }}</div>
            @if ($hint)
                <div class="mt-1 text-xs text-neutral-600">{{ $hint }}</div>
            @endif
        </div>
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $iconBg }}">
            <x-ui.icon :name="$icon" :size="20" />
        </span>
@if ($href)
    </a>
@else
    </div>
@endif
