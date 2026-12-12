<?php

namespace Supplier_Importer\Import;

if (!defined('ABSPATH')) {
    exit;
}

use Supplier_Importer\Product\Product_Data;
use Supplier_Importer\Import\Mapping_Selection_Repository;

class Mapping_Processor
{
    private $resolver;
    private $attribute_mapper;
    private $process_categories;
    private $process_attributes;
    private $selection_repository;

    public function __construct(
        Mapping_Resolver $resolver = null,
        Feed_Attribute_Mapper $attribute_mapper = null,
        $process_categories = true,
        $process_attributes = true
    ) {
        $this->resolver = $resolver
            ?: new Mapping_Resolver();

        $this->attribute_mapper = $attribute_mapper
            ?: new Feed_Attribute_Mapper($this->resolver);

        $this->selection_repository = new Mapping_Selection_Repository();

        $this->process_categories = (bool) $process_categories;
        $this->process_attributes = (bool) $process_attributes;
    }

    /**
     * Применить сопоставления к данным товара.
     *
     * @param Product_Data $product_data
     *
     * @return Product_Data
     */

    public function process(Product_Data $product_data)
    {
        $data = $product_data->to_array();

        if ($this->process_categories) {
            $supplier = $product_data->get_supplier();
            $category_id = $product_data->get_category_id();
            $source_category_path = trim(
                (string) $product_data->get('category', '')
            );

            // По умолчанию исходную категорию не удаляем.
            $data['source_category'] = '';

            if (
                $category_id !== ''
                && !$this->selection_repository->is_enabled(
                    $supplier,
                    'categories',
                    $category_id
                )
            ) {
                $data['category'] = '';
            } else {
                $mapped_category_path = $this->map_category(
                    $supplier,
                    $source_category_path
                );

                $data['category'] = $mapped_category_path;

                // Передаём исходный путь только при реальном изменении.
                if (
                    $mapped_category_path !== ''
                    && $mapped_category_path !== $source_category_path
                ) {
                    $data['source_category'] = $source_category_path;
                }
            }
        }

        if ($this->process_attributes) {
            $supplier = $product_data->get_supplier();

            $source_attributes = array_filter(
                $product_data->get_source_attributes(),
                function ($attribute) use ($supplier) {
                    $source_name = $attribute['name'] ?? '';

                    return $source_name !== ''
                        && $this->selection_repository->is_enabled(
                            $supplier,
                            'attributes',
                            $source_name
                        );
                }
            );

            $attribute_result = $this->attribute_mapper->map_with_exclusions(
                array_values($source_attributes),
                $supplier
            );

            $data['attributes'] = $attribute_result['attributes'];

            $data['excluded_taxonomies'] = $attribute_result['excluded_taxonomies'];
        }

        return Product_Data::from_array($data);
    }


    /**
     * Сопоставить путь категорий.
     *
     * @param string $supplier
     * @param string $source_path
     *
     * @return string
     */

    private function map_category(
        $supplier,
        $source_path
    ) {
        $source_path = trim((string) $source_path);

        if ($source_path === '') {
            return '';
        }

        $segments = array_values(array_filter(
            array_map('trim', explode('/', $source_path)),
            function ($segment) {
                return $segment !== '';
            }
        ));

        if (empty($segments)) {
            return '';
        }

        $has_segment_rule = false;
        $source_parent = '';

        foreach ($segments as $segment) {
            if ($this->resolver->find_category_rule(
                $supplier,
                $segment,
                $source_parent
            )) {
                $has_segment_rule = true;
                break;
            }

            $source_parent = $source_parent === ''
                ? $segment
                : $source_parent . ' / ' . $segment;
        }

        // Legacy-правило полного пути используем,
        // только если сегментных правил нет.
        if (!$has_segment_rule) {
            $legacy_mapping = $this->resolver->resolve_category(
                $supplier,
                $source_path,
                ''
            );

            if ($legacy_mapping && !empty($legacy_mapping['is_excluded'])) {
                return '';
            }

            if ($legacy_mapping && !empty($legacy_mapping['target_id'])) {
                $target_path = $this->get_category_path(
                    (int) $legacy_mapping['target_id']
                );

                if ($target_path !== '') {
                    return $target_path;
                }
            }

            return $source_path;
        }

        $result_segments = [];
        $source_parent = '';

        foreach ($segments as $segment) {
            $mapping = $this->resolver->resolve_category(
                $supplier,
                $segment,
                $source_parent
            );

            // Исключённая категория отменяет импорт всего пути.
            if ($mapping && !empty($mapping['is_excluded'])) {
                return '';
            }

            if ($mapping && !empty($mapping['target_id'])) {
                $target_path = $this->get_category_path(
                    (int) $mapping['target_id']
                );

                if ($target_path !== '') {
                    $target_segments = explode(' / ', $target_path);

                    if (empty($result_segments)) {
                        // Первое сопоставление задаёт целевую иерархию.
                        $result_segments = $target_segments;
                    } else {
                        // Последующие сопоставления заменяют только сегмент.
                        $result_segments[] = end($target_segments);
                    }
                } else {
                    $result_segments[] = $segment;
                }
            } else {
                $result_segments[] = $segment;
            }

            $source_parent = $source_parent === ''
                ? $segment
                : $source_parent . ' / ' . $segment;
        }

        return implode(' / ', $result_segments);
    }

    /**
     * Получить полный путь категории WooCommerce.
     *
     * @param int $term_id
     *
     * @return string
     */
    private function get_category_path($term_id)
    {
        if ($term_id <= 0) {
            return '';
        }

        $term = get_term($term_id, 'product_cat');

        if (
            !$term
            || is_wp_error($term)
            || $term->taxonomy !== 'product_cat'
        ) {
            return '';
        }

        $segments = [];
        $visited = [];

        while ($term && !is_wp_error($term)) {
            $current_id = (int) $term->term_id;

            if (isset($visited[$current_id])) {
                return '';
            }

            $visited[$current_id] = true;
            array_unshift($segments, $term->name);

            if ((int) $term->parent <= 0) {
                break;
            }

            $term = get_term(
                (int) $term->parent,
                'product_cat'
            );
        }

        if (empty($segments)) {
            return '';
        }

        return implode(' / ', $segments);
    }
}
