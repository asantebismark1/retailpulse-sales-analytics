<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);
$days = (new DateTime($start))->diff(new DateTime($end))->days + 1;
$prevEnd = (new DateTime($start))->modify('-1 day')->format('Y-m-d');
$prevStart = (new DateTime($prevEnd))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

$branches = Branch::all();
$rows = [];
foreach ($branches as $b) {
    $f = ['branch_id' => $b['id'], 'date_from' => $start, 'date_to' => $end];
    $totals = SaleDetail::totals($f);
    $prevTotals = SaleDetail::totals(['branch_id' => $b['id'], 'date_from' => $prevStart, 'date_to' => $prevEnd]);
    $best = SaleDetail::topProductsForBranch((int) $b['id'], 1, ['date_from' => $start, 'date_to' => $end]);
    $worst = SaleDetail::productPerformance($f, 'revenue', 'ASC', 1);
    $rows[] = [
        'branch_name' => $b['branch_name'],
        'revenue' => $totals['revenue'],
        'transactions' => $totals['transactions'],
        'units' => $totals['units'],
        'best' => $best[0]['item_description'] ?? '—',
        'worst' => $worst[0]['item_description'] ?? '—',
        'growth' => percentChange((float) $totals['revenue'], (float) $prevTotals['revenue']),
    ];
}
usort($rows, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
[$pageRows, $meta] = paginateArray($rows, 10);

$pageTitle = 'Branch Analysis';
$activeNav = 'branches.analysis';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Network</div>
    <h2 class="page-heading-title">Branch Analysis</h2>
    <p class="page-heading-sub"><?= e(filterLabel($filter, $year, $month)) ?> · <?= e($start) ?> — <?= e($end) ?></p>
  </div>
</div>

<div class="filters-bar">
  <form method="get" class="row g-2 align-items-end">
    <?php include __DIR__ . '/../../app/includes/period_filter_fields.php'; ?>
    <div class="col-6 col-md-2">
      <button type="submit" class="btn btn-sm btn-accent w-100">Apply</button>
    </div>
  </form>
</div>

<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead><tr><th>Branch</th><th class="text-end">Revenue</th><th class="text-end">Transactions</th><th class="text-end">Units Sold</th><th>Best Product</th><th>Worst Product</th><th>Growth</th></tr></thead>
      <tbody>
        <?php if (!$pageRows): ?><tr><td colspan="7" class="empty-state">No branches yet.</td></tr><?php endif; ?>
        <?php foreach ($pageRows as $r): ?>
          <tr>
            <td><strong><?= e($r['branch_name']) ?></strong></td>
            <td class="text-end num"><strong><?= money((float) $r['revenue']) ?></strong></td>
            <td class="text-end num"><?= number_format((int) $r['transactions']) ?></td>
            <td class="text-end num"><?= number_format((int) $r['units']) ?></td>
            <td class="text-muted"><?= e($r['best']) ?></td>
            <td class="text-muted"><?= e($r['worst']) ?></td>
            <td><?= growthBadge($r['growth']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'branches') ?>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
