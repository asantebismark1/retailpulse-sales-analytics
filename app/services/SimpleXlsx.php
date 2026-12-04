<?php
/**
 * Minimal, dependency-free XLSX writer.
 *
 * The server has no ZipArchive extension, so the OOXML package is assembled
 * manually with zlib's raw deflate and a hand-built ZIP central directory.
 * Supports multiple worksheets, cell styling, merged cells, frozen panes,
 * column widths, auto-filters and native Excel charts (bar / line / pie).
 *
 * Deliberately small: only the features this app's exports need.
 */
class SimpleXlsx
{
    /* ---- Cell style ids (must match styles.xml below) ---- */
    public const ST_DEFAULT       = 0;
    public const ST_TITLE         = 1;
    public const ST_SUBTITLE      = 2;
    public const ST_SECTION       = 3;
    public const ST_HEADER        = 4;
    public const ST_TEXT          = 5;
    public const ST_MONEY         = 6;
    public const ST_INT           = 7;
    public const ST_PCT           = 8;
    public const ST_BOLD_TEXT     = 9;
    public const ST_MUTED         = 10;
    public const ST_KPI_MONEY     = 11;
    public const ST_KPI_INT       = 12;
    public const ST_KPI_LABEL     = 13;
    public const ST_POS           = 14;
    public const ST_NEG           = 15;
    public const ST_KPI_PCT       = 16;
    public const ST_WHITE         = 17;
    public const ST_MONEY_STRONG  = 18;
    public const ST_INT_STRONG    = 19;
    public const ST_TOTAL_TEXT    = 20;
    public const ST_TOTAL_MONEY   = 21;
    public const ST_TOTAL_INT     = 22;
    public const ST_TOTAL_PCT     = 23;
    public const ST_NARRATIVE     = 24;
    public const ST_BULLET        = 25;
    public const ST_SMALL         = 26;
    public const ST_DATE          = 27;
    public const ST_MONEY_PLAIN   = 28;
    public const ST_INT_PLAIN     = 29;
    public const ST_CENTER        = 30;
    public const ST_RANK          = 31;
    public const ST_WHITE_TITLE   = 32;
    public const ST_TOTAL_DATE    = 33;
    public const ST_BOLD_MUTED    = 34;
    public const ST_LINK          = 35;
    public const ST_KPI_DEC       = 36;
    public const ST_BRAND         = 37;
    public const ST_BAND_TEXT     = 38;
    public const ST_BAND_MONEY    = 39;
    public const ST_BAND_INT      = 40;
    public const ST_BAND_PCT      = 41;
    public const ST_BAND_CENTER   = 42;
    public const ST_BAND_STRONG   = 43;
    public const ST_POS_BAND      = 44;
    public const ST_NEG_BAND      = 45;
    public const ST_NOTE          = 46;
    public const ST_COVER_TITLE   = 47;
    public const ST_COVER_META    = 48;

    private array $sheets = [];
    private array $charts = [];
    private int $active = 0;
    private string $currency;

    public function __construct(string $currencySymbol = '₵')
    {
        $this->currency = $currencySymbol !== '' ? $currencySymbol : '₵';
    }

    /* ------------------------------------------------------------------ */
    /* Cell helpers                                                       */
    /* ------------------------------------------------------------------ */

    public static function t($value, int $style = self::ST_DEFAULT): array
    {
        return ['v' => $value, 's' => $style, 'n' => false];
    }

    public static function n($value, int $style = self::ST_DEFAULT): array
    {
        return ['v' => $value, 's' => $style, 'n' => true];
    }

    public static function blank(int $style = self::ST_DEFAULT): array
    {
        return ['v' => null, 's' => $style, 'n' => false];
    }

    /* ------------------------------------------------------------------ */
    /* Workbook construction                                              */
    /* ------------------------------------------------------------------ */

    public function addSheet(string $name, string $tabColor = '6E1B80'): int
    {
        $this->sheets[] = [
            'name' => $this->uniqueName($name),
            'tab' => $tabColor,
            'rows' => [],
            'widths' => [],
            'merges' => [],
            'freeze' => null,
            'autofilter' => null,
            'charts' => [],
            'gridlines' => false,
            'selected' => empty($this->sheets),
        ];
        return count($this->sheets) - 1;
    }

    public function showGridlines(int $sheet, bool $show = true): void
    {
        $this->sheets[$sheet]['gridlines'] = $show;
    }

    /** Merges the whole row across the first $span columns. */
    public function mergeRow(int $sheet, int $row, int $span = 8): void
    {
        if ($span < 2) return;
        $this->merge($sheet, 'A' . $row . ':' . $this->colLetter($span - 1) . $row);
    }

