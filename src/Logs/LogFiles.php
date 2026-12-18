<?php

namespace WebtopUs\Admin\Logs;

use Illuminate\Support\Facades\Gate;

/**
 * The log files screen, from `admin.logs`: the `*.log` files in one folder, read newest entry first.
 *
 * A file is only ever found by a name from the folder's own listing, so a request never names a path.
 * Entries are read backwards from a byte offset in chunks, so a large file is never loaded whole.
 */
final class LogFiles
{
    /** The gate for opening the screen and downloading files, and with roles the `logs.view` permission. */
    public const string VIEW_GATE = 'viewAdminLogs';

    /** The gate for deleting files, and with roles the `logs.delete` permission. */
    public const string DELETE_GATE = 'deleteAdminLogs';

    /** How much is read from the file at a time, going backwards. */
    private const int CHUNK_BYTES = 65536;

    /** The most one request reads before it returns what it has, so a file with no entry headers stays cheap. */
    private const int MAX_SCAN_BYTES = 4194304;

    /** The longest message line sent, in bytes. */
    private const int MAX_MESSAGE_BYTES = 2000;

    /** The longest details text, such as a stack trace, sent, in bytes. */
    private const int MAX_DETAILS_BYTES = 30000;

    /** The start of an entry in Laravel's Monolog format: `[2026-11-22 19:14:41] local.ERROR: message`. */
    private const string ENTRY_HEADER = '/^\[(\d{4}-\d{2}-\d{2}[T ][0-9:.]+(?:[+-]\d{2}:?\d{2}|Z)?)] ([^\s.]+)\.([A-Za-z]+): /m';

    public static function isEnabled(): bool
    {
        return (bool) config('admin.logs.enabled');
    }

    public static function directory(): string
    {
        $directory = config('admin.logs.directory');

        return rtrim(is_string($directory) && $directory !== '' ? $directory : storage_path('logs'), '/\\');
    }

    public static function perPage(): int
    {
        $perPage = config('admin.logs.per_page');

        return is_numeric($perPage) ? max(1, min(500, (int) $perPage)) : 50;
    }

    /**
     * What the user may do on the screen, or null when it is off or they may not open it.
     *
     * @return array{delete: bool}|null
     */
    public static function abilitiesFor(mixed $user): ?array
    {
        if (! self::isEnabled() || ! Gate::forUser($user)->allows(self::VIEW_GATE)) {
            return null;
        }

        return ['delete' => Gate::forUser($user)->allows(self::DELETE_GATE)];
    }

    /**
     * The log files in the folder, most recently changed first.
     *
     * @return list<array{name: string, size: int, modified_at: string}>
     */
    public static function files(): array
    {
        $files = [];

        foreach (glob(self::directory().DIRECTORY_SEPARATOR.'*.log') ?: [] as $path) {
            if (is_file($path) && is_readable($path)) {
                $files[] = [
                    'name' => basename($path),
                    'size' => (int) filesize($path),
                    'modified_at' => date(DATE_ATOM, (int) filemtime($path)),
                    'modified' => (int) filemtime($path),
                ];
            }
        }

        usort($files, fn (array $a, array $b): int => [$b['modified'], $a['name']] <=> [$a['modified'], $b['name']]);

        return array_map(fn (array $file): array => [
            'name' => $file['name'],
            'size' => $file['size'],
            'modified_at' => $file['modified_at'],
        ], $files);
    }

    /**
     * The full path of a listed file with this name, or null for any other name.
     */
    public static function find(string $name): ?string
    {
        if (! in_array($name, array_column(self::files(), 'name'), true)) {
            return null;
        }

        return self::directory().DIRECTORY_SEPARATOR.$name;
    }

