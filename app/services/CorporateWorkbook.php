<?php
/**
 * CorporateWorkbook — formal, multi-sheet Excel sales report.
 *
 * Layout rule: every sheet is written top-to-bottom with a single row cursor.
 * A section is always: band -> table -> optional chart -> whitespace. Charts
 * are anchored to a reserved block of rows, so they can never overlap a table.
 */
class CorporateWorkbook
{
    private SimpleXlsx $xlsx;
    private array $company;

    private string $periodLabel;
    private string $granularity;
    private string $start;
    private string $end;
    private string $prevStart;
    private string $prevEnd;
    private int $periodDays;
    private ?int $branchId;

    private array $baseFilters;
    private array $prevFilters;
    private string $currency;

    /** @var array<string,mixed> */
    private array $totals = [];
    private array $prevTotals = [];
    private array $branchRows = [];
    private array $prevBranchMap = [];
    private array $categoryRows = [];
    private array $productRows = [];
    private array $trendRows = [];
    private array $ledgerRows = [];

    private array $branchCatalog = [];
    private array $branchDetails = [];
    private array $branchSheetNames = [];
    private array $orderedBranchIds = [];

    private array $portfolioBranchRows = [];
    private array $portfolioRank = [];
    private float $portfolioRevenue = 0.0;

    private int $prevProductCount = 0;
    private int $prevBranchCount = 0;
    private int $ledgerTotal = 0;

    private string $trendGranularityLabel = 'Monthly';

