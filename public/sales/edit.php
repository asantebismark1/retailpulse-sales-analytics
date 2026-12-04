<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('edit_sales');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$sale = Sale::find($id);
if (!$sale) {
    redirectWith(BASE_URL . '/sales/list.php', 'error', 'Sale not found.');
}

$branches = Branch::all(true);
$categories = Category::all();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $branchId = (int) ($_POST['branch_id'] ?? 0);
    $saleDate = $_POST['sale_date'] ?? $sale['sale_date'];
    $items = $_POST['items'] ?? [];

    if (!$branchId) $errors[] = 'Please select a branch.';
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
        Sale::update($id, [
            'branch_id' => $branchId,
            'sale_date' => $saleDate,
            'items' => $cleanItems,
        ]);
        Auth::log('Edit Sale', 'sales', $id);
        redirectWith(BASE_URL . '/sales/view.php?id=' . $id, 'success', 'Sale updated successfully.');
    }
    // keep posted values on validation error
    $sale['branch_id'] = $branchId;
    $sale['sale_date'] = $saleDate;
    $sale['items'] = array_values($items);
}

$pageTitle = 'Edit Sale ' . $sale['transaction_no'];
$activeNav = 'sales.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Sales</div>
    <h2 class="page-heading-title">Edit Sale</h2>
    <p class="page-heading-sub"><?= e($sale['transaction_no']) ?> · <?= e($sale['branch_name'] ?? '') ?></p>
  </div>
</div>

<?php foreach ($errors as $err): ?>
  <div class="flash flash-error"><?= e($err) ?></div>
<?php endforeach; ?>

<form method="post" class="form-card">
  <input type="hidden" name="id" value="<?= (int) $id ?>">
  <div class="row g-3 mb-3">
    <div class="col-md-4">
      <label class="form-label">Branch</label>
      <select name="branch_id" class="form-select" required>
        <?php foreach ($branches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= ($sale['branch_id'] == $b['id']) ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Sale Date</label>
      <input type="date" name="sale_date" class="form-control" value="<?= e($sale['sale_date']) ?>" required>
    </div>
  </div>

  <hr>
  <h6 class="mb-3">Items</h6>
  <div id="line-items">
    <?php foreach (array_values($sale['items']) as $index => $item): include __DIR__ . '/../../app/includes/line_item_row.php'; endforeach; ?>
  </div>
  <button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="addLineItem()">+ Add Item</button>

  <template id="line-item-template">
    <?php $index = '__INDEX__'; $item = []; include __DIR__ . '/../../app/includes/line_item_row.php'; ?>
  </template>

  <div class="d-flex justify-content-between align-items-center border-top pt-3">
    <div>Grand Total: <strong id="grand-total" class="fs-5">₵0.00</strong></div>
    <div class="d-flex gap-2">
      <a href="<?= BASE_URL ?>/sales/view.php?id=<?= (int) $id ?>" class="btn btn-outline-secondary">Cancel</a>
      <button type="submit" class="btn btn-accent">Save Changes</button>
    </div>
  </div>
</form>

<script src="<?= BASE_URL ?>/assets/js/sales-form.js"></script>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
