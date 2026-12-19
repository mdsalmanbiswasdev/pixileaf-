<?php
require __DIR__ . '/app/config/bootstrap.php';

$sql = "
SELECT p.id, p.name, COUNT(pi.id) AS image_count
FROM products p
LEFT JOIN product_images pi ON pi.product_id = p.id
GROUP BY p.id, p.name
ORDER BY p.id
";

foreach (db()->query($sql) as $row) {
    echo $row['id'] . ' | ' . $row['name'] . ' | Images: ' . $row['image_count'] . PHP_EOL;
}
