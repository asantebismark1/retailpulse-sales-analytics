<?php
/** Formats a number as currency using the configured symbol, e.g. ₵2,500.00 */
function money(float $amount): string
{
    return DEFAULT_CURRENCY_SYMBOL . number_format($amount, 2);
}

/** Percentage change from $previous to $current. Returns null when $previous is 0 (undefined). */
function percentChange(float $current, float $previous): ?float
{
    if ($previous == 0.0) {
        return $current == 0.0 ? 0.0 : null;
    }
    return (($current - $previous) / $previous) * 100;
}

/** Renders a growth indicator badge (▲/▼) as an HTML string. */
function growthBadge(?float $pct): string
{
    if ($pct === null) {
        return '<span class="growth-badge growth-flat">— new</span>';
    }
    $cls = $pct >= 0 ? 'growth-up' : 'growth-down';
    $arrow = $pct >= 0 ? '▲' : '▼';
    return sprintf('<span class="growth-badge %s">%s %s%%</span>', $cls, $arrow, number_format(abs($pct), 1));
}

/** Generates a unique transaction number, e.g. TXN-20260717-0F3A. */
function generateTransactionNo(): string
{
    return 'TXN-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
}

/** Escapes output for safe HTML rendering. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Redirects with a flash message stored in the session. */
function redirectWith(string $url, string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: ' . $url);
    exit;
}

/** Pulls and clears the flash message, if any. */
function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/** Current calendar quarter (1-4). */
function currentQuarter(): int
{
    return (int) floor(((int) date('n') - 1) / 3) + 1;
}

/** Human label for a calendar quarter, e.g. "First Quarter". */
function quarterLabel(int $quarter): string
{
    $labels = [1 => 'First Quarter', 2 => 'Second Quarter', 3 => 'Third Quarter', 4 => 'Fourth Quarter'];
    return $labels[$quarter] ?? 'Quarter';
}

/**
 * Full calendar-quarter range for a year (defaults to the current year).
 * Q1 = Jan 1–Mar 31, Q2 = Apr 1–Jun 30, Q3 = Jul 1–Sep 30, Q4 = Oct 1–Dec 31.
 */
function quarterRange(int $quarter, ?int $year = null): array
{
    $quarter = max(1, min(4, $quarter));
    $year = $year ?? (int) date('Y');
    $startMonth = ($quarter - 1) * 3 + 1;
    $start = sprintf('%04d-%02d-01', $year, $startMonth);
    $end = (new DateTime($start))->modify('+2 months')->modify('last day of this month')->format('Y-m-d');
    return [$start, $end];
}

/**
 * Period shortcuts shown on report, analytics and dashboard filter bars.
 * Year-based shortcuts are intentionally replaced by calendar quarters; the
 * matching year is chosen with the Year control beside the period select.
 */
function periodOptions(): array
{
    return [
        'q1' => 'First Quarter',
        'q2' => 'Second Quarter',
        'q3' => 'Third Quarter',
        'q4' => 'Fourth Quarter',
    ];
}

/** Compact period shortcuts for analytics/sidebar-level filters. */
function analyticsPeriodOptions(): array
{
    return periodOptions();
}

/** True when the filter is one of the four calendar quarters. */
function isQuarterFilter(?string $filter): bool
{
    return in_array($filter, ['q1', 'q2', 'q3', 'q4'], true);
}

/**
 * Reads a scalar query-string value. Crafted URLs such as ?filter[]=x produce
 * arrays, which must never reach string-typed helpers.
 */
function queryValue(string $key, ?string $default = null): ?string
{
    $value = $_GET[$key] ?? null;
    return is_string($value) ? $value : $default;
}

/** Normalises a user-supplied year to a sane four-digit value. */
function resolveFilterYear($value = null): int
{
    $year = is_scalar($value) ? (int) $value : 0;
    return ($year >= 2000 && $year <= 2100) ? $year : (int) date('Y');
}

/** Normalises a user-supplied month to a two-digit '01'..'12' string, or null if invalid. */
function resolveFilterMonth($value = null): ?string
{
    $m = is_scalar($value) ? (int) $value : 0;
    return ($m >= 1 && $m <= 12) ? sprintf('%02d', $m) : null;
}

/** Years offered beside the quarter select (recent history plus next year). */
function yearOptions(int $back = 5, int $forward = 1): array
{
    $current = (int) date('Y');
    return range($current + $forward, max(2000, $current - $back));
}

/** Human label for the active period, e.g. "First Quarter 2026" or "October 2026". */
function filterLabel(string $filter, ?int $year = null, ?string $month = null): string
{
    $year  = $year ?? resolveFilterYear(queryValue('year'));
    $month = $month ?? queryValue('month');

    $labels = periodOptions();
    $label  = $labels[$filter] ?? ucfirst(str_replace('_', ' ', $filter));
    if ($filter === 'month') {
        $m = is_scalar($month) ? (int) $month : 0;
        $monthNum = ($m >= 1 && $m <= 12) ? $m : (int) date('m');
        $date = DateTime::createFromFormat('Y-m-d', sprintf('%04d-%02d-01', $year, $monthNum));
        return $date ? $date->format('F Y') : ($label . ' ' . $year);
    }
    if (isQuarterFilter($filter)) {
        $quarter = $filter === 'this_quarter' ? currentQuarter() : (int) substr($filter, 1);
        return quarterLabel($quarter) . ' ' . $year;
    }
    return $label;
}

