<?php
/**
 * XlsxWriter: a real Excel workbook (.xlsx), one sheet, no libraries needed.
 *
 * The old downloads were "Excel 2003 XML" saved as .xls. Excel warned that the
 * file "format and extension don't match", and phone apps (Excel mobile,
 * Google Sheets) could not open them at all. An .xlsx opens everywhere.
 *
 *   $x = new XlsxWriter('Students');
 *   $x->row(['Student ID', 'Full Name'], 'header');
 *   $x->row(['0012', 'Ama Mensah']);          // strings stay text: 0012 keeps its zero
 *   $x->row([XlsxWriter::date('2014-05-02'), 12.5]);
 *   $x->send('Students 2026-12-02.xlsx');     // headers + file, then the caller exits
 *
 * Cell types follow the PHP type: int/float → number, string → text, null → blank.
 * So phone numbers and IDs passed as strings are never turned into 2.33E+11.
 */
class XlsxWriter
{
    /** Style name → index in styles.xml cellXfs (see styles()). */
    private const STYLES = [
        ''         => 0,
        'header'   => 1,  // bold on light grey, line under
        'bold'     => 2,
        'title'    => 3,  // bold 14pt
        'meta'     => 4,  // grey italic
        'banner'   => 5,  // white bold on purple (score sheets)
        'total'    => 6,  // bold on light purple
        'date'     => 7,  // 02 Dec 2026
        'datetime' => 8,  // 02 Dec 2026 14:05
        'wrap'     => 9,  // long text, wrapped
    ];

    private string $sheet;
    private array $rows = [];          // each: ['cells' => [...], 'style' => string]
    private array $widths = [];        // column index → width in characters
    private ?int $headerRow = null;    // 1-based row to freeze under and filter on

    public function __construct(string $sheetName)
    {
        // Excel: max 31 chars, none of : \ / ? * [ ]
        $name = trim(preg_replace('#[:\\\\/?*\[\]]#', ' ', $sheetName));
        $this->sheet = mb_substr($name !== '' ? $name : 'Sheet1', 0, 31);
    }

