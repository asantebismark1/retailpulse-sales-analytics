<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$branches = Branch::all();
$currentYear = (int) date('Y');
$currentMonth = (int) date('n');

$selectedYear = resolveFilterYear($_GET['year'] ?? $currentYear);
$selectedMonth = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : $currentMonth;
$filterBranchId = (int) ($_GET['branch_id'] ?? 0);

$monthNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

// Fetch each shop's summary with recurring target, selected month sales, and progress
$shopSummaries = SalesTarget::getShopSummaries($selectedYear, (int) $selectedMonth, $filterBranchId > 0 ? $filterBranchId : null);

// Aggregate summary metrics
$totalMonthlyTarget = 0.0;
$totalMonthActual = 0.0;
$metCount = 0;
$shopsWithTarget = 0;

foreach ($shopSummaries as $s) {
    if ($s['has_target']) {
        $totalMonthlyTarget += (float) $s['monthly_target'];
        $shopsWithTarget++;
        if ($s['status'] === 'Met') {
            $metCount++;
        }
    }
    $totalMonthActual += (float) $s['month_actual'];
}

$overallProgress = $totalMonthlyTarget > 0 ? round(($totalMonthActual / $totalMonthlyTarget) * 100, 1) : 0.0;


$pageTitle = 'Target List';
$activeNav = 'targets.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Targets & Performance</div>
    <h2 class="page-heading-title">Monthly Shop Targets</h2>
    <p class="page-heading-sub">Recurring monthly targets and sales performance for <?= e($monthNames[$selectedMonth]) ?> <?= $selectedYear ?>.</p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <?php if (Auth::can('manage_targets')): ?>
      <a class="btn btn-sm btn-accent" href="<?= BASE_URL ?>/targets/new.php">
        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-1"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
        Set Shop Target
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- Instant Filters Bar (Auto-submits on change, no Apply button required) -->
<div class="filters-bar">
  <form method="get" id="targetFilterForm" class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label" for="filterBranch">Shop / Branch</label>
      <select name="branch_id" id="filterBranch" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">All Shops / Branches</option>
        <?php foreach ($branches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= $filterBranchId === (int) $b['id'] ? 'selected' : '' ?>>
            <?= e($b['branch_name']) ?> <?= $b['branch_code'] ? '(' . e($b['branch_code']) . ')' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-6 col-md-3">
      <label class="form-label" for="filterMonth">Month</label>
      <select name="month" id="filterMonth" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($monthNames as $num => $name): ?>
          <option value="<?= $num ?>" <?= $selectedMonth === $num ? 'selected' : '' ?>><?= $name ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-6 col-md-2">
      <label class="form-label" for="filterYear">Year</label>
      <select name="year" id="filterYear" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php for ($y = $currentYear + 1; $y >= max(2022, $currentYear - 3); $y--): ?>
          <option value="<?= $y ?>" <?= $selectedYear === $y ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </div>

    <?php if ($filterBranchId > 0 || $selectedMonth !== $currentMonth || $selectedYear !== $currentYear): ?>
      <div class="col-12 col-md-3">
        <a href="<?= BASE_URL ?>/targets/list.php" class="btn btn-sm btn-outline-secondary w-100">Reset Filters</a>
      </div>
    <?php endif; ?>
  </form>
</div>

<!-- Clean Streamlined KPI Strip -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="kpi-card">
      <div class="kpi-label">Monthly Target Total</div>
      <div class="kpi-value"><?= money($totalMonthlyTarget) ?></div>
      <div class="small text-muted mt-1"><?= $shopsWithTarget ?> of <?= count($branches) ?> shops configured</div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="kpi-card">
      <div class="kpi-label"><?= e($monthNames[$selectedMonth]) ?> Actual Sales</div>
      <div class="kpi-value <?= $totalMonthActual >= $totalMonthlyTarget && $totalMonthlyTarget > 0 ? 'text-success' : '' ?>">
        <?= money($totalMonthActual) ?>
      </div>
      <div class="small text-muted mt-1">
        <?php $diff = $totalMonthActual - $totalMonthlyTarget; ?>
        Variance: <span class="<?= $diff >= 0 ? 'target-variance-positive' : 'target-variance-negative' ?>"><?= ($diff >= 0 ? '+' : '') . money($diff) ?></span>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="kpi-card">
      <div class="kpi-label"><?= e($monthNames[$selectedMonth]) ?> Overall Progress</div>
      <div class="kpi-value"><?= number_format($overallProgress, 1) ?>%</div>
      <div class="target-progress-track mt-2">
        <div class="target-progress-fill <?= $overallProgress >= 100 ? 'fill-met' : ($overallProgress >= 75 ? 'fill-ontrack' : 'fill-inprogress') ?>" 
             style="width: <?= min(100, max(0, $overallProgress)) ?>%;"></div>
      </div>
    </div>
  </div>
</div>

<!-- Shop Targets Table -->
<div class="table-card mb-4">
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr>
          <th>Shop / Branch</th>
          <th class="text-end">Monthly Target</th>
          <th class="text-end"><?= e($monthNames[$selectedMonth]) ?> Sales</th>
          <th style="min-width: 170px;">Progress</th>
          <th class="text-end">Variance</th>
          <th>Status</th>
          <?php if (Auth::can('manage_targets')): ?>
            <th class="text-end">Actions</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($shopSummaries)): ?>
          <tr><td colspan="7" class="empty-state">No shops found.</td></tr>
        <?php else: ?>
          <?php foreach ($shopSummaries as $s): ?>
            <?php 
              $hasTarget = $s['has_target'];
              $monthlyTarget = (float) $s['monthly_target'];
              $monthActual = (float) $s['month_actual'];
              $percent = (float) $s['progress_percent'];
              $variance = (float) $s['variance'];

              if (!$hasTarget) {
                  $badgeCls = 'badge-secondary';
                  $fillCls = '';
              } elseif ($percent >= 100) {
                  $badgeCls = 'badge-target-met';
                  $fillCls = 'fill-met';
              } elseif ($percent >= 75) {
                  $badgeCls = 'badge-target-ontrack';
                  $fillCls = 'fill-ontrack';
              } elseif ($percent >= 40) {
                  $badgeCls = 'badge-target-inprogress';
                  $fillCls = 'fill-inprogress';
              } else {
                  $badgeCls = 'badge-target-behind';
                  $fillCls = 'fill-behind';
              }
            ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= e($s['branch_name']) ?></div>
                <?php if ($s['branch_code']): ?>
                  <span class="text-muted small num"><?= e($s['branch_code']) ?></span>
                <?php endif; ?>
              </td>
              <td class="text-end num">
                <?php if ($hasTarget): ?>
                  <strong><?= money($monthlyTarget) ?></strong> <span class="text-muted small">/mo</span>
                <?php else: ?>
                  <span class="text-muted small">Not set</span>
                <?php endif; ?>
              </td>
              <td class="text-end num">
                <span class="<?= $hasTarget && $monthActual >= $monthlyTarget ? 'target-variance-positive' : '' ?>">
                  <?= money($monthActual) ?>
                </span>
              </td>
              <td class="target-progress-cell">
                <?php if ($hasTarget): ?>
                  <div class="d-flex align-items-center justify-content-between mb-1">
                    <span class="small fw-semibold"><?= number_format($percent, 1) ?>%</span>
                    <span class="small text-muted"><?= money($monthActual) ?> / <?= money($monthlyTarget) ?></span>
                  </div>
                  <div class="target-progress-track">
                    <div class="target-progress-fill <?= $fillCls ?>" style="width: <?= min(100, max(0, $percent)) ?>%;"></div>
                  </div>
                <?php else: ?>
                  <span class="text-muted small">—</span>
                <?php endif; ?>
              </td>
              <td class="text-end num">
                <?php if ($hasTarget): ?>
                  <span class="<?= $variance >= 0 ? 'target-variance-positive' : 'target-variance-negative' ?>">
                    <?= ($variance >= 0 ? '+' : '') . money($variance) ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted small">—</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($hasTarget): ?>
                  <span class="badge-soft <?= $badgeCls ?>"><?= e($s['status']) ?></span>
                <?php else: ?>
                  <span class="badge-soft text-muted">No Target</span>
                <?php endif; ?>
              </td>
              <?php if (Auth::can('manage_targets')): ?>
                <td class="text-end text-nowrap">
                  <?php if ($hasTarget): ?>
                    <a href="<?= BASE_URL ?>/targets/edit.php?branch_id=<?= (int) $s['branch_id'] ?>" class="btn btn-sm btn-outline-secondary me-1">Edit</a>
                    <form method="post" action="<?= BASE_URL ?>/targets/delete.php" class="d-inline"
                          data-confirm="Remove permanent monthly target for <?= e($s['branch_name']) ?>?"
                          data-confirm-title="Remove target" data-confirm-ok="Remove" data-confirm-variant="danger">
                      <input type="hidden" name="branch_id" value="<?= (int) $s['branch_id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  <?php else: ?>
                    <a href="<?= BASE_URL ?>/targets/new.php?branch_id=<?= (int) $s['branch_id'] ?>" class="btn btn-sm btn-accent">Set Target</a>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Clean, Lightweight Monthly Comparison Chart -->
