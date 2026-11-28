{{-- A labelled auth page input, with its error. admin.js replaces the input with the admin's own. --}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'autocomplete' => null,
    'required' => true,
    'autofocus' => false,
    'inputmode' => null,
])

@php($inputId = $attributes->get('id', $name))

<div>
    <div class="flex items-baseline justify-between gap-2">
        <label for="{{ $inputId }}" class="block text-sm font-medium">{{ $label }} @if ($required)@include('admin::partials.required')@endif</label>
        {{ $aside ?? '' }}
    </div>
    <div data-admin-input class="mt-1">
        <input
            id="{{ $inputId }}"
            type="{{ $type }}"
            name="{{ $name }}"
            @if ($value !== null) value="{{ $value }}" @endif
            @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @if ($inputmode) inputmode="{{ $inputmode }}" @endif
            @required($required)
            @if ($autofocus) autofocus @endif
            @error($name) aria-invalid="true" aria-describedby="{{ $inputId }}-error" @enderror
            class="w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink aria-invalid:border-danger"
        >
    </div>
    @error($name)
        <p id="{{ $inputId }}-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
    @enderror
</div>
