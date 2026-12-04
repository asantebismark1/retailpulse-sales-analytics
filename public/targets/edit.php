<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_targets');

$branches = Branch::all();
$errors = [];

$branchId = (int) ($_GET['branch_id'] ?? $_POST['branch_id'] ?? 0);

if ($branchId <= 0 && isset($_GET['id'])) {
    $row = SalesTarget::find((int) $_GET['id']);
    if ($row) {
        $branchId = (int) $row['branch_id'];
    }
}

$target = SalesTarget::getShopTarget($branchId);

if (!$target) {
    redirectWith(BASE_URL . '/targets/list.php', 'error', 'Target configuration not found for this shop.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $monthlyAmount = (float) ($_POST['monthly_amount'] ?? 0);

    if ($monthlyAmount <= 0) {
        $errors[] = 'Target amount must be greater than zero.';
    }

    if (!$errors) {
        SalesTarget::setShopTarget($branchId, $monthlyAmount);
        Auth::log('Edit Shop Target', 'sales_targets', $branchId);
        redirectWith(
            BASE_URL . '/targets/list.php?branch_id=' . $branchId,
            'success',
            sprintf('Permanent monthly target for %s updated to %s.', e($target['branch_name']), money($monthlyAmount))
        );
    }
    $target['target_amount'] = $monthlyAmount;
}

$pageTitle = 'Edit Target';
$activeNav = 'targets.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Targets & Performance</div>
    <h2 class="page-heading-title">Edit Shop Target</h2>
    <p class="page-heading-sub">Update the permanent recurring monthly target for <?= e($target['branch_name']) ?>.</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/targets/list.php" class="btn btn-sm btn-outline-secondary">Back to Target List</a>
  </div>
</div>

<?php foreach ($errors as $err): ?>
  <div class="flash flash-error"><?= $err ?></div>
<?php endforeach; ?>

<div class="row justify-content-center">
  <div class="col-lg-6">
    <div class="form-card mb-4">
      <form method="post" id="editTargetForm">
        <input type="hidden" name="branch_id" value="<?= $branchId ?>">

        <div class="mb-3">
          <label class="form-label">Shop / Branch</label>
          <input type="text" class="form-control" value="<?= e($target['branch_name']) ?> <?= $target['branch_code'] ? '(' . e($target['branch_code']) . ')' : '' ?>" disabled readonly>
          <div class="form-text">Assigned shop branch.</div>
        </div>

        <div class="mb-4">
          <label class="form-label" for="amountInput">Monthly Target (<?= DEFAULT_CURRENCY_SYMBOL ?>) <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text"><?= DEFAULT_CURRENCY_SYMBOL ?></span>
            <input type="number" step="0.01" min="1" name="monthly_amount" id="amountInput" class="form-control" 
                   value="<?= e((string) $target['target_amount']) ?>" required>
          </div>
          <div class="form-text">Permanent recurring monthly revenue goal in <?= DEFAULT_CURRENCY_SYMBOL ?>.</div>
        </div>

        <div class="p-3 mb-4 rounded" style="background: var(--color-bg); border: 1px solid var(--color-border);">
          <div class="small text-muted">
            This target applies permanently to every month. Changing this will update the recurring goal for this shop.
          </div>
        </div>

        <div class="d-flex align-items-center justify-content-between pt-2">
          <a href="<?= BASE_URL ?>/targets/list.php" class="btn btn-outline-secondary">Cancel</a>
          <button type="submit" class="btn btn-accent px-4">Update Target</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
