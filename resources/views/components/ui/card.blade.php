@props([
    'padding' => 'default',
    'title' => null,
    'subtitle' => null,
])

@php
    $padClass = match ($padding) {
        'none' => '',
        'sm' => 'dk-card-pad-sm',
        default => 'dk-card-pad',
    };
@endphp

<div {{ $attributes->merge(['class' => 'dk-card '.($title !== null ? '' : $padClass)]) }}>
    @if ($title !== null || isset($header))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3.5 md:px-6">
            <div class="min-w-0">
                @if ($title !== null)
                    <h2 class="m-0 text-base font-bold text-neutral-900 md:text-lg">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="mt-0.5 mb-0 text-xs text-neutral-600">{{ $subtitle }}</p>
                @endif
                @isset($header)
                    {{ $header }}
                @endisset
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </div>
        <div class="{{ $padClass }}">
            {{ $slot }}
        </div>
    @else
        {{ $slot }}
    @endif
</div>
