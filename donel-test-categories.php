<?php

$settings = get_option('donel_api_settings', []);
$token = $settings['api_token'] ?? '';

$api = new \Donel_API\API\Api_Client($token);

$categories = new \Donel_API\Product\Product_Categories($api);

$result = $categories->sync_product_categories(10073);

if (is_wp_error($result)) {
    echo 'ERROR: ' . $result->get_error_message();
} else {
    echo wp_json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );
}
