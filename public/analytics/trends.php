<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

[$quarterStart, $quarterEnd] = quarterRange(currentQuarter());

$pageTitle = 'Sales Trends';
$activeNav = 'analytics.trends';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Analytics</div>
    <h2 class="page-heading-title">Sales Trends</h2>
    <p class="page-heading-sub">Momentum across weeks, months and quarters.</p>
  </div>
  <div class="segmented-control" role="group" aria-label="Trend granularity">
    <button class="segmented-item active" data-period="weekly" onclick="loadOverallTrend('weekly', this)">Weekly</button>
    <button class="segmented-item" data-period="monthly" onclick="loadOverallTrend('monthly', this)">Monthly</button>
    <button class="segmented-item" data-period="yearly" onclick="loadOverallTrend('yearly', this)">Yearly</button>
  </div>
</div>

<div class="chart-box mb-3" style="height:320px;">
  <h3>Overall Revenue Trend</h3>
  <canvas id="overallTrendChart"></canvas>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="chart-box" style="height:320px;">
      <h3>Branch Comparison — Current Quarter</h3>
      <canvas id="branchCompareChart"></canvas>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="chart-box" style="height:320px;">
      <h3>Category Share — Current Quarter <small class="text-muted fw-normal">(click for details)</small></h3>
      <canvas id="categoryShareChart"></canvas>
    </div>
  </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script src="<?= BASE_URL ?>/assets/js/drilldown.js"></script>
<script>
let overallTrendInstance, categoryShareInstance;
const QUARTER_QUERY = `date_from=<?= urlencode($quarterStart) ?>&date_to=<?= urlencode($quarterEnd) ?>`;

async function loadOverallTrend(period, btn) {
  document.querySelectorAll('[data-period]').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  const data = await fetchJSON(`${BASE_URL}/api/sales_trend.php?period=${period}`);
  if (overallTrendInstance) overallTrendInstance.destroy();
  overallTrendInstance = renderLineChart('overallTrendChart', data.map(d => d.period), [{ label: 'Revenue', data: data.map(d => d.revenue) }], { area: true });
}

async function loadBranchComparison() {
  const branches = await fetchJSON(`${BASE_URL}/api/branch_performance.php?range=quarter`);
  const datasets = [];
  const labelsSet = new Set();
  const perBranchTrend = await Promise.all(branches.slice(0, 5).map(b =>
    fetchJSON(`${BASE_URL}/api/sales_trend.php?period=monthly&branch_id=${b.branch_id}&${QUARTER_QUERY}`)
  ));
  perBranchTrend.forEach((trend, i) => {
    trend.forEach(t => labelsSet.add(t.period));
    datasets.push({ label: branches[i].branch_name, data: trend.map(t => t.revenue) });
  });
  const labels = Array.from(labelsSet).sort();
  renderLineChart('branchCompareChart', labels, datasets);
}

async function loadCategoryShare() {
  const data = await fetchJSON(`${BASE_URL}/api/category_performance.php?range=quarter`);
  if (categoryShareInstance) categoryShareInstance.destroy();
  categoryShareInstance = renderPieChart('categoryShareChart', data.map(d => d.category_name || 'Uncategorized'), data.map(d => d.revenue));
  categoryShareInstance.canvas.onclick = (evt) => {
    const points = categoryShareInstance.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
    if (points.length && data[points[0].index].category_id) {
      openDrilldown('category', data[points[0].index].category_id, data[points[0].index].category_name);
    }
  };
}

document.addEventListener('DOMContentLoaded', () => {
  loadOverallTrend('weekly', document.querySelector('[data-period="weekly"]'));
  loadBranchComparison();
  loadCategoryShare();
});
</script>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
