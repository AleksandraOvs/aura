<?php

global $wpdb;

$table = $wpdb->prefix . 'supplier_mappings';

echo "Table: {$table}\n\n";

$result = $wpdb->get_row(
    "SHOW CREATE TABLE `{$table}`",
    ARRAY_N
);

if ($result) {
    echo $result[1] . "\n";
} else {
    echo "SQL error: " . $wpdb->last_error . "\n";
}
