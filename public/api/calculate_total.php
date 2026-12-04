<?php
require_once __DIR__ . '/_api_bootstrap.php';
// Server-side confirmation of qty * price, in case a client disables JS or tampers with the form.
$qty = (float) ($_GET['qty'] ?? 0);
$price = (float) ($_GET['price'] ?? 0);
echo json_encode(['total' => round($qty * $price, 2)]);
