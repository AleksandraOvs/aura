<?php

global $wpdb;

$table = $wpdb->prefix . 'supplier_imports';

$row = $wpdb->get_row(
    "SELECT id, status, phase, total, processed, cursor, staging_file
     FROM {$table}
     WHERE id = 238",
    ARRAY_A
);

print_r($row);

echo PHP_EOL . 'CRON DISABLED: ';
var_export(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON);

echo PHP_EOL . 'ALTERNATE CRON: ';
var_export(defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON);
