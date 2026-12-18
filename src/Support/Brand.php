<?php

namespace WebtopUs\Admin\Support;

/**
 * The host's logo images from `admin.brand`, resolved to URLs.
 *
 * Each logo falls back to the other, so a host with one image sets one key.
 */
class Brand
{
    /**
     * The logo for the light theme, on the auth pages and in the sidebar.
     */
    public static function logoUrl(): ?string
    {
        return self::url(config('admin.brand.logo')) ?? self::url(config('admin.brand.logo_dark'));
    }

    /**
     * The logo for the dark theme, on the auth pages and in the sidebar.
     */
    public static function darkLogoUrl(): ?string
    {
        return self::url(config('admin.brand.logo_dark')) ?? self::url(config('admin.brand.logo'));
    }

    /**
     * The card colours of each theme in admin.css, which the accent must stay readable on.
     */
    private const string LIGHT_SURFACE = '#ffffff';

    private const string DARK_SURFACE = '#161e33';

    /**
     * Text on the accent: white, or this near black when it reads better.
     */
    private const string DARK_INK = '#0b1222';

    /**
     * WCAG AA for normal text.
     */
    private const float MINIMUM_CONTRAST = 4.5;

    /**
     * The CSS that sets the accent from `admin.brand.color` and `color_dark`, or null when neither is a valid hex colour.
     *
     * Only hex values pass, so config can never add other CSS. Each theme's accent is moved towards black in the light
     * theme, or white in the dark one, just far enough to read on its card and soft tint.
     */
    public static function colorStyle(): ?string
    {
        $light = self::hex(config('admin.brand.color'));
        $dark = self::hex(config('admin.brand.color_dark'));

        if ($light === null && $dark === null) {
            return null;
        }

        $lightVariables = self::declarations(self::accent($light ?? (string) $dark, self::LIGHT_SURFACE, '#000000', 0.12));
        $darkVariables = self::declarations(self::accent($dark ?? (string) $light, self::DARK_SURFACE, '#ffffff', 0.24));

        return ":root{{$lightVariables}}"
            .":root[data-theme='dark']{{$darkVariables}}"
            ."@media (prefers-color-scheme: dark){:root:not([data-theme='light']){{$darkVariables}}}";
    }

    /**
     * The accent, its text colour and its soft tint for one theme.
     *
     * @return array{accent: string, accent-ink: string, accent-soft: string}
     */
    private static function accent(string $color, string $surface, string $towards, float $softShare): array
    {
        $accent = $color;
        $soft = self::mix($surface, $accent, $softShare);

        for ($step = 1; $step <= 25; $step++) {
            if (self::contrast($accent, $surface) >= self::MINIMUM_CONTRAST && self::contrast($accent, $soft) >= self::MINIMUM_CONTRAST) {
                break;
            }

            $accent = self::mix($color, $towards, $step * 0.04);
            $soft = self::mix($surface, $accent, $softShare);
        }

        $ink = self::contrast('#ffffff', $accent) >= self::contrast(self::DARK_INK, $accent) ? '#ffffff' : self::DARK_INK;

        return ['accent' => $accent, 'accent-ink' => $ink, 'accent-soft' => $soft];
    }

    /**
     * @param  array<string, string>  $variables
     */
    private static function declarations(array $variables): string
    {
        return collect($variables)->map(fn (string $value, string $name): string => "--admin-{$name}:{$value};")->implode('');
    }

    /**
     * A lowercase six-digit hex colour, or null for anything else.
     */
    private static function hex(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($value), $matches) !== 1) {
            return null;
        }

        $digits = strtolower($matches[1]);

        if (strlen($digits) === 3) {
            $digits = $digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2];
        }

        return "#{$digits}";
    }

    /**
     * The colour a share of the way from one colour to another.
     */
    private static function mix(string $from, string $to, float $share): string
    {
        $share = max(0.0, min(1.0, $share));
        $start = self::channels($from);
        $end = self::channels($to);
        $mixed = array_map(fn (int $a, int $b): int => (int) round($a + ($b - $a) * $share), $start, $end);

        return sprintf('#%02x%02x%02x', ...$mixed);
    }

    /**
     * The WCAG contrast ratio of two colours.
     */
    private static function contrast(string $first, string $second): float
    {
        $lighter = max(self::luminance($first), self::luminance($second));
        $darker = min(self::luminance($first), self::luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private static function luminance(string $color): float
    {
        $linear = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($color));

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /**
     * @return array{int, int, int}
     */
    private static function channels(string $color): array
    {
        return [(int) hexdec(substr($color, 1, 2)), (int) hexdec(substr($color, 3, 2)), (int) hexdec(substr($color, 5, 2))];
    }

    /**
     * Keep a full URL as it is, and turn a path into a URL inside the public folder.
     */
    /**
     * The host's own tab and app icon, which replaces the package's icons.
     */
    public static function faviconUrl(): ?string
    {
        return self::url(config('admin.brand.favicon'));
    }

    private static function url(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return asset(trim($value));
    }
}