<?php
  $activeBranchName = 'All Shops (Network Total)';
  foreach ($branches as $b) {
      if ((int) $b['id'] === $filterBranchId) {
          $activeBranchName = $b['branch_name'];
          break;
      }
  }
?>
<div class="target-comparison-panel">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div>
      <h3 class="m-0" style="font-size: 0.95rem; font-weight: 600;">
        Monthly Sales vs Target: <?= e($activeBranchName) ?> (<?= $selectedYear ?>)
      </h3>
      <p class="text-muted small m-0 mt-1">12-month performance comparison for <?= $selectedYear ?> using the top filter selection.</p>
    </div>
  </div>

  <div class="d-flex align-items-center justify-content-between mb-2">
    <div class="small">
      Monthly Goal: <strong id="chartGoalLabel" class="num">—</strong>
    </div>
    <div class="small text-muted" id="chartMetLabel">
      —
    </div>
  </div>

  <div style="position: relative; height: 230px; width: 100%;">
    <canvas id="simpleComparisonChart"></canvas>
  </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/charts.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const activeBranchId = <?= (int) $filterBranchId ?>;
  const activeYear = <?= (int) $selectedYear ?>;
  const goalLabel = document.getElementById('chartGoalLabel');
  const metLabel = document.getElementById('chartMetLabel');
  const currencySymbol = '<?= DEFAULT_CURRENCY_SYMBOL ?>';

  let chartInstance = null;

  async function loadSimpleChart() {
    try {
      const res = await fetch(`${BASE_URL}/api/target_comparison.php?branch_id=${activeBranchId}&year=${activeYear}`);
      const data = await res.json();
      if (!data || !data.months) return;

      const monthlyTarget = Number(data.monthly_target) || 0;
      goalLabel.textContent = monthlyTarget > 0 
        ? `${currencySymbol}${monthlyTarget.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})} / month`
        : 'Not set';

      metLabel.textContent = `${data.met_count} of 12 months target met`;

      const labels = data.months.map(m => m.month_short);
      const actuals = data.months.map(m => m.actual);

      // Color bars based on whether target was met: green if reached/exceeded, soft blue if below
      const barColors = data.months.map(m => {
        if (monthlyTarget > 0 && m.actual >= monthlyTarget) {
          return 'rgba(52, 199, 89, 0.85)'; // Green
        }
        return 'rgba(0, 113, 227, 0.75)'; // Soft blue
      });

      const selectedMonthNum = <?= (int) $selectedMonth ?>;
      const borderColors = data.months.map(m => m.month_num === selectedMonthNum ? '#1d1d1f' : 'transparent');
      const borderWidths = data.months.map(m => m.month_num === selectedMonthNum ? 2 : 0);

      const ctx = document.getElementById('simpleComparisonChart');
      if (!ctx) return;

      if (chartInstance) {
        chartInstance.destroy();
      }

      const datasets = [
        {
          label: 'Sales Revenue',
          data: actuals,
          backgroundColor: barColors,
          borderColor: borderColors,
          borderWidth: borderWidths,
          borderRadius: 4,
          maxBarThickness: 28,
        }
      ];

      // If target is set, add a clean target reference line
      if (monthlyTarget > 0) {
        datasets.push({
          label: 'Monthly Target',
          data: labels.map(() => monthlyTarget),
          type: 'line',
          borderColor: '#FF9500',
          borderWidth: 2,
          borderDash: [5, 5],
          pointRadius: 0,
          fill: false,
        });
      }

      chartInstance = new Chart(ctx, {
        type: 'bar',
        data: { labels, datasets },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: { duration: 250 },
          plugins: {
            legend: {
              display: monthlyTarget > 0,
              position: 'top',
              labels: {
                font: { family: CHART_FONT, size: 11 },
                usePointStyle: true,
                padding: 10,
              }
            },
            tooltip: {
              padding: 10,
              cornerRadius: 8,
              callbacks: {
                label: function(context) {
                  const val = context.parsed.y;
                  const str = `${context.dataset.label}: ${currencySymbol}${val.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
                  if (context.datasetIndex === 0 && monthlyTarget > 0) {
                    const pct = ((val / monthlyTarget) * 100).toFixed(1);
                    return [str, `Progress: ${pct}% (${val >= monthlyTarget ? 'Met' : 'Below Target'})`];
                  }
                  return str;
                }
              }
            }
          },
          scales: {
            x: {
              grid: { display: false },
              ticks: { font: { family: CHART_FONT, size: 11 } }
            },
            y: {
              grid: { color: 'rgba(0, 0, 0, 0.06)' },
              ticks: {
                font: { family: CHART_FONT, size: 10 },
                callback: function(val) {
                  return currencySymbol + (val >= 1000 ? (val / 1000).toFixed(0) + 'k' : val);
                }
              }
            }
          }
        }
      });
    } catch (e) {
      console.error(e);
    }
  }

  loadSimpleChart();
});
</script>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
