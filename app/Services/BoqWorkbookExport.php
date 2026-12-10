<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use RuntimeException;
use XMLWriter;
use ZipArchive;

class BoqWorkbookExport
{
    private const SPREADSHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @param iterable<list<int|float|string>> $rows */
    public function write(array $headers, iterable $rows, string $sheetName = 'Data BOQ'): string
    {
        $sheetPath = tempnam(sys_get_temp_dir(), 'dompis-boq-sheet-');
        if ($sheetPath === false) {
            throw new RuntimeException('Gagal menyiapkan worksheet BOQ.');
        }

        $zipPath = null;
        $ready = false;

        try {
            $this->writeSheet($sheetPath, $headers, $rows);
            $zipPath = tempnam(sys_get_temp_dir(), 'dompis-boq-xlsx-');
            if ($zipPath === false) {
                throw new RuntimeException('Gagal menyiapkan arsip XLSX BOQ.');
            }

            $archive = new ZipArchive;
            if ($archive->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuka arsip XLSX BOQ.');
            }

            try {
                foreach ($this->workbookParts($sheetName) as $name => $contents) {
                    if (! $archive->addFromString($name, $contents)) {
                        throw new RuntimeException('Gagal menulis struktur XLSX BOQ.');
                    }
                }

                if (! $archive->addFile($sheetPath, 'xl/worksheets/sheet1.xml')) {
                    throw new RuntimeException('Gagal menambahkan worksheet BOQ.');
                }
            } finally {
                $closed = $archive->close();
            }

            if (! $closed) {
                throw new RuntimeException('Gagal menyimpan arsip XLSX BOQ.');
            }

            $ready = true;
            clearstatcache(true, $zipPath);

            return $zipPath;
        } finally {
            unlink($sheetPath);
            if (! $ready && $zipPath && is_file($zipPath)) {
                unlink($zipPath);
            }
        }
    }

    private function writeSheet(string $path, array $headers, iterable $rows): void
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($path)) {
            throw new RuntimeException('Gagal membuka worksheet BOQ.');
        }

        $columns = array_map(fn ($index) => Coordinate::stringFromColumnIndex($index + 1), array_keys($headers));
        $widths = [15, 21, 40, 30, 22, 40, 21, 19, 12, 28, 21, 14, 44, 12, 14, 14, 18, 18];

        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElementNs(null, 'worksheet', self::SPREADSHEET_NS);
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->startElement('pane');
        $xml->writeAttribute('ySplit', '1');
        $xml->writeAttribute('topLeftCell', 'A2');
        $xml->writeAttribute('activePane', 'bottomLeft');
        $xml->writeAttribute('state', 'frozen');
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        $xml->startElement('cols');
        foreach (array_keys($columns) as $index) {
            $xml->startElement('col');
            $xml->writeAttribute('min', (string) ($index + 1));
            $xml->writeAttribute('max', (string) ($index + 1));
            $xml->writeAttribute('width', (string) ($widths[$index] ?? 18));
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement();

        $xml->startElement('sheetData');
        $this->writeRow($xml, 1, $columns, $headers);

        $rowNumber = 1;
        foreach ($rows as $row) {
            if (++$rowNumber > 1048576) {
                throw new RuntimeException('Hasil ekspor BOQ melewati batas baris Excel. Persempit filter dan ulangi ekspor.');
            }
            $this->writeRow($xml, $rowNumber, $columns, $row);
            if ($rowNumber % 500 === 0 && $xml->flush() < 0) {
                throw new RuntimeException('Gagal menulis data worksheet BOQ.');
            }
        }

        $xml->endElement();
        $xml->startElement('autoFilter');
        $xml->writeAttribute('ref', 'A1:'.end($columns).$rowNumber);
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        if ($xml->flush() < 0) {
            throw new RuntimeException('Gagal menyelesaikan worksheet BOQ.');
        }
    }

    private function writeRow(XMLWriter $xml, int $rowNumber, array $columns, array $row): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $rowNumber);
        foreach ($row as $index => $value) {
            $column = $columns[$index];
            $xml->startElement('c');
            $xml->writeAttribute('r', $column.$rowNumber);
            if ($rowNumber === 1) {
                $xml->writeAttribute('s', '1');
            } elseif ($column === 'Q' || $column === 'R') {
                $xml->writeAttribute('s', '2');
            }

            if ((is_int($value) || is_float($value)) && is_finite((float) $value)) {
                $xml->writeElement('v', (string) $value);
            } else {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value));
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
    }

    private function workbookParts(string $sheetName): array
    {
        $sheetName = htmlspecialchars($sheetName, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return [
            '[Content_Types].xml' => <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                  <Default Extension="xml" ContentType="application/xml"/>
                  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
                  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                </Types>
                XML,
            '_rels/.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                </Relationships>
                XML,
            'xl/workbook.xml' => <<<XML
                <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                  <bookViews><workbookView activeTab="0"/></bookViews>
                  <sheets><sheet name="{$sheetName}" sheetId="1" r:id="rId1"/></sheets>
                </workbook>
                XML,
            'xl/_rels/workbook.xml.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
                </Relationships>
                XML,
            'xl/styles.xml' => <<<'XML'
                <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                  <fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>
                  <fills count="3">
                    <fill><patternFill patternType="none"/></fill>
                    <fill><patternFill patternType="gray125"/></fill>
                    <fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/><bgColor indexed="64"/></patternFill></fill>
                  </fills>
                  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
                  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                  <cellXfs count="3">
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
                    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
                    <xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
                  </cellXfs>
                  <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
                </styleSheet>
                XML,
        ];
    }
}
