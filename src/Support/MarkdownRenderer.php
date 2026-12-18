<?php

namespace WebtopUs\Admin\Support;

use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use WebtopUs\Admin\Fields\RichText;

/**
 * Turns Markdown into HTML that is safe to show.
 *
 * HTML inside the Markdown is escaped, and the result passes an allow-list of
 * what Markdown itself produces, so it holds even if one of the two has a flaw.
 */
final class MarkdownRenderer
{
    /**
     * What GitHub-flavoured Markdown produces, with the attributes each element keeps.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED_ELEMENTS = [
        ...RichText::ALLOWED_ELEMENTS,
        'h1' => [], 'h5' => [], 'h6' => [], 'del' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['align'], 'td' => ['align'],
    ];

    /** @var array<int, HtmlSanitizer> */
    private static array $sanitizers = [];

    /**
     * Render Markdown. Without images, an image shows as its alt text.
     */
    public static function render(?string $markdown, bool $allowsImages = false): ?string
    {
        if ($markdown === null || trim($markdown) === '') {
            return null;
        }

        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 50]);

        if (! $allowsImages) {
            $html = (string) preg_replace('/<img\b[^>]*\balt="([^"]*)"[^>]*>/i', '$1', $html);
        }

        $html = trim((self::$sanitizers[(int) $allowsImages] ??= new HtmlSanitizer(self::config($allowsImages)))->sanitize($html));

        // The sanitizer blanks an unsafe image source but keeps the tag, so drop images left without one.
        $html = trim((string) preg_replace('#<img\b(?![^>]*\ssrc=")[^>]*>#i', '', $html));

        return $html === '' ? null : $html;
    }

    private static function config(bool $allowsImages): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(RichText::LINK_SCHEMES)
            ->allowRelativeLinks()
            ->withMaxInputLength(-1);

        foreach (self::ALLOWED_ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return $allowsImages
            ? $config->allowElement('img', ['src', 'alt'])->allowMediaSchemes(RichText::IMAGE_SCHEMES)->allowRelativeMedias()
            : $config;
    }
}
