<?php
require_once __DIR__ . '/../app/includes/auth_check.php';

try { AlertEngine::run(); } catch (Throwable $e) { /* non-fatal */ }

$filter = queryValue('filter', 'q' . currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year);
$f = ['date_from' => $start, 'date_to' => $end];

$kpi          = SalesCalculator::periodWithGrowth($start, $end);
$branchRank   = RankingService::branches($f);
$productRank  = RankingService::products($f);
$categoryRank = RankingService::categories($f);
$trendRows    = SaleDetail::trend('monthly', $f);
$sparkRows    = SaleDetail::trend('weekly', $f);
$alerts       = Alert::all('Unread', 5);
$hasData      = (float) $kpi['current']['transactions'] > 0;

/* ---------- Data for JS ---------- */
$trendLabels = array_map(fn($r) => $r['period'], $trendRows);
$trendVals   = array_map('floatval', array_column($trendRows, 'revenue'));
$branchData  = array_map(fn($b) => ['id' => $b['branch_id'], 'n' => $b['branch_name'], 'v' => (float) $b['revenue']], $branchRank['all']);
$catData     = array_map(fn($c) => ['id' => $c['category_id'], 'n' => $c['category_name'] ?: 'Uncategorized', 'v' => (float) $c['revenue']], $categoryRank['all']);
$prodTop10   = array_map(fn($p) => ['id' => $p['item_no'], 'n' => $p['item_description'], 'v' => (float) $p['revenue']], array_slice($productRank['all'], 0, 10));

/* ---------- Sparkline SVG for the Revenue card ---------- */
function dashSparkline(array $rows): string
{
    $vals = array_map('floatval', array_column($rows, 'revenue'));
    if (count($vals) < 2) {
        return '<svg class="dash-kpi-spark" width="100" height="40" viewBox="0 0 100 40" data-points="[]" aria-hidden="true"></svg>';
    }
    return '<svg class="dash-kpi-spark" width="100" height="40" viewBox="0 0 100 40" data-points="' . e(json_encode($vals)) . '" aria-hidden="true"></svg>';
}

/* ---------- Design overrides (only this page) ---------- */
$bodyClass = 'dashboard-page';
$extraHead = '<link rel="preconnect" href="https://fonts.googleapis.com">'
    . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
    . '<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700&family=Space+Grotesk:wght@300;400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">';
$extraCss = [BASE_URL . '/assets/css/dashboard.css'];
$pageTitle = 'Overview';
$activeNav = 'dashboard';
include __DIR__ . '/../app/includes/header.php';
?>

<header class="dash-masthead">
  <div>
    <p class="dash-eyebrow">Sales intelligence</p>
    <p class="dash-meta"><?= e(filterLabel($filter, $year)) ?> — <?= e($start) ?> to <?= e($end) ?></p>
  </div>
  <div class="dash-masthead-actions">
    <a class="btn btn-accent" href="<?= BASE_URL ?>/sales/new.php">New sale</a>
  </div>
</header>

<form class="dash-filterbar">
  <?php include __DIR__ . '/../app/includes/period_filter_fields.php'; ?>
  <button type="submit" class="btn btn-accent">Apply period</button>
</form>

<?php if ($alerts): ?>
  <div class="dash-alert-strip" role="status">
    <strong class="dash-alert-head">Needs attention</strong>
    <p><?= e($alerts[0]['message']) ?></p>
    <a class="dash-alert-link" href="<?= BASE_URL ?>/alerts/list.php">View all alerts (<?= (int) Alert::unreadCount() ?>)</a>
  </div>
<?php endif; ?>

<?php if (!$hasData): ?>
  <div class="dash-empty" aria-live="polite">
    <p class="dash-empty-text">No sales recorded yet — record a transaction to see revenue and trends.</p>
    <a class="btn btn-accent" href="<?= BASE_URL ?>/sales/new.php">Record first sale</a>
  </div>

<?php else: ?>

<!-- ================= KPI row (separate cards) ================= -->
<div class="dash-kpi-row">
  <div class="dash-card" data-stagger="0">
    <div class="dash-card-head"><span class="dash-card-label">Revenue</span><?= growthBadge($kpi['growth']['revenue']) ?></div>
    <span class="dash-kpi-value" data-to="<?= e((string) $kpi['current']['revenue']) ?>" data-fmt="money">₵0.00</span>
    <span class="dash-kpi-sub">Period total</span>
    <?= dashSparkline($sparkRows) ?>
  </div>
  <div class="dash-card" data-stagger="80">
    <div class="dash-card-head"><span class="dash-card-label">Transactions</span></div>
    <span class="dash-kpi-value" data-to="<?= e((string) $kpi['current']['transactions']) ?>" data-fmt="units">0</span>
    <span class="dash-kpi-sub">Transactions this period</span>
  </div>
  <div class="dash-card" data-stagger="160">
    <div class="dash-card-head"><span class="dash-card-label">Units sold</span></div>
    <span class="dash-kpi-value" data-to="<?= e((string) $kpi['current']['units']) ?>" data-fmt="units">0</span>
    <span class="dash-kpi-sub">Total units sold</span>
  </div>
  <div class="dash-card" data-stagger="240">
    <div class="dash-card-head"><span class="dash-card-label">Average sale</span></div>
    <span class="dash-kpi-value" data-to="<?= e((string) $kpi['current']['avg_transaction']) ?>" data-fmt="money">₵0.00</span>
    <span class="dash-kpi-sub">Whole-transaction average</span>
  </div>
</div>

