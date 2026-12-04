<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$branches = Branch::all();
$branchId = (int) ($_GET['branch_id'] ?? ($branches[0]['id'] ?? 0));
$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);

$totals = $branchId ? SaleDetail::totals(['branch_id' => $branchId, 'date_from' => $start, 'date_to' => $end]) : null;
$selectedBranch = null;
foreach ($branches as $b) { if ((int) $b['id'] === $branchId) { $selectedBranch = $b; break; } }

$pageTitle = 'Branch Analytics';
$activeNav = 'analytics.branch';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Analytics</div>
    <h2 class="page-heading-title"><?= e($selectedBranch['branch_name'] ?? 'Branch Analytics') ?></h2>
    <p class="page-heading-sub"><?= e(filterLabel($filter, $year, $month)) ?> · <?= e($start) ?> — <?= e($end) ?></p>
  </div>
</div>

<div class="filters-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-6 col-md-3">
      <label class="form-label" for="analyticsBranch">Branch</label>
      <select name="branch_id" id="analyticsBranch" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($branches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= $branchId == $b['id'] ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php $periodOptions = analyticsPeriodOptions(); include __DIR__ . '/../../app/includes/period_filter_fields.php'; ?>
    <div class="col-6 col-md-2">
      <button type="submit" class="btn btn-sm btn-accent w-100">Apply</button>
    </div>
  </form>
</div>

<?php if (!$branchId): ?>
  <div class="empty-state">Add a branch first to see analytics.</div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-2"><div class="kpi-card"><div class="kpi-label">Total Sales</div><div class="kpi-value"><?= money((float) $totals['revenue']) ?></div></div></div>
    <div class="col-6 col-md-2"><div class="kpi-card"><div class="kpi-label">Total Units</div><div class="kpi-value"><?= number_format((float) $totals['units']) ?></div></div></div>
    <div class="col-6 col-md-2"><div class="kpi-card"><div class="kpi-label">Transactions</div><div class="kpi-value"><?= number_format((float) $totals['transactions']) ?></div></div></div>
    <div class="col-6 col-md-2"><div class="kpi-card"><div class="kpi-label">Average Sale</div><div class="kpi-value"><?= money((float) $totals['avg_transaction']) ?></div></div></div>
    <div class="col-6 col-md-2"><div class="kpi-card"><div class="kpi-label">Biggest Sale</div><div class="kpi-value"><?= money((float) $totals['highest_sale']) ?></div></div></div>
    <div class="col-6 col-md-2"><div class="kpi-card"><div class="kpi-label">Lowest Sale</div><div class="kpi-value"><?= money((float) $totals['lowest_sale']) ?></div></div></div>
  </div>

  <div class="row g-3">
    <div class="col-lg-6">
      <div class="chart-box" style="height:300px;">
        <h3>Monthly Sales Trend</h3>
        <canvas id="branchTrendChart"></canvas>
      </div>
    </div>
    <div class="col-lg-3">
      <div class="chart-box" style="height:300px;">
        <h3>Product Performance</h3>
        <canvas id="branchProductChart"></canvas>
      </div>
    </div>
    <div class="col-lg-3">
      <div class="chart-box" style="height:300px;">
        <h3>Category Performance</h3>
        <canvas id="branchCategoryChart"></canvas>
      </div>
    </div>
  </div>

  <script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
  <script src="<?= BASE_URL ?>/assets/js/drilldown.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', async () => {
      const trend = await fetchJSON(`${BASE_URL}/api/sales_trend.php?period=monthly&branch_id=<?= $branchId ?>&date_from=<?= e($start) ?>&date_to=<?= e($end) ?>`);
      renderLineChart('branchTrendChart', trend.map(t => t.period), [{ label: 'Revenue', data: trend.map(t => t.revenue) }], { area: true });

      const products = await fetchJSON(`${BASE_URL}/api/product_performance.php?branch_id=<?= $branchId ?>&date_from=<?= e($start) ?>&date_to=<?= e($end) ?>&limit=6`);
      renderBarChart('branchProductChart', products.map(p => p.item_description), products.map(p => p.revenue), 'Revenue', true);

      const cats = await fetchJSON(`${BASE_URL}/api/category_performance.php?branch_id=<?= $branchId ?>&date_from=<?= e($start) ?>&date_to=<?= e($end) ?>`);
      renderPieChart('branchCategoryChart', cats.map(c => c.category_name || 'Uncategorized'), cats.map(c => c.revenue));
    });
  </script>
<?php endif; ?>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
