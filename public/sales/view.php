<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$id = (int) ($_GET['id'] ?? 0);
$sale = Sale::find($id);
if (!$sale) {
    redirectWith(BASE_URL . '/sales/list.php', 'error', 'Sale not found.');
}

$pageTitle = 'Sale ' . $sale['transaction_no'];
$activeNav = 'sales.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Transaction</div>
    <h2 class="page-heading-title"><?= e($sale['transaction_no']) ?></h2>
    <p class="page-heading-sub"><?= e($sale['branch_name']) ?> · <?= e($sale['sale_date']) ?> · <?= (int) $sale['total_quantity'] ?> unit<?= (int) $sale['total_quantity'] === 1 ? '' : 's' ?></p>
  </div>
  <div class="d-flex gap-2 no-print">
    <a href="<?= BASE_URL ?>/sales/print.php?id=<?= (int) $sale['id'] ?>" class="btn btn-sm btn-outline-secondary" target="_blank">Print</a>
    <?php if (Auth::can('edit_sales')): ?>
      <a href="<?= BASE_URL ?>/sales/edit.php?id=<?= (int) $sale['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/sales/list.php" class="btn btn-sm btn-outline-secondary">Back to list</a>
  </div>
</div>

<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead><tr><th>Item No</th><th>Description</th><th>Category</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Total</th></tr></thead>
      <tbody>
        <?php foreach ($sale['items'] as $item): ?>
          <tr>
            <td class="num text-muted"><?= e($item['item_no']) ?></td>
            <td><strong><?= e($item['item_description']) ?></strong></td>
            <td><?= e($item['category_name'] ?? 'Uncategorized') ?></td>
            <td class="text-end num"><?= (int) $item['quantity'] ?></td>
            <td class="text-end num"><?= money((float) $item['unit_price']) ?></td>
            <td class="text-end num"><strong><?= money((float) $item['total']) ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="list-footer list-footer-total justify-content-between">
    <div class="list-count">Showing all <strong><?= count($sale['items']) ?></strong> line items</div>
    <div class="text-end">
      <div class="list-count">Total quantity <strong><?= (int) $sale['total_quantity'] ?></strong></div>
      <div class="fs-5 mt-1"><strong>Grand total <?= money((float) $sale['total_amount']) ?></strong></div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
