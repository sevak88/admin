<?php

namespace WebtopUs\Admin\Support;

class Assets
{
    /**
     * Get the cache-busting version of the published assets, or null when they are missing.
     */
    public static function version(string $file = 'admin.js'): ?string
    {
        $path = public_path('vendor/admin/'.$file);

        return is_file($path) ? (md5_file($path) ?: null) : null;
    }

    /**
     * Get the URL of a published asset with its version, or null when it is missing.
     */
    public static function url(string $file): ?string
    {
        $version = self::version($file);

        return $version === null ? null : asset('vendor/admin/'.$file).'?v='.$version;
    }
}
