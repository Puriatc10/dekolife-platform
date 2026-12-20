@props([
    'name',
    'label' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'required' => false,
    'hint' => null,
    'error' => null,
    'dir' => null,
    'textarea' => false,
    'rows' => 3,
    'select' => false,
    'passwordToggle' => false,
])

@php
    $fieldId = $id ?? str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $errorMessage = $error ?? ($errors->has($errorKey) ? $errors->first($errorKey) : null);
    $describedBy = collect([
        $hint ? $fieldId.'-hint' : null,
        $errorMessage ? $fieldId.'-error' : null,
    ])->filter()->implode(' ');
    $inputValue = old($errorKey, $value);
@endphp

<div class="dk-field">
    @if ($label)
        <label for="{{ $fieldId }}" class="dk-label">
            {{ $label }}@if ($required)<span class="dk-label-req" aria-hidden="true">*</span>@endif
        </label>
    @endif

    @if ($textarea)
        <textarea
            id="{{ $fieldId }}"
            name="{{ $name }}"
            rows="{{ $rows }}"
            @if ($required) required @endif
            @if ($dir) dir="{{ $dir }}" @endif
            @if ($errorMessage) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => 'dk-textarea']) }}
        >{{ $inputValue }}</textarea>
    @elseif ($select)
        <select
            id="{{ $fieldId }}"
            name="{{ $name }}"
            @if ($required) required @endif
            @if ($dir) dir="{{ $dir }}" @endif
            @if ($errorMessage) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => 'dk-select']) }}
        >
            {{ $slot }}
        </select>
    @elseif ($passwordToggle && $type === 'password')
        <div class="relative flex items-center">
            <input
                id="{{ $fieldId }}"
                name="{{ $name }}"
                type="password"
                value="{{ $inputValue }}"
                @if ($required) required @endif
                @if ($dir) dir="{{ $dir }}" @endif
                @if ($errorMessage) aria-invalid="true" @endif
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                {{ $attributes->merge(['class' => 'dk-input pe-12']) }}
            >
            <button
                type="button"
                data-password-toggle="{{ $fieldId }}"
                aria-label="نمایش گذرواژه"
                aria-pressed="false"
                class="absolute inset-y-0 end-0 flex w-11 items-center justify-center rounded-e-lg text-neutral-600 hover:text-neutral-900"
            >
                <x-ui.icon name="eye" :size="18" />
            </button>
        </div>
    @else
        <input
            id="{{ $fieldId }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($type !== 'password') value="{{ $inputValue }}" @endif
            @if ($required) required @endif
            @if ($dir) dir="{{ $dir }}" @endif
            @if ($errorMessage) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => 'dk-input '.($dir === 'ltr' ? 'numeric-ltr w-full' : '')]) }}
        >
    @endif

    @if ($hint)
        <p id="{{ $fieldId }}-hint" class="dk-hint">{{ $hint }}</p>
    @endif

    @if ($errorMessage)
        <p id="{{ $fieldId }}-error" class="dk-field-error" role="alert">
            <x-ui.icon name="x-circle" :size="14" />
            <span>{{ $errorMessage }}</span>
        </p>
    @endif
</div>
