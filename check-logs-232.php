<?php
global $wpdb;

$table = $wpdb->prefix . 'supplier_import_logs';

echo "TABLE: {$table}" . PHP_EOL;

$columns = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`", 0);
echo "COLUMNS: " . implode(', ', $columns) . PHP_EOL;

if (in_array('import_id', $columns, true)) {
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE import_id = %d ORDER BY id DESC LIMIT 30",
            232
        ),
        ARRAY_A
    );

    print_r($rows);
} else {
    echo "Column import_id not found." . PHP_EOL;
}
