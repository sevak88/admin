<?php

namespace WebtopUs\Admin\Exports;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Writes a one-sheet Excel workbook. The first row is bold and frozen as the header.
 *
 * Rows are streamed into the sheet's XML on disk, and the workbook is zipped
 * when the writer closes. Text is written as inline strings, so a spreadsheet
 * never runs it as a formula.
 */
final class XlsxWriter implements ExportWriter
{
    /**
     * The most characters one Excel cell holds.
     */
    private const int MAX_CELL_LENGTH = 32767;

    private readonly string $sheetPath;

    private readonly XMLWriter $sheet;

    private int $rowNumber = 0;

    /**
     * @throws RuntimeException When the sheet cannot be written.
     */
    public function __construct(private readonly string $path, private readonly string $sheetName)
    {
        $this->sheetPath = "{$path}.sheet";
        $this->sheet = new XMLWriter;

        if (! $this->sheet->openUri($this->sheetPath)) {
            throw new RuntimeException("The export file [{$this->sheetPath}] cannot be opened.");
        }

        $this->sheet->startDocument('1.0', 'UTF-8', 'yes');
        $this->sheet->startElement('worksheet');
        $this->sheet->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $this->sheet->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        $this->sheet->startElement('sheetData');
    }

    public function writeRow(array $cells): void
    {
        $this->rowNumber++;
        $this->sheet->startElement('row');
        $this->sheet->writeAttribute('r', (string) $this->rowNumber);

        foreach ($cells as $index => $value) {
            $this->writeCell(self::columnName($index).$this->rowNumber, $value);
        }

        $this->sheet->endElement();

        if ($this->rowNumber % 500 === 0) {
            $this->sheet->flush();
        }
    }

    /**
     * @throws RuntimeException When the workbook cannot be zipped.
     */
    public function close(): void
    {
        $this->sheet->endElement();
        $this->sheet->endElement();
        $this->sheet->endDocument();
        $this->sheet->flush();

        $zip = new ZipArchive;

        if ($zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($this->sheetPath);

            throw new RuntimeException("The export file [{$this->path}] cannot be written.");
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::packageRelationships());
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelationships());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFile($this->sheetPath, 'xl/worksheets/sheet1.xml');
        $isWritten = $zip->close();

        @unlink($this->sheetPath);

        if (! $isWritten) {
            throw new RuntimeException("The export file [{$this->path}] cannot be written.");
        }
    }

    private function writeCell(string $reference, string|int|float|bool|null $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $this->sheet->startElement('c');
        $this->sheet->writeAttribute('r', $reference);

        if ($this->rowNumber === 1) {
            $this->sheet->writeAttribute('s', '1');
        }

        if (is_bool($value)) {
            $this->sheet->writeAttribute('t', 'b');
            $this->sheet->writeElement('v', $value ? '1' : '0');
        } elseif (is_int($value) || (is_float($value) && is_finite($value))) {
            $this->sheet->writeElement('v', (string) $value);
        } else {
            $this->sheet->writeAttribute('t', 'inlineStr');
            $this->sheet->startElement('is');
            $this->sheet->startElement('t');
            $this->sheet->writeAttribute('xml:space', 'preserve');
            $this->sheet->text(self::text((string) $value));
            $this->sheet->endElement();
            $this->sheet->endElement();
        }

        $this->sheet->endElement();
    }

    /**
     * Remove what XML cannot hold, such as control characters and broken UTF-8, and cut text to one cell's limit.
     */
    private static function text(string $value): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($value, 'UTF-8'));

        return mb_substr($text, 0, self::MAX_CELL_LENGTH);
    }

    /**
     * Turn a zero-based column index into its letters: 0 is A, 25 is Z, 26 is AA.
     */
    private static function columnName(int $index): string
    {
        $name = '';

        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $name = chr(65 + ($number - 1) % 26).$name;
        }

        return $name;
    }

    /**
     * Excel refuses sheet names over 31 characters, empty ones, and these characters: \ / ? * [ ] :
     */
    private function safeSheetName(): string
    {
        $name = trim(mb_substr((string) preg_replace(['/[\\\\\/?*\[\]:]/', '/\s+/u'], ' ', self::text($this->sheetName)), 0, 31));

        return $name === '' ? 'Sheet1' : $name;
    }

    private function workbook(): string
    {
        $name = htmlspecialchars($this->safeSheetName(), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets><sheet name=\"{$name}\" sheetId=\"1\" r:id=\"rId1\"/></sheets>"
            .'</workbook>';
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private static function packageRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    /**
     * Two cell styles: 0 is plain, 1 is bold for the header.
     */
    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
