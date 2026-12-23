<?php

$ids = [162994,162996,162997,162999,163000,163537,163549,163551,163593,163595,163613,163615];

foreach ($ids as $id) {
    $term = get_term($id, 'product_cat');

    if (!$term || is_wp_error($term)) {
        echo "\nID {$id}: NOT FOUND\n";
        continue;
    }

    echo "\n==============================\n";
    echo "ID: {$term->term_id}\n";
    echo "Name: {$term->name}\n";
    echo "Slug: {$term->slug}\n";
    echo "Parent ID: {$term->parent}\n";

    $parent = $term;

    while ($parent->parent) {
        $parent = get_term($parent->parent, 'product_cat');

        if (!$parent || is_wp_error($parent)) {
            break;
        }

        echo "  Parent: {$parent->name} (ID {$parent->term_id})\n";
    }

    $meta = get_term_meta($id);

    foreach ($meta as $key => $value) {
        if (strpos($key, '_donel_api_category_') === 0) {
            echo "Mapping key: {$key}\n";
            echo print_r(maybe_unserialize($value[0]), true);
        }
    }
}
