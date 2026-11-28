{{-- The logo above the auth forms. It shows the admin.brand images, or the first letter of the application's name. --}}
@php($logoUrl = \Sevak88\Admin\Support\Brand::logoUrl())
@php($darkLogoUrl = \Sevak88\Admin\Support\Brand::darkLogoUrl())

@if ($logoUrl !== null && $logoUrl === $darkLogoUrl)
    <img src="{{ $logoUrl }}" alt="" class="h-11 w-auto max-w-48 object-contain">
@elseif ($logoUrl !== null)
    <img src="{{ $logoUrl }}" alt="" data-admin-logo="light" class="h-11 w-auto max-w-48 object-contain">
    <img src="{{ $darkLogoUrl }}" alt="" data-admin-logo="dark" class="h-11 w-auto max-w-48 object-contain">
@else
    <span class="flex size-11 items-center justify-center rounded-xl bg-accent text-lg font-semibold text-accent-ink shadow-control" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) config('app.name'), 0, 1)) }}</span>
@endif
