<?php

namespace WebtopUs\Admin\Exports;

use RuntimeException;

/**
 * Writes comma-separated UTF-8 with a byte order mark, so Excel reads the encoding.
 */
final class CsvWriter implements ExportWriter
{
    /**
     * Text starting with these is a formula to spreadsheet apps, so it is written with a leading quote.
     */
    private const array FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /** @var resource */
    private $handle;

    /**
     * @throws RuntimeException When the file cannot be opened.
     */
    public function __construct(string $path)
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new RuntimeException("The export file [{$path}] cannot be opened.");
        }

        $this->handle = $handle;
        fwrite($this->handle, "\u{FEFF}");
    }

    public function writeRow(array $cells): void
    {
        fputcsv($this->handle, array_map(self::cell(...), $cells), ',', '"', '');
    }

    public function close(): void
    {
        fclose($this->handle);
    }

    /**
     * Numbers stay as they are. Text that a spreadsheet would run as a formula is quoted.
     */
    private static function cell(string|int|float|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (! is_string($value)) {
            return (string) $value;
        }

        if ($value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true) && ! is_numeric($value)) {
            return "'{$value}";
        }

        return $value;
    }
}
