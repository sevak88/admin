<?php

namespace WebtopUs\Admin\Support;

class Translations
{
    /**
     * Get the frontend strings for the current locale.
     *
     * Laravel loads a translation file as a whole, so a partly translated
     * language is merged over English to keep every key available.
     *
     * @return array<string, string>
     */
    public static function forFrontend(): array
    {
        $base = __('admin::ui', [], 'en');
        $translated = __('admin::ui');

        return array_replace(is_array($base) ? $base : [], is_array($translated) ? $translated : []);
    }
}
