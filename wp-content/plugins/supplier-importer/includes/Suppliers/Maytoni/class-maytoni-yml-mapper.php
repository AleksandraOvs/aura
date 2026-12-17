<?php

namespace Supplier_Importer\Suppliers\Maytoni;

if (!defined('ABSPATH')) {
    exit;
}

use Supplier_Importer\Suppliers\Feed_Mapper;
use Supplier_Importer\Product\Product_Data;

class Maytoni_Yml_Mapper implements Feed_Mapper
{
    /**
     * Справочник категорий поставщика.
     *
     * @var array
     */
    private $categories = [];

    public function __construct(array $categories = [])
    {
        $this->categories = $categories;
    }

    public function get_format()
    {
        return 'yml';
    }

    /**
     * Преобразовать YML offer в Product_Data.
     *
     * Сопоставления категорий и атрибутов здесь не применяются.
     * Исходные параметры сохраняются в source_attributes.
     */
    public function map(array $record)
    {
        $attributes = $record['@attributes'] ?? [];

        $params = $this->extract_params(
            $record['param'] ?? []
        );

        \Supplier_Importer\Core\Logger::info(
            'MAYTONI PARAMS DEBUG',
            [
                'sku' => $this->scalar($record['vendorCode'] ?? ''),
                'params' => $params,
            ]
        );

        $source_attributes = [];

        foreach ($params as $name => $value) {
            $source_attributes[] = [
                'name'  => $name,
                'value' => $value,
            ];
        }

        $category_id = $this->scalar(
            $record['categoryId'] ?? ''
        );

        $category = $this->categories[$category_id] ?? null;

        if (is_array($category)) {
            $category_path = $category['path']
                ?? $category['name']
                ?? '';
        } elseif (is_scalar($category)) {
            // Совместимость со старым форматом справочника.
            $category_path = (string) $category;
        } else {
            $category_path = '';
        }

        $price = $this->scalar(
            $record['price'] ?? ''
        );

        if ($price === '') {
            $price = null;
        }

        $brand = isset($params['Бренд'])
            ? $params['Бренд']
            : $this->scalar($record['vendor'] ?? '');

        $product_data = Product_Data::from_array([
            'supplier' => 'maytoni',

            'supplier_id' => $this->scalar(
                $attributes['id'] ?? ''
            ),

            'sku' => $this->scalar(
                $record['vendorCode'] ?? ''
            ),

            'name' => $this->scalar(
                $record['name'] ?? ''
            ),

            'type' => $params['ВидНоменклатуры'] ?? '',

            'brand' => $brand,

            'barcode' => $this->scalar(
                $record['barcode'] ?? ''
            ),

            'category' => $category_path,
            'category_id' => $category_id,

            'url' => $this->scalar(
                $record['url'] ?? ''
            ),

            'description' => $this->scalar(
                $record['description'] ?? ''
            ),

            'price' => $price,

            'stock' => $this->get_stock(
                $params,
                $record,
                $attributes
            ),

            'images' => $this->get_images(
                $record['picture'] ?? []
            ),

            'source_attributes' => $source_attributes,

            // Будет заполнено общим Mapping Processor.
            'attributes' => [],

            'meta' => [
                'full_name' => $params['Полное наименование'] ?? '',

                'certificate_number' => $params['Сертификат'] ?? '',
                'declaration_number' => $params['Декларация'] ?? '',
                'certificate_url' => $params['Сертификат соответствия'] ?? '',

                'declaration_url' => $params['Декларация о соответствии'] ?? '',

                'instruction' => $this->scalar(
                    $record['instruction'] ?? ''
                ),

                'model_3d' => $params['3D-модель'] ?? '',

                'video' => $this->get_first_video($params),
            ],
        ]);

        \Supplier_Importer\Core\Logger::info(
            'MAYTONI YML ROW DEBUG',
            [
                'id' => $product_data->get_supplier_id(),
                'vendorCode' => $product_data->get_sku(),
                'name' => $product_data->get_name(),
                'price' => $product_data->get_price(),
                'category' => $product_data->get('category'),
                'category_id' => $product_data->get_category_id(),
                'certificate_url' => $product_data->get_meta()['certificate_url'] ?? '',
                'declaration_url' => $product_data->get_meta()['declaration_url'] ?? '',
            ]
        );

        return $product_data;
    }

    /**
     * Собрать параметры из элементов param.
     *
     * Повторяющиеся параметры объединяются через запятую.
     */
    private function extract_params($source)
    {
        $params = [];

        foreach ($this->as_list($source) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $attributes = $item['@attributes'] ?? [];

            $name = isset($attributes['name'])
                && is_scalar($attributes['name'])
                ? trim((string) $attributes['name'])
                : '';

            if ($name === '') {
                continue;
            }

            $value = $this->scalar($item);

            if ($value === '') {
                continue;
            }

            if (!isset($params[$name])) {
                $params[$name] = $value;
                continue;
            }

            $params[$name] = $this->merge_values(
                $params[$name],
                $value
            );
        }

        return $params;
    }

    /**
     * Объединить значения через запятую без повторов.
     */
    private function merge_values($first, $second)
    {
        $values = [];

        foreach ([$first, $second] as $source) {
            foreach (explode(',', (string) $source) as $value) {
                $value = trim($value);

                if ($value === '') {
                    continue;
                }

                if (!in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }
        }

        return implode(', ', $values);
    }

    /**
     * Получить остаток товара.
     */
    private function get_stock(
        array $params,
        array $record,
        array $attributes
    ) {
        if (
            isset($attributes['available'])
            && strtolower((string) $attributes['available']) === 'false'
        ) {
            return 0;
        }

        if (
            isset($params['Остаток'])
            && $params['Остаток'] !== ''
        ) {
            return $params['Остаток'];
        }

        $outlets = $record['outlets']['outlet'] ?? [];

        foreach ($this->as_list($outlets) as $outlet) {
            if (
                is_array($outlet)
                && isset($outlet['@attributes']['instock'])
                && $outlet['@attributes']['instock'] !== ''
            ) {
                return $outlet['@attributes']['instock'];
            }
        }

        return null;
    }

    /**
     * Получить изображения.
     */
    private function get_images($source)
    {
        $images = [];

        foreach ($this->as_list($source) as $picture) {
            $picture = $this->scalar($picture);

            if (
                $picture === ''
                || !filter_var($picture, FILTER_VALIDATE_URL)
            ) {
                continue;
            }

            $images[] = $picture;
        }

        return array_values(
            array_unique($images)
        );
    }

    /**
     * Получить первое доступное видео.
     */
    private function get_first_video(array $params)
    {
        foreach (['Видео1', 'Видео2'] as $key) {
            if (
                isset($params[$key])
                && $params[$key] !== ''
            ) {
                return $params[$key];
            }
        }

        return '';
    }

    /**
     * Привести значение к строке.
     */
    private function scalar($value)
    {
        if (is_array($value)) {
            return isset($value['@value'])
                ? trim((string) $value['@value'])
                : '';
        }

        if (is_scalar($value)) {
            return trim((string) $value);
        }

        return '';
    }

    /**
     * Привести одиночный элемент или массив к списку.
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
}
