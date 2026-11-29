<?php

namespace Sevak88\Admin\Support;

use Illuminate\Support\Str;
use LogicException;

/**
 * The names of the Lucide icons in dist/admin-icons.js, from the list the same build writes, so the two always match.
 */
final class IconNames
{
    /** @var array<string, string>|null */
    private static ?array $labels = null;

    /**
     * Get every name with its words, such as `shopping-cart` => `Shopping Cart`.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return self::$labels ??= self::read();
    }

    /**
     * @return array<string, string>
     */
    private static function read(): array
    {
        $path = __DIR__.'/../../dist/admin-icons.json';
        $names = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($names)) {
            throw new LogicException('The list of icons in dist/admin-icons.json is missing. Run npm run build in the package.');
        }

        $labels = [];

        foreach ($names as $name) {
            $labels[(string) $name] = Str::headline((string) $name);
        }

        return $labels;
    }
}