<!-- ================= Trend ================= -->
<div class="dash-chart-card dash-card-wide">
  <div class="dash-chart-card-head"><h2>Trend — revenue over time</h2><span class="dash-chart-card-sub">Weekly aggregation of recorded sales</span></div>
  <div class="dash-chart-wrap">
    <div class="dash-chart-skeleton" aria-hidden="true"></div>
    <canvas class="dash-chart" id="trendChart" role="img" aria-label="Revenue trend over the period"></canvas>
  </div>
</div>

<!-- ================= Branch + Category ================= -->
<div class="dash-row">
  <div class="dash-chart-card">
    <div class="dash-chart-card-head"><h2>Revenue per branch</h2><span class="dash-chart-card-sub">Click a bar to see it live</span></div>
    <div class="dash-chart-wrap">
      <div class="dash-chart-skeleton" aria-hidden="true"></div>
      <canvas class="dash-chart" id="branchChart" role="img" aria-label="Branch revenue bar chart"></canvas>
    </div>
  </div>
  <div class="dash-chart-card">
    <div class="dash-chart-card-head"><h2>Revenue by category</h2></div>
    <div class="dash-chart-wrap">
      <div class="dash-chart-skeleton" aria-hidden="true"></div>
      <canvas class="dash-chart" id="categoryChart" role="img" aria-label="Category revenue share pie chart"></canvas>
    </div>
  </div>
</div>

<!-- ================= Products ================= -->
<div class="dash-chart-card dash-card-wide">
  <div class="dash-chart-card-head"><h2>Top products by revenue</h2><span class="dash-chart-card-sub">Horizontal bar — click a bar for the product</span></div>
  <div class="dash-chart-wrap">
    <div class="dash-chart-skeleton" aria-hidden="true"></div>
    <canvas class="dash-chart" id="productsChart" role="img" aria-label="Top products by revenue bar chart"></canvas>
  </div>
</div>

<!-- ================= Rankings ================= -->
<div class="dash-chart-card dash-card-wide">
  <div class="dash-chart-card-head"><h2>Rankings</h2><span class="dash-chart-card-sub">Best performer per row</span></div>
  <?php
  $rankRows = array_map(
      function ($bi, $pi, $ci) use ($branchRank, $productRank, $categoryRank) {
          return [
              ['name' => ($branchRank['all'][$bi]['branch_name'] ?? '—'), 'value' => (float)($branchRank['all'][$bi]['revenue'] ?? 0)],
              ['name' => ($productRank['all'][$pi]['item_description'] ?? '—'), 'value' => (float)($productRank['all'][$pi]['revenue'] ?? 0)],
              ['name' => ($categoryRank['all'][$ci]['category_name'] ?? '—'), 'value' => (float)($categoryRank['all'][$ci]['revenue'] ?? 0)],
          ];
      },
      range(0, count($branchRank['all']) - 1),
      range(0, count($productRank['all']) - 1),
      range(0, count($categoryRank['all']) - 1)
  );
  $rankRows = array_slice($rankRows, 0, 10);
  ?>
  <table class="dash-rank-table">
    <thead>
      <tr><th>Branch</th><th class="rval">Revenue</th><th>Product</th><th class="rval">Revenue</th><th>Category</th><th class="rval">Revenue</th></tr>
    </thead>
    <tbody>
      <?php foreach ($rankRows as $r): ?>
        <tr>
          <td class="rname"><?= e($r[0]['name']) ?></td><td class="rval"><?= money($r[0]['value']) ?></td>
          <td class="rname"><?= e($r[1]['name']) ?></td><td class="rval"><?= money($r[1]['value']) ?></td>
          <td class="rname"><?= e($r[2]['name']) ?></td><td class="rval"><?= money($r[2]['value']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php endif; ?>

<script src="<?= BASE_URL ?>/assets/js/dashboard.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const trendLabels = <?= json_encode($trendLabels) ?>;
  const trendVals   = <?= json_encode($trendVals) ?>;
  const branchData  = <?= json_encode($branchData) ?>;
  const catData     = <?= json_encode($catData) ?>;
  const prodTop10   = <?= json_encode($prodTop10) ?>;

  if (trendLabels.length) {
    Dash.lineChart(document.getElementById('trendChart'), trendLabels, trendVals);
  }
  if (branchData.length) {
    const branchChart = Dash.barChart(document.getElementById('branchChart'), branchData.map(d => d.n), branchData.map(d => d.v));
    branchChart.canvas.addEventListener('click', (e) => {
      const idx = branchChart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, true)[0]?.index;
      if (idx !== undefined && branchData[idx]) openDrilldown('branch', branchData[idx].id, branchData[idx].n);
    });
  }
  if (catData.length) Dash.pieChart(document.getElementById('categoryChart'), catData.map(d => d.n), catData.map(d => d.v));
  if (prodTop10.length) {
    const prodChart = Dash.barChart(document.getElementById('productsChart'),
      prodTop10.map(p => p.n),
      prodTop10.map(p => p.v),
      { horizontal: true }
    );
    prodChart.canvas.addEventListener('click', (e) => {
      const idx = prodChart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, true)[0]?.index;
      if (idx !== undefined && prodTop10[idx]) openDrilldown('product', prodTop10[idx].id, prodTop10[idx].n);
    });
  }

  // Minimalist entrance — animated so the page feels alive on load.
  document.querySelectorAll('.dash-chart').forEach((el) => Dash.dashEnter(el));
  document.querySelectorAll('.dash-card').forEach((el) => Dash.dashEnter(el));
});
</script>

<?php include __DIR__ . '/../app/includes/footer.php'; ?>
