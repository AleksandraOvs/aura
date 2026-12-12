<?php

global $wpdb;

$imports_table = $wpdb->prefix . 'supplier_imports';
$logs_table = $wpdb->prefix . 'supplier_import_logs';

$import = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT *
        FROM {$imports_table}
        WHERE id = %d",
        234
    ),
    ARRAY_A
);

echo "IMPORT STATE:" . PHP_EOL;
echo "DB error: " . ($wpdb->last_error ?: 'none') . PHP_EOL;
echo json_encode($import, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;

$logs = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT *
        FROM {$logs_table}
        WHERE import_id = %d
        ORDER BY id DESC
        LIMIT 15",
        234
    ),
    ARRAY_A
);

echo "LATEST LOGS:" . PHP_EOL;
echo json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
