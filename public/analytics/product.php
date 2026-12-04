<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);

$itemNo = queryValue('item_no', '');
if ($itemNo === '') {
    $top = SaleDetail::productPerformance(['date_from' => $start, 'date_to' => $end], 'revenue', 'DESC', 1);
    $itemNo = $top[0]['item_no'] ?? '';
}
$product = $itemNo ? Product::findByItemNo($itemNo) : null;
$totals = $itemNo ? SaleDetail::totals(['item_no' => $itemNo, 'date_from' => $start, 'date_to' => $end]) : null;
$branchRows = $itemNo ? SaleDetail::branchesForProduct($itemNo, ['date_from' => $start, 'date_to' => $end]) : [];

$pageTitle = 'Product Analytics';
$activeNav = 'analytics.product';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Analytics</div>
    <h2 class="page-heading-title"><?= e($product['item_description'] ?? 'Product Analytics') ?></h2>
    <p class="page-heading-sub"><?= e(filterLabel($filter, $year, $month)) ?> · <?= e($start) ?> — <?= e($end) ?><?= $itemNo ? ' · ' . e($itemNo) : '' ?></p>
  </div>
</div>

<div class="filters-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label" for="productItemNo">Item No / Description</label>
      <input type="text" name="item_no" id="productItemNo" list="product-options" class="form-control form-control-sm" value="<?= e($itemNo) ?>" placeholder="Type an item number…">
      <datalist id="product-options">
        <?php foreach (Product::all() as $p): ?>
          <option value="<?= e($p['item_no']) ?>"><?= e($p['item_description']) ?></option>
        <?php endforeach; ?>
      </datalist>
    </div>
    <?php $periodOptions = analyticsPeriodOptions(); include __DIR__ . '/../../app/includes/period_filter_fields.php'; ?>
    <div class="col-6 col-md-2">
      <button type="submit" class="btn btn-sm btn-accent w-100">View</button>
    </div>
  </form>
</div>

<?php if (!$itemNo || !$totals): ?>
  <div class="empty-state">No sales recorded yet — record a sale to see product analytics.</div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Total Quantity Sold</div><div class="kpi-value"><?= number_format((float) $totals['units']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Total Revenue</div><div class="kpi-value"><?= money((float) $totals['revenue']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Transactions</div><div class="kpi-value"><?= number_format((float) $totals['transactions']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Avg Sale</div><div class="kpi-value"><?= money((float) $totals['avg_transaction']) ?></div></div></div>
  </div>

  <div class="row g-3">
    <div class="col-lg-7">
      <div class="chart-box" style="height:300px;">
        <h3>Sales Trend</h3>
        <canvas id="productTrendChart"></canvas>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="chart-box" style="height:300px;">
        <h3>Branch Performance</h3>
        <canvas id="productBranchChart"></canvas>
      </div>
    </div>
  </div>

  <script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', async () => {
      const trend = await fetchJSON(`${BASE_URL}/api/sales_trend.php?period=monthly&date_from=<?= e($start) ?>&date_to=<?= e($end) ?>&item_no=<?= urlencode($itemNo) ?>`);
      renderLineChart('productTrendChart', trend.map(t => t.period), [{ label: 'Revenue', data: trend.map(t => t.revenue) }], { area: true });

      renderBarChart('productBranchChart',
        <?= json_encode(array_column($branchRows, 'branch_name')) ?>,
        <?= json_encode(array_map('floatval', array_column($branchRows, 'revenue'))) ?>
      );
    });
  </script>
<?php endif; ?>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
