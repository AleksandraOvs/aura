<?php

namespace Donel_API\Product;

if (!defined('ABSPATH')) {
    exit;
}

class Product_Taxonomies
{
    public function init(): void
    {
        add_action('init', [$this, 'register_taxonomies'], 20);
    }

    /**
     * Зарегистрировать таксономию серий товаров.
     *
     * product_brand уже зарегистрирована другим компонентом.
     */
    public function register_taxonomies(): void
    {
        if (taxonomy_exists('product_series')) {
            return;
        }

        register_taxonomy(
            'product_series',
            ['product'],
            [
                'labels' => [
                    'name'                       => 'Серии',
                    'singular_name'              => 'Серия',
                    'search_items'               => 'Искать серии',
                    'all_items'                  => 'Все серии',
                    'edit_item'                  => 'Редактировать серию',
                    'update_item'                => 'Обновить серию',
                    'add_new_item'               => 'Добавить серию',
                    'new_item_name'              => 'Название новой серии',
                    'menu_name'                  => 'Серии',
                ],
                'public'            => true,
                'hierarchical'      => false,
                'show_ui'           => true,
                'show_admin_column' => true,
                'show_in_rest'      => true,
                'query_var'         => true,
                'rewrite'           => [
                    'slug'       => 'seriya',
                    'with_front' => false,
                ],
            ]
        );
    }
}
