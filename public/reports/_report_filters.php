<?php
/** Expects $filter, $start, $end, $branches, $branchId already set by the including page. */
$year = $year ?? resolveFilterYear(queryValue('year'));
$month = $month ?? queryValue('month');
?>
<div class="filters-bar no-print">
  <form method="get" class="row g-2 align-items-end">
    <?php if (isset($granularity)): ?>
      <input type="hidden" name="granularity" value="<?= e($granularity) ?>">
    <?php endif; ?>
    <?php include __DIR__ . '/../../app/includes/period_filter_fields.php'; ?>
    <?php if (isset($branches)): ?>
      <div class="col-6 col-md-3">
        <label class="form-label" for="reportBranch">Branch</label>
        <select name="branch_id" id="reportBranch" class="form-select form-select-sm" onchange="this.form.submit()">
          <option value="">All Branches</option>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int) $b['id'] ?>" <?= (($branchId ?? '') == $b['id']) ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-6 col-md-2">
      <button type="submit" class="btn btn-sm btn-accent w-100">Apply</button>
    </div>
  </form>
</div>
