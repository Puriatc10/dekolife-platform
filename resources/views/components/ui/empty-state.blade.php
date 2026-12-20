@props([
    'title',
    'description' => null,
    'icon' => 'package',
])

<div role="status" {{ $attributes->merge(['class' => 'dk-empty']) }}>
    <div class="dk-empty-icon">
        <x-ui.icon :name="$icon" :size="24" />
    </div>
    <p class="m-0 text-base font-bold text-neutral-900">{{ $title }}</p>
    @if ($description)
        <p class="m-0 max-w-md text-sm text-neutral-600">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
