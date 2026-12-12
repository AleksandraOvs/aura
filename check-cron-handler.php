<?php
$hook = 'supplier_importer_process_feed_batch';

echo "=== HANDLER REGISTRATION ===" . PHP_EOL;
echo "has_action: ";
var_dump(has_action($hook));

echo PHP_EOL . "=== WORKER CLASS ===" . PHP_EOL;
$class = 'Supplier_Importer\\Suppliers\\Yml_Feed_Cron_Worker';
echo "class_exists: ";
var_dump(class_exists($class));

echo PHP_EOL . "=== REGISTERED CALLBACKS ===" . PHP_EOL;

global $wp_filter;

if (isset($wp_filter[$hook])) {
    foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
        foreach ($callbacks as $callback) {
            $fn = $callback['function'];

            if (is_array($fn)) {
                $name = (is_object($fn[0]) ? get_class($fn[0]) : $fn[0]) . '::' . $fn[1];
            } elseif (is_string($fn)) {
                $name = $fn;
            } else {
                $name = gettype($fn);
            }

            echo "Priority: {$priority}; Callback: {$name}" . PHP_EOL;
        }
    }
} else {
    echo "NO CALLBACKS REGISTERED" . PHP_EOL;
}

echo PHP_EOL . "=== CRON SETTINGS ===" . PHP_EOL;
echo "DISABLE_WP_CRON: ";
var_dump(defined('DISABLE_WP_CRON') ? DISABLE_WP_CRON : 'not defined');
