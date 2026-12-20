@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'icon' => null,
])

@php
    $variantClass = match ($variant) {
        'secondary' => 'dk-btn-secondary',
        'ghost' => 'dk-btn-ghost',
        'danger' => 'dk-btn-danger',
        'accent' => 'dk-btn-accent',
        'link' => 'dk-btn-link',
        default => 'dk-btn-primary',
    };
    $sizeClass = match ($size) {
        'sm' => 'dk-btn-sm',
        'lg' => 'dk-btn-lg',
        default => '',
    };
    $classes = trim("dk-btn {$variantClass} {$sizeClass}");
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" :size="$size === 'sm' ? 16 : 18" />
        @endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" :size="$size === 'sm' ? 16 : 18" />
        @endif
        {{ $slot }}
    </button>
@endif
