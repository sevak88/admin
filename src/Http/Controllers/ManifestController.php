<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use WebtopUs\Admin\Support\Assets;
use WebtopUs\Admin\Support\Brand;

class ManifestController
{
    /** The navy of the package's icons, so the splash screen matches them. */
    private const string BACKGROUND = '#111c35';

    /**
     * The web app manifest, so browsers can install the admin. Public, because the login page links it.
     */
    public function __invoke(): JsonResponse
    {
        $name = (string) config('app.name');
        $home = route('admin.app');

        return response()->json([
            'name' => $name,
            'short_name' => $name,
            'start_url' => $home,
            // A prefix of start_url, or browsers ignore it.
            'scope' => $home,
            'display' => 'standalone',
            'background_color' => self::BACKGROUND,
            'theme_color' => self::BACKGROUND,
            'icons' => $this->icons(),
        ], options: JSON_UNESCAPED_SLASHES)->header('Content-Type', 'application/manifest+json');
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function icons(): array
    {
        $favicon = Brand::faviconUrl();

        if ($favicon !== null) {
            return [['src' => $favicon, 'sizes' => 'any']];
        }

        $icons = [
            ['icon-192.png', '192x192', 'any'],
            ['icon-512.png', '512x512', 'any'],
            ['icon-maskable-512.png', '512x512', 'maskable'],
        ];

        return array_values(array_filter(array_map(function (array $icon): ?array {
            $url = Assets::url($icon[0]);

            return $url === null ? null : ['src' => $url, 'sizes' => $icon[1], 'type' => 'image/png', 'purpose' => $icon[2]];
        }, $icons)));
    }
}
