@props([
    'caption' => null,
])

<div {{ $attributes->merge(['class' => 'dk-table-wrap']) }}>
    <table class="dk-table">
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif
        {{ $slot }}
    </table>
</div>
