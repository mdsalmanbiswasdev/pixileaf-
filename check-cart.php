<?php
require "app/config/bootstrap.php";

$pdo = db();

echo "=== CART ITEMS INDEXES ===" . PHP_EOL;

foreach ($pdo->query("SHOW INDEX FROM cart_items") as $row) {
    echo $row["Key_name"] . " | " . $row["Column_name"] . PHP_EOL;
}

echo PHP_EOL . "=== AVAILABLE PRODUCT VARIANTS ===" . PHP_EOL;

foreach ($pdo->query("SELECT id, product_id, name, stock, is_active FROM product_variants ORDER BY product_id, id LIMIT 30") as $row) {
    echo $row["id"] . " | " . $row["product_id"] . " | " . $row["name"] . " | " . $row["stock"] . " | " . $row["is_active"] . PHP_EOL;
}
