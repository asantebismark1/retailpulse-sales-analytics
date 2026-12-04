<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

$id = (int) ($_GET['id'] ?? 0);
$sale = Sale::find($id);
if (!$sale) { die('Sale not found.'); }
$company = CompanySetting::get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Receipt <?= e($sale['transaction_no']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #19161E;
    --muted: #6D6877;
    --line: #E5E2E9;
    --brand: #6E1B80;
  }
  * { box-sizing: border-box; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Helvetica Neue", Arial, sans-serif;
    color: var(--ink);
    max-width: 660px;
    margin: 2.5rem auto;
    padding: 0 1.25rem;
    font-size: 0.9rem;
    line-height: 1.5;
  }
  .receipt-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid var(--ink);
  }
  .brand {
    display: flex;
    align-items: center;
    gap: 0.65rem;
  }
  .brand img {
    width: 40px;
    height: 40px;
    object-fit: contain;
  }
  h1 { font-size: 1.15rem; margin: 0; letter-spacing: -0.01em; }
  .eyebrow {
    font-family: "SF Mono", Menlo, Monaco, Consolas, monospace;
    font-size: 0.6rem;
    text-transform: uppercase;
    letter-spacing: 0.14em;
    color: var(--brand);
    margin-bottom: 0.1rem;
  }
  .muted { color: var(--muted); font-size: 0.78rem; }
  .meta { text-align: right; }
  .meta strong { display: block; font-family: 'Fira Code', monospace; font-size: 0.82rem; }
  table { width: 100%; border-collapse: collapse; margin-top: 1.35rem; }
  th, td { text-align: left; padding: 0.55rem 0.4rem; border-bottom: 1px solid var(--line); font-size: 0.84rem; }
  th {
    font-family: "SF Mono", Menlo, Monaco, Consolas, monospace;
    text-transform: uppercase;
    font-size: 0.6rem;
    letter-spacing: 0.08em;
    color: var(--muted);
    font-weight: 500;
  }
  td.num, th.num { text-align: right; font-family: 'Fira Code', monospace; font-variant-numeric: tabular-nums; }
  .totals {
    display: flex;
    justify-content: flex-end;
    margin-top: 1rem;
    padding-top: 0.8rem;
    border-top: 2px solid var(--ink);
  }
  .totals-inner { text-align: right; }
  .totals .label {
    font-family: "SF Mono", Menlo, Monaco, Consolas, monospace;
    font-size: 0.62rem;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: var(--muted);
  }
  .totals .amount {
    font-family: "SF Mono", Menlo, Monaco, Consolas, monospace;
    font-size: 1.25rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
  }
  .receipt-foot {
    margin-top: 1.6rem;
    padding-top: 0.8rem;
    border-top: 1px solid var(--line);
    text-align: center;
    color: var(--muted);
    font-size: 0.72rem;
  }
  .no-print { margin-top: 1.5rem; text-align: center; }
  .no-print button {
    font-family: inherit;
    font-size: 0.82rem;
    padding: 0.45rem 1.1rem;
    border: 1px solid var(--brand);
    border-radius: 6px;
    background: var(--brand);
    color: #fff;
    cursor: pointer;
  }
  @media print {
    body { margin: 0; padding: 0; max-width: none; }
    .no-print { display: none; }
    th, td { padding: 0.4rem 0.3rem; }
  }
</style>
</head>
<body onload="window.print()">
  <div class="receipt-head">
    <div class="brand">
      <?php if (!empty($company['logo'])): ?><img src="<?= e(BASE_URL . '/' . $company['logo']) ?>" alt=""><?php endif; ?>
      <div>
        <div class="eyebrow">Sales Receipt</div>
        <h1><?= e($company['company_name'] ?? APP_NAME) ?></h1>
        <?php if (!empty($company['address'])): ?><div class="muted"><?= e($company['address']) ?></div><?php endif; ?>
      </div>
    </div>
    <div class="meta">
      <span class="eyebrow">Transaction</span>
      <strong><?= e($sale['transaction_no']) ?></strong>
      <div class="muted"><?= e($sale['sale_date']) ?></div>
      <div class="muted"><?= e($sale['branch_name']) ?></div>
    </div>
  </div>

  <table>
    <thead><tr><th>Item No</th><th>Description</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Total</th></tr></thead>
    <tbody>
      <?php foreach ($sale['items'] as $item): ?>
        <tr>
          <td class="num"><?= e($item['item_no']) ?></td>
          <td><?= e($item['item_description']) ?></td>
          <td class="num"><?= (int) $item['quantity'] ?></td>
          <td class="num"><?= money((float) $item['unit_price']) ?></td>
          <td class="num"><?= money((float) $item['total']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="totals">
    <div class="totals-inner">
      <div class="label">Grand total · <?= (int) $sale['total_quantity'] ?> unit<?= (int) $sale['total_quantity'] === 1 ? '' : 's' ?></div>
      <div class="amount"><?= money((float) $sale['total_amount']) ?></div>
    </div>
  </div>

  <div class="receipt-foot">
    <?php if (!empty($company['phone'])): ?><?= e($company['phone']) ?> · <?php endif; ?>
    <?php if (!empty($company['email'])): ?><?= e($company['email']) ?> · <?php endif; ?>
    Generated <?= date('d M Y, H:i') ?>
  </div>

  <div class="no-print"><button onclick="window.print()">Print receipt</button></div>
</body>
</html>
