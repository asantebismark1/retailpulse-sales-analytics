<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('view_reports');

$filter      = queryValue('filter', 'q'.currentQuarter());
$year        = resolveFilterYear(queryValue('year'));
$month       = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);
$granularity = in_array(queryValue('granularity'), ['weekly', 'monthly', 'yearly'], true) ? queryValue('granularity') : 'monthly';
$branches    = Branch::all();
$branchId    = queryValue('branch_id');

$f = ['date_from' => $start, 'date_to' => $end];
if ($branchId) $f['branch_id'] = $branchId;
$trend = SaleDetail::trend($granularity, $f);

$isPrint   = isset($_GET['print']);
$meta      = paginationMeta(count($trend), $isPrint ? max(1, count($trend)) : 12);
$pageTrend = $isPrint ? $trend : array_slice($trend, $meta['offset'], $meta['per_page']);

$totalRev   = array_sum(array_column($trend, 'revenue'));
$totalUnits = array_sum(array_column($trend, 'units'));
$periods    = count($trend);

// Compute period-over-period change for table
$revenueArr = array_column($trend, 'revenue');
foreach ($trend as $i => &$t) {
    $prevRev      = $i > 0 ? (float)$revenueArr[$i - 1] : null;
    $t['chg']     = $prevRev !== null ? percentChange((float)$t['revenue'], $prevRev) : null;
}
unset($t);

// Find peak and trough
$maxRev = 0; $peakIdx = 0; $minRev = PHP_INT_MAX; $troughIdx = 0;
foreach ($trend as $i => $t) {
    if ((float)$t['revenue'] > $maxRev) { $maxRev = (float)$t['revenue']; $peakIdx = $i; }
    if ((float)$t['revenue'] < $minRev) { $minRev = (float)$t['revenue']; $troughIdx = $i; }
}
if (empty($trend)) { $minRev = 0; }
$peakPeriod   = $trend[$peakIdx]['period']   ?? '—';
$troughPeriod = $trend[$troughIdx]['period'] ?? '—';

// Overall trend direction (simple linear: first vs last)
$firstRev = (float)($trend[0]['revenue'] ?? 0);
$lastRev  = (float)($trend[count($trend) - 1]['revenue'] ?? 0);
$overallGrowth = $firstRev > 0 ? percentChange($lastRev, $firstRev) : null;

