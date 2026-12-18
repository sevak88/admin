<?php

namespace WebtopUs\Admin\Support;

use Composer\InstalledVersions;
use Composer\Semver\Constraint\Constraint;
use Composer\Semver\VersionParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ReflectionClass;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Known vulnerabilities in the host's Composer packages, for the system information menu.
 *
 * It does what `composer audit` does without running it: Packagist is asked for the advisories of the installed
 * packages, and their versions are compared here. Only names of packages that came from Packagist are sent.
 *
 * @phpstan-type InstalledPackage array{name: string, version: string, normalized: string, dev: bool}
 * @phpstan-type Advisory array{title: string, severity: ?string, cve: ?string, link: ?string}
 * @phpstan-type Report array{status: string, checked: int, skipped: int, advisories: int, packages: list<array{name: string, version: string, dev: bool, advisories: list<Advisory>}>}
 */
class SecurityAudit
{
    private const string ADVISORIES_URL = 'https://packagist.org/api/security-advisories/';

    /** What Composer records for packages installed from Packagist, and for no private repository. */
    private const string PACKAGIST_NOTIFICATION_URL = 'https://packagist.org/downloads/';

    private const array SEVERITIES = ['critical', 'high', 'medium', 'low'];

    private const int CACHE_SECONDS = 43_200;

    /** A failed check is remembered for a shorter time, so a server without internet does not wait on every opening. */
    private const int FAILURE_CACHE_SECONDS = 900;

    /**
     * The report, with the status `safe`, `vulnerable` or `unknown`. Anything that cannot be checked is unknown, never safe.
     *
     * The cache key holds every installed version, so the report is new as soon as a package is updated.
     *
     * @param  string|null  $installedPath  Composer's installed.json, or null for the running app's.
     * @return Report
     */
    public static function report(?string $installedPath = null): array
    {
        try {
            [$packages, $skipped] = self::installedPackages($installedPath ?? self::installedPath());
        } catch (Throwable) {
            return self::unknown();
        }

        $cacheKey = 'admin.security-audit.'.hash('xxh128', serialize([$packages, $skipped]));
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            /** @var Report $cached */
            return $cached;
        }

        try {
            $report = self::audit($packages, $skipped);
        } catch (Throwable) {
            $report = self::unknown();
        }

        Cache::put($cacheKey, $report, $report['status'] === 'unknown' ? self::FAILURE_CACHE_SECONDS : self::CACHE_SECONDS);

        return $report;
    }

    /**
     * @return Report
     */
    private static function unknown(): array
    {
        return ['status' => 'unknown', 'checked' => 0, 'skipped' => 0, 'advisories' => 0, 'packages' => []];
    }

    /**
     * Beside Composer's own class, wherever the host's vendor folder is.
     */
    private static function installedPath(): string
    {
        return dirname((string) (new ReflectionClass(InstalledVersions::class))->getFileName()).'/installed.json';
    }

    /**
     * The packages from Packagist, and how many others were left out.
     *
     * @return array{list<InstalledPackage>, int}
     *
     * @throws RuntimeException When the file cannot be read or lists nothing.
     */
    private static function installedPackages(string $path): array
    {
        $installed = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($installed) || ! is_array($installed['packages'] ?? null)) {
            throw new RuntimeException('Composer\'s installed.json could not be read.');
        }

        $devNames = (array) ($installed['dev-package-names'] ?? []);
        $packages = [];
        $skipped = 0;

        foreach ($installed['packages'] as $package) {
            if (! is_array($package) || ($package['notification-url'] ?? null) !== self::PACKAGIST_NOTIFICATION_URL
                || ! is_string($package['name'] ?? null) || ! is_string($package['version'] ?? null) || ! is_string($package['version_normalized'] ?? null)) {
                $skipped++;

                continue;
            }

            $packages[] = [
                'name' => $package['name'],
                'version' => ltrim($package['version'], 'v'),
                'normalized' => $package['version_normalized'],
                'dev' => in_array($package['name'], $devNames, true),
            ];
        }

        if ($packages === []) {
            throw new RuntimeException('No package from Packagist is installed.');
        }

        return [$packages, $skipped];
    }

    /**
     * @param  list<InstalledPackage>  $packages
     * @return Report
     *
     * @throws RuntimeException When Packagist does not answer with advisories.
     */
    private static function audit(array $packages, int $skipped): array
    {
        $answer = Http::asForm()
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->post(self::ADVISORIES_URL, ['packages' => array_column($packages, 'name')])
            ->throw()
            ->json('advisories');

        if (! is_array($answer)) {
            throw new RuntimeException('Packagist did not answer with advisories.');
        }

        $vulnerable = [];
        $count = 0;

        foreach ($packages as $package) {
            $advisories = self::advisoriesFor($package, $answer[$package['name']] ?? []);
            $count += count($advisories);

            if ($advisories !== []) {
                $vulnerable[] = ['name' => $package['name'], 'version' => $package['version'], 'dev' => $package['dev'], 'advisories' => $advisories];
            }
        }

        usort($vulnerable, fn (array $first, array $second): int => [self::rank($first['advisories'][0]['severity']), $first['name']] <=> [self::rank($second['advisories'][0]['severity']), $second['name']]);

        return [
            'status' => $vulnerable === [] ? 'safe' : 'vulnerable',
            'checked' => count($packages),
            'skipped' => $skipped,
            'advisories' => $count,
            'packages' => $vulnerable,
        ];
    }

    /**
     * The advisories affecting the installed version, the most severe first.
     *
     * @param  InstalledPackage  $package
     * @return list<Advisory>
     */
    private static function advisoriesFor(array $package, mixed $advisories): array
    {
        $matching = [];

        foreach (is_array($advisories) ? $advisories : [] as $advisory) {
            if (! is_array($advisory) || ! self::affects($advisory['affectedVersions'] ?? null, $package['normalized'])) {
                continue;
            }

            $severity = $advisory['severity'] ?? null;
            $link = $advisory['link'] ?? null;
            $cve = $advisory['cve'] ?? null;
            $title = $advisory['title'] ?? null;

            $matching[] = [
                'title' => is_string($title) && $title !== '' ? $title : $package['name'],
                'severity' => in_array($severity, self::SEVERITIES, true) ? $severity : null,
                'cve' => is_string($cve) && $cve !== '' ? $cve : null,
                'link' => is_string($link) && preg_match('#^https?://#i', $link) === 1 ? $link : null,
            ];
        }

        usort($matching, fn (array $first, array $second): int => self::rank($first['severity']) <=> self::rank($second['severity']));

        return $matching;
    }

    /**
     * A range that cannot be read counts as affected, so a vulnerability is never hidden by it.
     */
    private static function affects(mixed $range, string $version): bool
    {
        if (! is_string($range)) {
            return true;
        }

        try {
            return (new VersionParser)->parseConstraints($range)->matches(new Constraint('==', $version));
        } catch (UnexpectedValueException) {
            return true;
        }
    }

    private static function rank(?string $severity): int
    {
        $rank = array_search($severity, self::SEVERITIES, true);

        return $rank === false ? count(self::SEVERITIES) : $rank;
    }
}
