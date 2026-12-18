<?php

namespace WebtopUs\Admin\Fields;

use WebtopUs\Admin\Support\Countries;

/**
 * A country, stored as its two-letter ISO 3166-1 code, such as AM.
 */
class Country extends PresetSelect
{
    /**
     * Get every country as code => name, in the admin's language, such as for a SelectFilter.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return Countries::names();
    }

    protected function presetOptions(): array
    {
        return self::all();
    }
}
