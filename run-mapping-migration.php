<?php

update_option('supplier_importer_db_version', '10');

if (class_exists('\Supplier_Importer\Core\Installer')) {
    \Supplier_Importer\Core\Installer::maybe_upgrade();
} else {
    echo "Installer class not loaded\n";
}

global $wpdb;

$table = $wpdb->prefix . 'supplier_mappings';

echo "DB version: " . get_option('supplier_importer_db_version') . PHP_EOL;

$column = $wpdb->get_row(
    $wpdb->prepare(
        "SHOW COLUMNS FROM `{$table}` LIKE %s",
        'is_excluded'
    ),
    ARRAY_A
);

echo "Column: ";
echo $column ? print_r($column, true) : "NOT FOUND\n";

echo "SQL error: " . $wpdb->last_error . PHP_EOL;
