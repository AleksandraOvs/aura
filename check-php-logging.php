<?php

$settings = [
    'PHP_VERSION' => PHP_VERSION,
    'SAPI' => PHP_SAPI,
    'error_log' => ini_get('error_log'),
    'log_errors' => ini_get('log_errors'),
    'display_errors' => ini_get('display_errors'),
    'max_execution_time' => ini_get('max_execution_time'),
    'memory_limit' => ini_get('memory_limit'),
];

echo json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
