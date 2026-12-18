<?php

namespace WebtopUs\Admin\Exports;

/**
 * Writes an export file one row at a time, so long lists never sit in memory.
 */
interface ExportWriter
{
    /**
     * @param  list<string|int|float|bool|null>  $cells
     */
    public function writeRow(array $cells): void;

    /**
     * Finish the file. No row may be written after this.
     */
    public function close(): void;
}
