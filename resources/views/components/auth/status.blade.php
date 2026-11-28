{{-- The status message on auth pages, such as a sent reset link. --}}
@if (session('status'))
    <p role="status" {{ $attributes->class('rounded-md bg-accent-soft px-3 py-2 text-sm text-ink') }}>{{ session('status') }}</p>
@endif
