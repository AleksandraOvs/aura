<?php
global $wpdb;

$table = $wpdb->prefix . 'supplier_imports';

echo "TABLE: " . $table . PHP_EOL;
echo "EXISTS: " . ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) ? "YES" : "NO") . PHP_EOL;
echo "COUNT: " . $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`") . PHP_EOL;

$rows = $wpdb->get_results("SELECT id, supplier, status, total, processed, created, updated, skipped, errors FROM `{$table}` ORDER BY id DESC LIMIT 10", ARRAY_A);
print_r($rows);
