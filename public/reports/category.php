<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('view_reports');

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);

$days     = (new DateTime($start))->diff(new DateTime($end))->days + 1;
$prevEnd  = (new DateTime($start))->modify('-1 day')->format('Y-m-d');
$prevStart= (new DateTime($prevEnd))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

$current   = SaleDetail::categoryPerformance(['date_from' => $start,     'date_to' => $end]);
$previous  = SaleDetail::categoryPerformance(['date_from' => $prevStart, 'date_to' => $prevEnd]);
$prevByCat = array_column($previous, null, 'category_id');

foreach ($current as &$c) {
    $prev      = $prevByCat[$c['category_id']] ?? null;
    $c['growth'] = percentChange((float)$c['revenue'], (float)($prev['revenue'] ?? 0));
    $c['top_products'] = array_slice(SaleDetail::productsForCategory((int)$c['category_id'], ['date_from' => $start, 'date_to' => $end]), 0, 3);
}
unset($c);

$totalCatRevenue = array_sum(array_column($current, 'revenue'));
$shareBase       = $totalCatRevenue > 0 ? $totalCatRevenue : 1;
$topCategory     = $current[0]['category_name'] ?? '—';
$topCatShare     = round((float)($current[0]['revenue'] ?? 0) / $shareBase * 100, 1);

$highestGrowthCat = '—';
$maxGrowth = -INF;
foreach ($current as $c) {
    if (isset($c['growth']) && $c['growth'] > $maxGrowth) {
        $maxGrowth = $c['growth'];
        $highestGrowthCat = $c['category_name'] ?: 'Uncategorized';
    }
}
$decliningCount = count(array_filter($current, fn($c) => ($c['growth'] ?? 0) < 0));

$isPrint        = isset($_GET['print']);
$meta           = paginationMeta(count($current), $isPrint ? max(1, count($current)) : 10);
$pageCategories = $isPrint ? $current : array_slice($current, $meta['offset'], $meta['per_page']);

$pageTitle = 'Category Reports';
$activeNav = 'reports.category';
include __DIR__ . '/../../app/includes/header.php';
$branches = null;
?>

<div class="report-header">
  <div>
    <div class="report-brand d-flex align-items-center gap-2"><?php if ($companyLogo): ?><img src="<?= e($companyLogo) ?>" alt="" style="max-height: 20px;"><?php endif; ?> <?= e($companyName) ?> · Official Business Report</div>
    <h2 class="report-title">Category Performance Report</h2>
    <div class="report-subtitle">
      <span><?= e(filterLabel($filter, $year, $month)) ?></span>
      <span><?= e($start) ?> — <?= e($end) ?></span>
      <span><?= count($current) ?> categories active</span>
      <span>Generated <?= date('d M Y, H:i') ?></span>
    </div>
  </div>
  <div class="report-actions no-print">
    <a class="btn btn-sm btn-outline-secondary" href="export.php?<?= e(http_build_query(array_merge($_GET, ['report' => 'category', 'format' => 'excel']))) ?>">Export Excel</a>
  </div>
</div>

<?php include __DIR__ . '/_report_filters.php'; ?>

<?php if ($current): ?>
<div class="report-insight-band">
  <strong>Category insights:</strong>
  <?= e($topCategory) ?> is the leading category, holding
  <?= $topCatShare ?>% of total category revenue (<?= money($totalCatRevenue) ?>).
  <?php if ($highestGrowthCat !== '—' && $maxGrowth !== -INF): ?>
    The fastest-growing category is <?= e($highestGrowthCat) ?>
    with +<?= round($maxGrowth, 1) ?>% growth vs. the previous period.
  <?php endif; ?>
  <?php if ($decliningCount > 0): ?>
    <?= $decliningCount ?> categor<?= $decliningCount === 1 ? 'y is' : 'ies are' ?> showing declining revenue — review product strategy.
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="report-section-header">
  <span class="report-section-title">Key Category Metrics</span>
