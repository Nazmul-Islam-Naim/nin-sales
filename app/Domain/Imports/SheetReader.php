<?php

namespace App\Domain\Imports;

use App\Support\Numeric;
use DOMElement;
use DOMNode;
use Generator;
use XMLReader;
use ZipArchive;

/** Streams the data sheet of an .xlsx or a .csv as plain text values. Formulas and macros are never evaluated. */
class SheetReader
{
    public const MAX_ROWS = 5000;

    /** Uncompressed size cap of one part inside the zip (zip bombs). */
    private const MAX_PART_BYTES = 60 * 1024 * 1024;

    private const MAX_SHARED_STRINGS = 200_000;

    private const MAX_COLUMNS = 60;

    /** Key that holds the text found beyond the last template column. */
    public const EXTRA = '_extra';

    /**
     * @param  list<string>  $headers
     * @return array<int, array<string, string>> file row number => header => trimmed value; blank rows are left out
     */
    public function read(string $path, string $ext, array $headers): array
    {
        $rows = [];
        $headerSeen = false;
        foreach ($ext === 'csv' ? $this->csv($path) : $this->xlsx($path) as $number => $cells) {
            $cells = array_map(fn (string $v) => trim($v, " \t\n\r\0\x0B\u{A0}"), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if (! $headerSeen) {
                $found = [];
                for ($i = 0; $i <= max(array_keys($cells)); $i++) {
                    $found[] = $cells[$i] ?? '';
                }
                while (end($found) === '') {
                    array_pop($found);
                }
                if ($number !== 1 || $found !== $headers) {
                    throw new ImportException('imports.errors.wrong_template');
                }
                $headerSeen = true;

                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new ImportException('imports.errors.too_many_rows', ['max' => Numeric::format(self::MAX_ROWS)]);
            }
            $row = [];
            foreach ($headers as $i => $h) {
                $row[$h] = $cells[$i] ?? '';
            }
            $row[self::EXTRA] = implode(' ', array_filter($cells, fn ($i) => $i >= count($headers), ARRAY_FILTER_USE_KEY));
            $rows[$number] = $row;
        }
        if (! $headerSeen) {
            throw new ImportException('imports.errors.wrong_template');
        }

        return $rows;
    }

    /**
     * Every filled row of the first sheet as it stands, for files we did not design (bank statements, spec 034).
     *
     * @return array<int, list<string>> file row number => cells
     */
    public function raw(string $path, string $ext): array
    {
        $rows = [];
        foreach ($ext === 'csv' ? $this->csv($path, 20) : $this->xlsx($path) as $number => $cells) {
            $cells = array_map(fn (string $v) => trim($v, " \t\n\r\0\x0B\u{A0}"), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new ImportException('imports.errors.too_many_rows', ['max' => Numeric::format(self::MAX_ROWS)]);
            }
            $row = [];
            for ($i = 0; $i <= min(max(array_keys($cells)), self::MAX_COLUMNS - 1); $i++) {
                $row[] = mb_substr($cells[$i] ?? '', 0, 500);
            }
            $rows[$number] = $row;
        }

        return $rows;
    }

    /**
     * @param  int  $look  how many lines decide the separator; a bank prints its address above the table
     * @return Generator<int, array<int, string>>
     */
    private function csv(string $path, int $look = 1): Generator
    {
        $bytes = (string) file_get_contents($path);
        if (str_contains($bytes, "\0") || ! mb_check_encoding($bytes, 'UTF-8')) {
            throw new ImportException('imports.errors.csv_encoding');
        }
        unset($bytes);
        $h = fopen($path, 'rb');
        try {
            if (fread($h, 3) !== "\xEF\xBB\xBF") {
                rewind($h);
            }
            $start = ftell($h);
            $first = '';
            for ($i = 0; $i < $look; $i++) {
                $first .= (string) fgets($h);
            }
            $sep = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($first, $s))->first();
            fseek($h, $start);
            for ($n = 1; ($cells = fgetcsv($h, null, $sep, '"', '')) !== false; $n++) {
                yield $n => array_map(fn ($v) => (string) $v, $cells);
            }
        } finally {
            fclose($h);
        }
    }

    /** @return Generator<int, array<int, string>> */
    private function xlsx(string $path): Generator
    {
        [$sheet, $shared] = $this->workbook($path);
        $r = $this->open($path, $sheet);
        $auto = 0;
        $more = $r->read();
        while ($more) {
            $this->refuseDoctype($r);
            if ($r->nodeType !== XMLReader::ELEMENT || $r->localName !== 'row') {
                $more = $r->read();

                continue;
            }
            $auto = (int) ($r->getAttribute('r') ?: $auto + 1);
            $node = $r->expand();
            if (! $node) {
                throw new ImportException('imports.errors.unreadable');
            }
            $cells = [];
            $col = -1;
            foreach ($node->childNodes as $c) {
                if (! $c instanceof DOMElement || $c->localName !== 'c') {
                    continue;
                }
                $col = $this->column($c->getAttribute('r')) ?? $col + 1;
                if ($col < self::MAX_COLUMNS) {
                    $cells[$col] = $this->value($c, $shared);
                }
            }
            yield $auto => $cells;
            $more = $r->next();
        }
        $broken = libxml_get_last_error();
        $r->close();
        if ($broken && $broken->level === LIBXML_ERR_FATAL) {
            throw new ImportException('imports.errors.unreadable');
        }
    }