$pageTitle = 'Trend Analysis';
$activeNav = 'reports.trend';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="report-header">
  <div>
    <div class="report-brand d-flex align-items-center gap-2"><?php if ($companyLogo): ?><img src="<?= e($companyLogo) ?>" alt="" style="max-height: 20px;"><?php endif; ?> <?= e($companyName) ?> · Official Business Report</div>
    <h2 class="report-title">Sales Trend Analysis</h2>
    <div class="report-subtitle">
      <span><?= e(filterLabel($filter, $year, $month)) ?></span>
      <span><?= e($start) ?> — <?= e($end) ?></span>
      <span>Granularity: <strong><?= ucfirst($granularity) ?></strong></span>
      <span><?= $branchId ? 'Filtered Branch' : 'All Branches' ?></span>
      <span>Generated <?= date('d M Y, H:i') ?></span>
    </div>
  </div>
  <div class="d-flex flex-column gap-2 align-items-end">
    <div class="report-actions no-print">
      <a class="btn btn-sm btn-outline-secondary" href="export.php?<?= e(http_build_query(array_merge($_GET, ['report' => 'trend', 'format' => 'excel']))) ?>">Export Excel</a>
    </div>
    <div class="segmented-control no-print" role="group" aria-label="Trend granularity">
      <?php foreach (['weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $g => $label): ?>
        <a class="segmented-item <?= $granularity === $g ? 'active' : '' ?>"
           href="?<?= e(http_build_query(array_merge($_GET, ['granularity' => $g]))) ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/_report_filters.php'; ?>

<?php if ($trend): ?>
<div class="report-insight-band">
  <strong>Trend insights:</strong>
  Over <?= $periods ?> <?= e($granularity) ?> periods, total revenue reached
  <?= money($totalRev) ?>.
  Peak revenue was recorded in <?= e($peakPeriod) ?> at <?= money($maxRev) ?>.
  <?php if ($periods > 1): ?>
    The lowest period was <?= e($troughPeriod) ?> at <?= money($minRev) ?>.
  <?php endif; ?>
  <?php if ($overallGrowth !== null): ?>
    Overall trajectory from start to end of period:
    <?= $overallGrowth >= 0
      ? '<strong class="text-success">+' . round($overallGrowth, 1) . '% growth</strong>'
      : '<strong class="text-danger">' . round($overallGrowth, 1) . '% decline</strong>'; ?>.
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="report-section-header">
  <span class="report-section-title">Period Summary</span>
  <span class="report-section-sub"><?= ucfirst($granularity) ?> aggregation over selected range</span>
</div>
<div class="row g-3 mb-4">
  <div class="col-md-3">
    <div class="report-metric-card">
      <div class="report-metric-label">Total Revenue</div>
      <div class="report-metric-value"><?= money($totalRev) ?></div>
      <div class="report-metric-sub">Across all <?= $periods ?> periods</div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="report-metric-card">
      <div class="report-metric-label">Total Units Sold</div>
      <div class="report-metric-value"><?= number_format((float)$totalUnits) ?></div>
      <div class="report-metric-sub">Cumulative over period</div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="report-metric-card">
      <div class="report-metric-label">Peak Period</div>
      <div class="report-metric-value metric-value-sm"><?= e($peakPeriod) ?></div>
      <div class="report-metric-sub"><?= money($maxRev) ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="report-metric-card">
      <div class="report-metric-label">Lowest Period</div>
      <div class="report-metric-value metric-value-sm"><?= e($troughPeriod) ?></div>
      <div class="report-metric-sub"><?= money($minRev) ?></div>
    </div>
  </div>
</div>

<div class="report-section-header">
  <span class="report-section-title">Revenue Trend Chart</span>
  <span class="report-section-sub">Area chart showing revenue trajectory over the selected period</span>
</div>
<div class="report-chart-panel mb-4" style="height:350px;">
  <div class="report-chart-panel-title">Revenue Over Time — <?= ucfirst($granularity) ?> View</div>
  <div class="report-chart-panel-sub">Each data point represents total revenue for one <?= e(rtrim($granularity, 'ly')) ?> period</div>
  <canvas id="trendReportChart"></canvas>
</div>

<div class="report-section-header">
  <span class="report-section-title">Period-by-Period Breakdown</span>
  <span class="report-section-sub">Includes period-over-period revenue change for performance tracking</span>
</div>
<div class="report-table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Period</th>
          <th class="text-end">Revenue</th>
          <th class="text-end">Units Sold</th>
          <th>vs. Prior Period</th>
          <th>Contribution</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$pageTrend): ?>
          <tr><td colspan="6" class="empty-state">No trend data for this period.</td></tr>
        <?php endif; ?>
        <?php foreach ($pageTrend as $i => $t):
          $globalIndex = $meta['offset'] + $i;
          $share    = $totalRev > 0 ? round((float)$t['revenue'] / $totalRev * 100, 1) : 0;
          $isPeak   = $globalIndex === $peakIdx;
          $isTrough = $globalIndex === $troughIdx && count($trend) > 1;
          $rowClass = $isPeak ? 'row-top' : ($isTrough ? 'row-bottom' : '');
        ?>
          <tr class="<?= $rowClass ?>">
            <td><span class="rank-col"><?= $globalIndex + 1 ?></span></td>
            <td>
              <strong><?= e($t['period']) ?></strong>
              <?php if ($isPeak): ?> <span class="type-chip">Peak</span><?php endif; ?>
              <?php if ($isTrough): ?> <span class="type-chip type-chip-danger">Low</span><?php endif; ?>
            </td>
            <td class="text-end num"><strong><?= money((float)$t['revenue']) ?></strong></td>
            <td class="text-end num"><?= number_format((int)$t['units']) ?></td>
            <td>
              <?php if ($t['chg'] !== null): ?>
                <?php if ($t['chg'] > 0): ?>
                  <span class="trend-chg trend-up">+<?= round($t['chg'], 1) ?>%</span>
                <?php elseif ($t['chg'] < 0): ?>
                  <span class="trend-chg trend-down"><?= round($t['chg'], 1) ?>%</span>
                <?php else: ?>
                  <span class="trend-chg trend-flat">0.0%</span>
                <?php endif; ?>
              <?php else: ?>
                <span class="text-muted cell-compact">First period</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="share-bar-wrap">
                <div class="share-bar-track"><div class="share-bar-fill" style="width:<?= $share ?>%"></div></div>
                <span class="share-bar-label"><?= $share ?>%</span>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'periods') ?>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script src="<?= BASE_URL ?>/assets/js/export.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  renderLineChart('trendReportChart',
    <?= json_encode(array_column($trend, 'period')) ?>,
    [{ label: 'Revenue', data: <?= json_encode(array_map('floatval', array_column($trend, 'revenue'))) ?> }],
    { area: true }
  );
});
</script>
<?php if ($isPrint): ?><script>document.addEventListener('DOMContentLoaded', () => window.print());</script><?php endif; ?>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
