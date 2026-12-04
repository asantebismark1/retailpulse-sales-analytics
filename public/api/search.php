<?php
require_once __DIR__ . '/_api_bootstrap.php';

$type = queryValue('type', 'sales');
$term = trim(queryValue('q', ''));
if ($term === '') { echo json_encode([]); exit; }

if ($type === 'product') {
    echo json_encode(Product::search($term));
} elseif ($type === 'category') {
    echo json_encode(Category::search($term));
} else {
    echo json_encode(SaleDetail::search(['keyword' => $term], 50));
}
