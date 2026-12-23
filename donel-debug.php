<?php

$settings = get_option('donel_api_settings', []);
$token = $settings['api_token'] ?? '';

$api = new \Donel_API\API\Api_Client($token);

$result = $api->post('structure', [
    'brand'    => 'f8e6ae4f-8964-11e6-a21f-005056bdd193',
    'products' => 1,
]);

if (is_wp_error($result)) {
    exit($result->get_error_message());
}

$data = $result['data'] ?? [];
$parts = $data['parts'] ?? [];

$data = $result;

while (is_array($data) && count($data) === 2 && isset($data['status'], $data['data'])) {
    $data = $data['data'];
}

echo 'Тип ответа: ' . gettype($data) . PHP_EOL;
echo 'Ключи верхнего уровня: ' . implode(', ', array_keys($data)) . PHP_EOL;

$target = 'DE22935';
$found = false;

$find = function ($nodes, $path = []) use (&$find, &$found, $target) {
    if (!is_array($nodes)) {
        return;
    }

    foreach ($nodes as $node) {
        if (!is_array($node)) {
            continue;
        }

        $current_path = $path;
        $current_path[] = [
            'name' => $node['name'] ?? '',
            'outer_key' => $node['outer_key'] ?? '',
        ];

        foreach ($node['products'] ?? [] as $product) {
            if (($product['article'] ?? '') === $target) {
                $found = true;
                echo wp_json_encode($current_path, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                echo PHP_EOL;
            }
        }

        $find($node['children'] ?? [], $current_path);
    }
};

$find($data['parts'] ?? $data);

echo $found ? 'Товар найден' : 'Товар не найден';
