<?php

namespace Supplier_Importer\Suppliers\Lightstar;

if (!defined('ABSPATH')) {
    exit;
}

use Supplier_Importer\Suppliers\Feed_Mapper;
use Supplier_Importer\Product\Product_Data;

class Lightstar_Mapper implements Feed_Mapper
{
    private $categories = [];

    public function __construct(
        array $categories = [],
        $use_global_mappings = true
    ) {
        $this->categories = $categories;
    }

    public function get_format()
    {
        return 'yml';
    }

    public function map(array $record)
    {
        $offer_attributes = $record['@attributes'] ?? [];

        $sku = $this->scalar($record['vendorCode'] ?? '');

        if ($sku === '') {
            $sku = $this->get_param_value(
                $record['param'] ?? [],
                'Артикул'
            );
        }

        $supplier_id = $this->scalar(
            $offer_attributes['id'] ?? ''
        );

        if ($supplier_id === '') {
            $supplier_id = $sku;
        }

        $brand = $this->scalar($record['vendor'] ?? '');

        if ($brand === '') {
            $brand = 'Lightstar';
        }

        $source_attributes = $this->extract_params(
            $record['param'] ?? []
        );

        $meta = [
            'certificate_number' => $this->get_param_value(
                $record['param'] ?? [],
                'Сертификат соответствия'
            ),
            'certificate_url' => $this->get_param_value(
                $record['param'] ?? [],
                'Сертификат соответствия (ссылка)'
            ),
            'declaration_number' => $this->get_param_value(
                $record['param'] ?? [],
                'Декларация соответствия'
            ),
            'declaration_url' => $this->get_param_value(
                $record['param'] ?? [],
                'Декларация соответствия (ссылка)'
            ),
            'instruction' => $this->get_param_value(
                $record['param'] ?? [],
                'Инструкция'
            ),
        ];

        // Вес находится в отдельном XML-элементе.
        $weight = $this->scalar($record['weight'] ?? '');

        if ($weight !== '') {
            $source_attributes[] = [
                'name'  => 'Вес, кг',
                'value' => $weight,
            ];
        }

        // Страна производства находится вне param.
        $country = $this->scalar(
            $record['country_of_origin'] ?? ''
        );

        if ($country !== '') {
            $source_attributes[] = [
                'name'  => 'Страна производства',
                'value' => $country,
            ];
        }

        $category_id = $this->scalar(
            $record['categoryId'] ?? ''
        );

        $data = [
            'supplier'    => 'lightstar',
            'supplier_id' => $supplier_id,
            'sku'         => $sku,
            'name'        => $this->scalar($record['name'] ?? ''),
            'brand'       => $brand,
            'barcode'     => $this->scalar($record['barcode'] ?? ''),
            'category'    => $this->resolve_category($category_id),
            'category_id' => $category_id,
            'url'         => $this->scalar($record['url'] ?? ''),
            'description' => $this->scalar($record['description'] ?? ''),
            'price'       => $this->scalar($record['price'] ?? null),
            'stock'       => $this->get_stock($offer_attributes, $record),
            'images'      => $this->extract_pictures(
                $record['picture'] ?? []
            ),
            'source_attributes' => $source_attributes,
            'meta' => $meta,
            'attributes'  => [],
        ];

        return Product_Data::from_array($data);
    }

    /**
     * Извлечь исходные характеристики из param.
     */
    private function extract_params($source)
    {
        $params = [];

        foreach ($this->as_list($source) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $item_attributes = $item['@attributes'] ?? [];

            $name = $this->scalar(
                $item_attributes['name'] ?? ''
            );

            $value = $this->scalar($item);

            if ($name === '' || $value === '') {
                continue;
            }

            $normalized_name = $this->normalize_param_name($name);

            // Артикул и штрихкод уже передаются отдельными полями.
            if (in_array($normalized_name, ['артикул', 'штрихкод'], true)) {
                continue;
            }

            // Документы обрабатываются отдельно через meta.
            if (in_array($normalized_name, [
                'сертификат соответствия',
                'сертификат соответствия (ссылка)',
                'декларация соответствия',
                'декларация соответствия (ссылка)',
                'инструкция',
            ], true)) {
                continue;
            }

            $params[] = [
                'name'  => $name,
                'value' => $value,
            ];
        }

        return $params;
    }

    /**
     * Найти значение характеристики по названию.
     */
    private function get_param_value($source, $param_name)
    {
        foreach ($this->as_list($source) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $item_attributes = $item['@attributes'] ?? [];

            $name = $this->scalar(
                $item_attributes['name'] ?? ''
            );

            if (
                $this->normalize_param_name($name)
                !== $this->normalize_param_name($param_name)
            ) {
                continue;
            }

            return $this->scalar($item);
        }

        return '';
    }

    /**
     * Извлечь URL изображений.
     */
    private function extract_pictures($source)
    {
        $pictures = [];

        foreach ($this->as_list($source) as $picture) {
            $url = $this->scalar($picture);

            if (
                $url === ''
                || !filter_var($url, FILTER_VALIDATE_URL)
            ) {
                continue;
            }

            $pictures[] = $url;
        }

        return array_values(array_unique($pictures));
    }

    /**
     * Получить исходный путь категории поставщика.
     */
    private function resolve_category($category_id)
    {
        $category_id = $this->scalar($category_id);

        if ($category_id === '') {
            return '';
        }

        $category = $this->categories[$category_id] ?? null;

        if (is_array($category)) {
            return $category['path'] ?? $category['name'] ?? '';
        }

        return is_scalar($category) ? (string) $category : '';
    }

    /**
     * Получить остаток товара.
     */
    private function get_stock(array $attributes, array $record)
    {
        $available = isset($attributes['available'])
            ? strtolower(trim((string) $attributes['available']))
            : null;

        if ($available === 'false' || $available === '0') {
            return 0;
        }

        if ($available !== 'true' && $available !== '1') {
            return null;
        }

        foreach (['quantity_in_stock', 'stock'] as $field) {
            if (!array_key_exists($field, $record)) {
                continue;
            }

            $count = $this->scalar($record[$field]);

            if ($count === '' || !is_numeric($count)) {
                continue;
            }

            $count = (float) $count;

            if (!is_finite($count) || $count < 0) {
                continue;
            }

            return floor($count) === $count
                ? (int) $count
                : $count;
        }

        return null;
    }

    /**
     * Получить строковое значение из XMLReader-конвертера.
     */
    private function scalar($value)
    {
        if (is_array($value)) {
            if (!array_key_exists('@value', $value)) {
                return '';
            }

            return $this->scalar($value['@value']);
        }

        if (!is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }

    /**
     * Привести одиночное значение или список к массиву.
     */
    private function as_list($value)
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (!is_array($value)) {
            return [$value];
        }

        if (
            array_key_exists('@attributes', $value)
            || array_key_exists('@value', $value)
        ) {
            return [$value];
        }

        return $value;
    }

    /**
     * Нормализовать название характеристики.
     */
    private function normalize_param_name($name)
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower(trim($name), 'UTF-8')
            : strtolower(trim($name));
    }
}