</div>
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Total Category Revenue</div>
      <div class="report-metric-value"><?= money($totalCatRevenue) ?></div>
      <div class="report-metric-sub"><?= count($current) ?> active categories</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Top Category</div>
      <div class="report-metric-value metric-value-sm"><?= e($topCategory) ?></div>
      <div class="report-metric-sub"><?= $topCatShare ?>% of total revenue</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Fastest Growing</div>
      <div class="report-metric-value metric-value-sm"><?= e($highestGrowthCat) ?></div>
      <div class="report-metric-sub">
        <?php if ($maxGrowth !== -INF): ?><?= growthBadge($maxGrowth) ?> vs. previous period<?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="report-section-header">
  <span class="report-section-title">Revenue by Category</span>
  <span class="report-section-sub">Share of total revenue for selected period</span>
</div>
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="report-chart-panel" style="height:340px;">
      <div class="report-chart-panel-title">Category Revenue Distribution</div>
      <div class="report-chart-panel-sub">Proportional share of total revenue by product category</div>
      <canvas id="categoryReportChart"></canvas>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="report-chart-panel" style="height:340px;">
      <div class="report-chart-panel-title">Category Revenue Comparison</div>
      <div class="report-chart-panel-sub">Absolute revenue values per category for the period</div>
      <canvas id="categoryBarChart"></canvas>
    </div>
  </div>
</div>

<div class="report-section-header">
  <span class="report-section-title">Category Detailed Breakdown</span>
  <span class="report-section-sub">Including growth vs. comparable prior period (<?= e($prevStart) ?> — <?= e($prevEnd) ?>)</span>
</div>
<div class="report-table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Category</th>
          <th class="text-end">Revenue</th>
          <th>Revenue Share</th>
          <th class="text-end">Units Sold</th>
          <th>Growth vs. Prior</th>
          <th>Top Products</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$pageCategories): ?>
          <tr><td colspan="7" class="empty-state">No data for this period.</td></tr>
        <?php endif; ?>
        <?php foreach ($pageCategories as $i => $c):
          $globalIndex = $meta['offset'] + $i;
          $share    = round((float)$c['revenue'] / $shareBase * 100, 1);
          $rowClass = $globalIndex === 0 ? 'row-top' : '';
          $rankClass= $globalIndex === 0 ? 'gold' : ($globalIndex === 1 ? 'silver' : ($globalIndex === 2 ? 'bronze' : ''));
          $topProds = implode(', ', array_map(fn($p) => $p['item_description'], $c['top_products']));
        ?>
          <tr class="<?= $rowClass ?>">
            <td><span class="rank-col <?= $rankClass ?>"><?= $globalIndex + 1 ?></span></td>
            <td><strong><?= e($c['category_name'] ?? 'Uncategorized') ?></strong></td>
            <td class="text-end num"><strong><?= money((float)$c['revenue']) ?></strong></td>
            <td>
              <div class="share-bar-wrap">
                <div class="share-bar-track"><div class="share-bar-fill" style="width:<?= $share ?>%"></div></div>
                <span class="share-bar-label"><?= $share ?>%</span>
              </div>
            </td>
            <td class="text-end num"><?= number_format((int)$c['units']) ?></td>
            <td><?= growthBadge($c['growth']) ?></td>
            <td class="text-muted cell-compact"><?= e($topProds) ?: '—' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'categories') ?>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script src="<?= BASE_URL ?>/assets/js/export.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const labels = <?= json_encode(array_map(fn($c) => $c['category_name'] ?: 'Uncategorized', $current)) ?>;
  const values = <?= json_encode(array_map('floatval', array_column($current, 'revenue'))) ?>;
  if (labels.length) {
    renderPieChart('categoryReportChart', labels, values);
    renderBarChart('categoryBarChart', labels, values, 'Revenue', false);
  }
});
</script>
<?php if ($isPrint): ?><script>document.addEventListener('DOMContentLoaded', () => window.print());</script><?php endif; ?>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
