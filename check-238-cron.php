<?php

global $wpdb;

echo "=== IMPORT SESSION ===" . PHP_EOL;

$table = $wpdb->prefix . 'supplier_imports';

$row = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT *
         FROM {$table}
         WHERE id = %d",
        238
    ),
    ARRAY_A
);

print_r($row);

echo PHP_EOL . "=== CRON EVENTS ===" . PHP_EOL;

$cron = _get_cron_array();
$hook = 'supplier_importer_process_feed_batch';
$found = false;

foreach ($cron as $timestamp => $events) {
    if (!isset($events[$hook])) {
        continue;
    }

    foreach ($events[$hook] as $event) {
        if (
            isset($event['args'][0])
            && (int) $event['args'][0] === 238
        ) {
            $found = true;

            echo 'Timestamp: ' . $timestamp . PHP_EOL;
            echo 'Date: ' . wp_date('Y-m-d H:i:s', $timestamp) . PHP_EOL;
            echo 'Args: ';
            print_r($event['args']);
        }
    }
}

if (!$found) {
    echo "EVENT FOR IMPORT 238 NOT FOUND" . PHP_EOL;
}

echo PHP_EOL . "=== CURRENT TIME ===" . PHP_EOL;
echo wp_date('Y-m-d H:i:s') . PHP_EOL;
