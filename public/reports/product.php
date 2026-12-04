<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('view_reports');

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);
$branches = Branch::all();
$branchId = queryValue('branch_id');

$f = ['date_from' => $start, 'date_to' => $end];
if ($branchId) $f['branch_id'] = $branchId;

$totalProducts = SaleDetail::countProducts($f);
$isPrint = isset($_GET['print']);
$meta = paginationMeta($totalProducts, $isPrint ? max(1, $totalProducts) : 20);
$products = SaleDetail::productPerformance($f, 'revenue', 'DESC', $meta['per_page'], $isPrint ? 0 : $meta['offset']);
foreach ($products as &$p) {
    $br = SaleDetail::branchesForProduct($p['item_no'], $f);
    $p['best_branch'] = $br[0]['branch_name'] ?? '—';
}
unset($p);

$top10 = SaleDetail::productPerformance($f, 'revenue', 'DESC', 10);
$filteredTotals = SaleDetail::totals($f);
$totalProductUnits = (int) $filteredTotals['units'];
$totalProductRev   = (float) $filteredTotals['revenue'];
$topProduct        = $top10[0]['item_description'] ?? '—';
$topProductRev     = (float) ($top10[0]['revenue'] ?? 0);
$top10Revenue      = array_sum(array_map('floatval', array_column($top10, 'revenue')));
$shareBase         = $totalProductRev > 0 ? $totalProductRev : 1;

$pageTitle = 'Product Reports';
$activeNav = 'reports.product';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="report-header">
  <div>
    <div class="report-brand d-flex align-items-center gap-2"><?php if ($companyLogo): ?><img src="<?= e($companyLogo) ?>" alt="" style="max-height: 20px;"><?php endif; ?> <?= e($companyName) ?> · Official Business Report</div>
    <h2 class="report-title">Product Performance Report</h2>
    <div class="report-subtitle">
      <span><?= e(filterLabel($filter, $year, $month)) ?></span>
      <span><?= e($start) ?> — <?= e($end) ?></span>
      <span><?= $branchId ? 'Filtered by Branch' : 'All Branches' ?></span>
      <span><?= number_format($totalProducts) ?> SKUs active</span>
      <span>Generated <?= date('d M Y, H:i') ?></span>
    </div>
  </div>
  <div class="report-actions no-print">
    <a class="btn btn-sm btn-outline-secondary" href="export.php?<?= e(http_build_query(array_merge($_GET, ['report' => 'product', 'format' => 'excel']))) ?>">Export Excel</a>
  </div>
</div>

<?php include __DIR__ . '/_report_filters.php'; ?>

<?php if ($totalProducts): ?>
<div class="report-insight-band">
  <strong>Product insights:</strong>
  <?= e($topProduct) ?> is the best-selling product with
  <?= money($topProductRev) ?> in revenue
  (<?= round($topProductRev / $shareBase * 100, 1) ?>% of product revenue).
  A total of <?= number_format($totalProductUnits) ?> units were sold across
  <?= number_format($totalProducts) ?> unique SKUs.
  <?php if ($totalProducts > 10): ?>
    The top 10 products account for
    <?= round($top10Revenue / $shareBase * 100, 1) ?>%
    of total product revenue.
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="report-section-header">
  <span class="report-section-title">Key Product Metrics</span>
</div>
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Unique Products Sold</div>
      <div class="report-metric-value"><?= number_format($totalProducts) ?></div>
      <div class="report-metric-sub">Distinct SKUs with recorded sales</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Total Units Sold</div>
      <div class="report-metric-value"><?= number_format((float)$totalProductUnits) ?></div>
      <div class="report-metric-sub">Across all products and branches</div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="report-metric-card">
      <div class="report-metric-label">Top-Selling Product</div>
      <div class="report-metric-value metric-value-sm"><?= e($topProduct) ?></div>
      <div class="report-metric-sub"><?= money($topProductRev) ?></div>
    </div>
  </div>
</div>

<div class="report-section-header">
  <span class="report-section-title">Top 10 Products by Revenue</span>
  <span class="report-section-sub">Horizontal view for easier product name comparison</span>
</div>
<div class="report-chart-panel mb-4" style="height:380px;">
  <div class="report-chart-panel-title">Top 10 Best-Selling Products</div>
  <div class="report-chart-panel-sub">Remaining <?= max(0, $totalProducts - 10) ?> SKUs are listed in the table below</div>
  <canvas id="productReportChart"></canvas>
</div>

<div class="report-section-header">
  <span class="report-section-title">Full Product Listing</span>
  <span class="report-section-sub">All <?= number_format($totalProducts) ?> active SKUs, sorted by revenue · top 3 highlighted · bottom 3 flagged</span>
</div>
<div class="report-table-wrap">
  <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Item No.</th>
          <th>Product Name</th>
          <th class="text-end">Qty Sold</th>
          <th class="text-end">Revenue</th>
          <th>Revenue Share</th>
          <th class="text-end">Transactions</th>
          <th>Best Branch</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$products): ?>
          <tr><td colspan="8" class="empty-state">No product data for this period.</td></tr>
        <?php endif; ?>
        <?php foreach ($products as $i => $p):
          $globalRank = $meta['offset'] + $i + 1;
          $share      = round((float)$p['revenue'] / $shareBase * 100, 2);
          $isTop      = $globalRank <= 3;
          $isBottom   = $globalRank > $totalProducts - 3 && $totalProducts > 3;
          $rowClass   = $isTop ? 'row-top' : ($isBottom ? 'row-bottom' : '');
          $rankClass  = $globalRank === 1 ? 'gold' : ($globalRank === 2 ? 'silver' : ($globalRank === 3 ? 'bronze' : ''));
        ?>
          <tr class="<?= $rowClass ?>">
            <td><span class="rank-col <?= $rankClass ?>"><?= $globalRank ?></span></td>
            <td class="text-muted cell-compact num"><?= e($p['item_no']) ?></td>
            <td><strong><?= e($p['item_description']) ?></strong></td>
            <td class="text-end num"><?= number_format((int)$p['units']) ?></td>
            <td class="text-end num"><strong><?= money((float)$p['revenue']) ?></strong></td>
            <td>
              <div class="share-bar-wrap">
                <div class="share-bar-track"><div class="share-bar-fill" style="width:<?= min($share * 5, 100) ?>%"></div></div>
                <span class="share-bar-label"><?= $share ?>%</span>
              </div>
            </td>
            <td class="text-end num"><?= number_format((int)$p['transactions']) ?></td>
            <td class="text-muted cell-compact"><?= e($p['best_branch']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'products') ?>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script src="<?= BASE_URL ?>/assets/js/export.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const top10 = <?= json_encode($top10) ?>;
  const labels = top10.map(p => p.item_description);
  const values = top10.map(p => parseFloat(p.revenue));
  if (labels.length) renderBarChart('productReportChart', labels, values, 'Revenue', true);
});
</script>
<?php if ($isPrint): ?><script>document.addEventListener('DOMContentLoaded', () => window.print());</script><?php endif; ?>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
