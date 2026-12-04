<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_targets');

$branches = Branch::all();
$errors = [];
$branchId = (int) ($_POST['branch_id'] ?? $_GET['branch_id'] ?? 0);
$monthlyAmount = (float) ($_POST['monthly_amount'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($branchId <= 0) {
        $errors[] = 'Please select a shop/branch.';
    }

    if ($monthlyAmount <= 0) {
        $errors[] = 'Please enter a valid monthly target amount greater than zero.';
    }

    if (!$errors) {
        SalesTarget::setShopTarget($branchId, $monthlyAmount);
        Auth::log('Set Permanent Shop Target', 'sales_targets', $branchId);

        $branchName = '';
        foreach ($branches as $b) {
            if ((int) $b['id'] === $branchId) {
                $branchName = $b['branch_name'];
                break;
            }
        }

        redirectWith(
            BASE_URL . '/targets/list.php?branch_id=' . $branchId,
            'success',
            sprintf('Permanent monthly target of %s saved for %s.', money($monthlyAmount), e($branchName ?: 'shop'))
        );
    }
}

$pageTitle = 'New Target';
$activeNav = 'targets.new';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Targets & Performance</div>
    <h2 class="page-heading-title">Set Shop Target</h2>
    <p class="page-heading-sub">Assign a permanent monthly sales target to a shop branch. It recurs continuously every month.</p>
  </div>
  <div>
    <a href="<?= BASE_URL ?>/targets/list.php" class="btn btn-sm btn-outline-secondary">View Target List</a>
  </div>
</div>

<?php foreach ($errors as $err): ?>
  <div class="flash flash-error"><?= $err ?></div>
<?php endforeach; ?>

<div class="row justify-content-center">
  <div class="col-lg-6">
    <div class="form-card">
      <form method="post" id="newTargetForm">
        <div class="mb-3">
          <label class="form-label" for="branchSelect">Shop / Branch <span class="text-danger">*</span></label>
          <select name="branch_id" id="branchSelect" class="form-select" required>
            <option value="">— Select a shop from branches —</option>
            <?php foreach ($branches as $b): ?>
              <?php $selected = ($branchId === (int) $b['id']) ? 'selected' : ''; ?>
              <option value="<?= (int) $b['id'] ?>" <?= $selected ?>>
                <?= e($b['branch_name']) ?> <?= $b['branch_code'] ? '(' . e($b['branch_code']) . ')' : '' ?>
                <?= $b['status'] === 'Inactive' ? '[Inactive]' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Choose the shop branch from your existing branches network.</div>
        </div>

        <div class="mb-4">
          <label class="form-label" for="monthlyAmountInput">Monthly Target (<?= DEFAULT_CURRENCY_SYMBOL ?>) <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text"><?= DEFAULT_CURRENCY_SYMBOL ?></span>
            <input type="number" step="0.01" min="1" name="monthly_amount" id="monthlyAmountInput" class="form-control" 
                   placeholder="e.g. 86000.00" value="<?= $monthlyAmount > 0 ? e((string) $monthlyAmount) : '' ?>" required>
          </div>
          <div class="form-text">Monthly revenue goal in <?= DEFAULT_CURRENCY_SYMBOL ?> (e.g. 86,000.00).</div>
        </div>

        <div class="p-3 mb-4 rounded" style="background: var(--color-bg); border: 1px solid var(--color-border);">
          <div class="d-flex align-items-start gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-accent mt-1 flex-shrink-0"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
            <div class="small text-muted">
              <strong>Permanent & Recurring:</strong> This target is permanent and recurs every month irrespective of the year or month. You never have to set it again unless you want to change the amount.
            </div>
          </div>
        </div>

        <div class="d-flex align-items-center justify-content-between pt-2">
          <a href="<?= BASE_URL ?>/targets/list.php" class="btn btn-outline-secondary">Cancel</a>
          <button type="submit" class="btn btn-accent px-4">Save Target</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
