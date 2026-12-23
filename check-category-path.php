<?php

$product_id = wc_get_product_id_by_sku('DS45431');

if (!$product_id) {
    exit("Товар не найден\n");
}

$terms = wp_get_object_terms($product_id, 'product_cat');

foreach ($terms as $term) {
    $path = [];
    $current = $term;

    while ($current && !is_wp_error($current)) {
        array_unshift(
            $path,
            $current->name . ' (ID: ' . $current->term_id . ')'
        );

        $current = $current->parent
            ? get_term($current->parent, 'product_cat')
            : null;
    }

    echo implode(' → ', $path) . PHP_EOL;
}
