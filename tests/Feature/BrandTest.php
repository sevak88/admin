<?php

use Illuminate\Support\Facades\File;
use WebtopUs\Admin\Support\Brand;

it('has no logo by default', function () {
    expect(Brand::logoUrl())->toBeNull()
        ->and(Brand::darkLogoUrl())->toBeNull();
});

it('turns a path into a URL inside the public folder', function () {
    config()->set('admin.brand.logo', 'images/logo.svg');
    config()->set('admin.brand.logo_dark', '/images/logo-dark.svg');

    expect(Brand::logoUrl())->toBe(asset('images/logo.svg'))
        ->and(Brand::darkLogoUrl())->toBe(asset('images/logo-dark.svg'));
});

it('keeps a full URL as it is', function () {
    config()->set('admin.brand.logo', 'https://cdn.example.test/logo.png');

    expect(Brand::logoUrl())->toBe('https://cdn.example.test/logo.png');
});

it('uses the one logo that is set for both backgrounds', function (string $key) {
    config()->set("admin.brand.{$key}", 'images/logo.svg');

    expect(Brand::logoUrl())->toBe(asset('images/logo.svg'))
        ->and(Brand::darkLogoUrl())->toBe(asset('images/logo.svg'));
})->with(['logo', 'logo_dark']);

it('has no favicon of the host by default, and turns one into a URL', function () {
    expect(Brand::faviconUrl())->toBeNull();

    config()->set('admin.brand.favicon', ' images/favicon.svg ');

    expect(Brand::faviconUrl())->toBe(asset('images/favicon.svg'));
});

it('treats an empty value as no logo', function () {
    config()->set('admin.brand.logo', '  ');
    config()->set('admin.brand.logo_dark', 'images/logo-dark.svg');

    expect(Brand::logoUrl())->toBe(asset('images/logo-dark.svg'));
});

/**
 * The value of one CSS variable in the first rule of the brand style, which is the light theme's.
 */
function brandVariable(string $style, string $name, bool $dark = false): ?string
{
    $rule = $dark ? str($style)->after(":root[data-theme='dark']{")->before('}') : str($style)->after(':root{')->before('}');

    return preg_match('/--admin-'.preg_quote($name, '/').':([^;]+);/', (string) $rule, $matches) === 1 ? $matches[1] : null;
}

it('prints no colour style by default', function () {
    expect(Brand::colorStyle())->toBeNull();
});

it('ignores a brand colour that is not a hex value', function (string $value) {
    config()->set('admin.brand.color', $value);

    expect(Brand::colorStyle())->toBeNull();
})->with(['red', '#12', '#12345g', 'url(evil)', '#fff;}body{display:none', '  ']);

it('uses a readable brand colour unchanged in the light theme', function () {
    config()->set('admin.brand.color', '#0F766E');

    $style = Brand::colorStyle();

    expect(brandVariable($style, 'accent'))->toBe('#0f766e')
        ->and(brandVariable($style, 'accent-ink'))->toBe('#ffffff')
        ->and(brandVariable($style, 'accent-soft'))->toMatch('/^#[0-9a-f]{6}$/');
});

it('accepts three-digit hex values without the hash', function () {
    config()->set('admin.brand.color', '06c');

    expect(brandVariable(Brand::colorStyle(), 'accent'))->toBe('#0066cc');
});

it('darkens a pale brand colour until text on it and on cards is readable', function () {
    config()->set('admin.brand.color', '#ffd500');

    $accent = brandVariable(Brand::colorStyle(), 'accent');

    expect($accent)->not->toBe('#ffd500')
        ->and(contrastRatio($accent, '#ffffff'))->toBeGreaterThanOrEqual(4.5);
});

it('gives the dark theme a lighter shade of a dark brand colour', function () {
    config()->set('admin.brand.color', '#1e3a8a');

    $dark = brandVariable(Brand::colorStyle(), 'accent', dark: true);

    expect(contrastRatio($dark, '#161e33'))->toBeGreaterThanOrEqual(4.5)
        ->and(brandVariable(Brand::colorStyle(), 'accent-ink', dark: true))->toBe('#0b1222');
});

it('uses color_dark for the dark theme and the device setting', function () {
    config()->set('admin.brand.color', '#0f766e');
    config()->set('admin.brand.color_dark', '#5eead4');

    $style = Brand::colorStyle();

    expect(brandVariable($style, 'accent', dark: true))->toBe('#5eead4')
        ->and($style)->toContain("@media (prefers-color-scheme: dark){:root:not([data-theme='light']){--admin-accent:#5eead4;");
});

it('prints the brand style after the stylesheet on the login page', function () {
    $script = public_path('vendor/admin/admin.js');
    $existed = is_file($script);
    File::ensureDirectoryExists(dirname($script));

    if (! $existed) {
        File::put($script, '');
    }

    try {
        config()->set('admin.brand.color', '#0f766e');

        $content = (string) $this->get(route('admin.login'))->assertOk()->getContent();

        expect($content)->toContain('<style>:root{--admin-accent:#0f766e;')
            ->and(strpos($content, '<style>:root{'))->toBeGreaterThan(strpos($content, 'admin.css'));
    } finally {
        if (! $existed) {
            File::delete($script);

            if (File::isEmptyDirectory(dirname($script))) {
                File::deleteDirectory(dirname($script));
            }
        }
    }
});

/**
 * The WCAG contrast ratio of two hex colours, worked out apart from Brand.
 */
function contrastRatio(string $first, string $second): float
{
    $luminance = function (string $hex): float {
        $channels = array_map(fn (string $pair): float => hexdec($pair) / 255, str_split(ltrim($hex, '#'), 2));
        $linear = array_map(fn (float $value): float => $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4, $channels);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    };

    [$lighter, $darker] = [max($luminance($first), $luminance($second)), min($luminance($first), $luminance($second))];

    return ($lighter + 0.05) / ($darker + 0.05);
}
