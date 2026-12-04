<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('add_sales');

$branches = Branch::all(true);
$categories = Category::all();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $branchId = (int) ($_POST['branch_id'] ?? 0);
    $saleDate = $_POST['sale_date'] ?? date('Y-m-d');
    $items = $_POST['items'] ?? [];

    if (!$branchId) $errors[] = 'Please select a branch.';
    if (!$saleDate) $errors[] = 'Please enter a sale date.';
    $cleanItems = [];
    foreach ($items as $item) {
        if (trim($item['item_no'] ?? '') === '' || trim($item['item_description'] ?? '') === '') continue;
        $cleanItems[] = [
            'item_no' => trim($item['item_no']),
            'item_description' => trim($item['item_description']),
            'category_id' => $item['category_id'] ?: null,
            'quantity' => max(1, (int) $item['quantity']),
            'unit_price' => max(0, (float) $item['unit_price']),
        ];
    }
    if (!$cleanItems) $errors[] = 'Add at least one valid line item.';

    if (!$errors) {
        $saleId = Sale::create([
            'branch_id' => $branchId,
            'sale_date' => $saleDate,
            'created_by' => Auth::user()['id'],
            'items' => $cleanItems,
        ]);
        Auth::log('Add Sale', 'sales', $saleId);
        redirectWith(BASE_URL . '/sales/list.php', 'success', 'Sale recorded successfully.');
    }
}

$pageTitle = 'New Sale';
$activeNav = 'sales.new';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Sales</div>
    <h2 class="page-heading-title">New Sale</h2>
    <p class="page-heading-sub">Record a transaction with one or more line items.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?>
  <div class="flash flash-error"><?= e($err) ?></div>
<?php endforeach; ?>

<form method="post" class="form-card">
  <div class="row g-3 mb-3">
    <div class="col-md-4">
      <label class="form-label">Branch</label>
      <select name="branch_id" class="form-select" required>
        <option value="">Select branch…</option>
        <?php foreach ($branches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= (($_POST['branch_id'] ?? '') == $b['id']) ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Sale Date</label>
      <input type="date" name="sale_date" class="form-control" value="<?= e($_POST['sale_date'] ?? date('Y-m-d')) ?>" required>
    </div>
  </div>

  <hr>
  <h6 class="mb-3">Items</h6>
  <div id="line-items">
    <?php
    $rows = $_POST['items'] ?? [['quantity' => 1]];
    foreach (array_values($rows) as $index => $item):
        include __DIR__ . '/../../app/includes/line_item_row.php';
    endforeach;
    ?>
  </div>
  <button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="addLineItem()">+ Add Item</button>

  <template id="line-item-template">
    <?php $index = '__INDEX__'; $item = []; include __DIR__ . '/../../app/includes/line_item_row.php'; ?>
  </template>

  <div class="d-flex justify-content-between align-items-center border-top pt-3">
    <div>Grand Total: <strong id="grand-total" class="fs-5">₵0.00</strong></div>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>/sales/new.php" class="btn btn-outline-secondary">Clear Form</a>
      <button type="submit" class="btn btn-accent">Save Sale</button>
    </div>
  </div>
</form>

<script src="<?= BASE_URL ?>/assets/js/sales-form.js"></script>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
