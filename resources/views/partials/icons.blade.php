{{-- The tab and app icons: the host's favicon from the config, or the package's icons, and the web app manifest. --}}
@if ($faviconUrl = \WebtopUs\Admin\Support\Brand::faviconUrl())
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
@elseif (\WebtopUs\Admin\Support\Assets::version('favicon.svg') !== null)
    <link rel="icon" href="{{ \WebtopUs\Admin\Support\Assets::url('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ \WebtopUs\Admin\Support\Assets::url('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ \WebtopUs\Admin\Support\Assets::url('apple-touch-icon.png') }}">
@endif
<link rel="manifest" href="{{ route('admin.manifest') }}">
