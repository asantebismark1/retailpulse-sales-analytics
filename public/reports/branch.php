<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('view_reports');

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);
$branches  = Branch::all();
$branchId  = queryValue('branch_id');

$rows = [];
foreach ($branches as $b) {
    if ($branchId && $b['id'] != $branchId) continue;
    $f      = ['branch_id' => $b['id'], 'date_from' => $start, 'date_to' => $end];
    $totals = SaleDetail::totals($f);
    $best   = SaleDetail::topProductsForBranch((int)$b['id'], 1, ['date_from' => $start, 'date_to' => $end]);
    $least  = SaleDetail::productPerformance($f, 'revenue', 'ASC', 1);
    $rows[] = [
        'branch_name'        => $b['branch_name'],
        'revenue'            => $totals['revenue'],
        'transactions'       => $totals['transactions'],
        'units'              => $totals['units'],
        'avg_transaction'    => $totals['avg_transaction'],
        'largest_transaction'=> $totals['highest_sale'],
        'best_product'       => $best[0]['item_description'] ?? '—',
        'least_product'      => $least[0]['item_description'] ?? '—',
    ];
}
usort($rows, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

$isPrint      = isset($_GET['print']);
$meta         = paginationMeta(count($rows), $isPrint ? max(1, count($rows)) : 10);
$pageRows     = $isPrint ? $rows : array_slice($rows, $meta['offset'], $meta['per_page']);
$totalRevenue = array_sum(array_column($rows, 'revenue'));
$shareBase    = $totalRevenue > 0 ? $totalRevenue : 1;
$topBranch    = $rows[0]  ?? null;
$bottomBranch = $rows ? end($rows) : null;

// Performance tiers (top third = strong, bottom third = weak)
$count = count($rows);
function branchPerf(int $idx, int $total): string {
    if ($total <= 1) return 'strong';
    $pct = $idx / ($total - 1);
    if ($pct <= 0.33) return 'strong';
    if ($pct <= 0.66) return 'average';
    return 'weak';
}

$pageTitle = 'Branch Reports';
$activeNav = 'reports.branch';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="report-header">
  <div>
    <div class="report-brand d-flex align-items-center gap-2"><?php if ($companyLogo): ?><img src="<?= e($companyLogo) ?>" alt="" style="max-height: 20px;"><?php endif; ?> <?= e($companyName) ?> · Official Business Report</div>
    <h2 class="report-title">Branch Performance Report</h2>
    <div class="report-subtitle">
      <span><?= e(filterLabel($filter, $year, $month)) ?></span>
      <span><?= e($start) ?> — <?= e($end) ?></span>
      <span><?= $branchId ? 'Filtered Branch' : 'All Branches (' . count($rows) . ')' ?></span>
      <span>Generated <?= date('d M Y, H:i') ?></span>
    </div>
  </div>
  <div class="report-actions no-print">
    <a class="btn btn-sm btn-outline-secondary" href="export.php?<?= e(http_build_query(array_merge($_GET, ['report' => 'branch', 'format' => 'excel']))) ?>">Export Excel</a>
  </div>
</div>

<?php include __DIR__ . '/_report_filters.php'; ?>

<?php if ($rows): ?>
<div class="report-insight-band">
  <strong>Top performer:</strong> <?= e($topBranch['branch_name']) ?> leads with
  <?= money((float)$topBranch['revenue']) ?> in revenue
  (<?= round((float)$topBranch['revenue'] / $shareBase * 100, 1) ?>% of total).
  <?php if ($count >= 2): ?>
    The gap between the best and lowest branch is
    <?= money((float)$topBranch['revenue'] - (float)$bottomBranch['revenue']) ?>
    (<?= round(((float)$topBranch['revenue'] - (float)$bottomBranch['revenue']) / ((float)$topBranch['revenue'] ?: 1) * 100, 1) ?>% difference).
    <?= e($bottomBranch['branch_name']) ?> may need strategic attention.
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="report-section-header">
  <span class="report-section-title">Executive Overview</span>
</div>
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Combined Revenue</div>
      <div class="report-metric-value"><?= money($totalRevenue) ?></div>
      <div class="report-metric-sub"><?= count($rows) ?> branch<?= count($rows) === 1 ? '' : 'es' ?> in period</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Top Branch</div>
      <div class="report-metric-value metric-value-sm"><?= e($topBranch['branch_name'] ?? '—') ?></div>
      <div class="report-metric-sub"><?= money((float)($topBranch['revenue'] ?? 0)) ?> · <?= round((float)($topBranch['revenue'] ?? 0) / $shareBase * 100, 1) ?>% share</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Needs Attention</div>
      <div class="report-metric-value metric-value-sm"><?= e($bottomBranch['branch_name'] ?? '—') ?></div>
      <div class="report-metric-sub"><?= money((float)($bottomBranch['revenue'] ?? 0)) ?> · lowest in period</div>
    </div>
  </div>
</div>

<div class="report-section-header">
  <span class="report-section-title">Revenue Breakdown by Branch</span>
  <span class="report-section-sub">Ranked from highest to lowest</span>
</div>
<div class="report-chart-panel mb-4" style="height:300px;">
  <div class="report-chart-panel-title">Branch Revenue Comparison</div>
  <div class="report-chart-panel-sub">Horizontal view for easier comparison of branch names and revenue</div>
  <canvas id="branchReportChart"></canvas>
</div>

<div class="report-section-header">
  <span class="report-section-title">Detailed Branch Breakdown</span>
  <span class="report-section-sub">Performance tiers: strong, average, needs attention</span>
</div>
<div class="report-table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Branch</th>
          <th class="text-end">Revenue</th>
          <th>Revenue Share</th>
          <th class="text-end">Transactions</th>
          <th class="text-end">Units Sold</th>
          <th class="text-end">Avg. Transaction</th>
          <th class="text-end">Largest Sale</th>
          <th>Top Product</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$pageRows): ?>
          <tr><td colspan="10" class="empty-state">No data for this period.</td></tr>
        <?php endif; ?>
        <?php foreach ($pageRows as $i => $r):
          $globalIndex = $meta['offset'] + $i;
          $share = round((float)$r['revenue'] / $shareBase * 100, 1);
          $perf  = branchPerf($globalIndex, $count);
          $rowClass = $globalIndex === 0 ? 'row-top' : ($globalIndex === $count - 1 && $count > 1 ? 'row-bottom' : '');
          $rankClass = $globalIndex === 0 ? 'gold' : ($globalIndex === 1 ? 'silver' : ($globalIndex === 2 ? 'bronze' : ''));
        ?>
          <tr class="<?= $rowClass ?>">
            <td><span class="rank-col <?= $rankClass ?>"><?= $globalIndex + 1 ?></span></td>
            <td><strong><?= e($r['branch_name']) ?></strong></td>
            <td class="text-end num"><strong><?= money((float)$r['revenue']) ?></strong></td>
            <td>
              <div class="share-bar-wrap">
                <div class="share-bar-track"><div class="share-bar-fill" style="width:<?= $share ?>%"></div></div>
                <span class="share-bar-label"><?= $share ?>%</span>
              </div>
            </td>
            <td class="text-end num"><?= number_format((int)$r['transactions']) ?></td>
            <td class="text-end num"><?= number_format((int)$r['units']) ?></td>
            <td class="text-end num"><?= money((float)$r['avg_transaction']) ?></td>
            <td class="text-end num"><?= money((float)$r['largest_transaction']) ?></td>
            <td class="text-muted cell-compact"><?= e($r['best_product']) ?></td>
            <td>
              <?php if ($perf === 'strong'): ?>
                <span class="perf-badge perf-strong"><span class="status-dot dot-ok"></span> Strong</span>
              <?php elseif ($perf === 'average'): ?>
                <span class="perf-badge perf-average"><span class="status-dot dot-warn"></span> Average</span>
              <?php else: ?>
                <span class="perf-badge perf-weak"><span class="status-dot dot-bad"></span> Weak</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'branches') ?>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script src="<?= BASE_URL ?>/assets/js/export.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const labels = <?= json_encode(array_column($rows, 'branch_name')) ?>;
  const values = <?= json_encode(array_map('floatval', array_column($rows, 'revenue'))) ?>;
  if (labels.length) renderBarChart('branchReportChart', labels, values, 'Revenue', true);
});
</script>
<?php if ($isPrint): ?><script>document.addEventListener('DOMContentLoaded', () => window.print());</script><?php endif; ?>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
