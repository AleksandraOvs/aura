<?php

global $wpdb;

$table = $wpdb->prefix . 'supplier_imports';

echo "TABLE: {$table}" . PHP_EOL;

$row = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT id, status, phase, processed, `cursor`
         FROM {$table}
         WHERE id = %d",
        238
    ),
    ARRAY_A
);

echo "ROW:" . PHP_EOL;
var_export($row);

echo PHP_EOL . "DB ERROR:" . PHP_EOL;
var_export($wpdb->last_error);

echo PHP_EOL;
