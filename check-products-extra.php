<?php
require __DIR__ . '/app/config/bootstrap.php';

foreach (['product_images', 'inventory_movements'] as $table) {
    echo PHP_EOL . "===== $table =====" . PHP_EOL;
    foreach (db()->query("DESCRIBE $table") as $row) {
        echo $row['Field'] . ' | ' . $row['Type'] . ' | ' . $row['Null'] . PHP_EOL;
    }
}
