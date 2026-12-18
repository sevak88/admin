<?php

namespace WebtopUs\Admin\Support;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\DB;
use Throwable;
use WebtopUs\Admin\Roles\Roles;

/**
 * The system information menu in the top bar: who may open it, and what it shows.
 *
 * Every admin may while roles are off, and only super admins while they are on. It never includes credentials, host names, addresses or file paths.
 */
final class SystemInfo
{
    public static function isEnabled(): bool
    {
        return (bool) config('admin.system_info.enabled');
    }

    public static function isVisibleTo(mixed $user): bool
    {
        return self::isEnabled() && (! Roles::isEnabled() || Roles::isSuperAdmin($user));
    }

    /**
     * The groups of rows, in the order they are shown. A value that cannot be read is null.
     *
     * @return list<array{key: string, label: string, items: list<array{key: string, label: string, value: ?string, warning: ?string}>}>
     */
    public static function describe(): array
    {
        $debugs = (bool) config('app.debug');

        return [
            self::group('application', [
                self::item('environment', (string) app()->environment()),
                self::item('debug', self::onOrOff($debugs), $debugs && app()->isProduction() ? self::text('debug_warning') : null),
                self::item('timezone', (string) config('app.timezone')),
                self::item('time', now()->format('Y-m-d H:i:s')),
            ]),
            self::group('versions', [
                self::item('admin', self::packageVersion()),
                self::item('laravel', app()->version()),
                self::item('php', PHP_VERSION),
            ]),
            self::group('services', [
                self::item('database', self::database()),
                self::item('cache', self::name(config('cache.default'))),
                self::item('queue', self::name(config('queue.default'))),
                self::item('session', self::name(config('session.driver'))),
                self::item('mail', self::name(config('mail.default'))),
            ]),
            self::group('server', [
                self::item('os', trim(PHP_OS_FAMILY.' '.php_uname('r'))),
                self::item('web_server', self::name(request()->server('SERVER_SOFTWARE'))),
                self::item('memory_limit', self::memoryLimit()),
                self::item('upload_limit', self::text('upload_limit_value', [
                    'file' => (string) ini_get('upload_max_filesize'),
                    'request' => (string) ini_get('post_max_size'),
                ])),
                self::item('opcache', self::onOrOff(filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN))),
                self::item('disk', self::freeDisk()),
            ]),
        ];
    }

    /**
     * @param  list<array{key: string, label: string, value: ?string, warning: ?string}>  $items
     * @return array{key: string, label: string, items: list<array{key: string, label: string, value: ?string, warning: ?string}>}
     */
    private static function group(string $key, array $items): array
    {
        return ['key' => $key, 'label' => self::text("group_{$key}"), 'items' => $items];
    }

    /**
     * @return array{key: string, label: string, value: ?string, warning: ?string}
     */
    private static function item(string $key, ?string $value, ?string $warning = null): array
    {
        return ['key' => $key, 'label' => self::text($key), 'value' => $value, 'warning' => $warning];
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private static function text(string $key, array $replacements = []): string
    {
        $text = __("admin::ui.system_info_{$key}", $replacements);

        return is_string($text) ? $text : $key;
    }

    private static function onOrOff(bool $isOn): string
    {
        return self::text($isOn ? 'on' : 'off');
    }

    private static function name(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function packageVersion(): ?string
    {
        return InstalledVersions::isInstalled('webtop-us/admin') ? InstalledVersions::getPrettyVersion('webtop-us/admin') : null;
    }

    /**
     * The default connection's database and version, or only its driver when the server cannot be asked.
     */
    private static function database(): ?string
    {
        try {
            $connection = DB::connection();

            return $connection->getDriverTitle().' '.$connection->getServerVersion();
        } catch (Throwable) {
            return self::name(config('database.connections.'.config('database.default').'.driver'));
        }
    }

    private static function memoryLimit(): string
    {
        $limit = (string) ini_get('memory_limit');

        return $limit === '-1' ? self::text('unlimited') : $limit;
    }

    /**
     * Free space where the app stores its files, or null when the host disables the PHP functions.
     */
    private static function freeDisk(): ?string
    {
        if (! function_exists('disk_free_space') || ! function_exists('disk_total_space')) {
            return null;
        }

        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return $free === false || $total === false ? null : self::text('disk_value', [
            'free' => self::gigabytes($free),
            'total' => self::gigabytes($total),
        ]);
    }

    private static function gigabytes(float $bytes): string
    {
        return number_format($bytes / 1024 ** 3, 1).' GB';
    }
}
