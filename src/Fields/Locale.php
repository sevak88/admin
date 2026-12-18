<?php

namespace WebtopUs\Admin\Fields;

use WebtopUs\Admin\Support\Languages;

/**
 * A language, stored as its two-letter ISO 639-1 code, such as hy. Regional codes can be offered with add().
 */
class Locale extends PresetSelect
{
    /**
     * Get every language as code => name, in the admin's language, such as for a SelectFilter.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return Languages::names();
    }

    protected function presetOptions(): array
    {
        return self::all();
    }
}
