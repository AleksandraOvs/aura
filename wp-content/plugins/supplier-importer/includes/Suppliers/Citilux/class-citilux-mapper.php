<?php

namespace Supplier_Importer\Suppliers\Citilux;

if (!defined('ABSPATH')) {
    exit;
}

use Supplier_Importer\Suppliers\Feed_Mapper;
use Supplier_Importer\Product\Product_Data;

class Citilux_Mapper implements Feed_Mapper
{
    /**
     * Справочник категорий.
     *
     * @var array
     */
    private $categories = [];

    /**
     * @param array $categories Справочник категорий.
     * @param bool  $use_global_mappings Оставлен для совместимости вызова.
     */
    public function __construct(
        array $categories = [],
        $use_global_mappings = true
    ) {
        $this->categories = $categories;
    }

    /**
     * Формат фида.
     */
    public function get_format()
    {
        return 'xml';
    }

    /**
     * Преобразовать XML offer в Product_Data.
     */
    public function map(array $record)
    {
        $offer_attributes = $record['@attributes'] ?? [];

        $supplier_id = $this->scalar(
            $offer_attributes['id'] ?? ''
        );

        $sku = $this->scalar(
            $record['vendorCode'] ?? ''
        );

        $name = $this->scalar(
            $record['name'] ?? ''
        );

        $category_id = $this->scalar(
            $record['categoryId'] ?? ''
        );

        $data = [
            'supplier'     => 'citilux',
            'supplier_id'  => $supplier_id,
            'sku'          => $sku,
            'name'         => $name,
            'brand'        => $this->scalar(
                $record['vendor'] ?? ''
            ),
            'barcode'      => $this->scalar(
                $record['barcode'] ?? ''
            ),
            'category'     => $this->get_category($category_id),
            'category_id'  => $category_id,
            'url'          => $this->scalar(
                $record['url'] ?? ''
            ),
            'description'  => $this->scalar(
                $record['description'] ?? ''
            ),
            'price'        => $this->scalar(
                $record['price'] ?? null
            ),
            'stock'        => $this->get_stock(
                $offer_attributes,
                $record
            ),
            'images'       => $this->extract_pictures(
                $record['picture'] ?? []
            ),
            'source_attributes' => $this->extract_params(
                $record['param'] ?? []
            ),
            'attributes'   => [],
        ];

        return Product_Data::from_array($data);
    }

    /**
     * Извлечь исходные параметры товара.
     *
     * Каждый параметр сохраняется отдельно,
     * без объединения значений.
     */
    private function extract_params($source)
    {
        $params = [];

        foreach ($this->as_list($source) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $attributes = $item['@attributes'] ?? [];

            $name = $this->scalar(
                $attributes['name'] ?? ''
            );

            $value = $this->scalar($item);

            if ($name === '' || $value === '') {
                continue;
            }

            /*
             * Штрихкод берём из отдельного поля <barcode>.
             * Не создаём для него атрибут товара.
             */
            if ($this->normalize_param_name($name) === 'штрихкод') {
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
     * Извлечь URL изображений.
     */
    private function extract_pictures($source)
    {
        $pictures = [];

        foreach ($this->as_list($source) as $picture) {
            $url = $this->scalar($picture);

            if ($url === '') {
                continue;
            }

            $pictures[] = $url;
        }

        return array_values(array_unique($pictures));
    }

    /**
     * Получить исходный путь категории поставщика.
     */
    private function get_category($category_id)
    {
        return $this->resolve_category($category_id);
    }

    /**
     * Получить название категории по ID.
     */
    private function resolve_category($category_id)
    {
        $category_id = $this->scalar($category_id);

        if ($category_id === '') {
            return '';
        }

        $category = $this->categories[$category_id] ?? null;

        \Supplier_Importer\Core\Logger::info(
            'CITILUX CATEGORY DEBUG: ' . wp_json_encode([
                'category_id' => $category_id,
                'category'    => $category,
                'categories_count' => count($this->categories),
            ], JSON_UNESCAPED_UNICODE)
        );

        if (is_array($category)) {
            return $category['path']
                ?? $category['name']
                ?? '';
        }

        return is_scalar($category)
            ? (string) $category
            : '';
    }

    /**
     * Определить остаток товара.
     *
     * available="false"          → 0
     * available="true" + count   → count
     * available="true" без count → null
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

        if (!array_key_exists('count', $record)) {
            return null;
        }

        $count = $this->scalar($record['count']);

        if ($count === '' || !is_numeric($count)) {
            return null;
        }

        $count = (float) $count;

        if (!is_finite($count) || $count < 0) {
            return null;
        }

        return floor($count) === $count
            ? (int) $count
            : $count;
    }

    /**
     * Привести значение XML к строке.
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
     * Привести значение к списку.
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
     * Нормализовать название параметра.
     */
    private function normalize_param_name($name)
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower(trim($name), 'UTF-8')
            : strtolower(trim($name));
    }
}
