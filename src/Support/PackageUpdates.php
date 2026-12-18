<?php

namespace WebtopUs\Admin\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Newer releases of Laravel and this package, for the system information menu.
 *
 * It asks Packagist on the server, sending nothing but the package's name, and caches the answer.
 * Only stable releases count. Within a major version and beyond it are told apart, because a new major needs an upgrade.
 */
final class PackageUpdates
{
    /** The packages checked, by the key of their row in SystemInfo. */
    public const array PACKAGES = ['admin' => 'webtop-us/admin', 'laravel' => 'laravel/framework'];

    /** The package's changelog on the documentation site, with one heading per release, such as #0-42-0. */
    public const string CHANGELOG_URL = 'https://admin.webtop.us/docs/reference/changelog.html';

    private const int CACHE_SECONDS = 43_200;

    /** A failed check is remembered for a shorter time, so a server without internet does not wait on every opening. */
    private const int FAILURE_CACHE_SECONDS = 900;

    public static function isEnabled(): bool
    {
        return SystemInfo::isEnabled() && (bool) config('admin.system_info.check_updates');
    }

    /**
     * What to show under each package's version. The status is `update`, `major`, `current`, `latest` or `unknown`.
     * A release of this package links to its changes in the changelog, and Laravel's releases link to nothing.
     *
     * @return list<array{key: string, status: string, version: ?string, notes_url: ?string}>
     */
    public static function describe(): array
    {
        $installed = ['admin' => SystemInfo::packageVersion(), 'laravel' => app()->version()];
        $updates = [];

        foreach (self::PACKAGES as $key => $package) {
            foreach (self::compare($installed[$key], self::newestPerMajor($package)) as $update) {
                $updates[] = ['key' => $key, ...$update, 'notes_url' => $key === 'admin' ? self::notesUrl($update['version']) : null];
            }
        }

        return $updates;
    }

    /**
     * The changelog's heading for a release, whose id the documentation makes from the version: 0.42.0 becomes 0-42-0.
     */
    public static function notesUrl(?string $version): ?string
    {
        return $version === null ? null : self::CHANGELOG_URL.'#'.str_replace('.', '-', $version);
    }

    /**
     * A development version, such as dev-main, cannot be compared, so it only gets the latest release.
     *
     * @param  array<int, string>  $newest
     * @return list<array{status: string, version: ?string}>
     */
    private static function compare(?string $installed, array $newest): array
    {
        if ($newest === []) {
            return [['status' => 'unknown', 'version' => null]];
        }

        $latest = $newest[max(array_keys($newest))];
        $installed = ltrim((string) $installed, 'v');

        if (preg_match('/^\d+\.\d+/', $installed) !== 1) {
            return [['status' => 'latest', 'version' => $latest]];
        }

        $sameMajor = $newest[(int) $installed] ?? null;
        $updates = [];

        if ($sameMajor !== null && version_compare($sameMajor, $installed, '>')) {
            $updates[] = ['status' => 'update', 'version' => $sameMajor];
        }

        if ((int) $latest > (int) $installed) {
            $updates[] = ['status' => 'major', 'version' => $latest];
        }

        return $updates === [] ? [['status' => 'current', 'version' => null]] : $updates;
    }

    /**
     * The newest stable release of each major version, or an empty list when Packagist cannot be asked.
     *
     * @return array<int, string>
     */
    private static function newestPerMajor(string $package): array
    {
        $cacheKey = 'admin.package-updates.'.$package;
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $newest = self::fetch($package);

        Cache::put($cacheKey, $newest, $newest === [] ? self::FAILURE_CACHE_SECONDS : self::CACHE_SECONDS);

        return $newest;
    }

    /**
     * @return array<int, string>
     */
    private static function fetch(string $package): array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(5)->get("https://repo.packagist.org/p2/{$package}.json");
            $releases = $response->successful() ? $response->json('packages.'.$package) : null;
        } catch (Throwable) {
            return [];
        }

        $newest = [];

        foreach (is_array($releases) ? $releases : [] as $release) {
            $version = is_array($release) ? ($release['version'] ?? null) : null;

            if (! is_string($version) || preg_match('/^v?(\d+(?:\.\d+)+)$/', $version, $matches) !== 1) {
                continue;
            }

            $major = (int) $matches[1];

            if (! isset($newest[$major]) || version_compare($matches[1], $newest[$major], '>')) {
                $newest[$major] = $matches[1];
            }
        }

        return $newest;
    }
}
