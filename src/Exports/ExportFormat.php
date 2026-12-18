<?php

namespace WebtopUs\Admin\Exports;

use XMLWriter;
use ZipArchive;

/**
 * A file type a list can be exported to.
 */
enum ExportFormat: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';

    /**
     * Whether this server can write the format. XLSX needs PHP's zip and xmlwriter extensions.
     */
    public function isAvailable(): bool
    {
        return match ($this) {
            self::Csv => true,
            self::Xlsx => class_exists(ZipArchive::class) && class_exists(XMLWriter::class),
        };
    }

    public function label(): string
    {
        return __("admin::ui.export_format_{$this->value}");
    }

    public function contentType(): string
    {
        return match ($this) {
            self::Csv => 'text/csv; charset=UTF-8',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }

    /**
     * Open a writer for a new file at the path. The sheet name is used by spreadsheet formats only.
     */
    public function writer(string $path, string $sheetName): ExportWriter
    {
        return match ($this) {
            self::Csv => new CsvWriter($path),
            self::Xlsx => new XlsxWriter($path, $sheetName),
        };
    }
}
