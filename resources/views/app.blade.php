{{-- The page that loads the admin app. The app depends on it, so change it with care. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @include('admin::partials.theme')
    @if ($assetVersion)
        <link rel="stylesheet" href="{{ asset('vendor/admin/admin.css') }}?v={{ $assetVersion }}">
        {{-- admin.brand.color: built from validated hex values only, so it is printed raw. --}}
        @if ($brandColorStyle = \WebtopUs\Admin\Support\Brand::colorStyle())
            <style>{!! $brandColorStyle !!}</style>
        @endif
        <script>window.AdminConfig = {{ Js::from($config) }};</script>
        <script type="module" src="{{ asset('vendor/admin/admin.js') }}?v={{ $assetVersion }}"></script>
        @foreach ($pluginStyles as $pluginStyle)
            <link rel="stylesheet" href="{{ $pluginStyle }}">
        @endforeach
        @foreach ($pluginScripts as $pluginScript)
            <script type="module" src="{{ $pluginScript }}"></script>
        @endforeach
    @endif
    @include('admin::partials.icons')
    @include('admin::partials.head')
</head>
<body>
    @if ($assetVersion)
        <div id="admin"></div>
    @else
        <p>The admin assets are missing. Run <code>php artisan vendor:publish --tag=admin-assets</code>.</p>
    @endif
</body>
</html>
