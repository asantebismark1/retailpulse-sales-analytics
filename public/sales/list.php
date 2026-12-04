<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$branches = Branch::all();
$categories = Category::all();

$filter = queryValue('filter', 'all');
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');

$filters = [];
if (!empty(queryValue('branch_id'))) $filters['branch_id'] = queryValue('branch_id');
if (!empty(queryValue('category_id'))) $filters['category_id'] = queryValue('category_id');
if (!empty(queryValue('item_no'))) $filters['item_no'] = queryValue('item_no');
if (!empty(queryValue('description'))) $filters['description'] = queryValue('description');
if (!empty(queryValue('date'))) $filters['date'] = queryValue('date');
if (!empty(queryValue('q'))) $filters['keyword'] = queryValue('q');

// If month was explicitly passed without a filter parameter, activate month filter
if (!isset($_GET['filter']) && !empty($month)) {
    $filter = 'month';
}

if ($filter !== 'all') {
    [$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);
    $filters['date_from'] = $start;
    $filters['date_to']   = $end;
} else {
    // Legacy direct date links remain supported only if no period filter is explicitly set.
    if (!isset($_GET['filter']) || $_GET['filter'] === 'all') {
        if (!empty(queryValue('date_from'))) $filters['date_from'] = queryValue('date_from');
        if (!empty(queryValue('date_to')))   $filters['date_to']   = queryValue('date_to');
    }
}

$periodOptions = ['all' => 'All dates', 'month' => 'Month'] + periodOptions();

$isExport = in_array(queryValue('export'), ['csv', 'excel'], true);
$totalRows = SaleDetail::countSearch($filters);
$meta = paginationMeta($totalRows, 25);
$rows = SaleDetail::search($filters, $isExport ? max(1, $totalRows) : $meta['per_page'], $isExport ? 0 : $meta['offset']);

// Export Data (spec §5 Functions) — always exports the full filtered result set, not just the current page.
if ($isExport) {
    $headers = ['Date', 'Branch', 'Item No', 'Description', 'Category', 'Qty', 'Price', 'Total'];
    $exportRows = array_map(fn($r) => [
        $r['sale_date'], $r['branch_name'], $r['item_no'], $r['item_description'],
        $r['category_name'] ?? 'Uncategorized', $r['quantity'], $r['unit_price'], $r['total'],
    ], $rows);
    if (queryValue('export') === 'csv') {
        ExportService::csv($exportRows, $headers, 'sales_list_' . date('Ymd'));
    } else {
        ExportService::excel($exportRows, $headers, 'sales_list_' . date('Ymd'), 'Sales List');
    }
}

$pageTitle = 'Sales List';
$activeNav = 'sales.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Transactions</div>
    <h2 class="page-heading-title">Sales Line Items</h2>
    <p class="page-heading-sub">Every recorded product line, filterable by period, branch and category.</p>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-secondary" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'excel']))) ?>">Export Excel</a>
    <a class="btn btn-sm btn-accent" href="<?= BASE_URL ?>/sales/new.php">New Sale</a>
  </div>
</div>

<div class="filters-bar">
  <form method="get" class="row g-2 align-items-end">
    <?php include __DIR__ . '/../../app/includes/period_filter_fields.php'; ?>
    <div class="col-6 col-md-2">
      <label class="form-label" for="salesBranch">Branch</label>
      <select name="branch_id" id="salesBranch" class="form-select form-select-sm">
        <option value="">All branches</option>
        <?php foreach ($branches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= ((queryValue('branch_id') ?? '') == $b['id']) ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="salesCategory">Category</label>
      <select name="category_id" id="salesCategory" class="form-select form-select-sm">
        <option value="">All categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= ((queryValue('category_id') ?? '') == $c['id']) ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label" for="salesItemNo">Item No</label>
      <input type="text" name="item_no" id="salesItemNo" class="form-control form-control-sm" value="<?= e(queryValue('item_no') ?? '') ?>" placeholder="e.g. RF-102">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label" for="salesSearch">Search</label>
      <input type="text" name="q" id="salesSearch" class="form-control form-control-sm" placeholder="Description or item no" value="<?= e(queryValue('q') ?? '') ?>">
    </div>
    <div class="col-6 col-md-2 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-accent flex-grow-1">Filter</button>
      <a href="<?= BASE_URL ?>/sales/list.php" class="btn btn-sm btn-outline-secondary">Reset</a>
    </div>
  </form>
</div>

<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead>
        <tr><th>Date</th><th>Branch</th><th>Item No</th><th>Description</th><th>Category</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Total</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="9" class="empty-state">No sales match these filters.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="num"><?= e($r['sale_date']) ?></td>
            <td><?= e($r['branch_name']) ?></td>
            <td class="num text-muted"><?= e($r['item_no']) ?></td>
            <td><strong><?= e($r['item_description']) ?></strong></td>
            <td><?= e($r['category_name'] ?? 'Uncategorized') ?></td>
            <td class="text-end num"><?= (int) $r['quantity'] ?></td>
            <td class="text-end num"><?= money((float) $r['unit_price']) ?></td>
            <td class="text-end num"><strong><?= money((float) $r['total']) ?></strong></td>
            <td class="text-end no-print">
              <a href="<?= BASE_URL ?>/sales/view.php?id=<?= (int) $r['sale_id'] ?>" class="btn btn-sm btn-outline-secondary">View</a>
              <?php if (Auth::can('edit_sales')): ?>
                <a href="<?= BASE_URL ?>/sales/edit.php?id=<?= (int) $r['sale_id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
              <?php endif; ?>
              <?php if (Auth::can('delete_sales')): ?>
                <form method="post" action="<?= BASE_URL ?>/sales/delete.php" class="d-inline" data-confirm="Delete this entire sale transaction?" data-confirm-title="Delete sale" data-confirm-ok="Delete" data-confirm-variant="danger">
                  <input type="hidden" name="id" value="<?= (int) $r['sale_id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'line items') ?>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
