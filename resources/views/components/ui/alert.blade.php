@props([
    'tone' => 'info',
    'title' => null,
    'icon' => null,
])

@php
    $toneClass = match ($tone) {
        'success' => 'dk-alert-success',
        'warning' => 'dk-alert-warning',
        'danger' => 'dk-alert-danger',
        default => 'dk-alert-info',
    };
    $resolvedIcon = $icon ?? match ($tone) {
        'success' => 'check-circle',
        'warning' => 'alert-triangle',
        'danger' => 'x-circle',
        default => 'info',
    };
    $role = in_array($tone, ['danger', 'warning'], true) ? 'alert' : 'status';
@endphp

<div role="{{ $role }}" {{ $attributes->merge(['class' => "dk-alert {$toneClass}"]) }}>
    <x-ui.icon :name="$resolvedIcon" :size="18" class="mt-0.5" />
    <div class="min-w-0 flex-1">
        @if ($title)
            <div class="mb-0.5 font-bold">{{ $title }}</div>
        @endif
        <div>{{ $slot }}</div>
    </div>
</div>
