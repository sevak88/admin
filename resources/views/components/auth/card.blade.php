{{-- The box around an auth form. With an action it is a form with a CSRF token, otherwise a plain box. --}}
@props(['action' => null])

@if ($action)
    <form method="POST" action="{{ $action }}" {{ $attributes->class('flex flex-col gap-4 rounded-lg border border-line bg-surface p-6 shadow-card') }}>
        @csrf
        {{ $slot }}
    </form>
@else
    <div {{ $attributes->class('flex flex-col gap-4 rounded-lg border border-line bg-surface p-6 text-sm shadow-card') }}>
        {{ $slot }}
    </div>
@endif
