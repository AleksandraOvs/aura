<?php
global $wpdb;

$hook = 'supplier_importer_process_feed_batch';
$cron = _get_cron_array();
$found = false;

echo "=== CRON EVENTS ===" . PHP_EOL;

foreach ($cron as $timestamp => $hooks) {
    if (empty($hooks[$hook])) {
        continue;
    }

    foreach ($hooks[$hook] as $event) {
        echo 'TIME: ' . date('Y-m-d H:i:s', $timestamp) . PHP_EOL;
        echo 'ARGS: ' . json_encode($event['args']) . PHP_EOL;
        $found = true;
    }
}

if (!$found) {
    echo "NO CRON EVENTS FOUND" . PHP_EOL;
}

echo PHP_EOL . "=== IMPORT 232 ===" . PHP_EOL;

$table = $wpdb->prefix . 'supplier_imports';
$row = $wpdb->get_row(
    "SELECT * FROM `{$table}` WHERE id = 232",
    ARRAY_A
);

print_r($row);