    /** A calendar date cell from 'YYYY-MM-DD' (blank if empty or invalid). */
    public static function date(?string $ymd, bool $withTime = false): ?array
    {
        if (!$ymd || str_starts_with($ymd, '0000')) return null;
        try {
            $d = new DateTime($ymd, new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
        // Excel counts days from 1899-12-30
        $serial = ($d->getTimestamp() / 86400) + 25569;
        if (!$withTime) $serial = floor($serial);
        return ['v' => round($serial, 6), 's' => $withTime ? 'datetime' : 'date'];
    }

    /** Add a row. $style applies to every cell that has no style of its own. */
    public function row(array $cells, string $style = ''): void
    {
        $this->rows[] = ['cells' => array_values($cells), 'style' => $style];
        if ($style === 'header' || $style === 'banner') {
            $this->headerRow ??= count($this->rows);
        }
        foreach (array_values($cells) as $i => $cell) {
            $text = match (is_array($cell) ? ($cell['s'] ?? '') : null) {
                null       => (string)$cell,
                'datetime' => '02 Dec 2026 14:05',
                'date'     => '02 Dec 2026',
                default    => (string)($cell['v'] ?? ''),
            };
            $len  = max(array_map('mb_strlen', explode("\n", $text)) ?: [0]);
            if ($style === 'title' || $style === 'meta') continue;   // titles may spill over
            $this->widths[$i] = max($this->widths[$i] ?? 8, min(60, $len + 2));
        }
    }

    /** Set column widths yourself (characters), e.g. [5, 12, 30]. */
    public function widths(array $widths): void
    {
        foreach (array_values($widths) as $i => $w) $this->widths[$i] = $w;
    }

    /** The finished .xlsx file as a string. */
    public function build(): string
    {
        return self::zip([
            '[Content_Types].xml'        => $this->contentTypes(),
            '_rels/.rels'                => $this->rootRels(),
            'docProps/app.xml'           => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
                . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>SBA Management System</Application></Properties>',
            'xl/workbook.xml'            => $this->workbook(),
            'xl/_rels/workbook.xml.rels' => $this->workbookRels(),
            'xl/styles.xml'              => $this->styles(),
            'xl/worksheets/sheet1.xml'   => $this->worksheet(),
        ]);
    }

    /** Send as a download. The caller should exit afterwards. */
    public function send(string $filename): void
    {
        $file = $this->build();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header(self::disposition($filename));
        header('Content-Length: ' . strlen($file));
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');
        echo $file;
    }

    /** Content-Disposition with a plain fallback name and the real (UTF-8) one. */
    public static function disposition(string $filename): string
    {
        $filename = self::safeFilename($filename);
        $ascii    = preg_replace('#[^\x20-\x7E]#', '_', $filename);
        return 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
    }

    /** The name the file is saved under: no characters Windows or phones refuse. */
    public static function safeFilename(string $filename): string
    {
        $filename = trim(preg_replace('#[\x00-\x1F\x7F\\\\/:*?"<>|]+#u', ' ', $filename));
        return preg_replace('#\s+#', ' ', $filename);
    }

    // ── Parts of the package ────────────────────────────────────

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function workbook(): string
    {
        $defined = '';
        if ($range = $this->filterRange()) {
            $quoted  = "'" . str_replace("'", "''", $this->sheet) . "'";
            [$a, $b] = explode(':', $range);
            $abs     = fn($ref) => preg_replace('#^([A-Z]+)(\d+)$#', '\$$1\$$2', $ref);
            $defined = '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'
                . self::esc($quoted . '!' . $abs($a) . ':' . $abs($b)) . '</definedName></definedNames>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews>'
            . '<sheets><sheet name="' . self::esc($this->sheet) . '" sheetId="1" r:id="rId1"/></sheets>'
            . $defined
            . '</workbook>';
    }

    private function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function styles(): string
    {
        // cellXfs order must match self::STYLES
        $xf = fn(int $numFmt, int $font, int $fill, int $border, string $extra = '') =>
            '<xf numFmtId="' . $numFmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
            . ($numFmt ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '')
            . ($border ? ' applyBorder="1"' : '') . ($extra ? ' applyAlignment="1">' . $extra . '</xf>' : '/>');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd mmm yyyy"/><numFmt numFmtId="165" formatCode="dd mmm yyyy hh:mm"/></numFmts>'
            . '<fonts count="5">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="5">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF6D28D9"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF5F3FF"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FF94A3B8"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="10">'
            . $xf(0, 0, 0, 0)                                   // 0 default
            . $xf(0, 1, 2, 1, '<alignment vertical="center" wrapText="1"/>')   // 1 header
            . $xf(0, 1, 0, 0)                                   // 2 bold
            . $xf(0, 2, 0, 0)                                   // 3 title
            . $xf(0, 3, 0, 0)                                   // 4 meta
            . $xf(0, 4, 3, 1, '<alignment vertical="center" wrapText="1"/>')   // 5 banner
            . $xf(0, 1, 4, 0)                                   // 6 total
            . $xf(164, 0, 0, 0, '<alignment horizontal="left"/>')              // 7 date
            . $xf(165, 0, 0, 0, '<alignment horizontal="left"/>')              // 8 datetime
            . $xf(0, 0, 0, 0, '<alignment vertical="top" wrapText="1"/>')      // 9 wrap
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function worksheet(): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
           . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

        $x .= '<sheetViews><sheetView workbookViewId="0">';
        if ($this->headerRow) {   // keep the column titles on screen while scrolling
            $x .= '<pane ySplit="' . $this->headerRow . '" topLeftCell="A' . ($this->headerRow + 1) . '" activePane="bottomLeft" state="frozen"/>';
        }
        $x .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';

        if ($this->widths) {
            ksort($this->widths);
            $x .= '<cols>';
            foreach ($this->widths as $i => $w) {
                $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . round($w, 1) . '" customWidth="1"/>';
            }
            $x .= '</cols>';
        }

        $x .= '<sheetData>';
        foreach ($this->rows as $r => $row) {
            $n = $r + 1;
            $x .= '<row r="' . $n . '">';
            foreach ($row['cells'] as $c => $cell) {
                $x .= $this->cell(self::col($c) . $n, $cell, $row['style']);
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';

        if ($range = $this->filterRange()) {
            $x .= '<autoFilter ref="' . $range . '"/>';
        }
        $x .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
        return $x;
    }

    private function cell(string $ref, mixed $value, string $rowStyle): string
    {
        $style = $rowStyle;
        if (is_array($value)) {            // ['v' => number, 's' => style]
            $style = $value['s'] ?? $style;
            $value = $value['v'] ?? null;
        }
        $s = self::STYLES[$style] ?? 0;
        $sAttr = $s ? ' s="' . $s . '"' : '';

        if ($value === null || $value === '') {
            return $s ? '<c r="' . $ref . '"' . $sAttr . '/>' : '';
        }
        if (is_int($value) || is_float($value)) {
            if (!is_finite((float)$value)) return '';
            return '<c r="' . $ref . '"' . $sAttr . '><v>' . (is_float($value) ? self::num($value) : $value) . '</v></c>';
        }
        if (is_bool($value)) {
            $value = $value ? 'Yes' : 'No';
        }
        $text = mb_substr(self::clean((string)$value), 0, 32767);   // Excel's limit per cell
        return '<c r="' . $ref . '" t="inlineStr"' . $sAttr . '><is><t xml:space="preserve">' . self::esc($text) . '</t></is></c>';
    }

    private function filterRange(): ?string
    {
        if (!$this->headerRow) return null;
        $cols = count($this->rows[$this->headerRow - 1]['cells']);
        $last = max($this->headerRow, count($this->rows));
        return $cols ? 'A' . $this->headerRow . ':' . self::col($cols - 1) . $last : null;
    }

    // ── Small helpers ───────────────────────────────────────────

    /** 0 → A, 25 → Z, 26 → AA */
    private static function col(int $index): string
    {
        $s = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }

    private static function num(float $f): string
    {
        $s = rtrim(rtrim(sprintf('%.10F', $f), '0'), '.');
        return $s === '-0' ? '0' : $s;
    }

    /** Characters XML 1.0 does not allow (a stray one makes Excel refuse the file). */
    private static function clean(string $s): string
    {
        $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** A zip archive (deflated when zlib is there, stored otherwise). */
    private static function zip(array $files): string
    {
        $now  = getdate();
        $time = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
        $date = (max(0, $now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];

        $data = ''; $dir = ''; $count = 0;
        foreach ($files as $name => $content) {
            $crc    = crc32($content);
            $size   = strlen($content);
            $method = 0;
            $body   = $content;
            if (function_exists('gzdeflate')) {
                $z = gzdeflate($content, 6);
                if ($z !== false && strlen($z) < $size) {
                    $method = 8;
                    $body   = $z;
                }
            }
            $offset = strlen($data);
            $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $time, $date, $crc, strlen($body), $size, strlen($name), 0)
                   . $name . $body;
            $dir  .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $time, $date, $crc, strlen($body), $size,
                          strlen($name), 0, 0, 0, 0, 0, $offset)
                   . $name;
            $count++;
        }
        return $data . $dir . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($dir), strlen($data), 0);
    }
}
