<?php

namespace App\Domain\Imports;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/** Writes a small .xlsx. Every cell is stored as text, so nothing a user typed can run as a formula. */
class SheetWriter
{
    private const PLAIN = 0;

    public const REQUIRED = 1;

    public const OPTIONAL = 2;

    public const TEXT = 3;

    /**
     * @param  list<array{name: string, rows: list<list<string|int|null>>, header?: list<int>, widths?: list<int>, lists?: array<int, string>}>  $sheets
     *                                                                                                                                                    header = style per cell of row 1; lists = column index => formula of a dropdown
     */
    public function write(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write the spreadsheet.');
        }
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $types = $tabs = $rels = '';
        foreach ($sheets as $i => $s) {
            $n = $i + 1;
            $zip->addFromString("xl/worksheets/sheet$n.xml", $this->sheet($s, $main));
            $types .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $tabs .= '<sheet name="'.htmlspecialchars($s['name'], ENT_XML1 | ENT_QUOTES)."\" sheetId=\"$n\" r:id=\"rId$n\"/>";
            $rels .= "<Relationship Id=\"rId$n\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
        }
        $zip->addFromString('[Content_Types].xml', "$head<Types xmlns=\"$pkg/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>$types</Types>");
        $zip->addFromString('_rels/.rels', "$head<Relationships xmlns=\"$pkg/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', "$head<workbook xmlns=\"$main\" xmlns:r=\"$rel\"><sheets>$tabs</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', "$head<Relationships xmlns=\"$pkg/relationships\">$rels<Relationship Id=\"rIdS\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $head.$this->styles($main));
        if (! $zip->close()) {
            throw new RuntimeException('Cannot write the spreadsheet.');
        }
    }

    /** @param array<string, mixed> $s */
    private function sheet(array $s, string $ns): string
    {
        $x = new XMLWriter;
        $x->openMemory();
        $x->startDocument('1.0', 'UTF-8', 'yes');
        $x->startElement('worksheet');
        $x->writeAttribute('xmlns', $ns);
        $x->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        $cols = max(1, ...array_map('count', $s['rows'] ?: [[]]));
        $x->startElement('cols');
        for ($i = 0; $i < $cols; $i++) { // text format keeps the leading zero of phones, codes and barcodes typed later
            $x->writeRaw(sprintf('<col min="%d" max="%d" width="%d" customWidth="1" style="%d"/>', $i + 1, $i + 1, $s['widths'][$i] ?? 18, self::TEXT));
        }
        $x->endElement();
        $x->startElement('sheetData');
        foreach ($s['rows'] as $r => $cells) {
            $x->startElement('row');
            $x->writeAttribute('r', (string) ($r + 1));
            foreach (array_values($cells) as $c => $v) {
                $x->startElement('c');
                $x->writeAttribute('r', $this->letter($c).($r + 1));
                $x->writeAttribute('s', (string) ($r === 0 ? ($s['header'][$c] ?? self::PLAIN) : self::TEXT));
                $x->writeAttribute('t', 'inlineStr');
                $x->startElement('is');
                $x->startElement('t');
                $x->writeAttribute('xml:space', 'preserve');
                $x->text((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $v));
                $x->endElement();
                $x->endElement();
                $x->endElement();
            }
            $x->endElement();
        }
        $x->endElement();
        if (! empty($s['lists'])) {
            $x->startElement('dataValidations');
            $x->writeAttribute('count', (string) count($s['lists']));
            foreach ($s['lists'] as $c => $formula) {
                $x->startElement('dataValidation');
                foreach (['type' => 'list', 'allowBlank' => '1', 'showErrorMessage' => '0', 'sqref' => $this->letter($c).'2:'.$this->letter($c).(SheetReader::MAX_ROWS + 1)] as $k => $v) {
                    $x->writeAttribute($k, $v);
                }
                $x->writeElement('formula1', $formula);
                $x->endElement();
            }
            $x->endElement();
        }
        $x->endElement();
        $x->endDocument();

        return $x->outputMemory();
    }

    private function styles(string $ns): string
    {
        return "<styleSheet xmlns=\"$ns\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><color rgb=\"FFFFFFFF\"/><name val=\"Calibri\"/></font></fonts>"
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFC00000"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF595959"/></patternFill></fill></fills>'
            .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="4"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf fontId="1" fillId="3" applyFont="1" applyFill="1"/><xf numFmtId="49" applyNumberFormat="1"/></cellXfs></styleSheet>';
    }

    public function letter(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }
}
