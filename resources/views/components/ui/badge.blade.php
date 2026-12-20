@props([
    'status' => null,
    'tone' => null,
    'icon' => null,
    'label' => null,
])

@php
    $meta = $status !== null ? \App\Shared\PersianFormat::statusMeta((string) $status) : null;
    $resolvedTone = $tone ?? ($meta['tone'] ?? 'neutral');
    $resolvedIcon = $icon ?? ($meta['icon'] ?? null);
    $resolvedLabel = $label ?? ($slot->isNotEmpty() ? $slot : ($meta['label'] ?? $status));
    $toneClass = match ($resolvedTone) {
        'success' => 'dk-badge-success',
        'warning' => 'dk-badge-warning',
        'danger' => 'dk-badge-danger',
        'info' => 'dk-badge-info',
        'brand' => 'dk-badge-brand',
        'accent' => 'dk-badge-accent',
        default => 'dk-badge-neutral',
    };
@endphp

<span {{ $attributes->merge(['class' => "dk-badge {$toneClass}"]) }}>
    @if ($resolvedIcon)
        <x-ui.icon :name="$resolvedIcon" :size="13" />
    @endif
    <span>{{ $resolvedLabel }}</span>
</span>
