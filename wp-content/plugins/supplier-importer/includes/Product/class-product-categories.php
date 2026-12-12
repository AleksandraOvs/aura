<?php

namespace Supplier_Importer\Product;

if (!defined('ABSPATH')) {
    exit;
}

use WC_Product;
use InvalidArgumentException;

class Product_Categories
{

    public function assign(
        WC_Product $product,
        $category_path,
        $supplier = '',
        $source_category_path = ''
    ) {
        if (!$product instanceof WC_Product) {
            throw new InvalidArgumentException(
                'Product_Categories ожидает объект WC_Product.'
            );
        }

        $category_path = trim((string) $category_path);
        $source_category_path = trim((string) $source_category_path);

        if ($category_path === '') {
            return [];
        }

        $term_ids = $this->get_or_create_path(
            $category_path,
            $supplier
        );

        if (empty($term_ids)) {
            return [];
        }

        $current_ids = array_map(
            'intval',
            $product->get_category_ids()
        );

        // Удаляем из товара все категории исходного пути поставщика.
        if ($source_category_path !== '') {
            $source_term_ids = $this->find_existing_path(
                $source_category_path
            );

            if (!empty($source_term_ids)) {
                $current_ids = array_values(
                    array_diff(
                        $current_ids,
                        array_map('intval', $source_term_ids)
                    )
                );
            }
        }

        $category_ids = array_values(
            array_unique(
                array_merge(
                    $current_ids,
                    array_map('intval', $term_ids)
                )
            )
        );

        $product->set_category_ids($category_ids);

        \Supplier_Importer\Core\Logger::info(
            'CATEGORY ASSIGN DEBUG: ' . wp_json_encode([
                'product_id'          => $product->get_id(),
                'supplier'            => $supplier,
                'source_category'     => $source_category_path,
                'category_path'       => $category_path,
                'removed_term_ids'    => $source_term_ids ?? [],
                'new_term_ids'        => $term_ids,
                'result_category_ids' => $category_ids,
            ], JSON_UNESCAPED_UNICODE)
        );

        return $term_ids;
    }


    private function get_or_create_path(
        $category_path,
        $supplier = ''
    ) {
        $parts = preg_split(
            '/\s*\/\s*/',
            $category_path
        );

        $parts = array_values(
            array_filter(
                array_map('trim', $parts)
            )
        );

        if (empty($parts)) {
            return [];
        }

        $parent_id = 0;
        $term_ids = [];

        foreach ($parts as $part) {
            $term = $this->get_or_create_category(
                $part,
                $parent_id,
                $supplier
            );

            if (!$term) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Не удалось создать категорию "%s".',
                        $part
                    )
                );
            }

            $parent_id = (int) $term->term_id;

            $term_ids[] = $parent_id;
        }

        return $term_ids;
    }

    private function get_or_create_category(
        $name,
        $parent_id = 0,
        $supplier = ''
    ) {
        $terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'name'       => $name,
            'parent'     => (int) $parent_id,
            'number'     => 1,
        ]);

        if (is_wp_error($terms)) {
            throw new \RuntimeException(
                sprintf(
                    'Ошибка поиска категории "%s": %s',
                    $name,
                    $terms->get_error_message()
                )
            );
        }

        if (!empty($terms)) {
            return $terms[0];
        }

        $args = [
            'parent' => $parent_id,
        ];

        if ($supplier === 'crystal_lux') {
            $args['slug'] = sanitize_title($name)
                . '-'
                . (int) $parent_id;
        }

        \Supplier_Importer\Core\Logger::info(
            'CATEGORY INSERT DEBUG: ' . wp_json_encode([
                'name'        => $name,
                'parent_id'   => $parent_id,
                'supplier'    => $supplier,
                'args'        => $args,
                'slug_length' => isset($args['slug'])
                    ? strlen($args['slug'])
                    : null,
            ], JSON_UNESCAPED_UNICODE)
        );

        $result = wp_insert_term(
            $name,
            'product_cat',
            $args
        );


        if (is_wp_error($result)) {
            $error_code = $result->get_error_code();
            $error_data = $result->get_error_data($error_code);

            \Supplier_Importer\Core\Logger::info(
                'CATEGORY ERROR: ' . wp_json_encode([
                    'name'       => $name,
                    'parent_id'  => $parent_id,
                    'error_code' => $error_code,
                    'message'    => $result->get_error_message(),
                    'error_data' => $error_data,
                ], JSON_UNESCAPED_UNICODE)
            );

            if ($error_code === 'term_exists') {
                $term_id = (int) $error_data;

                if ($term_id) {
                    $existing_term = get_term(
                        $term_id,
                        'product_cat'
                    );

                    if (
                        $existing_term
                        && !is_wp_error($existing_term)
                        && (int) $existing_term->parent === (int) $parent_id
                    ) {
                        return $existing_term;
                    }
                }
            }

            throw new InvalidArgumentException(
                $result->get_error_message()
            );
        }

        $term = get_term(
            $result['term_id'],
            'product_cat'
        );

        if (!$term || is_wp_error($term)) {
            throw new \RuntimeException(
                sprintf(
                    'Категория "%s" создана, но не удалось получить её объект.',
                    $name
                )
            );
        }

        return $term;
    }


    /**
     * Получить ID существующего пути категорий без создания терминов.
     *
     * @param string $category_path
     *
     * @return array
     */
    private function find_existing_path($category_path)
    {
        $parts = preg_split(
            '/\s*\/\s*/',
            trim((string) $category_path)
        );

        $parts = array_values(
            array_filter(
                array_map('trim', $parts),
                static function ($part) {
                    return $part !== '';
                }
            )
        );

        if (empty($parts)) {
            return [];
        }

        $parent_id = 0;
        $term_ids = [];

        foreach ($parts as $part) {
            $terms = get_terms([
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'parent'     => $parent_id,
                'name'       => $part,
            ]);

            if (is_wp_error($terms) || empty($terms)) {
                return [];
            }

            $term = reset($terms);

            $parent_id = (int) $term->term_id;
            $term_ids[] = $parent_id;
        }

        return $term_ids;
    }
}
