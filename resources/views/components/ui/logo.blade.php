@props([
    'variant' => 'default',
    'size' => 'md',
])

@php
    $markSize = $size === 'lg' ? 38 : ($size === 'sm' ? 28 : 34);
    $isLight = $variant === 'light';
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 shrink-0']) }}>
    <svg width="{{ $markSize }}" height="{{ $markSize }}" viewBox="0 0 36 36" fill="none" aria-hidden="true">
        <rect width="36" height="36" rx="9" fill="{{ $isLight ? '#FFFFFF' : '#1B715E' }}"/>
        <path d="M10 10h9v7h-9z" fill="{{ $isLight ? '#1B715E' : '#FFFFFF' }}" fill-opacity="0.95"/>
        <path d="M21 10h5v16h-5z" fill="{{ $isLight ? '#D4922C' : '#F1CE95' }}"/>
        <path d="M10 19h9v7h-9z" fill="{{ $isLight ? '#1B715E' : '#FFFFFF' }}" fill-opacity="0.72"/>
    </svg>
    <span class="flex flex-col leading-tight">
        <span class="font-extrabold tracking-normal {{ $size === 'lg' ? 'text-xl' : ($size === 'sm' ? 'text-base' : 'text-lg') }} {{ $isLight ? 'text-white' : 'text-neutral-900' }}">
            {{ config('app.brand.fa') }}
        </span>
        @if ($size !== 'sm')
            <span class="hidden text-[11px] font-medium sm:inline {{ $isLight ? 'text-brand-100' : 'text-neutral-600' }}">
                بازار مصالح و دکوراسیون
            </span>
        @endif
    </span>
</span>
