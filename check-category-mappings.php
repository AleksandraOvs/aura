<?php

$ids = [162994,162996,162997,162999,163000,163537,163549,163551,163593,163595,163613,163615];

foreach ($ids as $id) {
    $term = get_term($id, 'product_cat');

    if (!$term || is_wp_error($term)) {
        continue;
    }

    echo "\n==============================\n";
    echo "ID: {$id} | {$term->name}\n";

    $meta = get_term_meta($id);

    foreach ($meta as $key => $values) {
        if (strpos($key, '_donel_api_category_') !== 0) {
            continue;
        }

        $data = maybe_unserialize($values[0]);

        if (!is_array($data)) {
            continue;
        }

        $brand_guid = strtolower($data['brand_guid'] ?? '');
        $outer_key = $data['outer_key'] ?? '';
        $path = $data['path'] ?? [];

        $path_json = wp_json_encode($path);

        $identity = 'outer:' . strtolower($outer_key)
            . '|path:' . $path_json;

        $expected_key = '_donel_api_category_' . md5(
            $brand_guid . '|' . $identity
        );

        echo "Stored:   {$key}\n";
        echo "Expected: {$expected_key}\n";
        echo "Current algorithm: " . ($key === $expected_key ? 'YES' : 'NO') . "\n";
    }
}
