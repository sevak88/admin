<?php

use Illuminate\Support\Facades\File;

/**
 * Publishes these files into public/vendor/admin for the test, then removes what it added.
 *
 * @param  array<int, string>  $files
 */
function withPublishedIcons(array $files, Closure $test): void
{
    $folder = public_path('vendor/admin');
    $added = [];
    File::ensureDirectoryExists($folder);

    foreach ($files as $file) {
        if (! is_file("{$folder}/{$file}")) {
            File::put("{$folder}/{$file}", $file);
            $added[] = "{$folder}/{$file}";
        }
    }

    try {
        $test();
    } finally {
        File::delete($added);

        if (File::isEmptyDirectory($folder)) {
            File::deleteDirectory($folder);
        }
    }
}

it('describes the admin as an app with the package icons', function () {
    config()->set('app.name', 'Ember Roasters');

    withPublishedIcons(['icon-192.png', 'icon-512.png', 'icon-maskable-512.png'], function () {
        $response = $this->get(route('admin.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
        $manifest = $response->json();

        expect($manifest['name'])->toBe('Ember Roasters')
            ->and($manifest['start_url'])->toBe(route('admin.app'))
            ->and($manifest['scope'])->toBe(route('admin.app'))
            ->and($manifest['display'])->toBe('standalone')
            ->and(array_column($manifest['icons'], 'purpose'))->toBe(['any', 'any', 'maskable'])
            ->and($manifest['icons'][0]['src'])->toStartWith(asset('vendor/admin/icon-192.png').'?v=')
            ->and($manifest['icons'][2]['sizes'])->toBe('512x512');
    });
});

it('needs no login', function () {
    $this->get(route('admin.manifest'))->assertOk();
});

it('lists the host favicon instead of the package icons', function () {
    config()->set('admin.brand.favicon', 'images/favicon.png');

    withPublishedIcons(['icon-192.png'], function () {
        expect($this->get(route('admin.manifest'))->json('icons'))->toBe([['src' => asset('images/favicon.png'), 'sizes' => 'any']]);
    });
});

it('lists no icons that are not published', function () {
    expect($this->get(route('admin.manifest'))->json('icons'))->toBe([]);
});

it('links the icons and the manifest on the login page', function () {
    withPublishedIcons(['admin.js', 'favicon.svg', 'favicon.ico', 'apple-touch-icon.png'], function () {
        $content = (string) $this->get(route('admin.login'))->assertOk()->getContent();

        expect($content)->toContain('<link rel="icon" href="'.asset('vendor/admin/favicon.svg').'?v=')
            ->and($content)->toContain('<link rel="icon" href="'.asset('vendor/admin/favicon.ico').'?v=')
            ->and($content)->toContain('<link rel="apple-touch-icon" href="'.asset('vendor/admin/apple-touch-icon.png').'?v=')
            ->and($content)->toContain('<link rel="manifest" href="'.route('admin.manifest').'">');

        config()->set('admin.brand.favicon', 'https://cdn.example.test/icon.png');

        $branded = (string) $this->get(route('admin.login'))->assertOk()->getContent();

        expect($branded)->toContain('<link rel="icon" href="https://cdn.example.test/icon.png">')
            ->and($branded)->not->toContain('vendor/admin/favicon.svg');
    });
});
