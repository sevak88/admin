{{-- The main button of an auth form. --}}
<button type="submit" {{ $attributes->class('w-full rounded-md border border-accent bg-accent px-3 py-2 text-sm font-medium text-accent-ink hover:opacity-90') }}>
    {{ $slot }}
</button>
