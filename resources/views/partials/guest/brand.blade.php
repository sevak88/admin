{{-- The logo above the auth forms. It shows the admin.brand images, or the package's own logo, which is also drawn in the sidebar part. --}}
@php($logoUrl = \WebtopUs\Admin\Support\Brand::logoUrl())
@php($darkLogoUrl = \WebtopUs\Admin\Support\Brand::darkLogoUrl())

@if ($logoUrl !== null && $logoUrl === $darkLogoUrl)
    <img src="{{ $logoUrl }}" alt="" class="h-11 w-auto max-w-48 object-contain">
@elseif ($logoUrl !== null)
    <img src="{{ $logoUrl }}" alt="" data-admin-logo="light" class="h-11 w-auto max-w-48 object-contain">
    <img src="{{ $darkLogoUrl }}" alt="" data-admin-logo="dark" class="h-11 w-auto max-w-48 object-contain">
@else
    <svg viewBox="0 0 40 40" class="size-11 text-ink" data-admin-default-logo aria-hidden="true">
        <path class="fill-current" d="M3.5 0h6a3.5 3.5 0 0 1 3.5 3.5v33a3.5 3.5 0 0 1 -3.5 3.5h-6a3.5 3.5 0 0 1 -3.5 -3.5v-33a3.5 3.5 0 0 1 3.5 -3.5zM20.5 26h16a3.5 3.5 0 0 1 3.5 3.5v7a3.5 3.5 0 0 1 -3.5 3.5h-16a3.5 3.5 0 0 1 -3.5 -3.5v-7a3.5 3.5 0 0 1 3.5 -3.5z" />
        <rect class="fill-accent" x="17" width="23" height="22" rx="3.5" />
    </svg>
@endif