    /**
     * Entries that start before the byte offset, newest first, and the offset to read older ones from, or null at the start of the file.
     *
     * Text before the first entry header, or in a file with none, comes back as entries with no level.
     *
     * @return array{entries: list<array{offset: int, date: string|null, environment: string|null, level: string|null, message: string, details: string|null, truncated: bool}>, next: int|null}
     */
    public static function entries(string $path, ?int $before = null, ?int $limit = null): array
    {
        $limit ??= self::perPage();
        $size = (int) filesize($path);
        $end = $before === null ? $size : max(0, min($before, $size));
        $handle = fopen($path, 'rb');

        if ($handle === false || $end === 0) {
            return ['entries' => [], 'next' => null];
        }

        $buffer = '';
        $bufferStart = $end;
        $starts = [];

        while ($bufferStart > 0) {
            $chunk = min(self::CHUNK_BYTES, $bufferStart);
            $bufferStart -= $chunk;
            fseek($handle, $bufferStart);
            $buffer = (string) fread($handle, $chunk).$buffer;
            $starts = self::entryStarts($buffer, $bufferStart > 0);

            if (count($starts) > $limit || strlen($buffer) >= self::MAX_SCAN_BYTES) {
                break;
            }
        }

        fclose($handle);

        $entries = [];
        $boundaries = array_merge($starts, [strlen($buffer)]);

        for ($index = count($starts) - 1; $index >= 0 && count($entries) < $limit; $index--) {
            $entries[] = self::parse(substr($buffer, $starts[$index], $boundaries[$index + 1] - $starts[$index]), $bufferStart + $starts[$index]);
        }

        $oldestStart = $entries === [] ? strlen($buffer) : $starts[count($starts) - count($entries)];

        if (count($entries) < $limit && $oldestStart > 0) {
            // Text with no header before the oldest entry: the file's first lines, or lines in another format.
            $leadingStart = $bufferStart > 0 ? (int) strpos($buffer, "\n") + 1 : 0;

            if ($leadingStart < $oldestStart) {
                $entries[] = self::parse(substr($buffer, $leadingStart, $oldestStart - $leadingStart), $bufferStart + $leadingStart);
                $oldestStart = $leadingStart;
            }
        }

        $next = $bufferStart + $oldestStart;

        return ['entries' => $entries, 'next' => $next > 0 ? $next : null];
    }

    /**
     * Byte offsets of the entry headers in the text. While earlier text is unread, a header at the very start may be part of a longer line, so it waits.
     *
     * @return list<int>
     */
    private static function entryStarts(string $buffer, bool $hasEarlierText): array
    {
        preg_match_all(self::ENTRY_HEADER, $buffer, $matches, PREG_OFFSET_CAPTURE);

        $starts = array_map(fn (array $match): int => $match[1], $matches[0]);

        return array_values(array_filter($starts, fn (int $start): bool => ! ($hasEarlierText && $start === 0)));
    }

    /**
     * @return array{offset: int, date: string|null, environment: string|null, level: string|null, message: string, details: string|null, truncated: bool}
     */
    private static function parse(string $text, int $offset): array
    {
        $text = rtrim($text, "\r\n");
        $date = $environment = $level = null;

        if (preg_match(self::ENTRY_HEADER, $text, $header) === 1) {
            [$prefix, $date, $environment, $level] = $header;
            $text = substr($text, strlen($prefix));
            $level = strtolower($level);
        }

        $lineEnd = strpos($text, "\n");
        $message = $lineEnd === false ? $text : substr($text, 0, $lineEnd);
        $details = $lineEnd === false ? null : substr($text, $lineEnd + 1);
        $truncated = strlen($message) > self::MAX_MESSAGE_BYTES || strlen((string) $details) > self::MAX_DETAILS_BYTES;

        return [
            'offset' => $offset,
            'date' => $date,
            'environment' => $environment,
            'level' => $level,
            'message' => mb_scrub(rtrim(substr($message, 0, self::MAX_MESSAGE_BYTES), "\r"), 'UTF-8'),
            'details' => $details === null || trim($details) === '' ? null : mb_scrub(substr($details, 0, self::MAX_DETAILS_BYTES), 'UTF-8'),
            'truncated' => $truncated,
        ];
    }
}
