<?php

$hook = 'supplier_importer_process_feed_batch';

echo 'WP-CRON: ';
var_export(wp_doing_cron());

echo PHP_EOL;

echo 'Worker callback registered: ';
var_export(
    has_action($hook) !== false
);

echo PHP_EOL;

echo 'Callbacks: ';
print_r(
    $GLOBALS['wp_filter'][$hook] ?? 'NOT REGISTERED'
);
