<?php
/**
 * Expects $index (int|string, may be '__INDEX__' for the JS template) and
 * $item (array|null) with keys item_no, item_description, category_id, quantity, unit_price, total.
 * Expects $categories to already be loaded in the including scope.
 */
$item = $item ?? [];
$qty = $item['quantity'] ?? 1;
$price = $item['unit_price'] ?? '';
$total = isset($qty, $price) && $price !== '' ? number_format(((float) $qty) * ((float) $price), 2) : '';
?>
<div class="row g-2 line-item-row align-items-end">
  <div class="col-md-2">
    <label class="form-label">Item No</label>
    <input type="text" name="items[<?= $index ?>][item_no]" class="form-control line-item-no" list="item-suggestions-<?= $index ?>" value="<?= e($item['item_no'] ?? '') ?>" required>
    <datalist class="item-suggestions" id="item-suggestions-<?= $index ?>"></datalist>
  </div>
  <div class="col-md-3">
    <label class="form-label">Description</label>
    <input type="text" name="items[<?= $index ?>][item_description]" class="form-control" value="<?= e($item['item_description'] ?? '') ?>" required>
  </div>
  <div class="col-md-2">
    <label class="form-label">Category</label>
    <select name="items[<?= $index ?>][category_id]" class="form-select">
      <option value="">—</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= (isset($item['category_id']) && (int) $item['category_id'] === (int) $c['id']) ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-1">
    <label class="form-label">Qty</label>
    <input type="number" name="items[<?= $index ?>][quantity]" class="form-control line-qty" value="<?= e((string) $qty) ?>" min="1" step="1" required>
  </div>
  <div class="col-md-2">
    <label class="form-label">Unit Price</label>
    <input type="number" name="items[<?= $index ?>][unit_price]" class="form-control line-price" value="<?= e((string) $price) ?>" min="0" step="0.01" required>
  </div>
  <div class="col-md-1">
    <label class="form-label">Total</label>
    <input type="text" class="form-control line-total" value="<?= e($total) ?>" readonly>
  </div>
  <div class="col-md-1">
    <label class="form-label">&nbsp;</label>
    <button type="button" class="btn btn-outline-danger btn-sm w-100" onclick="removeLineItem(this)" aria-label="Remove line item">Remove</button>
  </div>
</div>