    public function setColumns(int $sheet, array $widths): void
    {
        $this->sheets[$sheet]['widths'] = array_values($widths);
    }

    public function freeze(int $sheet, int $rows, int $cols = 0): void
    {
        $this->sheets[$sheet]['freeze'] = ['rows' => max(0, $rows), 'cols' => max(0, $cols)];
    }

    public function autofilter(int $sheet, string $range): void
    {
        $this->sheets[$sheet]['autofilter'] = $range;
    }

    /** Appends a row and returns its 1-based number. */
    public function addRow(int $sheet, array $cells, ?float $height = null): int
    {
        $row = count($this->sheets[$sheet]['rows']) + 1;
        $this->sheets[$sheet]['rows'][$row] = ['cells' => array_values($cells), 'height' => $height];
        return $row;
    }

    /** Convenience: writes a full-width section band. */
    public function section(int $sheet, string $label, int $span = 8): int
    {
        $cells = [self::t($label, self::ST_SECTION)];
        for ($i = 1; $i < $span; $i++) {
            $cells[] = self::blank(self::ST_SECTION);
        }
        $row = $this->addRow($sheet, $cells, 24);
        $this->merge($sheet, 'A' . $row . ':' . $this->colLetter($span - 1) . $row);
        return $row;
    }

    public function merge(int $sheet, string $range): void
    {
        $this->sheets[$sheet]['merges'][] = $range;
    }

    /**
     * Adds a native chart. $chart keys:
     *  type: bar|line|pie
     *  title, categories (labels), series: [[name, values, color, format]]
     *  from: [col,row], to: [col,row]  (zero-based anchor cells)
     *  legend: bool, labels: bool (data labels), horizontal: bool
     */
    public function addChart(int $sheet, array $chart): void
    {
        $chart['id'] = count($this->charts) + 1;
        $chart['sheet'] = $sheet;
        $this->charts[] = $chart;
        $this->sheets[$sheet]['charts'][] = $chart['id'];
    }

    /** Sheet-qualified absolute reference, e.g. 'Executive Summary'!$B$4:$B$9 */
    public function ref(int $sheet, string $range): string
    {
        return "'" . str_replace("'", "''", $this->sheets[$sheet]['name']) . "'!" . $range;
    }

