<?php

namespace WebtopUs\Admin\Support;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

/**
 * Downloads a file an admin asked for by URL, so it can be checked and stored like an upload.
 *
 * The server fetches the address, so every hop is checked first: only http and
 * https on ports 80 and 443, and only hosts whose every address is public. The
 * checked address is pinned for the request, so a second DNS answer cannot point
 * it inside the network. Redirects are followed by hand, with each target
 * checked the same way. Pinning needs the curl extension, so without it nothing is downloaded.
 */
final class RemoteFile
{
    /** The largest file downloaded, in bytes. Field rules such as max: can lower it. */
    public const MAX_BYTES = 20 * 1024 * 1024;

    public const MAX_REDIRECTS = 3;

    public const TIMEOUT_SECONDS = 15;

    public const SCHEMES = ['http', 'https'];

    public const PORTS = [80, 443];

    /**
     * Download the file at the URL into a temporary file.
     *
     * @throws RemoteFileException with a message people can read, when the address is refused or the download fails.
     */
    public static function download(string $url): UploadedFile
    {
        $current = $url;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $response = self::fetch($current);

            if (! $response->redirect()) {
                return self::store($response, $current);
            }

            $location = $response->header('Location');

            if ($location === '') {
                throw new RemoteFileException(__('admin::ui.remote_file_failed'));
            }

            $current = (string) UriResolver::resolve(new Uri($current), new Uri($location));
        }

        throw new RemoteFileException(__('admin::ui.remote_file_failed'));
    }

    /**
     * Determine whether an IP address is public, so it may be fetched.
     */
    public static function isPublicAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private static function fetch(string $url): Response
    {
        [$host, $port, $address] = self::checkedTarget($url);

        if (! defined('CURLOPT_RESOLVE')) {
            throw new RemoteFileException(__('admin::ui.remote_file_failed'));
        }

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]],
                'on_headers' => function ($headers): void {
                    if ((int) $headers->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                        throw new RuntimeException('Too large.');
                    }
                },
                'progress' => function (int $expected, int $downloaded): void {
                    if ($downloaded > self::MAX_BYTES) {
                        throw new RuntimeException('Too large.');
                    }
                },
            ])
                ->timeout(self::TIMEOUT_SECONDS)
                ->withUserAgent('webtop-us-admin')
                ->get($url);
        } catch (Throwable $exception) {
            throw new RemoteFileException(
                str_contains($exception->getMessage(), 'Too large.')
                    ? __('admin::ui.remote_file_too_large', ['size' => self::MAX_BYTES / 1024 / 1024])
                    : __('admin::ui.remote_file_failed'),
            );
        }

        return $response;
    }

    /**
     * Check the URL and resolve its host, refusing anything that is not a public web address.
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private static function checkedTarget(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, self::SCHEMES, true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new RemoteFileException(__('admin::ui.remote_file_blocked'));
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (! in_array($port, self::PORTS, true)) {
            throw new RemoteFileException(__('admin::ui.remote_file_blocked'));
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

        if ($addresses === [] || array_filter($addresses, fn (string $address): bool => ! self::isPublicAddress($address)) !== []) {
            throw new RemoteFileException(__('admin::ui.remote_file_blocked'));
        }

        return [$host, $port, $addresses[0]];
    }

    private static function store(Response $response, string $url): UploadedFile
    {
        if (! $response->successful()) {
            throw new RemoteFileException(__('admin::ui.remote_file_failed'));
        }

        $body = $response->body();

        if (strlen($body) > self::MAX_BYTES) {
            throw new RemoteFileException(__('admin::ui.remote_file_too_large', ['size' => self::MAX_BYTES / 1024 / 1024]));
        }

        if ($body === '') {
            throw new RemoteFileException(__('admin::ui.remote_file_failed'));
        }

        $path = tempnam(sys_get_temp_dir(), 'admin-remote-');

        if ($path === false || file_put_contents($path, $body) === false) {
            throw new RemoteFileException(__('admin::ui.remote_file_failed'));
        }

        $mimeType = Str::before($response->header('Content-Type'), ';') ?: null;

        return new UploadedFile($path, self::fileName($url, $mimeType), $mimeType, null, true);
    }

    /**
     * Name the file after the last part of the URL path, adding an extension from its type when it has none.
     */
    private static function fileName(string $url, ?string $mimeType): string
    {
        $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
        $name = $name === '' || $name === '/' ? 'download' : $name;

        if (pathinfo($name, PATHINFO_EXTENSION) === '' && $mimeType !== null) {
            $extension = MimeTypes::getDefault()->getExtensions($mimeType)[0] ?? null;

            return $extension === null ? $name : "{$name}.{$extension}";
        }

        return $name;
    }
}
