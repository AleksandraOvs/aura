<?php

namespace Supplier_Importer\Import;

if (!defined('ABSPATH')) {
    exit;
}

class Feed_Attribute_Mapper
{
    private $resolver;

    public function __construct(
        Mapping_Resolver $resolver = null
    ) {
        $this->resolver = $resolver
            ?: new Mapping_Resolver();
    }


    /**
     * Преобразовать исходные параметры фида
     * в формат Product_Attributes.
     *
     * Старый интерфейс оставляем для обратной совместимости.
     *
     * @param array  $params
     * @param string $supplier
     *
     * @return array
     */
    public function map(
        array $params,
        $supplier
    ) {
        $result = $this->map_with_exclusions(
            $params,
            $supplier
        );

        return $result['attributes'];
    }

    /**
     * Преобразовать параметры фида и определить
     * атрибуты, которые нельзя обновлять.
     *
     * @param array  $params
     * @param string $supplier
     *
     * @return array
     */
    public function map_with_exclusions(
        array $params,
        $supplier
    ) {
        $attributes = [];
        $excluded_taxonomies = [];

        foreach ($params as $param) {
            if (!is_array($param)) {
                continue;
            }

            $source_name = isset($param['name'])
                ? trim((string) $param['name'])
                : '';

            $source_value = isset($param['value'])
                ? trim((string) $param['value'])
                : '';

            if (
                $source_name === ''
                || $source_value === ''
            ) {
                continue;
            }

            $attribute = $this->resolve_attribute(
                $supplier,
                $source_name
            );

            if (
                !$attribute
                || !empty($attribute['is_excluded'])
            ) {
                continue;
            }

            $taxonomy = $attribute['taxonomy'];
            $label = $attribute['label'];

            $value = $this->resolve_attribute_value(
                $supplier,
                $source_name,
                $source_value,
                $taxonomy,
                $attribute['is_mapped']
            );

            if ($value === '') {
                // Исключение хотя бы одного значения блокирует
                // обновление всего целевого атрибута.
                $excluded_taxonomies[$taxonomy] = $taxonomy;
                continue;
            }

            if (!isset($attributes[$taxonomy])) {
                $attributes[$taxonomy] = [
                    'label' => $label,
                    'values' => [],
                ];
            }

            // Удаляем повторы после применения сопоставлений.
            $attributes[$taxonomy]['values'][$value] = $value;
        }

        $result = [];

        foreach ($attributes as $taxonomy => $attribute) {
            $values = array_values($attribute['values']);

            if (empty($values)) {
                continue;
            }

            $result[$taxonomy] = [
                'label' => $attribute['label'],
                'value' => implode(', ', $values),
            ];
        }

        return [
            'attributes' => $result,
            'excluded_taxonomies' => array_values(
                $excluded_taxonomies
            ),
        ];
    }


    /**
     * Определить целевой WooCommerce-атрибут.
     *
     * @return array
     */
    private function resolve_attribute(
        $supplier,
        $source_name
    ) {
        $mapping = $this->resolver->resolve_attribute(
            $supplier,
            $source_name
        );

        if (
            is_array($mapping)
            && !empty($mapping['is_excluded'])
        ) {
            return [
                'is_excluded' => true,
            ];
        }

        if (
            is_array($mapping)
            && !empty($mapping['target_id'])
            && function_exists('wc_get_attribute')
        ) {
            $target_attribute = wc_get_attribute(
                (int) $mapping['target_id']
            );

            if (
                $target_attribute
                && !empty($target_attribute->slug)
            ) {
                $slug = wc_sanitize_taxonomy_name(
                    $target_attribute->slug
                );

                if ($slug !== '') {
                    return [
                        'taxonomy' => $slug,
                        'label' => !empty($target_attribute->name)
                            ? $target_attribute->name
                            : $source_name,
                        'is_mapped' => true,
                    ];
                }
            }
        }

        return [
            'taxonomy' => $source_name,
            'label' => $source_name,
            'is_mapped' => false,
        ];
    }

    /**
     * Получить значение атрибута с учётом сопоставления
     * и исключений.
     *
     * @return string
     */
    private function resolve_attribute_value(
        $supplier,
        $source_name,
        $source_value,
        $taxonomy,
        $is_mapped
    ) {
        $mapping = $this->resolver->resolve_attribute_value(
            $supplier,
            $source_value,
            $source_name
        );

        // Исключённое значение не импортируем.
        if (
            is_array($mapping)
            && !empty($mapping['is_excluded'])
        ) {
            return '';
        }

        // Для несопоставленного атрибута сохраняем
        // исходное значение.
        if (!$is_mapped) {
            return $source_value;
        }

        if (
            !is_array($mapping)
            || empty($mapping['target_id'])
        ) {
            return $source_value;
        }

        $term = get_term(
            (int) $mapping['target_id'],
            'pa_' . $taxonomy
        );

        if (
            !$term
            || is_wp_error($term)
            || $term->taxonomy !== 'pa_' . $taxonomy
        ) {
            return $source_value;
        }

        return $term->name;
    }
}
