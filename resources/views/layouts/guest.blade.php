{{-- The layout of the auth pages, around each form. --}}
@php($assetVersion = \WebtopUs\Admin\Support\Assets::version())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('heading')</title>
    @include('admin::partials.theme')
    @if ($assetVersion)
        <link rel="stylesheet" href="{{ asset('vendor/admin/admin.css') }}?v={{ $assetVersion }}">
        {{-- admin.brand.color: built from validated hex values only, so it is printed raw. --}}
        @if ($brandColorStyle = \WebtopUs\Admin\Support\Brand::colorStyle())
            <style>{!! $brandColorStyle !!}</style>
        @endif
        <script>window.AdminConfig = {{ Js::from(\WebtopUs\Admin\Support\FrontendConfig::make()) }};</script>
        <script type="module" src="{{ asset('vendor/admin/admin.js') }}?v={{ $assetVersion }}"></script>
    @endif
    @include('admin::partials.icons')
    @include('admin::partials.head')
</head>
<body>
    <div class="flex min-h-dvh flex-col">
        @include('admin::partials.guest.header')

        <main class="flex grow items-center justify-center px-4 pb-16">
            <div class="w-full max-w-sm">
                <div class="mb-6 flex flex-col items-center gap-3 text-center">
                    @include('admin::partials.guest.brand')
                    <h1 class="text-2xl font-semibold tracking-tight">@yield('heading')</h1>
                </div>

                @yield('content')
            </div>
        </main>

        @include('admin::partials.guest.footer')
    </div>
</body>
</html>