    public function colLetter(int $index): string
    {
        $letters = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $index = (int) (($index - $mod) / 26);
        }
        return $letters;
    }

    /* ------------------------------------------------------------------ */
    /* Output                                                             */
    /* ------------------------------------------------------------------ */

    public function save(string $path): void
    {
        file_put_contents($path, $this->build());
    }

    public function download(string $filename): void
    {
        $data = $this->build();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: max-age=0');
        echo $data;
        exit;
    }

    public function build(): string
    {
        $files = [];
        $sheetCount = count($this->sheets);

        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        foreach ($this->charts as $chart) {
            $overrides .= '<Override PartName="/xl/charts/chart' . $chart['id'] . '.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
        }
        for ($i = 1; $i <= $sheetCount; $i++) {
            if (!empty($this->sheets[$i - 1]['charts'])) {
                $overrides .= '<Override PartName="/xl/drawings/drawing' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
            }
        }

        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . $overrides
            . '</Types>';

        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';

        $files['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>RetailPulse Sales System</dc:creator>'
            . '<cp:lastModifiedBy>RetailPulse Sales System</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:modified>'
            . '</cp:coreProperties>';

        $files['docProps/app.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            . 'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>RetailPulse Sales System</Application></Properties>';

        // workbook.xml
        $sheetTags = '';
        foreach ($this->sheets as $i => $sheet) {
            $sheetTags .= '<sheet name="' . $this->xml($sheet['name']) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }
        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<fileVersion appName="xl" lastEdited="7" lowestEdited="7" rupBuild="23426"/>'
            . '<workbookPr defaultThemeVersion="164011"/>'
            . '<bookViews><workbookView xWindow="0" yWindow="0" windowWidth="24000" windowHeight="15000" activeTab="' . $this->active . '"/></bookViews>'
            . '<sheets>' . $sheetTags . '</sheets>'
            . '<calcPr calcId="191029" fullCalcOnLoad="1"/>'
            . '</workbook>';

        // workbook rels
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $rels .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $rels .= '</Relationships>';
        $files['xl/_rels/workbook.xml.rels'] = $rels;

        $files['xl/styles.xml'] = $this->stylesXml();

        foreach ($this->sheets as $i => $sheet) {
            $files['xl/worksheets/sheet' . ($i + 1) . '.xml'] = $this->sheetXml($i);
            if (!empty($sheet['charts'])) {
                $files['xl/worksheets/_rels/sheet' . ($i + 1) . '.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing' . ($i + 1) . '.xml"/>'
                    . '</Relationships>';
                $files['xl/drawings/drawing' . ($i + 1) . '.xml'] = $this->drawingXml($i);
                $drawingRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
                $rid = 1;
                foreach ($sheet['charts'] as $chartId) {
                    $drawingRels .= '<Relationship Id="rId' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart' . $chartId . '.xml"/>';
                    $rid++;
                }
                $drawingRels .= '</Relationships>';
                $files['xl/drawings/_rels/drawing' . ($i + 1) . '.xml.rels'] = $drawingRels;
            }
        }

        foreach ($this->charts as $chart) {
            $files['xl/charts/chart' . $chart['id'] . '.xml'] = $this->chartXml($chart);
        }

        return $this->zip($files);
    }

    /* ------------------------------------------------------------------ */
    /* Sheet XML                                                          */
    /* ------------------------------------------------------------------ */

    private function sheetXml(int $index): string
    {
        $sheet = $this->sheets[$index];
        $maxCol = 0;
        $maxRow = 1;
        foreach ($sheet['rows'] as $rowNum => $row) {
            $maxRow = max($maxRow, $rowNum);
            $maxCol = max($maxCol, max(0, count($row['cells']) - 1));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

        $xml .= '<sheetPr><tabColor rgb="FF' . $sheet['tab'] . '"/><outlinePr summaryBelow="1" summaryRight="1"/><pageSetUpPr fitToPage="1"/></sheetPr>';
        $xml .= '<dimension ref="A1:' . $this->colLetter($maxCol) . $maxRow . '"/>';

        $xml .= '<sheetViews><sheetView' . ($sheet['selected'] ? ' tabSelected="1"' : '')
            . ($sheet['gridlines'] ? '' : ' showGridLines="0"') . ' workbookViewId="0">';
        if ($sheet['freeze']) {
            $rows = $sheet['freeze']['rows'];
            $cols = $sheet['freeze']['cols'];
            if ($rows > 0) {
                $topLeft = $this->colLetter($cols) . ($rows + 1);
                $activePane = $cols > 0 ? 'bottomRight' : 'bottomLeft';
                $xml .= '<pane ySplit="' . $rows . '" xSplit="' . $cols . '" topLeftCell="' . $topLeft
                    . '" activePane="' . $activePane . '" state="frozen"/>';
                $xml .= '<selection pane="' . $activePane . '" activeCell="' . $topLeft . '" sqref="' . $topLeft . '"/>';
            }
        } else {
            $xml .= '<selection activeCell="A1" sqref="A1"/>';
        }
        $xml .= '</sheetView></sheetViews>';
        $xml .= '<sheetFormatPr defaultRowHeight="15"/>';

        if ($sheet['widths']) {
            $xml .= '<cols>';
            foreach ($sheet['widths'] as $i => $width) {
                if ($width === null || $width <= 0) continue;
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach ($sheet['rows'] as $rowNum => $row) {
            $attrs = ' r="' . $rowNum . '"';
            if ($row['height'] !== null) {
                $attrs .= ' ht="' . $row['height'] . '" customHeight="1"';
            }
            $cellsXml = '';
            foreach ($row['cells'] as $col => $cell) {
                if ($cell === null) continue;
                $ref = $this->colLetter($col) . $rowNum;
                $style = ' s="' . (int) ($cell['s'] ?? 0) . '"';
                $value = $cell['v'] ?? null;
                if ($value === null || $value === '') {
                    $cellsXml .= '<c r="' . $ref . '"' . $style . '/>';
                    continue;
                }
                if (!empty($cell['n']) && is_numeric($value)) {
                    $cellsXml .= '<c r="' . $ref . '"' . $style . '><v>' . $this->number((float) $value) . '</v></c>';
                } else {
                    $cellsXml .= '<c r="' . $ref . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">'
                        . $this->xml((string) $value) . '</t></is></c>';
                }
            }
            $xml .= '<row' . $attrs . '>' . $cellsXml . '</row>';
        }
        $xml .= '</sheetData>';

        // OOXML order: autoFilter must come *before* mergeCells.
        if ($sheet['autofilter']) {
            $xml .= '<autoFilter ref="' . $sheet['autofilter'] . '"/>';
        }

        if ($sheet['merges']) {
            $xml .= '<mergeCells count="' . count($sheet['merges']) . '">';
            foreach ($sheet['merges'] as $range) {
                $xml .= '<mergeCell ref="' . $range . '"/>';
            }
            $xml .= '</mergeCells>';
        }

        $xml .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>';
        $xml .= '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0" paperSize="9"/>';

        if (!empty($sheet['charts'])) {
            $xml .= '<drawing r:id="rId1"/>';
        }

        $xml .= '</worksheet>';
        return $xml;
    }

    private function drawingXml(int $sheetIndex): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

        $rid = 1;
        foreach ($this->sheets[$sheetIndex]['charts'] as $chartId) {
            $chart = $this->charts[$chartId - 1];
            [$fromCol, $fromRow] = $chart['from'];
            [$toCol, $toRow] = $chart['to'];
            $xml .= '<xdr:twoCellAnchor editAs="oneCell">'
                . '<xdr:from><xdr:col>' . $fromCol . '</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $fromRow . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
                . '<xdr:to><xdr:col>' . $toCol . '</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $toRow . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                . '<xdr:graphicFrame macro="">'
                . '<xdr:nvGraphicFramePr><xdr:cNvPr id="' . ($rid + 1) . '" name="Chart ' . $rid . '"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
                . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
                . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
                . '<c:chart r:id="rId' . $rid . '"/>'
                . '</a:graphicData></a:graphic>'
                . '</xdr:graphicFrame><xdr:clientData/>'
                . '</xdr:twoCellAnchor>';
            $rid++;
        }

        return $xml . '</xdr:wsDr>';
    }

    /* ------------------------------------------------------------------ */
    /* Chart XML                                                          */
    /* ------------------------------------------------------------------ */

    private function chartXml(array $chart): string
    {
        $type = $chart['type'] ?? 'bar';
        $colors = $chart['colors'] ?? ['6E1B80', '007AFF', '34C759', 'FF9500', 'AF52DE', '5AC8FA', '5856D6', 'FF2D55'];
        $series = array_values($chart['series'] ?? []);
        $categories = array_values($chart['categories'] ?? []);
        $sheet = (int) $chart['sheet'];
        $chartIndex = (int) $chart['id'];
        $ax1 = 200000000 + $chartIndex * 2;
        $ax2 = $ax1 + 1;
        $horizontal = !empty($chart['horizontal']);
        $showLegend = array_key_exists('legend', $chart) ? (bool) $chart['legend'] : (count($series) > 1 || $type === 'pie');
        $labels = !empty($chart['labels']);
        $valueFormat = $chart['format'] ?? '#,##0';

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:roundedCorners val="0"/>'
            . '<c:chart>';

        if (!empty($chart['title'])) {
            $xml .= '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p>'
                . '<a:pPr><a:defRPr sz="1200" b="1"><a:solidFill><a:srgbClr val="1D1D1F"/></a:solidFill></a:defRPr></a:pPr>'
                . '<a:r><a:rPr lang="en-US" sz="1200" b="1"/><a:t>' . $this->xml($chart['title']) . '</a:t></a:r>'
                . '</a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
                . '<c:autoTitleDeleted val="0"/>';
        } else {
            $xml .= '<c:autoTitleDeleted val="1"/>';
        }

        $xml .= '<c:plotArea><c:layout/>';

        if ($type === 'line') {
            $xml .= '<c:lineChart><c:grouping val="standard"/><c:varyColors val="0"/>';
            foreach ($series as $s => $serie) {
                $color = $serie['color'] ?? $colors[$s % count($colors)];
                $xml .= '<c:ser><c:idx val="' . $s . '"/><c:order val="' . $s . '"/>'
                    . $this->seriesTitle($serie, $s)
                    . '<c:spPr><a:ln w="28575" cap="rnd"><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill><a:round/></a:ln></c:spPr>'
                    . '<c:marker><c:symbol val="circle"/><c:size val="5"/><c:spPr><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill><a:ln w="19050"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:marker>'
                    . $this->categoryXml($sheet, $categories, $chart)
                    . $this->valueXml($sheet, $serie, $chart)
                    . '<c:smooth val="0"/></c:ser>';
            }
            if ($labels) {
                $xml .= '<c:dLbls><c:numFmt formatCode="' . $this->xml($valueFormat) . '" sourceLinked="0"/>'
                    . '<c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/>'
                    . '<c:showPercent val="0"/><c:showBubbleSize val="0"/></c:dLbls>';
            }
            $xml .= '<c:marker val="1"/><c:axId val="' . $ax1 . '"/><c:axId val="' . $ax2 . '"/></c:lineChart>';
        } elseif ($type === 'pie') {
            $xml .= '<c:pieChart><c:varyColors val="1"/>';
            $serie = $series[0] ?? ['name' => 'Revenue', 'values' => []];
            $xml .= '<c:ser><c:idx val="0"/><c:order val="0"/>'
                . $this->seriesTitle($serie, 0);
            foreach (array_values($serie['values'] ?? []) as $i => $value) {
                $color = $colors[$i % count($colors)];
                $xml .= '<c:dPt><c:idx val="' . $i . '"/><c:bubble3D val="0"/>'
                    . '<c:spPr><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill><a:ln w="19050"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr>'
                    . '</c:dPt>';
            }
            if ($labels) {
                $xml .= '<c:dLbls><c:numFmt formatCode="0.0%" sourceLinked="0"/>'
                    . '<c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'
                    . '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="900" b="1"><a:solidFill><a:srgbClr val="1D1D1F"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="en-US"/></a:p></c:txPr>'
                    . '<c:showLegendKey val="0"/><c:showVal val="0"/><c:showCatName val="0"/><c:showSerName val="0"/>'
                    . '<c:showPercent val="1"/><c:showBubbleSize val="0"/><c:showLeaderLines val="1"/></c:dLbls>';
            }
            $xml .= $this->categoryXml($sheet, $categories, $chart)
                . $this->valueXml($sheet, $serie, $chart)
                . '</c:ser><c:firstSliceAng val="0"/></c:pieChart>';
        } else {
            $xml .= '<c:barChart><c:barDir val="' . ($horizontal ? 'bar' : 'col') . '"/><c:grouping val="clustered"/><c:varyColors val="0"/>';
            foreach ($series as $s => $serie) {
                $color = $serie['color'] ?? $colors[$s % count($colors)];
                $xml .= '<c:ser><c:idx val="' . $s . '"/><c:order val="' . $s . '"/>'
                    . $this->seriesTitle($serie, $s)
                    . '<c:spPr><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill><a:ln><a:noFill/></a:ln></c:spPr>'
                    . '<c:invertIfNegative val="0"/>';
                $pointColors = array_values($serie['pointColors'] ?? []);
                foreach ($pointColors as $i => $pointColor) {
                    $xml .= '<c:dPt><c:idx val="' . $i . '"/><c:invertIfNegative val="0"/>'
                        . '<c:spPr><a:solidFill><a:srgbClr val="' . preg_replace('/[^0-9A-Fa-f]/', '', (string) $pointColor) . '"/></a:solidFill></c:spPr>'
                        . '</c:dPt>';
                }
                $xml .= $this->categoryXml($sheet, $categories, $chart)
                    . $this->valueXml($sheet, $serie, $chart)
                    . '</c:ser>';
            }
            if ($labels) {
                $xml .= '<c:dLbls><c:numFmt formatCode="' . $this->xml($valueFormat) . '" sourceLinked="0"/>'
                    . '<c:dLblPos val="outEnd"/>'
                    . '<c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/>'
                    . '<c:showPercent val="0"/><c:showBubbleSize val="0"/></c:dLbls>';
            }
            $xml .= '<c:gapWidth val="65"/><c:overlap val="-10"/>'
                . '<c:axId val="' . $ax1 . '"/><c:axId val="' . $ax2 . '"/></c:barChart>';
        }

        if ($type !== 'pie') {
            $catOrientation = !empty($chart['reverseCats']) ? 'maxMin' : 'minMax';
            $xml .= '<c:catAx><c:axId val="' . $ax1 . '"/><c:scaling><c:orientation val="' . $catOrientation . '"/></c:scaling><c:delete val="0"/>'
                . '<c:axPos val="' . ($horizontal ? 'l' : 'b') . '"/>'
                . '<c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="' . ($chart['catLabelPos'] ?? 'nextTo') . '"/>'
                . '<c:spPr><a:ln><a:solidFill><a:srgbClr val="D2D2D7"/></a:solidFill></a:ln></c:spPr>'
                . '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="900"><a:solidFill><a:srgbClr val="86868B"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="en-US"/></a:p></c:txPr>'
                . '<c:crossAx val="' . $ax2 . '"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/><c:noMultiLvlLbl val="0"/></c:catAx>';
            $xml .= '<c:valAx><c:axId val="' . $ax2 . '"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/>'
                . '<c:axPos val="' . ($horizontal ? 'b' : 'l') . '"/>'
                . '<c:majorGridlines><c:spPr><a:ln><a:solidFill><a:srgbClr val="EDEDF0"/></a:solidFill></a:ln></c:spPr></c:majorGridlines>'
                . '<c:numFmt formatCode="' . $this->xml($valueFormat) . '" sourceLinked="0"/>'
                . '<c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'
                . '<c:spPr><a:ln><a:noFill/></a:ln></c:spPr>'
                . '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="900"><a:solidFill><a:srgbClr val="86868B"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="en-US"/></a:p></c:txPr>'
                . '<c:crossAx val="' . $ax1 . '"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>';
        }

        $xml .= '</c:plotArea>';

        if ($showLegend) {
            $xml .= '<c:legend><c:legendPos val="' . ($chart['legendPos'] ?? ($horizontal ? 'b' : 'r')) . '"/><c:overlay val="0"/>'
                . '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="900"><a:solidFill><a:srgbClr val="86868B"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="en-US"/></a:p></c:txPr>'
                . '</c:legend>';
        }

        $xml .= '<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart>'
            . '<c:spPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:ln><a:noFill/></a:ln></c:spPr>'
            . '</c:chartSpace>';

        return $xml;
    }

    private function seriesTitle(array $serie, int $index): string
    {
        $name = (string) ($serie['name'] ?? ('Series ' . ($index + 1)));
        return '<c:tx><c:v>' . $this->xml($name) . '</c:v></c:tx>';
    }

    private function categoryXml(int $sheet, array $categories, array $chart): string
    {
        if (!$categories) {
            return '<c:cat><c:numLit><c:ptCount val="0"/></c:numLit></c:cat>';
        }
        $ref = $chart['catRef'] ?? '';
        $f = $ref !== '' ? '<c:f>' . $this->xml($this->ref($sheet, $ref)) . '</c:f>' : '';
        $xml = '<c:cat><c:strRef>' . $f . '<c:strCache><c:ptCount val="' . count($categories) . '"/>';
        foreach (array_values($categories) as $i => $label) {
            $xml .= '<c:pt idx="' . $i . '"><c:v>' . $this->xml((string) $label) . '</c:v></c:pt>';
        }
        return $xml . '</c:strCache></c:strRef></c:cat>';
    }

    private function valueXml(int $sheet, array $serie, array $chart): string
    {
        $values = array_values($serie['values'] ?? []);
        $ref = $serie['ref'] ?? '';
        $f = $ref !== '' ? '<c:f>' . $this->xml($this->ref($sheet, $ref)) . '</c:f>' : '';
        $fmt = $serie['format'] ?? ($chart['format'] ?? 'General');
        $xml = '<c:val><c:numRef>' . $f . '<c:numCache><c:formatCode>' . $this->xml($fmt) . '</c:formatCode>'
            . '<c:ptCount val="' . count($values) . '"/>';
        foreach ($values as $i => $value) {
            $xml .= '<c:pt idx="' . $i . '"><c:v>' . $this->number((float) $value) . '</c:v></c:pt>';
        }
        return $xml . '</c:numCache></c:numRef></c:val>';
    }

    /* ------------------------------------------------------------------ */
    /* Styles                                                             */
    /* ------------------------------------------------------------------ */

    private function stylesXml(): string
    {
        $currency = str_replace('"', '', $this->currency);
        $numFmt164 = '&quot;' . $this->xml($currency) . '&quot;#,##0.00';

        // [font, fill, border, numFmt, horizontal, vertical, wrap, indent]
        $xfs = [
            self::ST_DEFAULT      => [0, 0, 0, 0, null, null, false, 0],
            self::ST_TITLE        => [3, 0, 0, 0, 'left', 'center', false, 0],
            self::ST_SUBTITLE     => [5, 0, 0, 0, 'left', 'center', false, 0],
            self::ST_SECTION      => [2, 2, 0, 0, 'left', 'center', false, 1],
            self::ST_HEADER       => [7, 5, 2, 0, 'center', 'center', true, 0],
            self::ST_TEXT         => [14, 0, 1, 0, 'left', 'center', false, 0],
            self::ST_MONEY        => [14, 0, 1, 164, 'right', 'center', false, 0],
            self::ST_INT          => [14, 0, 1, 166, 'right', 'center', false, 0],
            self::ST_PCT          => [14, 0, 1, 165, 'right', 'center', false, 0],
            self::ST_BOLD_TEXT    => [6, 0, 1, 0, 'left', 'center', false, 0],
            self::ST_MUTED        => [12, 0, 1, 0, 'left', 'center', false, 0],
            self::ST_KPI_MONEY    => [8, 4, 2, 164, 'left', 'center', false, 0],
            self::ST_KPI_INT      => [8, 4, 2, 166, 'left', 'center', false, 0],
            self::ST_KPI_LABEL    => [13, 3, 2, 0, 'left', 'center', false, 0],
            self::ST_POS          => [10, 3, 2, 0, 'left', 'center', false, 0],
            self::ST_NEG          => [11, 3, 2, 0, 'left', 'center', false, 0],
            self::ST_KPI_PCT      => [8, 4, 2, 165, 'left', 'center', false, 0],
            self::ST_WHITE        => [7, 2, 2, 0, 'center', 'center', false, 0],
            self::ST_MONEY_STRONG => [6, 0, 1, 164, 'right', 'center', false, 0],
            self::ST_INT_STRONG   => [6, 0, 1, 166, 'right', 'center', false, 0],
            self::ST_TOTAL_TEXT   => [6, 3, 2, 0, 'left', 'center', false, 0],
            self::ST_TOTAL_MONEY  => [6, 3, 2, 164, 'right', 'center', false, 0],
            self::ST_TOTAL_INT    => [6, 3, 2, 166, 'right', 'center', false, 0],
            self::ST_TOTAL_PCT    => [6, 3, 2, 165, 'right', 'center', false, 0],
            self::ST_NARRATIVE    => [14, 4, 2, 0, 'left', 'top', true, 1],
            self::ST_BULLET       => [14, 0, 0, 0, 'left', 'top', true, 1],
            self::ST_SMALL        => [12, 0, 0, 0, 'left', 'center', false, 0],
            self::ST_DATE         => [14, 0, 1, 168, 'center', 'center', false, 0],
            self::ST_MONEY_PLAIN  => [14, 0, 0, 164, 'right', 'center', false, 0],
            self::ST_INT_PLAIN    => [14, 0, 0, 166, 'right', 'center', false, 0],
            self::ST_CENTER       => [14, 0, 1, 0, 'center', 'center', false, 0],
            self::ST_RANK         => [6, 0, 1, 166, 'center', 'center', false, 0],
            self::ST_WHITE_TITLE  => [16, 2, 2, 0, 'left', 'center', false, 0],
            self::ST_TOTAL_DATE   => [6, 3, 2, 168, 'center', 'center', false, 0],
            self::ST_BOLD_MUTED   => [15, 0, 1, 0, 'left', 'center', false, 0],
            self::ST_LINK         => [17, 0, 1, 0, 'left', 'center', false, 0],
            self::ST_KPI_DEC      => [8, 4, 2, 167, 'left', 'center', false, 0],
            self::ST_BRAND        => [3, 0, 0, 0, 'left', 'center', false, 0],
            self::ST_BAND_TEXT    => [14, 3, 1, 0, 'left', 'center', false, 0],
            self::ST_BAND_MONEY   => [14, 3, 1, 164, 'right', 'center', false, 0],
            self::ST_BAND_INT     => [14, 3, 1, 166, 'right', 'center', false, 0],
            self::ST_BAND_PCT     => [14, 3, 1, 165, 'right', 'center', false, 0],
            self::ST_BAND_CENTER  => [14, 3, 1, 0, 'center', 'center', false, 0],
            self::ST_BAND_STRONG  => [6, 3, 1, 0, 'left', 'center', false, 0],
            self::ST_POS_BAND     => [10, 3, 1, 0, 'left', 'center', false, 0],
            self::ST_NEG_BAND     => [11, 3, 1, 0, 'left', 'center', false, 0],
            self::ST_NOTE         => [12, 4, 2, 0, 'left', 'top', true, 1],
            self::ST_COVER_TITLE  => [18, 0, 0, 0, 'left', 'center', false, 0],
            self::ST_COVER_META   => [19, 0, 0, 0, 'left', 'center', false, 0],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        $xml .= '<numFmts count="5">'
            . '<numFmt numFmtId="164" formatCode="' . $numFmt164 . '"/>'
            . '<numFmt numFmtId="165" formatCode="0.0%"/>'
            . '<numFmt numFmtId="166" formatCode="#,##0"/>'
            . '<numFmt numFmtId="167" formatCode="#,##0.0"/>'
            . '<numFmt numFmtId="168" formatCode="yyyy-mm-dd"/>'
            . '</numFmts>';

        $fonts = [
            '<font><sz val="10"/><color rgb="FF1D1D1F"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="11"/><color rgb="FF1D1D1F"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="20"/><color rgb="FF6E1B80"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="11"/><color rgb="FF6E1B80"/><name val="Calibri"/><family val="2"/></font>',
            '<font><i/><sz val="9"/><color rgb="FF86868B"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF1D1D1F"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="9"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="16"/><color rgb="FF6E1B80"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF1F9D55"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="10"/><color rgb="FFD93025"/><name val="Calibri"/><family val="2"/></font>',
            '<font><sz val="9"/><color rgb="FF86868B"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="9"/><color rgb="FF86868B"/><name val="Calibri"/><family val="2"/></font>',
            '<font><sz val="10"/><color rgb="FF1D1D1F"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF6E1B80"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="14"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="12"/><color rgb="FF6E1B80"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="26"/><color rgb="FF1D1D1F"/><name val="Calibri"/><family val="2"/></font>',
            '<font><b/><sz val="12"/><color rgb="FF6E1B80"/><name val="Calibri"/><family val="2"/></font>',
        ];
        $xml .= '<fonts count="' . count($fonts) . '">' . implode('', $fonts) . '</fonts>';

        $xml .= '<fills count="10">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF6E1B80"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF5F5F7"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF5EDF8"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1C1C1E"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE8F8EC"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFDECEA"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEFEDF3"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>';

        $xml .= '<borders count="4">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFD2D2D7"/></bottom><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFE2E2E7"/></left><right style="thin"><color rgb="FFE2E2E7"/></right>'
            . '<top style="thin"><color rgb="FFE2E2E7"/></top><bottom style="thin"><color rgb="FFE2E2E7"/></bottom><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="medium"><color rgb="FF6E1B80"/></bottom><diagonal/></border>'
            . '</borders>';

        $xml .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"><alignment vertical="center"/></xf></cellStyleXfs>';

        $xml .= '<cellXfs count="' . count($xfs) . '">';
        foreach ($xfs as $xf) {
            [$font, $fill, $border, $numFmt, $h, $v, $wrap, $indent] = $xf;
            $align = [];
            if ($h !== null) $align[] = 'horizontal="' . $h . '"';
            if ($v !== null) $align[] = 'vertical="' . $v . '"';
            if ($wrap) $align[] = 'wrapText="1"';
            if ($indent) $align[] = 'indent="' . $indent . '"';
            $xml .= '<xf numFmtId="' . $numFmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
                . ' applyFont="1" applyFill="' . ($fill > 0 ? '1' : '0') . '" applyBorder="' . ($border > 0 ? '1' : '0') . '"'
                . ' applyNumberFormat="' . ($numFmt > 0 ? '1' : '0') . '" applyAlignment="1">'
                . '<alignment' . ($align ? ' ' . implode(' ', $align) : '') . '/></xf>';
        }
        $xml .= '</cellXfs>';

        $xml .= '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>';
        $xml .= '<dxfs count="0"/><tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>';
        $xml .= '</styleSheet>';

        return $xml;
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                            */
    /* ------------------------------------------------------------------ */

    private function uniqueName(string $name): string
    {
        $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/u', ' ', $name) ?? $name;
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if ($name === '') $name = 'Sheet';
        if (mb_strlen($name) > 31) $name = mb_substr($name, 0, 31);
        $base = $name;
        $n = 2;
        while ($this->nameExists($name)) {
            $suffix = ' (' . $n . ')';
            $name = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
            $n++;
        }
        return $name;
    }

    private function nameExists(string $name): bool
    {
        foreach ($this->sheets as $sheet) {
            if (mb_strtolower($sheet['name']) === mb_strtolower($name)) return true;
        }
        return false;
    }

    private function xml(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function number(float $value): string
    {
        if (!is_finite($value)) return '0';
        $out = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        return $out === '' || $out === '-' ? '0' : $out;
    }

    /** Builds a ZIP archive with raw-deflate compression (no ZipArchive needed). */
    private function zip(array $files): string
    {
        $data = '';
        $central = '';
        $count = 0;
        $dosTime = 0;
        $dosDate = ((2024 - 1980) << 9) | (1 << 5) | 1;

        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $compressed = gzdeflate($content, 6);
            $method = 8;
            if ($compressed === false || strlen($compressed) >= strlen($content)) {
                $compressed = $content;
                $method = 0;
            }
            $offset = strlen($data);
            $size = strlen($content);
            $csize = strlen($compressed);
            $nameLen = strlen($name);

            $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $dosTime, $dosDate, $crc, $csize, $size, $nameLen, 0)
                . $name . $compressed;

            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0x0800,
                $method,
                $dosTime,
                $dosDate,
                $crc,
                $csize,
                $size,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;

            $count++;
        }

        $centralSize = strlen($central);
        $centralOffset = strlen($data);
        $data .= $central;
        $data .= pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $centralSize, $centralOffset, 0);

        return $data;
    }
}
