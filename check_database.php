<?php
require __DIR__ . '/app/config/bootstrap.php';

$tables = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

if (empty($tables)) {
    echo "Database is empty." . PHP_EOL;
} else {
    echo "Existing tables:" . PHP_EOL;
    foreach ($tables as $table) {
        echo "- " . $table . PHP_EOL;
    }
}