/**
 * Resolves a [start, end] date range from a filter shortcut.
 * Quarter and month filters use $year and $month; when omitted they fall back to query values or current date.
 */
function resolveDateRange(string $filter, ?string $customStart = null, ?string $customEnd = null, ?int $year = null, ?string $month = null): array
{
    $today = new DateTime();
    $year  = $year ?? resolveFilterYear(queryValue('year'));
    $month = $month ?? queryValue('month');

    switch ($filter) {
        case 'today':
            return [$today->format('Y-m-d'), $today->format('Y-m-d')];
        case 'yesterday':
            $d = (clone $today)->modify('-1 day')->format('Y-m-d');
            return [$d, $d];
        case 'this_week':
            $start = (clone $today)->modify('monday this week')->format('Y-m-d');
            return [$start, $today->format('Y-m-d')];
        case 'this_month':
            return [$today->format('Y-m-01'), $today->format('Y-m-d')];
        case 'month':
            $m = is_scalar($month) ? (int) $month : 0;
            $monthNum = ($m >= 1 && $m <= 12) ? $m : (int) $today->format('m');
            $start = sprintf('%04d-%02d-01', $year, $monthNum);
            $end = (new DateTime($start))->modify('last day of this month')->format('Y-m-d');
            return [$start, $end];
        case 'this_quarter':
            return quarterRange(currentQuarter(), $year);
        case 'q1':
            return quarterRange(1, $year);
        case 'q2':
            return quarterRange(2, $year);
        case 'q3':
            return quarterRange(3, $year);
        case 'q4':
            return quarterRange(4, $year);
        case 'this_year':
            // Kept for API/backwards compatibility: year-to-date for the current
            // year, a complete year for any historical year.
            $end = $year === (int) $today->format('Y') ? $today->format('Y-m-d') : sprintf('%04d-12-31', $year);
            return [sprintf('%04d-01-01', $year), $end];
        case 'custom':
            return [$customStart ?: $today->format('Y-m-01'), $customEnd ?: $today->format('Y-m-d')];
        default:
            return [$today->format('Y-m-01'), $today->format('Y-m-d')];
    }
}

/**
 * Standard pagination metadata. Reads the page number from ?page= and clamps it
 * to the available range, so stale links can never produce an empty page.
 */
function paginationMeta(int $total, int $perPage = 20, string $param = 'page'): array
{
    $total = max(0, $total);
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($pages, (int) ($_GET[$param] ?? 1)));
    $offset = ($page - 1) * $perPage;

    return [
        'total' => $total,
        'per_page' => $perPage,
        'pages' => $pages,
        'page' => $page,
        'offset' => $offset,
        'from' => $total > 0 ? $offset + 1 : 0,
        'to' => min($offset + $perPage, $total),
        'param' => $param,
    ];
}

/** The "Showing 1–20 of 137 items" line. */
function showingCount(array $meta, string $noun = 'items'): string
{
    $range = $meta['total'] > 0
        ? '<strong>' . number_format($meta['from']) . '–' . number_format($meta['to']) . '</strong>'
        : '<strong>0</strong>';

    return '<div class="list-count">Showing ' . $range . ' of <strong>'
        . number_format($meta['total']) . '</strong> ' . e($noun) . '</div>';
}

/**
 * Slices an in-memory result set using the same ?page= metadata as SQL-backed
 * lists. Returns [$pageRows, $meta].
 */
function paginateArray(array $rows, int $perPage = 20, string $param = 'page'): array
{
    $meta = paginationMeta(count($rows), $perPage, $param);
    return [array_slice($rows, $meta['offset'], $meta['per_page']), $meta];
}

/** Renders the count line plus compact page controls, preserving existing query strings. */
function renderPagination(array $meta, string $noun = 'items'): string
{
    $html = '<div class="list-footer">' . showingCount($meta, $noun);

    if ($meta['pages'] > 1) {
        $query = $_GET;
        $link = function (int $n) use ($query, $meta): string {
            $params = $query;
            $params[$meta['param']] = $n;
            return '?' . http_build_query($params);
        };

        $page = $meta['page'];
        $pages = $meta['pages'];

        $html .= '<nav class="pagination" aria-label="Pagination">';
        $html .= '<a class="page-btn page-arrow' . ($page <= 1 ? ' disabled' : '') . '" href="' . e($link(max(1, $page - 1))) . '" aria-label="Previous page">‹</a>';

        $window = [];
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === 1 || $i === $pages || abs($i - $page) <= 1) {
                $window[] = $i;
            }
        }

        $previous = null;
        foreach ($window as $n) {
            if ($previous !== null && $n - $previous > 1) {
                $html .= '<span class="page-ellipsis">…</span>';
            }
            $html .= $n === $page
                ? '<span class="page-btn active" aria-current="page">' . $n . '</span>'
                : '<a class="page-btn" href="' . e($link($n)) . '">' . $n . '</a>';
            $previous = $n;
        }

        $html .= '<a class="page-btn page-arrow' . ($page >= $pages ? ' disabled' : '') . '" href="' . e($link(min($pages, $page + 1))) . '" aria-label="Next page">›</a>';
        $html .= '</nav>';
    }

    return $html . '</div>';
}
