<?php

namespace WebtopUs\Admin\Support;

/**
 * Keeps hosts' code that names the package's classes under the old Sevak88\Admin namespace working.
 *
 * The package was renamed from sevak88/admin to webtop-us/admin. The first time code uses an old name, every class
 * of the package is aliased under its old name at once, with one deprecation notice. One at a time is not enough:
 * PHP never autoloads a name that appears only in a type declaration, so a policy method type-hinting the old
 * AdminUser would refuse the current one. Hosts that use no old name never pay for this. The aliases go in 2.0.
 */
final class LegacyNamespace
{
    public const string OLD = 'Sevak88\\Admin\\';

    public const string CURRENT = 'WebtopUs\\Admin\\';

    private static bool $registered = false;

    private static bool $aliased = false;

    /**
     * Add the autoloader that resolves old class names. Composer runs this through src/legacy-namespace.php.
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        spl_autoload_register(self::load(...));
        self::$registered = true;
    }

    /**
     * Alias every class when the first old name is asked for.
     */
    public static function load(string $class): void
    {
        if (self::$aliased || ! str_starts_with($class, self::OLD)) {
            return;
        }

        self::aliasAll();

        if (self::exists($class)) {
            trigger_error("{$class} is deprecated. Use ".self::current($class).': the package is now webtop-us/admin. Run php artisan admin:doctor to find every old class name.', E_USER_DEPRECATED);
        }
    }

    /**
     * Alias every class, interface, trait and enum in src under its old name.
     */
    public static function aliasAll(): void
    {
        if (self::$aliased) {
            return;
        }

        self::$aliased = true;
        $root = dirname(__DIR__).DIRECTORY_SEPARATOR;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php' || ! ctype_upper($file->getFilename()[0])) {
                continue;
            }

            $relative = str_replace(DIRECTORY_SEPARATOR, '\\', substr($file->getPathname(), strlen($root), -4));
            $current = self::CURRENT.$relative;
            $old = self::OLD.$relative;

            if (! self::exists($old, autoload: false) && self::exists($current)) {
                class_alias($current, $old);
            }
        }
    }

    /**
     * The new name of a class named under the old namespace, or the name unchanged.
     */
    public static function current(string $class): string
    {
        return str_starts_with($class, self::OLD) ? self::CURRENT.substr($class, strlen(self::OLD)) : $class;
    }

    private static function exists(string $class, bool $autoload = true): bool
    {
        return class_exists($class, $autoload) || interface_exists($class, $autoload) || trait_exists($class, $autoload);
    }
}
