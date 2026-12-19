<?php
require __DIR__ . '/app/config/bootstrap.php';

$rows = db()->query('DESCRIBE products')->fetchAll();

foreach ($rows as $row) {
    echo $row['Field'] . ' | ';
    echo $row['Type'] . ' | ';
    echo $row['Null'] . ' | ';
    echo $row['Key'] . PHP_EOL;
}
