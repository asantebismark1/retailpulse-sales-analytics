<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('view_reports');

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year);

$branches = Branch::all();
$branchId = queryValue('branch_id');
$filters = ['date_from' => $start, 'date_to' => $end];
if ($branchId) $filters['branch_id'] = $branchId;

$branchName = 'Selected';
foreach ($branches as $b) {
    if ((string) $b['id'] === (string) $branchId) {
        $branchName = $b['branch_name'];
        break;
    }
}

$totals     = SaleDetail::totals($filters);
$branchData = SaleDetail::branchPerformance($filters);
$catData    = SaleDetail::categoryPerformance($filters);

// Compute previous period for comparison
$days     = (new DateTime($start))->diff(new DateTime($end))->days + 1;
$prevEnd  = (new DateTime($start))->modify('-1 day')->format('Y-m-d');
$prevStart= (new DateTime($prevEnd))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
$prevTotals = SaleDetail::totals(array_merge($filters, ['date_from' => $prevStart, 'date_to' => $prevEnd]));

// Auto insights
$topBranchName = $branchData[0]['branch_name'] ?? '—';
$topBranchRev  = (float)($branchData[0]['revenue'] ?? 0);
$totalBranchRev= array_sum(array_column($branchData, 'revenue'));
$topBranchShare= $totalBranchRev > 0 ? round($topBranchRev / $totalBranchRev * 100, 1) : 0;
$topCatName    = $catData[0]['category_name'] ?? '—';
$totalCatRev   = array_sum(array_column($catData, 'revenue'));
$topCatRev     = (float)($catData[0]['revenue'] ?? 0);
$topCatShare   = $totalCatRev > 0 ? round($topCatRev / $totalCatRev * 100, 1) : 0;

$pageTitle = 'Sales Summary Report';
$activeNav = 'reports.summary';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="report-header no-print-border">
  <div>
    <div class="report-brand d-flex align-items-center gap-2"><?php if ($companyLogo): ?><img src="<?= e($companyLogo) ?>" alt="" style="max-height: 20px;"><?php endif; ?> <?= e($companyName) ?> · Official Business Report</div>
    <h2 class="report-title">Sales Summary Report</h2>
    <div class="report-subtitle">
      <span><?= e(filterLabel($filter, $year)) ?></span>
      <span>Period: <strong><?= e($start) ?> — <?= e($end) ?></strong></span>
      <?php if ($branchId): ?>
        <span>Branch: <strong><?= e($branchName) ?></strong></span>
      <?php else: ?>
        <span>Scope: <strong>All Branches</strong></span>
      <?php endif; ?>
      <span>Generated: <strong><?= date('d M Y, H:i') ?></strong></span>
    </div>
  </div>
  <div class="report-actions no-print">
    <a class="btn btn-sm btn-outline-secondary" href="export.php?<?= e(http_build_query(array_merge($_GET, ['report' => 'summary', 'format' => 'excel']))) ?>">Export Excel</a>
  </div>
</div>

<?php $hideMonthOption = ['month']; include __DIR__ . '/_report_filters.php'; ?>

<?php if ($branchData && $catData): ?>
<div class="report-insight-band">
  <strong>Executive summary:</strong>
  Total revenue for this period is <?= money((float)$totals['revenue']) ?> across
  <?= number_format((float)$totals['transactions']) ?> transactions.
  <?php if ($topBranchName !== '—'): ?>
    <?= e($topBranchName) ?> is the top-performing branch, contributing
    <?= $topBranchShare ?>% of total revenue.
  <?php endif; ?>
  <?php if ($topCatName !== '—'): ?>
    The leading product category is <?= e($topCatName) ?> (<?= $topCatShare ?>% of category revenue).
  <?php endif; ?>
  <?php
    $revGrowth = percentChange((float)$totals['revenue'], (float)$prevTotals['revenue']);
    if ($revGrowth !== null && abs($revGrowth) > 0.5):
      $dir = $revGrowth > 0 ? 'up' : 'down';
  ?>
    Revenue is <strong class="<?= $revGrowth > 0 ? 'text-success' : 'text-danger' ?>"><?= $dir ?> <?= abs(round($revGrowth, 1)) ?>%</strong> vs. the previous comparable period.
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="report-section-header">
  <span class="report-section-title">Key Performance Metrics</span>
  <span class="report-section-sub">Compared to previous period (<?= e($prevStart) ?> — <?= e($prevEnd) ?>)</span>
</div>
<div class="row g-3 mb-4">
  <?php
  $metrics = [
    ['Total Revenue',       money((float)$totals['revenue']),          percentChange((float)$totals['revenue'],      (float)$prevTotals['revenue'])],
    ['Units Sold',          number_format((float)$totals['units']),     percentChange((float)$totals['units'],         (float)$prevTotals['units'])],
    ['Transactions',        number_format((float)$totals['transactions']), percentChange((float)$totals['transactions'],(float)$prevTotals['transactions'])],
    ['Avg. Sale Value',     money((float)$totals['avg_transaction']),   percentChange((float)$totals['avg_transaction'],(float)$prevTotals['avg_transaction'])],
    ['Highest Single Sale', money((float)$totals['highest_sale']),      null],
    ['Lowest Single Sale',  money((float)$totals['lowest_sale']),       null],
  ];
  foreach ($metrics as $m): ?>
    <div class="col-6 col-lg-4">
      <div class="report-metric-card">
        <div class="report-metric-label"><?= e($m[0]) ?></div>
        <div class="report-metric-value"><?= $m[1] ?></div>
        <?php if ($m[2] !== null): ?>
          <div class="report-metric-sub"><?= growthBadge($m[2]) ?> vs. previous period</div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="report-section-header">
  <span class="report-section-title">Visual Analysis</span>
  <span class="report-section-sub">Revenue distribution across branches and categories</span>
</div>
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="report-chart-panel" style="height:350px;">
      <div class="report-chart-panel-title">Revenue by Branch</div>
      <div class="report-chart-panel-sub">Ranked by contribution to total revenue for the selected period</div>
      <canvas id="branchSummaryChart"></canvas>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="report-chart-panel" style="height:350px;">
      <div class="report-chart-panel-title">Revenue by Category</div>
      <div class="report-chart-panel-sub">Product category share of total revenue</div>
      <canvas id="categorySummaryChart"></canvas>
    </div>
  </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script src="<?= BASE_URL ?>/assets/js/export.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const bLabels = <?= json_encode(array_column($branchData, 'branch_name')) ?>;
  const bValues = <?= json_encode(array_map('floatval', array_column($branchData, 'revenue'))) ?>;
  if (bLabels.length) renderBarChart('branchSummaryChart', bLabels, bValues);

  const cLabels = <?= json_encode(array_map(fn($c) => $c['category_name'] ?: 'Uncategorized', $catData)) ?>;
  const cValues = <?= json_encode(array_map('floatval', array_column($catData, 'revenue'))) ?>;
  if (cLabels.length) renderPieChart('categorySummaryChart', cLabels, cValues);
});
</script>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
