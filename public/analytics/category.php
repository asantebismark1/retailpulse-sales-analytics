<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$categories = Category::all();
$categoryId = (int) ($_GET['category_id'] ?? ($categories[0]['id'] ?? 0));
$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);

$days = (new DateTime($start))->diff(new DateTime($end))->days + 1;
$prevEnd = (new DateTime($start))->modify('-1 day')->format('Y-m-d');
$prevStart = (new DateTime($prevEnd))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

$totals = $categoryId ? SaleDetail::totals(['category_id' => $categoryId, 'date_from' => $start, 'date_to' => $end]) : null;
$prevTotals = $categoryId ? SaleDetail::totals(['category_id' => $categoryId, 'date_from' => $prevStart, 'date_to' => $prevEnd]) : null;
$growth = $totals ? percentChange((float) $totals['revenue'], (float) ($prevTotals['revenue'] ?? 0)) : null;

$productFilters = ['category_id' => $categoryId, 'date_from' => $start, 'date_to' => $end];
$totalProducts = $categoryId ? SaleDetail::countProducts($productFilters) : 0;
$meta = paginationMeta($totalProducts, 10);
$bestProducts = $categoryId ? SaleDetail::productsForCategory($categoryId, ['date_from' => $start, 'date_to' => $end], $meta['per_page'], $meta['offset']) : [];

$selectedCategory = null;
foreach ($categories as $c) { if ((int) $c['id'] === $categoryId) { $selectedCategory = $c; break; } }

$pageTitle = 'Category Analytics';
$activeNav = 'analytics.category';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Analytics</div>
    <h2 class="page-heading-title"><?= e($selectedCategory['category_name'] ?? 'Category Analytics') ?></h2>
    <p class="page-heading-sub"><?= e(filterLabel($filter, $year, $month)) ?> · <?= e($start) ?> — <?= e($end) ?></p>
  </div>
</div>

<div class="filters-bar">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-6 col-md-3">
      <label class="form-label" for="analyticsCategory">Category</label>
      <select name="category_id" id="analyticsCategory" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= $categoryId == $c['id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php $periodOptions = analyticsPeriodOptions(); include __DIR__ . '/../../app/includes/period_filter_fields.php'; ?>
    <div class="col-6 col-md-2">
      <button type="submit" class="btn btn-sm btn-accent w-100">Apply</button>
    </div>
  </form>
</div>

<?php if (!$categoryId): ?>
  <div class="empty-state">Add a category first to see analytics.</div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-4"><div class="kpi-card"><div class="kpi-label">Revenue</div><div class="kpi-value"><?= money((float) $totals['revenue']) ?></div></div></div>
    <div class="col-6 col-md-4"><div class="kpi-card"><div class="kpi-label">Quantity Sold</div><div class="kpi-value"><?= number_format((float) $totals['units']) ?></div></div></div>
    <div class="col-6 col-md-4"><div class="kpi-card"><div class="kpi-label">Growth Rate</div><div class="kpi-value kpi-value-badge"><?= growthBadge($growth) ?></div></div></div>
  </div>

  <div class="section-title">Best Products in This Category</div>
  <div class="table-card">
    <div class="table-scroll">
      <table class="data-table">
        <thead><tr><th>Item No</th><th>Product</th><th class="text-end">Qty Sold</th><th class="text-end">Revenue</th></tr></thead>
        <tbody>
          <?php if (!$bestProducts): ?><tr><td colspan="4" class="empty-state">No sales for this category yet.</td></tr><?php endif; ?>
          <?php foreach ($bestProducts as $p): ?>
            <tr>
              <td class="num text-muted"><?= e($p['item_no']) ?></td>
              <td><strong><?= e($p['item_description']) ?></strong></td>
              <td class="text-end num"><?= number_format((int) $p['units']) ?></td>
              <td class="text-end num"><strong><?= money((float) $p['revenue']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= renderPagination($meta, 'products') ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