    /** @return array{0: string, 1: list<string>} path of the data sheet, shared strings */
    private function workbook(string $path): array
    {
        libxml_clear_errors();
        libxml_use_internal_errors(true);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportException('imports.errors.unreadable');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (($zip->statIndex($i)['size'] ?? 0) > self::MAX_PART_BYTES) {
                throw new ImportException('imports.errors.too_big');
            }
        }
        $has = fn (string $name) => $zip->locateName($name) !== false;
        if (! $has('xl/workbook.xml') || ! $has('xl/_rels/workbook.xml.rels')) {
            throw new ImportException('imports.errors.unreadable');
        }

        $targets = [];
        $r = $this->open($path, 'xl/_rels/workbook.xml.rels');
        while ($r->read()) {
            $this->refuseDoctype($r);
            if ($r->localName === 'Relationship') {
                $t = (string) $r->getAttribute('Target');
                $targets[$r->getAttribute('Id')] = str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/'.$t;
            }
        }
        $sheet = null;
        $is1904 = false;
        $r = $this->open($path, 'xl/workbook.xml');
        while ($r->read()) {
            $this->refuseDoctype($r);
            if ($r->localName === 'workbookPr') {
                $is1904 = in_array($r->getAttribute('date1904'), ['1', 'true'], true);
            }
            if ($r->localName === 'sheet' && $r->nodeType === XMLReader::ELEMENT) {
                $id = $r->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships') ?? $r->getAttribute('r:id');
                if ($sheet === null || $r->getAttribute('name') === 'data') {
                    $sheet = $targets[$id] ?? null;
                }
            }
        }
        if (! $sheet || ! $has($sheet) || $is1904) { // 1904 workbooks would shift every date by four years
            throw new ImportException('imports.errors.unreadable');
        }

        $shared = [];
        if ($has('xl/sharedStrings.xml')) {
            $r = $this->open($path, 'xl/sharedStrings.xml');
            $more = $r->read();
            while ($more) {
                $this->refuseDoctype($r);
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si') {
                    if (count($shared) >= self::MAX_SHARED_STRINGS) {
                        throw new ImportException('imports.errors.too_big');
                    }
                    $node = $r->expand();
                    $shared[] = $node ? $this->text($node) : '';
                    $more = $r->next();
                } else {
                    $more = $r->read();
                }
            }
        }
        $zip->close();

        return [$sheet, $shared];
    }

    private function open(string $path, string $part): XMLReader
    {
        $r = XMLReader::open('zip://'.$path.'#'.$part, null, LIBXML_NONET | LIBXML_COMPACT);
        if (! $r instanceof XMLReader) {
            throw new ImportException('imports.errors.unreadable');
        }

        return $r;
    }

    private function refuseDoctype(XMLReader $r): void
    {
        if ($r->nodeType === XMLReader::DOC_TYPE) {
            throw new ImportException('imports.errors.unreadable');
        }
    }

    /** @param list<string> $shared */
    private function value(DOMElement $c, array $shared): string
    {
        $type = $c->getAttribute('t') ?: 'n';
        if ($type === 'inlineStr') {
            return $this->text($c);
        }
        $v = '';
        foreach ($c->childNodes as $n) {
            if ($n->localName === 'v') { // <f> (the formula) is ignored on purpose; <v> is its last saved value
                $v = $n->textContent;
            }
        }

        return match (true) {
            $v === '' => '',
            $type === 's' => $shared[(int) $v] ?? '',
            $type === 'n' && is_numeric($v) => $this->plainNumber($v),
            default => $v,
        };
    }

    /** 1.711111111E9 => 1711111111, 30.100000000000001 => 30.1 */
    private function plainNumber(string $v): string
    {
        if (preg_match('/^-?\d{1,15}$/', $v)) {
            return $v;
        }
        $f = (float) $v;

        return abs($f) >= 1e15 || floor($f) === $f ? sprintf('%.0f', $f) : rtrim(rtrim(number_format($f, 6, '.', ''), '0'), '.');
    }

    /** Every <t> below the node, except phonetic hints. */
    private function text(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $n) {
            if ($n->localName === 't') {
                $out .= $n->textContent;
            } elseif ($n->localName !== 'rPh' && $n->hasChildNodes()) {
                $out .= $this->text($n);
            }
        }

        return $out;
    }

    /** "AB12" => 27 (zero based) */
    private function column(string $ref): ?int
    {
        if (! preg_match('/^([A-Z]{1,3})\d+$/', $ref, $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $ch) {
            $n = $n * 26 + ord($ch) - 64;
        }

        return $n - 1;
    }
}