    /* Shop targets */
    private array $targetRows = [];
    private array $targetMonthNames = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ];
    private int $targetYear = 0;
    private int $targetMonthNum = 0;
    private string $targetMonthLabel = '';
    private bool $targetsAvailable = false;
    private int $targetsConfigured = 0;
    private int $targetsMet = 0;
    private float $targetMonthlyTotal = 0.0;
    private float $targetMonthActualTotal = 0.0;

    public function __construct(array $options)
    {
        $this->company       = $options['company'] ?? (class_exists('CompanySetting') ? CompanySetting::get() : ['company_name' => 'RetailPulse Demo Ltd.']);
        $this->periodLabel   = (string) ($options['period_label'] ?? '');
        $this->granularity   = (string) ($options['granularity'] ?? 'monthly');
        $this->start         = (string) ($options['start'] ?? date('Y-m-01'));
        $this->end           = (string) ($options['end'] ?? date('Y-m-d'));
        $this->prevStart     = (string) ($options['prev_start'] ?? date('Y-m-01', strtotime($this->start . ' -1 month')));
        $this->prevEnd       = (string) ($options['prev_end'] ?? date('Y-m-d', strtotime($this->start . ' -1 day')));
        $this->branchId      = !empty($options['branch_id']) ? (int) $options['branch_id'] : null;
        $this->currency      = defined('DEFAULT_CURRENCY_SYMBOL') ? DEFAULT_CURRENCY_SYMBOL : '₵';

        $this->periodDays = max(1, (new DateTime($this->start))->diff(new DateTime($this->end))->days + 1);

        $this->baseFilters = ['date_from' => $this->start, 'date_to' => $this->end];
        if ($this->branchId) {
            $this->baseFilters['branch_id'] = $this->branchId;
        }
        $this->prevFilters = ['date_from' => $this->prevStart, 'date_to' => $this->prevEnd];
        if ($this->branchId) {
            $this->prevFilters['branch_id'] = $this->branchId;
        }

        $this->xlsx = new SimpleXlsx($this->currency);
    }

    public static function download(array $options): void
    {
        $workbook = new self($options);
        $workbook->build()->download($workbook->filename());
    }

    public function filename(): string
    {
        $scope = $this->branchId
            ? ($this->branchCatalog[$this->branchId]['branch_name'] ?? 'Branch')
            : 'All Branches';
        $scope = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $scope), '_');
        return 'RetailPulse_Sales_Report_' . $scope . '_' . date('Ymd_His') . '.xlsx';
    }

    /* ================================================================== */
    /* Data preparation                                                   */
    /* ================================================================== */

    private function prepare(): void
    {
        $hasModels = class_exists('SaleDetail');

        if ($hasModels) {
            $this->totals      = SaleDetail::totals($this->baseFilters);
            $this->prevTotals  = SaleDetail::totals($this->prevFilters);
            $this->branchRows  = SaleDetail::branchPerformance($this->baseFilters);
            $this->categoryRows = SaleDetail::categoryPerformance($this->baseFilters);

            $productCount = max(1, SaleDetail::countProducts($this->baseFilters));
            $this->productRows = SaleDetail::productPerformance($this->baseFilters, 'revenue', 'DESC', min(500, $productCount));

            [$this->trendRows, $this->trendGranularityLabel] = $this->trendForFilters($this->baseFilters);

            $this->ledgerTotal = SaleDetail::countSearch($this->baseFilters);
            $this->ledgerRows  = SaleDetail::search($this->baseFilters, 5000);

            foreach (SaleDetail::branchPerformance($this->prevFilters) as $row) {
                $this->prevBranchMap[(int) $row['branch_id']] = (float) $row['revenue'];
            }

            $this->prevProductCount = SaleDetail::countProducts($this->prevFilters);
            $this->prevBranchCount  = count(SaleDetail::branchPerformance($this->prevFilters));

            $portfolioFilters = ['date_from' => $this->start, 'date_to' => $this->end];
            $this->portfolioBranchRows = SaleDetail::branchPerformance($portfolioFilters);
            $this->portfolioRevenue = (float) (SaleDetail::totals($portfolioFilters)['revenue'] ?? 0);
            foreach ($this->portfolioBranchRows as $i => $row) {
                $this->portfolioRank[(int) $row['branch_id']] = $i + 1;
            }
        } else {
            $this->totals = ['revenue' => 0, 'transactions' => 0, 'units' => 0, 'avg_transaction' => 0, 'highest_sale' => 0, 'lowest_sale' => 0];
            $this->prevTotals = $this->totals;
        }

        $this->branchCatalog = [];
        if (class_exists('Branch')) {
            foreach (Branch::all() as $branch) {
                $this->branchCatalog[(int) $branch['id']] = $branch;
            }
        }

        if ($this->branchId) {
            $this->orderedBranchIds = [$this->branchId];
        } else {
            $ids = [];
            foreach ($this->branchCatalog as $bid => $branch) {
                $active = strcasecmp((string) ($branch['status'] ?? 'Active'), 'Active') === 0;
                if ($active || $this->branchRevenue($bid) > 0) {
                    $ids[] = $bid;
                }
            }
            usort($ids, function (int $a, int $b): int {
                $cmp = $this->branchRevenue($b) <=> $this->branchRevenue($a);
                if ($cmp !== 0) return $cmp;
                return strcasecmp((string) ($this->branchCatalog[$a]['branch_name'] ?? ''), (string) ($this->branchCatalog[$b]['branch_name'] ?? ''));
            });
            $this->orderedBranchIds = $ids;
        }

        $this->assignBranchSheetNames();
        $this->prepareTargets();
    }

    /**
     * Loads recurring monthly targets and the sales totals needed to measure
     * attainment. The target month is the latest calendar month with recorded
     * sales inside the reporting period (falling back to the period end).
     */
    private function prepareTargets(): void
    {
        if (!class_exists('SalesTarget') || !class_exists('Database')) {
            return;
        }

        try {
            $targets = SalesTarget::targetMap();

            $latest = $this->end;
            $max = '';
            foreach ($this->ledgerRows as $line) {
                $date = (string) ($line['sale_date'] ?? '');
                if ($date !== '' && strcmp($date, $max) > 0) {
                    $max = $date;
                }
            }
            if ($max !== '') {
                $latest = $max;
            }

            $this->targetYear = (int) date('Y', strtotime($latest));
            $this->targetMonthNum = (int) date('n', strtotime($latest));
            $this->targetMonthLabel = $this->targetMonthNames[$this->targetMonthNum] . ' ' . $this->targetYear;

            $monthly = SalesTarget::monthlyActuals($this->targetYear, $this->branchId);
        } catch (Throwable $e) {
            $this->targetsAvailable = false;
            return;
        }

        $this->targetsAvailable = true;

        $ids = $this->branchId ? [$this->branchId] : array_keys($this->branchCatalog);

        $rows = [];
        foreach ($ids as $bid) {
            $branch = $this->branchCatalog[$bid] ?? [];
            $target = (float) ($targets[$bid] ?? 0.0);
            $actual = (float) ($monthly[$bid][$this->targetMonthNum] ?? 0.0);
            $progress = $target > 0 ? $actual / $target : null;

            $rows[] = [
                'branch_id'   => (int) $bid,
                'branch_name' => (string) ($branch['branch_name'] ?? 'Branch'),
                'branch_code' => (string) ($branch['branch_code'] ?? ''),
                'target'      => $target,
                'actual'      => $actual,
                'variance'    => $actual - $target,
                'progress'    => $progress,
                'status'      => $this->targetStatus($progress),
                'has_target'  => $target > 0,
            ];

            if ($target > 0) {
                $this->targetsConfigured++;
                $this->targetMonthlyTotal += $target;
                $this->targetMonthActualTotal += $actual;
                if ($progress !== null && $progress >= 1.0) {
                    $this->targetsMet++;
                }
            }
        }

        usort($rows, function (array $a, array $b): int {
            if ($a['has_target'] !== $b['has_target']) {
                return $a['has_target'] ? -1 : 1;
            }
            if ($a['has_target']) {
                $cmp = ($b['progress'] ?? 0.0) <=> ($a['progress'] ?? 0.0);
                if ($cmp !== 0) return $cmp;
            }
            return $b['actual'] <=> $a['actual'];
        });
        $this->targetRows = $rows;
    }

    private function trendForFilters(array $filters): array
    {
        $rows = class_exists('SaleDetail') ? SaleDetail::trend($this->granularity, $filters) : [];
        $label = ucfirst($this->granularity);

        if (count($rows) < 2 && class_exists('SaleDetail')) {
            $alt = $this->periodDays > 45 ? 'weekly' : 'daily';
            $altRows = SaleDetail::trend($alt, $filters);
            if (count($altRows) > count($rows)) {
                return [$altRows, ucfirst($alt)];
            }
        }
        return [$rows, $label];
    }

    private function branchRevenue(int $branchId): float
    {
        foreach ($this->branchRows as $row) {
            if ((int) $row['branch_id'] === $branchId) return (float) $row['revenue'];
        }
        return 0.0;
    }

    private function branchDetail(int $branchId): array
    {
        if (isset($this->branchDetails[$branchId])) {
            return $this->branchDetails[$branchId];
        }

        $f = $this->baseFilters;
        $f['branch_id'] = $branchId;
        $p = $this->prevFilters;
        $p['branch_id'] = $branchId;

        if (class_exists('SaleDetail')) {
            [$trend, $trendLabel] = $this->trendForFilters($f);
            $detail = [
                'totals'      => SaleDetail::totals($f),
                'prev'        => SaleDetail::totals($p),
                'products'    => SaleDetail::productPerformance($f, 'revenue', 'DESC', 20),
                'categories'  => SaleDetail::categoryPerformance($f),
                'trend'       => $trend,
                'trend_label' => $trendLabel,
            ];
        } else {
            $detail = [
                'totals'      => $this->totals,
                'prev'        => $this->prevTotals,
                'products'    => [],
                'categories'  => [],
                'trend'       => [],
                'trend_label' => $this->trendGranularityLabel,
            ];
        }

        return $this->branchDetails[$branchId] = $detail;
    }

    private function assignBranchSheetNames(): void
    {
        $used = [];
        foreach (['Cover', 'Executive Summary', 'Targets', 'Branch Overview', 'Product Performance', 'Category Performance', 'Sales Trend', 'Sales Ledger', 'Notes & Methodology'] as $name) {
            $used[strtolower($name)] = true;
        }

        foreach ($this->orderedBranchIds as $bid) {
            $branch = $this->branchCatalog[$bid] ?? null;
            $base = $branch ? (string) $branch['branch_name'] : 'Branch';
            $base = trim((string) preg_replace('/\s+branch$/i', '', $base));
            if ($base === '') $base = 'Branch';
            $base = $this->shorten($base, 31);

            $name = $base;
            $n = 2;
            while (isset($used[strtolower($name)])) {
                $suffix = ' (' . $n . ')';
                $name = $this->shorten($base, 31 - mb_strlen($suffix)) . $suffix;
                $n++;
            }
            $used[strtolower($name)] = true;
            $this->branchSheetNames[$bid] = $name;
        }
    }

    private function shorten(string $value, int $length): string
    {
        if ($length <= 0) return '';
        return mb_strlen($value) > $length ? mb_substr($value, 0, $length) : $value;
    }

    /* ================================================================== */
    /* Layout helpers                                                     */
    /* ================================================================== */

    private function titleBlock(int $sheet, string $title, string $subtitle, string $meta): int
    {
        $x = $this->xlsx;

        $row = $x->addRow($sheet, [SimpleXlsx::t($title, SimpleXlsx::ST_TITLE)], 34);
        $x->mergeRow($sheet, $row, 8);

        $row = $x->addRow($sheet, [SimpleXlsx::t($subtitle, SimpleXlsx::ST_SUBTITLE)], 19);
        $x->mergeRow($sheet, $row, 8);

        $row = $x->addRow($sheet, [SimpleXlsx::t($meta, SimpleXlsx::ST_MUTED)], 17);
        $x->mergeRow($sheet, $row, 8);

        $row = $x->addRow($sheet, [SimpleXlsx::blank()], 8);
        return $row + 1;
    }

    private function sectionBand(int $sheet, int &$row, string $label, string $note = ''): void
    {
        $band = $this->xlsx->section($sheet, $label, 8);
        $row = $band + 1;

        if ($note !== '') {
            $noteRow = $this->xlsx->addRow($sheet, [SimpleXlsx::t($note, SimpleXlsx::ST_SMALL)], 17);
            $this->xlsx->mergeRow($sheet, $noteRow, 8);
            $row = $noteRow + 1;
        }
    }

    private function kpiStrip(int $sheet, int &$row, array $cards): void
    {
        $labels = [];
        $values = [];
        for ($i = 0; $i < 4; $i++) {
            $card = $cards[$i] ?? null;
            $labels[] = $card ? SimpleXlsx::t((string) $card['label'], SimpleXlsx::ST_KPI_LABEL) : SimpleXlsx::blank();
            $labels[] = SimpleXlsx::blank();

            if ($card) {
                $type = $card['type'] ?? 'text';
                $style = match ($type) {
                    'money' => SimpleXlsx::ST_KPI_MONEY,
                    'int'   => SimpleXlsx::ST_KPI_INT,
                    'dec'   => SimpleXlsx::ST_KPI_DEC,
                    'pct'   => SimpleXlsx::ST_KPI_PCT,
                    default => SimpleXlsx::ST_KPI_MONEY,
                };
                $values[] = $type === 'text'
                    ? SimpleXlsx::t((string) $card['value'], $style)
                    : SimpleXlsx::n((float) $card['value'], $style);
            } else {
                $values[] = SimpleXlsx::blank();
            }
            $values[] = SimpleXlsx::blank();
        }

        $labelRow = $this->xlsx->addRow($sheet, $labels, 20);
        foreach ([0, 2, 4, 6] as $col) {
            $this->xlsx->merge($sheet, $this->xlsx->colLetter($col) . $labelRow . ':' . $this->xlsx->colLetter($col + 1) . $labelRow);
        }

        $valueRow = $this->xlsx->addRow($sheet, $values, 32);
        foreach ([0, 2, 4, 6] as $col) {
            $this->xlsx->merge($sheet, $this->xlsx->colLetter($col) . $valueRow . ':' . $this->xlsx->colLetter($col + 1) . $valueRow);
        }

        $row = $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 10) + 1;
    }

    /**
     * Writes a header row, banded data rows and an optional total row.
     * Returns the 1-based row range of the data body.
     */
    private function table(int $sheet, int &$row, array $headers, array $rows, ?array $total = null): array
    {
        $headerCells = [];
        foreach ($headers as $header) {
            $headerCells[] = SimpleXlsx::t((string) $header, SimpleXlsx::ST_HEADER);
        }
        while (count($headerCells) < 8) {
            $headerCells[] = SimpleXlsx::t('', SimpleXlsx::ST_HEADER);
        }

        $headerRow = $this->xlsx->addRow($sheet, $headerCells, 26);
        $row++;

        $first = $row;
        $last = $row - 1;

        foreach ($rows as $i => $dataRow) {
            $band = ($i % 2 === 1);
            $cells = [];
            foreach ($dataRow as $cell) {
                $cells[] = $this->cell((string) $cell[0], $cell[1] ?? '', $band);
            }
            while (count($cells) < 8) {
                $cells[] = SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT);
            }
            $last = $this->xlsx->addRow($sheet, $cells, 20);
            $row = $last + 1;
        }

        $totalRow = null;
        if ($total !== null) {
            $cells = [];
            foreach ($total as $cell) {
                $cells[] = $this->totalCell((string) $cell[0], $cell[1] ?? '');
            }
            while (count($cells) < 8) {
                $cells[] = SimpleXlsx::blank(SimpleXlsx::ST_TOTAL_TEXT);
            }
            $totalRow = $this->xlsx->addRow($sheet, $cells, 22);
            $row = $totalRow + 1;
        }

        $row = $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 8) + 1;

        return ['header' => $headerRow, 'first' => $first, 'last' => $last, 'total' => $totalRow];
    }

    /**
     * Trend table with the period merged across A:B, leaving C:H for metrics.
     * Each row is [period, revenue, units, transactions, avgSale, change, cumulative].
     */
    private function trendTable(int $sheet, int &$row, array $headers, array $rows, array $total): void
    {
        $headerCells = [
            SimpleXlsx::t('Period', SimpleXlsx::ST_HEADER),
            SimpleXlsx::blank(SimpleXlsx::ST_HEADER),
        ];
        foreach ($headers as $header) {
            $headerCells[] = SimpleXlsx::t((string) $header, SimpleXlsx::ST_HEADER);
        }
        $headerRow = $this->xlsx->addRow($sheet, $headerCells, 26);
        $this->xlsx->merge($sheet, 'A' . $headerRow . ':B' . $headerRow);

        foreach ($rows as $i => $dataRow) {
            $band = ($i % 2 === 1);
            $cells = [
                $this->cell((string) $dataRow[0][0], $dataRow[0][1] ?? '', $band),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
            ];
            $maxCol = count($headers);
            for ($c = 1; $c <= $maxCol; $c++) {
                if (isset($dataRow[$c])) {
                    $cells[] = $this->cell((string) $dataRow[$c][0], $dataRow[$c][1] ?? '', $band);
                } else {
                    $cells[] = SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT);
                }
            }

            $line = $this->xlsx->addRow($sheet, $cells, 20);
            $this->xlsx->merge($sheet, 'A' . $line . ':B' . $line);
            $row = $line + 1;
        }

        if ($total !== null) {
            $cells = [
                $this->totalCell((string) $total[0][0], $total[0][1] ?? ''),
                SimpleXlsx::blank(SimpleXlsx::ST_TOTAL_TEXT),
            ];
            $maxCol = count($headers);
            for ($c = 1; $c <= $maxCol; $c++) {
                if (isset($total[$c])) {
                    $cells[] = $this->totalCell((string) $total[$c][0], $total[$c][1] ?? '');
                } else {
                    $cells[] = SimpleXlsx::blank(SimpleXlsx::ST_TOTAL_TEXT);
                }
            }
            $line = $this->xlsx->addRow($sheet, $cells, 22);
            $this->xlsx->merge($sheet, 'A' . $line . ':B' . $line);
            $row = $line + 1;
        }

        $row = $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 8) + 1;
    }

    /**
     * Scorecard table with the metric label merged across A:B.
     * $headers = [Metric, Current, Prior Period, Change, Change %, Status]
     */
    private function metricTable(int $sheet, int &$row, array $headers, array $rows): void
    {
        $headerCells = [
            SimpleXlsx::t((string) $headers[0], SimpleXlsx::ST_HEADER),
            SimpleXlsx::blank(SimpleXlsx::ST_HEADER),
            SimpleXlsx::t((string) $headers[1], SimpleXlsx::ST_HEADER),
            SimpleXlsx::t((string) $headers[2], SimpleXlsx::ST_HEADER),
            SimpleXlsx::t((string) $headers[3], SimpleXlsx::ST_HEADER),
            SimpleXlsx::t((string) $headers[4], SimpleXlsx::ST_HEADER),
            SimpleXlsx::t((string) $headers[5], SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('', SimpleXlsx::ST_HEADER),
        ];
        $headerRow = $this->xlsx->addRow($sheet, $headerCells, 26);
        $this->xlsx->merge($sheet, 'A' . $headerRow . ':B' . $headerRow);
        $this->xlsx->merge($sheet, 'G' . $headerRow . ':H' . $headerRow);
        $row = $headerRow + 1;

        foreach ($rows as $i => $dataRow) {
            $band = ($i % 2 === 1);
            $cells = [
                $this->cell('strong', $dataRow[0], $band),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
            ];
            for ($c = 1; $c <= 5; $c++) {
                $cells[] = $this->cell((string) $dataRow[$c][0], $dataRow[$c][1] ?? '', $band);
            }
            $cells[] = SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT);

            $line = $this->xlsx->addRow($sheet, $cells, 20);
            $this->xlsx->merge($sheet, 'A' . $line . ':B' . $line);
            $this->xlsx->merge($sheet, 'G' . $line . ':H' . $line);
            $row = $line + 1;
        }

        $row = $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 8) + 1;
    }

    private function cell(string $type, $value, bool $band): array
    {
        switch ($type) {
            case 'money':
                return SimpleXlsx::n((float) $value, $band ? SimpleXlsx::ST_BAND_MONEY : SimpleXlsx::ST_MONEY);
            case 'int':
                return SimpleXlsx::n((float) $value, $band ? SimpleXlsx::ST_BAND_INT : SimpleXlsx::ST_INT);
            case 'pct':
                return SimpleXlsx::n((float) $value, $band ? SimpleXlsx::ST_BAND_PCT : SimpleXlsx::ST_PCT);
            case 'center':
                return SimpleXlsx::t((string) $value, $band ? SimpleXlsx::ST_BAND_CENTER : SimpleXlsx::ST_CENTER);
            case 'strong':
                return SimpleXlsx::t((string) $value, $band ? SimpleXlsx::ST_BAND_STRONG : SimpleXlsx::ST_BOLD_TEXT);
            case 'pos':
                return SimpleXlsx::t((string) $value, $band ? SimpleXlsx::ST_POS_BAND : SimpleXlsx::ST_POS);
            case 'neg':
                return SimpleXlsx::t((string) $value, $band ? SimpleXlsx::ST_NEG_BAND : SimpleXlsx::ST_NEG);
            case 'muted':
                return SimpleXlsx::t((string) $value, SimpleXlsx::ST_SMALL);
            default:
                return SimpleXlsx::t((string) $value, $band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT);
        }
    }

    private function totalCell(string $type, $value): array
    {
        switch ($type) {
            case 'money':
                return SimpleXlsx::n((float) $value, SimpleXlsx::ST_TOTAL_MONEY);
            case 'int':
                return SimpleXlsx::n((float) $value, SimpleXlsx::ST_TOTAL_INT);
            case 'pct':
                return SimpleXlsx::n((float) $value, SimpleXlsx::ST_TOTAL_PCT);
            case 'center':
                return SimpleXlsx::t((string) $value, SimpleXlsx::ST_TOTAL_DATE);
            case 'strong':
                return SimpleXlsx::t((string) $value, SimpleXlsx::ST_TOTAL_TEXT);
            default:
                return SimpleXlsx::t((string) $value, SimpleXlsx::ST_TOTAL_TEXT);
        }
    }

    private function chartAfter(int $sheet, int &$row, array $chart): void
    {
        // Reserve a fixed 16-row block (about 320 px) for the chart by writing
        // the placeholder rows, so the next section starts below the chart.
        $blank = $row;
        $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 8);
        for ($i = 0; $i < 15; $i++) {
            $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 15);
        }

        $chart['from'] = [0, $blank - 1];
        $chart['to']   = [7, $blank + 14];
        $this->xlsx->addChart($sheet, $chart);

        $row = $blank + 16;
    }

    private function noteRow(int $sheet, int &$row, string $text): void
    {
        $height = max(34, (int) ceil(mb_strlen($text) / 92) * 16 + 12);
        $line = $this->xlsx->addRow($sheet, [SimpleXlsx::t($text, SimpleXlsx::ST_NOTE)], $height);
        $this->xlsx->mergeRow($sheet, $line, 8);
        $row = $line + 1;
    }

    private function bullets(int $sheet, int &$row, array $items): void
    {
        foreach ($items as $item) {
            $height = max(20, (int) ceil(mb_strlen($item) / 105) * 15 + 6);
            $line = $this->xlsx->addRow($sheet, [SimpleXlsx::t('•  ' . $item, SimpleXlsx::ST_BULLET)], $height);
            $this->xlsx->mergeRow($sheet, $line, 8);
            $row = $line + 1;
        }
        $row = $this->xlsx->addRow($sheet, [SimpleXlsx::blank()], 8) + 1;
    }

    /* ================================================================== */
    /* Formatting helpers                                                 */
    /* ================================================================== */

    private function moneyText($value): string
    {
        return $this->currency . number_format((float) $value, 2);
    }

    private function growth(?float $current, ?float $previous): ?float
    {
        $current = (float) $current;
        $previous = (float) $previous;
        if ($previous == 0.0) {
            return $current == 0.0 ? 0.0 : null;
        }
        return (($current - $previous) / $previous) * 100;
    }

    private function growthText(?float $growth): string
    {
        if ($growth === null) return 'New';
        return ($growth >= 0 ? '+' : '') . number_format($growth, 1) . '%';
    }

    private function growthType(?float $growth): string
    {
        if ($growth === null) return 'pos';
        if (abs($growth) < 0.05) return 'center';
        return $growth >= 0 ? 'pos' : 'neg';
    }

    private function statusText(?float $growth): string
    {
        if ($growth === null) return 'New';
        if ($growth > 0.5) return '▲ Improving';
        if ($growth < -0.5) return '▼ Declining';
        return '● Stable';
    }

    private function share(float $value, float $total): float
    {
        return $total > 0 ? $value / $total : 0.0;
    }

    /**
     * Attainment status, mirroring the on-screen Targets module:
     * Met >= 100%, On Track >= 75%, In Progress >= 40%, Behind < 40%.
     */
    private function targetStatus(?float $progress): string
    {
        if ($progress === null) return 'No Target';
        if ($progress >= 1.0) return 'Met';
        if ($progress >= 0.75) return 'On Track';
        if ($progress >= 0.40) return 'In Progress';
        return 'Behind';
    }

    private function targetStatusType(?float $progress): string
    {
        if ($progress === null) return 'muted';
        if ($progress >= 1.0) return 'pos';
        if ($progress >= 0.75) return 'text';
        if ($progress >= 0.40) return 'text';
        return 'neg';
    }

    private function scopeLabel(): string
    {
        if ($this->branchId) {
            return (string) ($this->branchCatalog[$this->branchId]['branch_name'] ?? 'Selected Branch');
        }
        return 'All Branches';
    }

    private function periodText(): string
    {
        return $this->start . ' to ' . $this->end;
    }

    /* ================================================================== */
    /* Workbook                                                           */
    /* ================================================================== */

    public function build(): SimpleXlsx
    {
        $this->prepare();

        $this->buildCover();
        $this->buildExecutiveSummary();
        $this->buildTargets();

        if ($this->branchId) {
            $this->buildBranchSheet($this->branchId);
        } else {
            $this->buildBranchOverview();
            foreach ($this->orderedBranchIds as $bid) {
                $this->buildBranchSheet($bid);
            }
        }

        $this->buildProducts();
        $this->buildCategories();
        $this->buildTrend();
        $this->buildLedger();
        $this->buildNotes();

        return $this->xlsx;
    }

    /* ------------------------------------------------------------------ */
    /* Cover                                                              */
    /* ------------------------------------------------------------------ */

    private function buildCover(): void
    {
        $s = $this->xlsx->addSheet('Cover', '1C1C1E');
        $this->xlsx->setColumns($s, [6, 28, 17, 14, 14, 12, 13, 11]);

        $company = (string) ($this->company['company_name'] ?? 'RetailPulse Demo Ltd.');

        $row = $this->xlsx->addRow($s, [SimpleXlsx::t(strtoupper($company), SimpleXlsx::ST_SECTION)], 30);
        $this->xlsx->mergeRow($s, $row, 8);

        $this->xlsx->addRow($s, [SimpleXlsx::blank()], 14);

        $row = $this->xlsx->addRow($s, [SimpleXlsx::t('SALES PERFORMANCE REPORT', SimpleXlsx::ST_COVER_TITLE)], 46);
        $this->xlsx->mergeRow($s, $row, 8);

        $row = $this->xlsx->addRow($s, [SimpleXlsx::t('Executive Edition  ·  Sales, Branch and Product Review', SimpleXlsx::ST_COVER_META)], 22);
        $this->xlsx->mergeRow($s, $row, 8);

        $this->xlsx->addRow($s, [SimpleXlsx::blank()], 22);

        $meta = [
            ['Reporting Period', $this->periodLabel . '   (' . $this->periodText() . ')'],
            ['Comparison Period', $this->prevStart . ' to ' . $this->prevEnd],
            ['Reporting Scope', $this->scopeLabel()],
            ['Prepared For', 'Management'],
            ['Generated', date('d M Y, H:i')],
        ];
        foreach ($meta as $pair) {
            $line = $this->xlsx->addRow($s, [
                SimpleXlsx::t($pair[0], SimpleXlsx::ST_BOLD_MUTED),
                SimpleXlsx::blank(),
                SimpleXlsx::t($pair[1], SimpleXlsx::ST_MUTED),
                SimpleXlsx::blank(),
                SimpleXlsx::blank(),
                SimpleXlsx::blank(),
                SimpleXlsx::blank(),
                SimpleXlsx::blank(),
            ], 20);
            $this->xlsx->merge($s, 'A' . $line . ':B' . $line);
            $this->xlsx->merge($s, 'C' . $line . ':H' . $line);
        }

        $this->xlsx->addRow($s, [SimpleXlsx::blank()], 14);

        /* Contents */
        $contents = [
            ['Executive Summary', 'Portfolio KPIs, prior-period comparison, rankings, charts and observations.'],
            ['Targets', 'Shop targets, sales achieved, variance, progress and status.'],
        ];
        if (!$this->branchId) {
            $contents[] = ['Branch Overview', 'Consolidated branch scorecard, momentum comparison and growth charts.'];
        }
        foreach ($this->orderedBranchIds as $bid) {
            $contents[] = [
                $this->branchSheetNames[$bid] ?? 'Branch',
                'Branch scorecard, trend, top products, category mix and observations.',
            ];
        }
        $contents[] = ['Product Performance', 'Full product ranking, revenue concentration and top-product chart.'];
        $contents[] = ['Category Performance', 'Category ranking, average price, share and category charts.'];
        $contents[] = ['Sales Trend', 'Period-by-period revenue, transactions and trend charts.'];
        $contents[] = ['Sales Ledger', 'Line-item transaction ledger with filters for audit and reconciliation.'];
        $contents[] = ['Notes & Methodology', 'Definitions, comparison basis, data source and confidentiality notice.'];

        $band = $this->xlsx->section($s, 'WORKBOOK CONTENTS', 8);
        $row = $band + 1;

        $header = [
            SimpleXlsx::t('No.', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('Section', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('Description', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('', SimpleXlsx::ST_HEADER),
            SimpleXlsx::t('', SimpleXlsx::ST_HEADER),
        ];
        $line = $this->xlsx->addRow($s, $header, 24);
        $this->xlsx->merge($s, 'C' . $line . ':H' . $line);
        $row = $line + 1;

        foreach ($contents as $i => $item) {
            $band = ($i % 2 === 1);
            $cells = [
                $this->cell('center', $i + 1, $band),
                $this->cell('strong', $item[0], $band),
                $this->cell('text', $item[1], $band),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
                SimpleXlsx::blank($band ? SimpleXlsx::ST_BAND_TEXT : SimpleXlsx::ST_TEXT),
            ];
            $line = $this->xlsx->addRow($s, $cells, 22);
            $this->xlsx->merge($s, 'C' . $line . ':H' . $line);
            $row = $line + 1;
        }

        $this->xlsx->addRow($s, [SimpleXlsx::blank()], 12);

        $band = $this->xlsx->section($s, 'CONFIDENTIALITY', 8);
        $row = $band + 1;
        $this->noteRow($s, $row, 'This workbook contains commercially sensitive sales information prepared for internal management use. Distribution outside the authorised recipient group requires approval from the Managing Director. Figures are derived from recorded sale line items and are subject to the definitions set out in Notes & Methodology.');
    }

    /* ------------------------------------------------------------------ */
    /* Executive summary                                                  */
    /* ------------------------------------------------------------------ */

    private function buildExecutiveSummary(): void
    {
        $s = $this->xlsx->addSheet('Executive Summary', '6E1B80');
        $this->xlsx->setColumns($s, [6, 28, 17, 14, 14, 12, 13, 11]);

        $row = $this->titleBlock(
            $s,
            'Executive Summary',
            'Sales performance, branch momentum and product mix',
            'Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  Comparison: ' . $this->prevStart . ' to ' . $this->prevEnd . '  ·  Scope: ' . $this->scopeLabel()
        );

        $rev   = (float) $this->totals['revenue'];
        $tx    = (float) $this->totals['transactions'];
        $units = (float) $this->totals['units'];
        $avg   = (float) $this->totals['avg_transaction'];

        $this->kpiStrip($s, $row, [
            ['label' => 'TOTAL REVENUE', 'value' => $rev, 'type' => 'money'],
            ['label' => 'TRANSACTIONS', 'value' => $tx, 'type' => 'int'],
            ['label' => 'UNITS SOLD', 'value' => $units, 'type' => 'int'],
            ['label' => 'AVERAGE SALE VALUE', 'value' => $avg, 'type' => 'money'],
        ]);

        /* Performance summary */
        $this->sectionBand($s, $row, 'PERFORMANCE SUMMARY', 'Current period compared with the equal-length preceding period.');

        $prevRev   = (float) $this->prevTotals['revenue'];
        $prevTx    = (float) $this->prevTotals['transactions'];
        $prevUnits = (float) $this->prevTotals['units'];
        $prevAvg   = (float) $this->prevTotals['avg_transaction'];

        $metrics = [
            ['Total Revenue', $rev, $prevRev, 'money'],
            ['Transactions', $tx, $prevTx, 'int'],
            ['Units Sold', $units, $prevUnits, 'int'],
            ['Average Sale Value', $avg, $prevAvg, 'money'],
            ['Highest Sale', (float) $this->totals['highest_sale'], (float) $this->prevTotals['highest_sale'], 'money'],
            ['Lowest Sale', (float) $this->totals['lowest_sale'], (float) $this->prevTotals['lowest_sale'], 'money'],
            ['Branches Reporting', (float) count($this->branchRows), (float) $this->prevBranchCount, 'int'],
            ['Products Sold', (float) count($this->productRows), (float) $this->prevProductCount, 'int'],
        ];

        $metricRows = [];
        foreach ($metrics as $metric) {
            [$label, $current, $previous, $type] = $metric;
            $g = $this->growth($current, $previous);
            $metricRows[] = [
                $label,
                [$type, $current],
                [$type, $previous],
                [$type, $current - $previous],
                [$this->growthType($g), $this->growthText($g)],
                ['text', $this->statusText($g)],
            ];
        }

        $this->metricTable(
            $s,
            $row,
            ['Metric', 'Current', 'Prior Period', 'Change', 'Change %', 'Status'],
            $metricRows
        );

        /* Branch performance */
        if (!empty($this->branchRows)) {
            $this->sectionBand($s, $row, 'BRANCH PERFORMANCE', 'Branches ranked by revenue contribution.');

            $branchTableRows = [];
            $rank = 1;
            foreach ($this->branchRows as $branch) {
                $bid = (int) $branch['branch_id'];
                $branchRev = (float) $branch['revenue'];
                $g = $this->growth($branchRev, $this->prevBranchMap[$bid] ?? 0);
                $branchTx = (float) $branch['transactions'];
                $branchTableRows[] = [
                    ['center', $rank],
                    ['strong', (string) $branch['branch_name']],
                    ['money', $branchRev],
                    [$this->growthType($g), $this->growthText($g)],
                    ['int', $branchTx],
                    ['int', (float) $branch['units']],
                    ['money', $branchTx > 0 ? $branchRev / $branchTx : 0],
                    ['pct', $this->share($branchRev, $rev)],
                ];
                $rank++;
            }

            $range = $this->table(
                $s,
                $row,
                ['Rank', 'Branch', 'Revenue', 'Growth', 'Transactions', 'Units', 'Avg Sale', 'Share'],
                $branchTableRows,
                [
                    ['center', ''],
                    ['strong', 'Total / Portfolio'],
                    ['money', $rev],
                    [$this->growthType($this->growth($rev, $prevRev)), $this->growthText($this->growth($rev, $prevRev))],
                    ['int', $tx],
                    ['int', $units],
                    ['money', $tx > 0 ? $rev / $tx : 0],
                    ['pct', $rev > 0 ? 1.0 : 0.0],
                ]
            );

            $this->chartAfter($s, $row, [
                'type' => 'bar',
                'horizontal' => true,
                'reverseCats' => true,
                'title' => 'Revenue by Branch',
                'categories' => array_map(fn($b) => (string) $b['branch_name'], $this->branchRows),
                'series' => [[
                    'name' => 'Revenue',
                    'values' => array_map(fn($b) => (float) $b['revenue'], $this->branchRows),
                    'color' => '6E1B80',
                ]],
                'format' => '#,##0',
                'legend' => false,
            ]);
        }

        /* Category mix */
        if (!empty($this->categoryRows)) {
            $this->sectionBand($s, $row, 'CATEGORY', 'Revenue contribution by product category.');

            $catTotal = array_sum(array_map(fn($c) => (float) $c['revenue'], $this->categoryRows));
            $catRows = [];
            $cum = 0.0;
            $rank = 1;
            foreach ($this->categoryRows as $category) {
                $value = (float) $category['revenue'];
                $cum += $value;
                $catUnits = (float) $category['units'];
                $catRows[] = [
                    ['center', $rank],
                    ['strong', (string) ($category['category_name'] ?? 'Uncategorised')],
                    ['money', $value],
                    ['int', (float) $category['transactions']],
                    ['int', $catUnits],
                    ['money', $catUnits > 0 ? $value / $catUnits : 0],
                    ['pct', $this->share($value, $catTotal)],
                ];
                $rank++;
            }

            $this->table(
                $s,
                $row,
                ['Rank', 'Category', 'Revenue', 'Transactions', 'Units', 'Avg Price / Unit', 'Share'],
                $catRows,
                [
                    ['center', ''],
                    ['strong', 'Total'],
                    ['money', $catTotal],
                    ['int', array_sum(array_map(fn($c) => (float) $c['transactions'], $this->categoryRows))],
                    ['int', array_sum(array_map(fn($c) => (float) $c['units'], $this->categoryRows))],
                    ['money', array_sum(array_map(fn($c) => (float) $c['units'], $this->categoryRows)) > 0 ? $catTotal / array_sum(array_map(fn($c) => (float) $c['units'], $this->categoryRows)) : 0],
                    ['pct', $catTotal > 0 ? 1.0 : 0.0],
                ]
            );

            $this->categoryMixChart($s, $row, $this->categoryRows, 'category_name', 'revenue', 'Revenue by Category', '6E1B80');
        }

        /* Trend */
        if (!empty($this->trendRows)) {
            $this->sectionBand($s, $row, strtoupper($this->trendGranularityLabel) . ' REVENUE TREND', 'Movement across the reporting period.');

            $trendRows = [];
            $previousRevenue = null;
            $trendTotal = array_sum(array_map(fn($t) => (float) $t['revenue'], $this->trendRows));
            foreach ($this->trendRows as $trend) {
                $value = (float) $trend['revenue'];
                $change = $previousRevenue === null ? null : $this->growth($value, $previousRevenue);
                $trendRows[] = [
                    ['strong', (string) $trend['period']],
                    ['money', $value],
                    ['int', (float) $trend['units']],
                    ['int', (float) ($trend['transactions'] ?? 0)],
                    ['money', (float) ($trend['transactions'] ?? 0) > 0 ? $value / (float) $trend['transactions'] : 0],
                    [$this->growthType($change), $change === null ? '—' : $this->growthText($change)],
                ];
                $previousRevenue = $value;
            }

            $this->trendTable(
                $s,
                $row,
                ['Revenue', 'Units', 'Transactions', 'Avg Sale', 'Change'],
                $trendRows,
                [
                    ['strong', 'Total'],
                    ['money', $trendTotal],
                    ['int', array_sum(array_map(fn($t) => (float) $t['units'], $this->trendRows))],
                    ['int', array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $this->trendRows))],
                    ['money', array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $this->trendRows)) > 0 ? $trendTotal / array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $this->trendRows)) : 0],
                    ['center', ''],
                ]
            );

            $this->chartAfter($s, $row, [
                'type' => 'line',
                'title' => 'Revenue Trend (' . $this->trendGranularityLabel . ')',
                'categories' => array_map(fn($t) => (string) $t['period'], $this->trendRows),
                'series' => [[
                    'name' => 'Revenue',
                    'values' => array_map(fn($t) => (float) $t['revenue'], $this->trendRows),
                    'color' => '007AFF',
                ]],
                'format' => '#,##0',
                'legend' => false,
            ]);
        }

        /* Top products */
        if (!empty($this->productRows)) {
            $this->sectionBand($s, $row, 'TOP PRODUCTS', 'Highest revenue-generating products in the period.');

            $productTotal = array_sum(array_map(fn($p) => (float) $p['revenue'], $this->productRows));
            $top = array_slice($this->productRows, 0, 10);
            $rows = [];
            $rank = 1;
            foreach ($top as $product) {
                $value = (float) $product['revenue'];
                $rows[] = [
                    ['center', $rank],
                    ['strong', (string) $product['item_description']],
                    ['money', $value],
                    ['int', (float) $product['units']],
                    ['int', (float) $product['transactions']],
                    ['pct', $this->share($value, $productTotal)],
                ];
                $rank++;
            }

            $this->table(
                $s,
                $row,
                ['Rank', 'Product', 'Revenue', 'Units', 'Transactions', 'Share'],
                $rows,
                [
                    ['center', ''],
                    ['strong', 'Top ' . count($top) . ' Products'],
                    ['money', array_sum(array_map(fn($p) => (float) $p['revenue'], $top))],
                    ['int', array_sum(array_map(fn($p) => (float) $p['units'], $top))],
                    ['int', array_sum(array_map(fn($p) => (float) $p['transactions'], $top))],
                    ['pct', $this->share(array_sum(array_map(fn($p) => (float) $p['revenue'], $top)), $productTotal)],
                ]
            );

            $chartProducts = array_slice($this->productRows, 0, 12);
            $this->chartAfter($s, $row, [
                'type' => 'bar',
                'horizontal' => true,
                'reverseCats' => true,
                'title' => 'Top Products by Revenue',
                'categories' => array_map(fn($p) => (string) $p['item_description'], $chartProducts),
                'series' => [[
                    'name' => 'Revenue',
                    'values' => array_map(fn($p) => (float) $p['revenue'], $chartProducts),
                    'color' => 'AF52DE',
                ]],
                'format' => '#,##0',
                'legend' => false,
            ]);
        }

        /* Observations */
        $this->sectionBand($s, $row, 'EXECUTIVE OBSERVATIONS', 'Facts derived from the recorded sales data for the selected period.');
        $this->bullets($s, $row, $this->executiveObservations());
    }

    /* ------------------------------------------------------------------ */
    /* Shop targets                                                       */
    /* ------------------------------------------------------------------ */

    private function buildTargets(): void
    {
        if (!$this->targetsAvailable) {
            return;
        }

        $s = $this->xlsx->addSheet('Targets', 'FF9F0A');
        $this->xlsx->setColumns($s, [6, 28, 17, 14, 14, 12, 13, 11]);

        $row = $this->titleBlock(
            $s,
            'Shop Targets',
            'Monthly target, sales achieved and progress by shop',
            'Target month: ' . $this->targetMonthLabel . '  ·  Period: ' . $this->periodLabel . ' (' . $this->periodText() . ')  ·  Scope: ' . $this->scopeLabel()
        );

        $attainment = $this->targetMonthlyTotal > 0 ? $this->targetMonthActualTotal / $this->targetMonthlyTotal : null;

        $this->kpiStrip($s, $row, [
            ['label' => 'MONTHLY TARGET', 'value' => $this->targetMonthlyTotal, 'type' => 'money'],
            ['label' => 'SALES ACHIEVED', 'value' => $this->targetMonthActualTotal, 'type' => 'money'],
            ['label' => 'ATTAINMENT', 'value' => $attainment ?? 0.0, 'type' => 'pct'],
            ['label' => 'SHOPS MEETING TARGET', 'value' => $this->targetsMet . ' of ' . $this->targetsConfigured, 'type' => 'text'],
        ]);

        if ($this->targetsConfigured === 0) {
            $this->sectionBand($s, $row, 'TARGETS');
            $this->noteRow(
                $s,
                $row,
                'No monthly target is set for the shops in this report. Add a target under Targets → New Target to see progress here.'
            );
            return;
        }

        $this->sectionBand(
            $s,
            $row,
            'SHOP TARGETS',
            'Targets are recurring monthly amounts. Sales cover ' . $this->targetMonthLabel . ', the latest month with recorded sales in the period.'
        );

        $rows = [];
        foreach ($this->targetRows as $t) {
            if (!$t['has_target']) {
                continue;
            }
            $rows[] = [
                ['strong', (string) $t['branch_name']],
                ['center', (string) ($t['branch_code'] !== '' ? $t['branch_code'] : '—')],
                ['money', (float) $t['target']],
                ['money', (float) $t['actual']],
                ['money', (float) $t['variance']],
                ['pct', (float) ($t['progress'] ?? 0.0)],
                [$this->targetStatusType($t['progress']), (string) $t['status']],
                ['center', ''],
            ];
        }

        $this->table(
            $s,
            $row,
            ['Shop', 'Code', 'Monthly Target', 'Sales Achieved', 'Variance', 'Progress', 'Status', ''],
            $rows,
            [
                ['strong', $this->branchId ? 'Total' : 'All Shops'],
                ['center', ''],
                ['money', $this->targetMonthlyTotal],
                ['money', $this->targetMonthActualTotal],
                ['money', $this->targetMonthActualTotal - $this->targetMonthlyTotal],
                ['pct', (float) ($attainment ?? 0.0)],
                [$this->targetStatusType($attainment), $this->targetStatus($attainment)],
                ['center', ''],
            ]
        );

        $this->noteRow(
            $s,
            $row,
            'Status: Met at 100% or more, On Track at 75%, In Progress at 40%, Behind below 40%. Shops without a target are not listed.'
        );
    }

    private function executiveObservations(): array
    {
        $rev = (float) $this->totals['revenue'];
        $tx = (float) $this->totals['transactions'];
        $prevRev = (float) $this->prevTotals['revenue'];
        $g = $this->growth($rev, $prevRev);

        if ($rev <= 0) {
            return [
                'No sales were recorded for ' . $this->scopeLabel() . ' between ' . $this->start . ' and ' . $this->end . '. The workbook therefore presents a zero baseline for the period.',
                'The comparison period of ' . $this->prevStart . ' to ' . $this->prevEnd . ' is retained so that the next reporting cycle can be measured consistently.',
            ];
        }

        $obs = [];
        $obs[] = 'Revenue of ' . $this->moneyText($rev) . ' was recorded across ' . number_format($tx) . ' transactions, '
            . ($g === null ? 'with no comparable prior-period base.' : ($g >= 0 ? 'an increase of ' : 'a decline of ') . number_format(abs($g), 1) . '% versus ' . $this->moneyText($prevRev) . '.');

        if (!empty($this->branchRows)) {
            $top = $this->branchRows[0];
            $bottom = $this->branchRows[count($this->branchRows) - 1];
            $obs[] = 'The leading branch was ' . $top['branch_name'] . ' with ' . $this->moneyText((float) $top['revenue'])
                . ' (' . number_format($this->share((float) $top['revenue'], $rev) * 100, 1) . '% of revenue). '
                . 'The lowest reporting branch was ' . $bottom['branch_name'] . ' with ' . $this->moneyText((float) $bottom['revenue']) . '.';
        }

        if (!empty($this->categoryRows)) {
            $topCat = $this->categoryRows[0];
            $obs[] = 'The ' . ($topCat['category_name'] ?? 'Uncategorised') . ' category contributed '
                . number_format($this->share((float) $topCat['revenue'], $rev) * 100, 1) . '% of revenue ('
                . $this->moneyText((float) $topCat['revenue']) . '), making it the principal revenue driver.';
        }

        if (!empty($this->productRows)) {
            $productTotal = array_sum(array_map(fn($p) => (float) $p['revenue'], $this->productRows));
            $topFive = array_slice($this->productRows, 0, 5);
            $topFiveRevenue = array_sum(array_map(fn($p) => (float) $p['revenue'], $topFive));
            $obs[] = 'The top five products generated ' . number_format($this->share($topFiveRevenue, $productTotal) * 100, 1)
                . '% of product revenue, led by ' . $topFive[0]['item_description'] . ' at ' . $this->moneyText((float) $topFive[0]['revenue']) . '.';
        }

        $obs[] = 'The average transaction value was ' . $this->moneyText((float) $this->totals['avg_transaction'])
            . ', with individual transactions ranging from ' . $this->moneyText((float) $this->totals['lowest_sale'])
            . ' to ' . $this->moneyText((float) $this->totals['highest_sale']) . '.';

        if (count($this->branchRows) > 1) {
            $averageBranch = $rev / count($this->branchRows);
            $below = [];
            foreach ($this->branchRows as $branch) {
                if ((float) $branch['revenue'] < $averageBranch) {
                    $below[] = $branch['branch_name'];
                }
            }
            if ($below) {
                $obs[] = 'Branches below the portfolio average of ' . $this->moneyText($averageBranch) . ': ' . implode(', ', $below) . '. These represent the clearest short-term improvement opportunities.';
            }
        }

        return $obs;
    }

    private function pieSlices(array $rows, string $labelKey, string $valueKey, int $max = 7): array
    {
        $slices = [];
        $other = 0.0;
        foreach ($rows as $i => $row) {
            $value = (float) ($row[$valueKey] ?? 0);
            if ($i < $max) {
                $slices[] = ['label' => (string) ($row[$labelKey] ?? 'Uncategorised'), 'value' => $value];
            } else {
                $other += $value;
            }
        }
        if ($other > 0) {
            $slices[] = ['label' => 'Other', 'value' => $other];
        }
        return $slices;
    }

    /**
     * Category mix chart. A pie is used only when the mix is reasonably
     * balanced; when one category dominates (>=85%) a bar chart is clearer.
     * Returns the chart type drawn: 'pie' or 'bar'.
     */
    private function categoryMixChart(int $sheet, int &$row, array $rows, string $labelKey, string $valueKey, string $title, string $barColor): string
    {
        $total = array_sum(array_map(fn($r) => (float) ($r[$valueKey] ?? 0), $rows));
        $top = $rows ? (float) ($rows[0][$valueKey] ?? 0) : 0.0;
        $topShare = $total > 0 ? $top / $total : 0.0;

        if ($topShare >= 0.85 || count($rows) <= 2) {
            $this->chartAfter($sheet, $row, [
                'type' => 'bar',
                'horizontal' => true,
                'reverseCats' => true,
                'title' => $title,
                'categories' => array_map(fn($r) => (string) ($r[$labelKey] ?? 'Uncategorised'), $rows),
                'series' => [[
                    'name' => 'Revenue',
                    'values' => array_map(fn($r) => (float) ($r[$valueKey] ?? 0), $rows),
                    'color' => $barColor,
                ]],
                'format' => '#,##0',
                'legend' => false,
            ]);
            return 'bar';
        }

        $slices = $this->pieSlices($rows, $labelKey, $valueKey, 7);
        $this->chartAfter($sheet, $row, [
            'type' => 'pie',
            'title' => $title,
            'categories' => array_map(fn($slice) => $slice['label'], $slices),
            'series' => [[
                'name' => 'Revenue',
                'values' => array_map(fn($slice) => $slice['value'], $slices),
            ]],
            'legend' => true,
            'legendPos' => 'r',
        ]);
        return 'pie';
    }

    /* ------------------------------------------------------------------ */
    /* Branch overview                                                    */
    /* ------------------------------------------------------------------ */

    private function buildBranchOverview(): void
    {
        $s = $this->xlsx->addSheet('Branch Overview', '007AFF');
        $this->xlsx->setColumns($s, [6, 28, 12, 22, 17, 13, 13, 11]);

        $row = $this->titleBlock(
            $s,
            'Branch Overview',
            'Consolidated branch scorecard and momentum',
            'Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  Comparison: ' . $this->prevStart . ' to ' . $this->prevEnd . '  ·  ' . count($this->branchCatalog) . ' branches on file'
        );

        $reporting = $this->branchRows;
        $topBranch = $reporting[0]['branch_name'] ?? 'No sales';
        $reportingCount = count($reporting);
        $rev = (float) $this->totals['revenue'];
        $avgBranch = $reportingCount > 0 ? $rev / $reportingCount : 0;

        $this->kpiStrip($s, $row, [
            ['label' => 'BRANCHES REPORTING', 'value' => $reportingCount, 'type' => 'int'],
            ['label' => 'TOTAL REVENUE', 'value' => $rev, 'type' => 'money'],
            ['label' => 'TOP BRANCH', 'value' => $topBranch, 'type' => 'text'],
            ['label' => 'AVERAGE BRANCH REVENUE', 'value' => $avgBranch, 'type' => 'money'],
        ]);

        $this->sectionBand($s, $row, 'BRANCH SCORECARD', 'All branches with recorded sales, ranked by revenue.');

        $rows = [];
        $rank = 1;
        foreach ($this->branchRows as $branch) {
            $bid = (int) $branch['branch_id'];
            $catalog = $this->branchCatalog[$bid] ?? [];
            $branchRev = (float) $branch['revenue'];
            $g = $this->growth($branchRev, $this->prevBranchMap[$bid] ?? 0);
            $rows[] = [
                ['center', $rank],
                ['strong', (string) $branch['branch_name']],
                ['center', (string) ($catalog['branch_code'] ?? '—')],
                ['text', (string) ($catalog['location'] ?? '—')],
                ['money', $branchRev],
                [$this->growthType($g), $this->growthText($g)],
                ['int', (float) $branch['transactions']],
                ['int', (float) $branch['units']],
            ];
            $rank++;
        }

        $this->table(
            $s,
            $row,
            ['Rank', 'Branch', 'Code', 'Location', 'Revenue', 'Growth', 'Transactions', 'Units'],
            $rows,
            [
                ['center', '—'],
                ['strong', 'Portfolio Total'],
                ['center', ''],
                ['text', $reportingCount . ' reporting branches'],
                ['money', $rev],
                [$this->growthType($this->growth($rev, (float) $this->prevTotals['revenue'])), $this->growthText($this->growth($rev, (float) $this->prevTotals['revenue']))],
                ['int', (float) $this->totals['transactions']],
                ['int', (float) $this->totals['units']],
            ]
        );

        if ($reportingCount > 0) {
            $this->chartAfter($s, $row, [
                'type' => 'bar',
                'horizontal' => true,
                'reverseCats' => true,
                'title' => 'Revenue — Current vs Prior Period',
                'categories' => array_map(fn($b) => (string) $b['branch_name'], $this->branchRows),
                'series' => [
                    [
                        'name' => 'Current Period',
                        'values' => array_map(fn($b) => (float) $b['revenue'], $this->branchRows),
                        'color' => '6E1B80',
                    ],
                    [
                        'name' => 'Prior Period',
                        'values' => array_map(fn($b) => (float) ($this->prevBranchMap[(int) $b['branch_id']] ?? 0), $this->branchRows),
                        'color' => 'C7C7CC',
                    ],
                ],
                'format' => '#,##0',
                'legend' => true,
                'legendPos' => 'b',
            ]);

            $this->sectionBand($s, $row, 'BRANCH MOMENTUM', 'Percentage change in revenue versus the prior period.');

            $momentum = [];
            foreach ($this->branchRows as $branch) {
                $g = $this->growth((float) $branch['revenue'], $this->prevBranchMap[(int) $branch['branch_id']] ?? 0);
                $momentum[] = [
                    'label' => (string) $branch['branch_name'],
                    'growth' => $g ?? 0.0,
                    'text' => $this->growthText($g),
                ];
            }
            usort($momentum, fn($a, $b) => $b['growth'] <=> $a['growth']);
            $allNegative = !array_filter($momentum, fn($m) => $m['growth'] >= 0);

            $this->chartAfter($s, $row, [
                'type' => 'bar',
                'horizontal' => true,
                'reverseCats' => true,
                'catLabelPos' => $allNegative ? 'high' : 'nextTo',
                'title' => 'Revenue Growth vs Prior Period (%)',
                'categories' => array_map(fn($m) => $m['label'], $momentum),
                'series' => [[
                    'name' => 'Growth %',
                    'values' => array_map(fn($m) => $m['growth'], $momentum),
                    'color' => '34C759',
                    'pointColors' => array_map(fn($m) => $m['growth'] >= 0 ? '34C759' : 'FF3B30', $momentum),
                ]],
                'format' => '0.0"%"',
                'legend' => false,
            ]);

            $noSales = [];
            foreach ($this->branchCatalog as $bid => $branch) {
                if ($this->branchRevenue($bid) <= 0) {
                    $noSales[] = $branch['branch_name'];
                }
            }
            if ($noSales) {
                $this->sectionBand($s, $row, 'BRANCHES WITH NO RECORDED SALES');
                $this->noteRow($s, $row, 'No sale line items were recorded in the selected period for: ' . implode(', ', $noSales) . '. These branches remain in the workbook so that each branch has its own performance sheet.');
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Branch sheet                                                       */
    /* ------------------------------------------------------------------ */

    private function buildBranchSheet(int $branchId): void
    {
        $branch = $this->branchCatalog[$branchId] ?? [
            'branch_name' => 'Selected Branch',
            'branch_code' => '',
            'location' => '',
        ];
        $detail = $this->branchDetail($branchId);
        $totals = $detail['totals'];
        $prev = $detail['prev'];
        $revenue = (float) $totals['revenue'];

        $sheetName = $this->branchSheetNames[$branchId] ?? $this->shorten((string) $branch['branch_name'], 31);
        $s = $this->xlsx->addSheet($sheetName, '34C759');
        $this->xlsx->setColumns($s, [6, 28, 17, 14, 14, 12, 13, 11]);

        $rank = $this->portfolioRank[$branchId] ?? null;
        $rankText = $rank ? 'Rank #' . $rank . ' of ' . count($this->portfolioBranchRows) : 'No portfolio ranking';

        $row = $this->titleBlock(
            $s,
            (string) $branch['branch_name'],
            'Branch performance report',
            'Code: ' . ($branch['branch_code'] ?? '—') . '  ·  Location: ' . ($branch['location'] ?? '—') . '  ·  Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  ' . $rankText
        );

        $this->kpiStrip($s, $row, [
            ['label' => 'BRANCH REVENUE', 'value' => $revenue, 'type' => 'money'],
            ['label' => 'TRANSACTIONS', 'value' => (float) $totals['transactions'], 'type' => 'int'],
            ['label' => 'UNITS SOLD', 'value' => (float) $totals['units'], 'type' => 'int'],
            ['label' => 'AVERAGE SALE VALUE', 'value' => (float) $totals['avg_transaction'], 'type' => 'money'],
        ]);

        if ($revenue <= 0) {
            $this->sectionBand($s, $row, 'PERFORMANCE STATUS');
            $this->noteRow($s, $row, 'No sales were recorded for ' . $branch['branch_name'] . ' between ' . $this->start . ' and ' . $this->end . '. The branch remains listed so that every branch has a dedicated sheet in the workbook. Zero values below are intentional and reflect the absence of recorded sale line items.');
            $this->sectionBand($s, $row, 'BRANCH OBSERVATIONS');
            $this->bullets($s, $row, [
                'No revenue, units or transactions were recorded for this branch in the selected period.',
                'The branch should confirm whether trading took place but was not captured in the sales system.',
                'A follow-up review is recommended before the next reporting cycle.',
            ]);
            return;
        }

        $this->sectionBand($s, $row, 'PERFORMANCE SCORECARD', 'Current period compared with the equal-length preceding period.');

        $prevRevenue = (float) $prev['revenue'];
        $metrics = [
            ['Branch Revenue', $revenue, $prevRevenue, 'money'],
            ['Transactions', (float) $totals['transactions'], (float) $prev['transactions'], 'int'],
            ['Units Sold', (float) $totals['units'], (float) $prev['units'], 'int'],
            ['Average Sale Value', (float) $totals['avg_transaction'], (float) $prev['avg_transaction'], 'money'],
            ['Highest Sale', (float) $totals['highest_sale'], (float) $prev['highest_sale'], 'money'],
            ['Lowest Sale', (float) $totals['lowest_sale'], (float) $prev['lowest_sale'], 'money'],
            ['Share of Portfolio Revenue', $this->share($revenue, $this->portfolioRevenue), $this->share($prevRevenue, (float) ($this->prevTotals['revenue'] ?? 0)), 'pct'],
        ];

        $scoreRows = [];
        foreach ($metrics as $metric) {
            [$label, $current, $previous, $type] = $metric;
            $g = $this->growth($current, $previous);
            $scoreRows[] = [
                $label,
                [$type, $current],
                [$type, $previous],
                [$type, $current - $previous],
                [$this->growthType($g), $this->growthText($g)],
                ['text', $this->statusText($g)],
            ];
        }

        $this->metricTable(
            $s,
            $row,
            ['Metric', 'Current', 'Prior Period', 'Change', 'Change %', 'Status'],
            $scoreRows
        );

        /* Trend */
        if (!empty($detail['trend'])) {
            $this->sectionBand($s, $row, strtoupper($detail['trend_label']) . ' REVENUE TREND', 'Branch revenue movement across the period.');

            $trendTotal = array_sum(array_map(fn($t) => (float) $t['revenue'], $detail['trend']));
            $trendRows = [];
            $previous = null;
            foreach ($detail['trend'] as $trend) {
                $value = (float) $trend['revenue'];
                $change = $previous === null ? null : $this->growth($value, $previous);
                $trendRows[] = [
                    ['strong', (string) $trend['period']],
                    ['money', $value],
                    ['int', (float) $trend['units']],
                    ['int', (float) ($trend['transactions'] ?? 0)],
                    ['money', (float) ($trend['transactions'] ?? 0) > 0 ? $value / (float) $trend['transactions'] : 0],
                    [$this->growthType($change), $change === null ? '—' : $this->growthText($change)],
                ];
                $previous = $value;
            }

            $this->trendTable(
                $s,
                $row,
                ['Revenue', 'Units', 'Transactions', 'Avg Sale', 'Change'],
                $trendRows,
                [
                    ['strong', 'Total'],
                    ['money', $trendTotal],
                    ['int', array_sum(array_map(fn($t) => (float) $t['units'], $detail['trend']))],
                    ['int', array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $detail['trend']))],
                    ['money', array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $detail['trend'])) > 0 ? $trendTotal / array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $detail['trend'])) : 0],
                    ['center', ''],
                ]
            );

            $this->chartAfter($s, $row, [
                'type' => 'line',
                'title' => 'Revenue Trend (' . $detail['trend_label'] . ')',
                'categories' => array_map(fn($t) => (string) $t['period'], $detail['trend']),
                'series' => [[
                    'name' => 'Revenue',
                    'values' => array_map(fn($t) => (float) $t['revenue'], $detail['trend']),
                    'color' => '34C759',
                ]],
                'format' => '#,##0',
                'legend' => false,
            ]);
        }

        /* Top products */
        if (!empty($detail['products'])) {
            $this->sectionBand($s, $row, 'TOP PRODUCTS', 'Products ranked by revenue within this branch.');

            $productTotal = array_sum(array_map(fn($p) => (float) $p['revenue'], $detail['products']));
            $productRows = [];
            $rank = 1;
            foreach (array_slice($detail['products'], 0, 10) as $product) {
                $value = (float) $product['revenue'];
                $productRows[] = [
                    ['center', $rank],
                    ['strong', (string) $product['item_description']],
                    ['money', $value],
                    ['int', (float) $product['units']],
                    ['int', (float) $product['transactions']],
                    ['pct', $this->share($value, $productTotal)],
                ];
                $rank++;
            }

            $this->table(
                $s,
                $row,
                ['Rank', 'Product', 'Revenue', 'Units', 'Transactions', 'Share'],
                $productRows,
                [
                    ['center', ''],
                    ['strong', 'Top ' . count($productRows) . ' Products'],
                    ['money', array_sum(array_map(fn($p) => (float) $p['revenue'], array_slice($detail['products'], 0, 10)))],
                    ['int', array_sum(array_map(fn($p) => (float) $p['units'], array_slice($detail['products'], 0, 10)))],
                    ['int', array_sum(array_map(fn($p) => (float) $p['transactions'], array_slice($detail['products'], 0, 10)))],
                    ['pct', $this->share(array_sum(array_map(fn($p) => (float) $p['revenue'], array_slice($detail['products'], 0, 10))), $productTotal)],
                ]
            );

            $chartProducts = array_slice($detail['products'], 0, 10);
            $this->chartAfter($s, $row, [
                'type' => 'bar',
                'horizontal' => true,
                'reverseCats' => true,
                'title' => 'Top Products by Revenue',
                'categories' => array_map(fn($p) => (string) $p['item_description'], $chartProducts),
                'series' => [[
                    'name' => 'Revenue',
                    'values' => array_map(fn($p) => (float) $p['revenue'], $chartProducts),
                    'color' => 'AF52DE',
                ]],
                'format' => '#,##0',
                'legend' => false,
            ]);
        }

        /* Categories */
        if (!empty($detail['categories'])) {
            $this->sectionBand($s, $row, 'CATEGORY MIX', 'Revenue contribution by category within this branch.');

            $categoryTotal = array_sum(array_map(fn($c) => (float) $c['revenue'], $detail['categories']));
            $categoryRows = [];
            $rank = 1;
            foreach ($detail['categories'] as $category) {
                $value = (float) $category['revenue'];
                $categoryUnits = (float) $category['units'];
                $categoryRows[] = [
                    ['center', $rank],
                    ['strong', (string) ($category['category_name'] ?? 'Uncategorised')],
                    ['money', $value],
                    ['int', (float) $category['transactions']],
                    ['int', $categoryUnits],
                    ['money', $categoryUnits > 0 ? $value / $categoryUnits : 0],
                    ['pct', $this->share($value, $categoryTotal)],
                ];
                $rank++;
            }

            $this->table(
                $s,
                $row,
                ['Rank', 'Category', 'Revenue', 'Transactions', 'Units', 'Avg Price / Unit', 'Share'],
                $categoryRows,
                [
                    ['center', ''],
                    ['strong', 'Total'],
                    ['money', $categoryTotal],
                    ['int', array_sum(array_map(fn($c) => (float) $c['transactions'], $detail['categories']))],
                    ['int', array_sum(array_map(fn($c) => (float) $c['units'], $detail['categories']))],
                    ['money', array_sum(array_map(fn($c) => (float) $c['units'], $detail['categories'])) > 0 ? $categoryTotal / array_sum(array_map(fn($c) => (float) $c['units'], $detail['categories'])) : 0],
                    ['pct', $categoryTotal > 0 ? 1.0 : 0.0],
                ]
            );

            $this->categoryMixChart($s, $row, $detail['categories'], 'category_name', 'revenue', 'Revenue by Category', '34C759');
        }

        $this->sectionBand($s, $row, 'BRANCH OBSERVATIONS');
        $this->bullets($s, $row, $this->branchObservations($branchId, $detail));
    }

    private function branchObservations(int $branchId, array $detail): array
    {
        $totals = $detail['totals'];
        $prev = $detail['prev'];
        $revenue = (float) $totals['revenue'];
        $prevRevenue = (float) $prev['revenue'];
        $g = $this->growth($revenue, $prevRevenue);
        $rank = $this->portfolioRank[$branchId] ?? null;
        $branchName = $this->branchCatalog[$branchId]['branch_name'] ?? 'This branch';

        $obs = [];
        $obs[] = $branchName . ' recorded ' . $this->moneyText($revenue) . ' across ' . number_format((float) $totals['transactions'])
            . ' transactions and ' . number_format((float) $totals['units']) . ' units. Revenue '
            . ($g === null ? 'has no prior-period base for comparison.' : (($g >= 0 ? 'increased ' : 'declined ') . number_format(abs($g), 1) . '% versus ' . $this->moneyText($prevRevenue) . '.'));

        if ($rank && $this->portfolioRevenue > 0) {
            $obs[] = 'The branch ranks #' . $rank . ' of ' . count($this->portfolioBranchRows) . ' reporting branches and contributes '
                . number_format($this->share($revenue, $this->portfolioRevenue) * 100, 1) . '% of portfolio revenue.';
        }

        if (!empty($detail['products'])) {
            $topProduct = $detail['products'][0];
            $obs[] = 'The top product, ' . $topProduct['item_description'] . ', generated ' . $this->moneyText((float) $topProduct['revenue'])
                . ' (' . number_format($this->share((float) $topProduct['revenue'], $revenue) * 100, 1) . '% of branch revenue).';
        }

        if (!empty($detail['categories'])) {
            $topCategory = $detail['categories'][0];
            $obs[] = ($topCategory['category_name'] ?? 'Uncategorised') . ' is the leading category at '
                . number_format($this->share((float) $topCategory['revenue'], $revenue) * 100, 1) . '% of branch revenue.';
        }

        $averageSale = (float) $totals['avg_transaction'];
        $obs[] = 'The average sale value was ' . $this->moneyText($averageSale) . ', with the largest single transaction at '
            . $this->moneyText((float) $totals['highest_sale']) . '.';

        return $obs;
    }

    /* ------------------------------------------------------------------ */
    /* Products                                                           */
    /* ------------------------------------------------------------------ */

    private function buildProducts(): void
    {
        if (empty($this->productRows)) {
            return;
        }

        $s = $this->xlsx->addSheet('Product Performance', 'AF52DE');
        $this->xlsx->setColumns($s, [6, 38, 17, 12, 12, 12]);

        $row = $this->titleBlock(
            $s,
            'Product Performance',
            'Product ranking, revenue concentration and momentum',
            'Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  Scope: ' . $this->scopeLabel() . '  ·  ' . count($this->productRows) . ' products'
        );

        $totalRevenue = array_sum(array_map(fn($p) => (float) $p['revenue'], $this->productRows));
        $totalUnits = array_sum(array_map(fn($p) => (float) $p['units'], $this->productRows));
        $totalTx = array_sum(array_map(fn($p) => (float) $p['transactions'], $this->productRows));

        $this->kpiStrip($s, $row, [
            ['label' => 'PRODUCTS SOLD', 'value' => count($this->productRows), 'type' => 'int'],
            ['label' => 'PRODUCT REVENUE', 'value' => $totalRevenue, 'type' => 'money'],
            ['label' => 'UNITS SOLD', 'value' => $totalUnits, 'type' => 'int'],
            ['label' => 'AVERAGE PRICE / UNIT', 'value' => $totalUnits > 0 ? $totalRevenue / $totalUnits : 0, 'type' => 'money'],
        ]);

        $this->sectionBand($s, $row, 'PRODUCT RANKING', 'All products with recorded sales, sorted by revenue.');

        $rows = [];
        $rank = 1;
        foreach ($this->productRows as $product) {
            $value = (float) $product['revenue'];
            $rows[] = [
                ['center', $rank],
                ['strong', (string) $product['item_description']],
                ['money', $value],
                ['int', (float) $product['units']],
                ['int', (float) $product['transactions']],
                ['pct', $this->share($value, $totalRevenue)],
            ];
            $rank++;
        }

        $range = $this->table(
            $s,
            $row,
            ['Rank', 'Product', 'Revenue', 'Units', 'Transactions', 'Share'],
            $rows,
            [
                ['center', ''],
                ['strong', 'Total'],
                ['money', $totalRevenue],
                ['int', $totalUnits],
                ['int', $totalTx],
                ['pct', $totalRevenue > 0 ? 1.0 : 0.0],
            ]
        );

        if ($range['last'] >= $range['first']) {
            $this->xlsx->autofilter($s, 'A' . $range['header'] . ':F' . $range['last']);
        }

        $chartProducts = array_slice($this->productRows, 0, 12);
        $this->chartAfter($s, $row, [
            'type' => 'bar',
            'horizontal' => true,
            'reverseCats' => true,
            'title' => 'Top 12 Products by Revenue',
            'categories' => array_map(fn($p) => (string) $p['item_description'], $chartProducts),
            'series' => [[
                'name' => 'Revenue',
                'values' => array_map(fn($p) => (float) $p['revenue'], $chartProducts),
                'color' => 'AF52DE',
            ]],
            'format' => '#,##0',
            'legend' => false,
        ]);

        $this->sectionBand($s, $row, 'PRODUCT OBSERVATIONS');
        $topFive = array_slice($this->productRows, 0, 5);
        $topFiveRevenue = array_sum(array_map(fn($p) => (float) $p['revenue'], $topFive));
        $topTen = array_slice($this->productRows, 0, 10);
        $topTenRevenue = array_sum(array_map(fn($p) => (float) $p['revenue'], $topTen));

        $this->bullets($s, $row, [
            $this->productRows[0]['item_description'] . ' is the highest-revenue product at ' . $this->moneyText((float) $this->productRows[0]['revenue']) . '.',
            'The top five products contribute ' . number_format($this->share($topFiveRevenue, $totalRevenue) * 100, 1) . '% of product revenue; the top ten contribute ' . number_format($this->share($topTenRevenue, $totalRevenue) * 100, 1) . '%.',
            'Average realised price per unit across the portfolio is ' . $this->moneyText($totalUnits > 0 ? $totalRevenue / $totalUnits : 0) . '.',
            'The product list is ranked by revenue.',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Categories                                                         */
    /* ------------------------------------------------------------------ */

    private function buildCategories(): void
    {
        if (empty($this->categoryRows)) {
            return;
        }

        $s = $this->xlsx->addSheet('Category Performance', 'FF9500');
        $this->xlsx->setColumns($s, [6, 30, 18, 13, 14, 14, 13]);

        $row = $this->titleBlock(
            $s,
            'Category Performance',
            'Category ranking, pricing and revenue share',
            'Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  Scope: ' . $this->scopeLabel() . '  ·  ' . count($this->categoryRows) . ' categories'
        );

        $totalRevenue = array_sum(array_map(fn($c) => (float) $c['revenue'], $this->categoryRows));
        $totalUnits = array_sum(array_map(fn($c) => (float) $c['units'], $this->categoryRows));
        $totalTx = array_sum(array_map(fn($c) => (float) $c['transactions'], $this->categoryRows));

        $this->kpiStrip($s, $row, [
            ['label' => 'CATEGORIES SOLD', 'value' => count($this->categoryRows), 'type' => 'int'],
            ['label' => 'CATEGORY REVENUE', 'value' => $totalRevenue, 'type' => 'money'],
            ['label' => 'UNITS SOLD', 'value' => $totalUnits, 'type' => 'int'],
            ['label' => 'AVERAGE PRICE / UNIT', 'value' => $totalUnits > 0 ? $totalRevenue / $totalUnits : 0, 'type' => 'money'],
        ]);

        $this->sectionBand($s, $row, 'CATEGORY RANKING', 'Categories sorted by revenue contribution.');

        $rows = [];
        $rank = 1;
        foreach ($this->categoryRows as $category) {
            $value = (float) $category['revenue'];
            $units = (float) $category['units'];
            $rows[] = [
                ['center', $rank],
                ['strong', (string) ($category['category_name'] ?? 'Uncategorised')],
                ['money', $value],
                ['int', (float) $category['transactions']],
                ['int', $units],
                ['money', $units > 0 ? $value / $units : 0],
                ['pct', $this->share($value, $totalRevenue)],
            ];
            $rank++;
        }

        $this->table(
            $s,
            $row,
            ['Rank', 'Category', 'Revenue', 'Transactions', 'Units', 'Avg Price / Unit', 'Share'],
            $rows,
            [
                ['center', ''],
                ['strong', 'Total'],
                ['money', $totalRevenue],
                ['int', $totalTx],
                ['int', $totalUnits],
                ['money', $totalUnits > 0 ? $totalRevenue / $totalUnits : 0],
                ['pct', $totalRevenue > 0 ? 1.0 : 0.0],
            ]
        );

        $this->categoryMixChart($s, $row, $this->categoryRows, 'category_name', 'revenue', 'Revenue by Category', 'FF9500');

        $this->sectionBand($s, $row, 'CATEGORY OBSERVATIONS');
        $top = $this->categoryRows[0];
        $this->bullets($s, $row, [
            ($top['category_name'] ?? 'Uncategorised') . ' is the leading category with ' . $this->moneyText((float) $top['revenue']) . ' (' . number_format($this->share((float) $top['revenue'], $totalRevenue) * 100, 1) . '% share).',
            'Category revenue averages ' . $this->moneyText(count($this->categoryRows) > 0 ? $totalRevenue / count($this->categoryRows) : 0) . ' per category.',
            'Average realised price per unit is ' . $this->moneyText($totalUnits > 0 ? $totalRevenue / $totalUnits : 0) . '.',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Trend                                                              */
    /* ------------------------------------------------------------------ */

    private function buildTrend(): void
    {
        if (empty($this->trendRows)) {
            return;
        }

        $s = $this->xlsx->addSheet('Sales Trend', '5AC8FA');
        $this->xlsx->setColumns($s, [20, 17, 13, 14, 15, 16]);

        $row = $this->titleBlock(
            $s,
            'Sales Trend',
            'Period-by-period revenue and transactions',
            'Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  Granularity: ' . $this->trendGranularityLabel . '  ·  Scope: ' . $this->scopeLabel()
        );

        $totalRevenue = array_sum(array_map(fn($t) => (float) $t['revenue'], $this->trendRows));
        $totalUnits = array_sum(array_map(fn($t) => (float) $t['units'], $this->trendRows));
        $totalTx = array_sum(array_map(fn($t) => (float) ($t['transactions'] ?? 0), $this->trendRows));

        $bestPeriod = null;
        $bestRevenue = -1.0;
        foreach ($this->trendRows as $trend) {
            if ((float) $trend['revenue'] > $bestRevenue) {
                $bestRevenue = (float) $trend['revenue'];
                $bestPeriod = (string) $trend['period'];
            }
        }

        $this->kpiStrip($s, $row, [
            ['label' => 'PERIODS REPORTED', 'value' => count($this->trendRows), 'type' => 'int'],
            ['label' => 'TOTAL REVENUE', 'value' => $totalRevenue, 'type' => 'money'],
            ['label' => 'BEST PERIOD', 'value' => $bestPeriod ?? '—', 'type' => 'text'],
            ['label' => 'AVERAGE PER PERIOD', 'value' => count($this->trendRows) > 0 ? $totalRevenue / count($this->trendRows) : 0, 'type' => 'money'],
        ]);

        $this->sectionBand($s, $row, strtoupper($this->trendGranularityLabel) . ' PERFORMANCE', 'Revenue, transactions and performance by period.');

        $rows = [];
        $previous = null;
        foreach ($this->trendRows as $trend) {
            $value = (float) $trend['revenue'];
            $tx = (float) ($trend['transactions'] ?? 0);
            $change = $previous === null ? null : $this->growth($value, $previous);
            $rows[] = [
                ['strong', (string) $trend['period']],
                ['money', $value],
                ['int', (float) $trend['units']],
                ['int', $tx],
                ['money', $tx > 0 ? $value / $tx : 0],
                [$this->growthType($change), $change === null ? '—' : $this->growthText($change)],
            ];
            $previous = $value;
        }

        $this->trendTable(
            $s,
            $row,
            ['Revenue', 'Units', 'Transactions', 'Avg Sale', 'Change'],
            $rows,
            [
                ['strong', 'Total'],
                ['money', $totalRevenue],
                ['int', $totalUnits],
                ['int', $totalTx],
                ['money', $totalTx > 0 ? $totalRevenue / $totalTx : 0],
                ['center', ''],
            ]
        );

        $this->chartAfter($s, $row, [
            'type' => 'line',
            'title' => 'Revenue Trend (' . $this->trendGranularityLabel . ')',
            'categories' => array_map(fn($t) => (string) $t['period'], $this->trendRows),
            'series' => [[
                'name' => 'Revenue',
                'values' => array_map(fn($t) => (float) $t['revenue'], $this->trendRows),
                'color' => '007AFF',
            ]],
            'format' => '#,##0',
            'legend' => false,
        ]);

        $this->chartAfter($s, $row, [
            'type' => 'bar',
            'title' => 'Transactions per Period',
            'categories' => array_map(fn($t) => (string) $t['period'], $this->trendRows),
            'series' => [[
                'name' => 'Transactions',
                'values' => array_map(fn($t) => (float) ($t['transactions'] ?? 0), $this->trendRows),
                'color' => '5AC8FA',
            ]],
            'format' => '#,##0',
            'legend' => false,
        ]);

        $this->sectionBand($s, $row, 'TREND OBSERVATIONS');
        $this->bullets($s, $row, [
            'The strongest period was ' . ($bestPeriod ?? '—') . ' with ' . $this->moneyText($bestRevenue) . '.',
            'Revenue averages ' . $this->moneyText(count($this->trendRows) > 0 ? $totalRevenue / count($this->trendRows) : 0) . ' per ' . strtolower($this->trendGranularityLabel) . ' period.',
            'Transactions total ' . number_format($totalTx) . ' across the period, with an average sale value of ' . $this->moneyText($totalTx > 0 ? $totalRevenue / $totalTx : 0) . '.',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Sales ledger                                                       */
    /* ------------------------------------------------------------------ */

    private function buildLedger(): void
    {
        if (empty($this->ledgerRows)) {
            return;
        }

        $s = $this->xlsx->addSheet('Sales Ledger', '5856D6');
        $this->xlsx->setColumns($s, [13, 22, 42, 18, 10, 15, 16]);

        $row = $this->titleBlock(
            $s,
            'Sales Ledger',
            'Line-item transaction detail for audit and reconciliation',
            'Period: ' . $this->periodLabel . '  ·  ' . $this->periodText() . '  ·  Scope: ' . $this->scopeLabel() . '  ·  ' . number_format(count($this->ledgerRows)) . ' of ' . number_format($this->ledgerTotal) . ' line items'
        );

        $this->sectionBand($s, $row, 'TRANSACTION LINE ITEMS', 'Each row is one sale line item. Totals reconcile to the reported revenue.');

        $rows = [];
        $total = 0.0;
        $units = 0.0;
        foreach ($this->ledgerRows as $line) {
            $lineTotal = (float) $line['total'];
            $quantity = (float) $line['quantity'];
            $total += $lineTotal;
            $units += $quantity;
            $rows[] = [
                ['center', (string) $line['sale_date']],
                ['text', (string) $line['branch_name']],
                ['text', (string) $line['item_description']],
                ['text', (string) ($line['category_name'] ?? 'Uncategorised')],
                ['int', $quantity],
                ['money', (float) $line['unit_price']],
                ['money', $lineTotal],
            ];
        }

        $range = $this->table(
            $s,
            $row,
            ['Date', 'Branch', 'Product', 'Category', 'Qty', 'Unit Price', 'Line Total'],
            $rows,
            [
                ['strong', 'Total'],
                ['center', ''],
                ['center', ''],
                ['center', ''],
                ['int', $units],
                ['center', ''],
                ['money', $total],
            ]
        );

        if ($range['last'] >= $range['first']) {
            $this->xlsx->autofilter($s, 'A' . $range['header'] . ':G' . $range['last']);
            $this->xlsx->freeze($s, $range['header']);
        }

        $this->sectionBand($s, $row, 'LEDGER NOTES');
        $notes = [
            'Line totals are the sum of quantity multiplied by unit price as recorded at the time of sale.',
            'The ledger is limited to the 5,000 most recent matching line items; the header states the exact number included.',
            'Use the filter controls on the header row to isolate a branch, product or category.',
        ];
        if ($this->ledgerTotal > count($this->ledgerRows)) {
            $notes[] = 'A further ' . number_format($this->ledgerTotal - count($this->ledgerRows)) . ' matching line items are not included because of the 5,000-row export limit. Narrow the period or branch filter to export them.';
        }
        $this->bullets($s, $row, $notes);
    }

    /* ------------------------------------------------------------------ */
    /* Notes                                                              */
    /* ------------------------------------------------------------------ */

    private function buildNotes(): void
    {
        $s = $this->xlsx->addSheet('Notes & Methodology', '86868B');
        $this->xlsx->setColumns($s, [6, 28, 17, 14, 14, 12, 13, 11]);

        $row = $this->titleBlock(
            $s,
            'Notes & Methodology',
            'Definitions, comparison basis and data source',
            'Workbook generated on ' . date('d M Y, H:i') . '  ·  ' . $this->scopeLabel()
        );

        $this->sectionBand($s, $row, 'REPORTING BASIS');
        $this->noteRow($s, $row, 'This workbook reports recorded sale line items for the period ' . $this->periodText() . '. The comparison period is the equal-length period immediately preceding the reporting period, running from ' . $this->prevStart . ' to ' . $this->prevEnd . '. Growth is calculated on a like-for-like date basis.');

        $this->sectionBand($s, $row, 'DEFINITIONS');
        $definitions = [
            'Revenue — the sum of line totals on recorded sale line items, net of any line-level adjustments already stored in the sales data.',
            'Units — the sum of quantities sold across matching sale line items.',
            'Transactions — the number of distinct sales (invoices) containing at least one matching line item.',
            'Average Sale Value — revenue divided by the number of transactions.',
            'Highest / Lowest Sale — the largest and smallest transaction value in the period.',
            'Share — the metric divided by the relevant total (portfolio, category or product revenue).',
            'Growth — the percentage change between the current and comparison periods.',
        ];
        $this->bullets($s, $row, $definitions);

        $this->sectionBand($s, $row, 'DATA SOURCE');
        $this->noteRow($s, $row, 'Data is sourced from the sales and sale_details tables of the RetailPulse sales system. Branch, category and product names are taken from the master records at the time of export. No stock, purchasing or returns data is included in this workbook.');

        $this->sectionBand($s, $row, 'WORKBOOK STRUCTURE');
        $structure = [
            'Executive Summary — portfolio KPIs, prior-period comparison, branch ranking, category mix, trend, top products and observations.',
            'Targets — monthly target, sales achieved, variance, progress and status for each shop.',
            'Branch Overview — consolidated branch scorecard, current-versus-prior chart and growth ranking.',
            'Branch sheets — one sheet per branch, containing a scorecard, trend, products, categories and observations.',
            'Product Performance and Category Performance — full rankings with concentration measures and charts.',
            'Sales Trend — period-by-period performance with revenue and transaction charts.',
            'Sales Ledger — line-item detail with filters for audit and reconciliation.',
        ];
        $this->bullets($s, $row, $structure);

        $this->sectionBand($s, $row, 'CURRENCY AND ROUNDING');
        $this->noteRow($s, $row, 'All monetary values are presented in Ghana Cedis (' . $this->currency . ') and rounded to two decimal places. Percentages are rounded to one decimal place unless otherwise stated. Totals may differ from the sum of displayed components by a negligible rounding amount.');

        $this->sectionBand($s, $row, 'CONFIDENTIALITY');
        $this->noteRow($s, $row, 'This document contains commercially sensitive information. It is intended solely for the authorised management recipients of ' . (string) ($this->company['company_name'] ?? 'RetailPulse Demo Ltd.') . '. Unauthorised distribution, reproduction or disclosure is prohibited.');
    }
}
