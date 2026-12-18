<?php

namespace WebtopUs\Admin\Support;

use Closure;
use Collator;
use Illuminate\Support\Str;

/**
 * Names codes in the admin's language with PHP's intl extension, or in English without it.
 *
 * @internal
 */
final class IntlNames
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    /**
     * Get code => name, sorted by name.
     *
     * @param  array<string, string>  $englishNames
     * @param  Closure(string, string): (string|false)  $translate  Gets a code and a locale. Only called with intl.
     * @return array<string, string>
     */
    public static function for(string $list, array $englishNames, Closure $translate): array
    {
        $locale = app()->getLocale();

        return self::$cache["{$list}.{$locale}"] ??= self::build($englishNames, $translate, $locale);
    }

    /**
     * @param  array<string, string>  $englishNames
     * @param  Closure(string, string): (string|false)  $translate
     * @return array<string, string>
     */
    private static function build(array $englishNames, Closure $translate, string $locale): array
    {
        $names = $englishNames;

        if (extension_loaded('intl')) {
            foreach ($names as $code => $englishName) {
                $name = $translate($code, $locale);

                // A code intl has no name for comes back as itself.
                $names[$code] = is_string($name) && $name !== '' && strcasecmp($name, $code) !== 0 ? Str::ucfirst($name) : $englishName;
            }

            $collator = Collator::create($locale);

            if ($collator !== null) {
                $collator->asort($names);

                return $names;
            }
        }

        uasort($names, fn (string $first, string $second): int => strcasecmp(Str::ascii($first), Str::ascii($second)));

        return $names;
    }
}
