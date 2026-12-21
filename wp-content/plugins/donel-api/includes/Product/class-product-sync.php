<?php

namespace Donel_API\Product;

if (!defined('ABSPATH')) {
    exit;
}

use Donel_API\API\Api_Client;

class Product_Sync
{
    private Api_Client $api_client;

    private const ATTRIBUTES_META_KEY = '_donel_api_attributes';
    private const ATTRIBUTES_SYNC_JOURNAL_META_KEY = '_donel_attribute_sync_journal';

    private const BRANDS_CACHE_KEY = 'donel_api_brands_cache';
    private const BRANDS_CACHE_TTL = HOUR_IN_SECONDS;

    private const BRAND_TAXONOMY = 'product_brand';
    private const SERIES_TAXONOMY = 'product_series';

    private const BRAND_GUID_META_KEY = '_donel_brand_guid';
    private const SERIES_GUID_META_KEY = '_donel_series_guid';

    private const BRAND_TERM_META_KEY = '_donel_brand_term_id';
    private const SERIES_TERM_META_KEY = '_donel_series_term_id';

    private const TERM_SYNC_JOURNAL_META_KEY = '_donel_term_sync_journal';

    private Product_Images $product_images;

    private Product_Categories $product_categories;

    public function __construct(
        Api_Client $api_client,
        Product_Images $product_images,
        Product_Categories $product_categories
    ) {
        $this->api_client = $api_client;
        $this->product_images = $product_images;
        $this->product_categories = $product_categories;
    }


    /**
     * Синхронизировать карточку существующего товара WooCommerce.
     *
     * Артикул берётся из SKU товара.
     *
     * @return array|\WP_Error
     */
    public function sync_product(int $product_id)
    {
        if (!function_exists('wc_get_product')) {
            return new \WP_Error(
                'woocommerce_not_available',
                'WooCommerce недоступен.'
            );
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            return new \WP_Error(
                'product_not_found',
                'Товар WooCommerce не найден.'
            );
        }

        $article = trim((string) $product->get_sku());

        if ($article === '') {
            return new \WP_Error(
                'empty_product_sku',
                'У товара не указан артикул (SKU).'
            );
        }

        // Получаем карточку товара из Donel API.
        $response = $this->api_client->get_product('', $article);

        if (is_wp_error($response)) {
            return $response;
        }

        $data = $response['data'] ?? [];

        if (!is_array($data) || !empty($data['error'])) {
            return new \WP_Error(
                'invalid_product_data',
                $data['message'] ?? 'API Donel вернул некорректные данные товара.'
            );
        }

        $guid = $data['GUID'] ?? '';
        $name = $data['name'] ?? '';

        if (!wp_is_uuid($guid)) {
            return new \WP_Error(
                'invalid_product_guid',
                'В ответе Donel API отсутствует корректный GUID товара.'
            );
        }

        if (!is_string($name) || trim($name) === '') {
            return new \WP_Error(
                'empty_product_name',
                'В ответе Donel API отсутствует название товара.'
            );
        }

        if (!isset($data['description']) || !is_string($data['description'])) {
            return new \WP_Error(
                'empty_product_description',
                'В ответе Donel API отсутствует полное описание товара.'
            );
        }

        // Синхронизируем бренд и серию отдельно от основных данных.
        $brand_series_result = $this->sync_brand_and_series(
            $product,
            $data
        );

        if (is_wp_error($brand_series_result)) {
            $brand_sync_result = [
                'success' => false,
                'message' => $brand_series_result->get_error_message(),
            ];
        } else {
            $brand_sync_result = [
                'success' => true,
                'message' => 'Бренд и серия успешно синхронизированы.',
            ];
        }

        // Обновляем название и только полное описание.
        $product->set_name($name);
        $product->set_description($data['description']);

        // Сохраняем GUID Donel отдельно от SKU.
        $product->update_meta_data('_donel_guid', $guid);

        // Сохраняем основные данные до синхронизации характеристик.
        $product->save();

        // Синхронизируем характеристики, только если API вернул массив properties.
        $attributes_sync_result = [
            'success' => true,
            'message' => 'Характеристики не переданы API. Текущие характеристики сохранены.',
        ];

        if (
            array_key_exists('properties', $data)
            && is_array($data['properties'])
        ) {
            // Получаем актуальный объект после сохранения основных данных.
            $product = wc_get_product($product_id);

            if (!$product) {
                $attributes_sync_result = [
                    'success' => false,
                    'message' => 'Не удалось повторно загрузить товар перед синхронизацией характеристик.',
                ];
            } else {
                $attributes_result = $this->sync_attributes(
                    $product,
                    $data['properties']
                );

                if (is_wp_error($attributes_result)) {
                    $attributes_sync_result = [
                        'success' => false,
                        'message' => $attributes_result->get_error_message(),
                    ];
                } else {
                    $product = wc_get_product($product_id);

                    if (!$product) {
                        $attributes_sync_result = [
                            'success' => false,
                            'message' => 'Не удалось повторно загрузить товар после синхронизации характеристик.',
                        ];
                    } else {
                        $attributes_sync_result = [
                            'success' => true,
                            'message' => 'Характеристики успешно синхронизированы.',
                        ];
                    }
                }
            }
        }

        // Сохраняем основные данные независимо от ошибок бренда и характеристик.
        $product->save();

        // Синхронизируем категории отдельно от основных данных товара.
        $category_result = $this->product_categories->sync_product_categories(
            $product_id
        );

        if (is_wp_error($category_result)) {
            $category_sync_result = [
                'success' => false,
                'message' => $category_result->get_error_message(),
            ];
        } else {
            $category_sync_result = [
                'success'  => true,
                'message'  => 'Категории успешно синхронизированы.',
                'created'  => $category_result['created'] ?? 0,
                'reused'   => $category_result['reused'] ?? 0,
                'assigned' => $category_result['assigned'] ?? 0,
            ];
        }

        // Синхронизируем изображения отдельно от основных данных товара.
        $image_result = [
            'success' => true,
            'message' => 'Изображения не переданы API. Текущие изображения сохранены.',
        ];

        if (isset($data['images']) && is_array($data['images']) && !empty($data['images'])) {
            $image_sync_result = $this->product_images->sync_product_images(
                $product_id,
                $data['images'],
                $guid
            );

            if (is_wp_error($image_sync_result)) {
                $image_result = [
                    'success' => false,
                    'message' => $image_sync_result->get_error_message(),
                ];
            } else {
                $image_result = [
                    'success' => true,
                    'message' => 'Изображения успешно синхронизированы.',
                    'main_id' => $image_sync_result['main_id'] ?? 0,
                    'gallery' => $image_sync_result['gallery'] ?? [],
                ];
            }
        }

        return [
            'product_id' => $product_id,
            'article'    => $article,
            'guid'       => $guid,
            'name'       => $name,
            'brand'      => $brand_sync_result,
            'attributes' => $attributes_sync_result,
            'categories' => $category_sync_result,
            'images'     => $image_result,
        ];
    }
    /**
     * Синхронизировать глобальные атрибуты Donel.
     *
     * @return true|\WP_Error
     */
    private function sync_attributes(
        \WC_Product $product,
        array $properties
    ) {
        $product_id = $product->get_id();

        // Сначала восстанавливаем предыдущую незавершённую синхронизацию.
        $recovery = $this->recover_attribute_sync_journal($product_id);

        if (is_wp_error($recovery)) {
            return $recovery;
        }

        // После восстановления перечитываем товар, чтобы работать
        // с актуальными атрибутами и метаданными.
        $product = wc_get_product($product_id);

        if (!$product) {
            return new \WP_Error(
                'donel_attribute_product_not_found',
                'Не удалось загрузить товар для синхронизации атрибутов.'
            );
        }

        $stored_data = $product->get_meta(
            self::ATTRIBUTES_META_KEY,
            true
        );


        $previous_attributes = [];

        if (
            is_array($stored_data)
            && array_key_exists('version', $stored_data)
        ) {
            // Если это новый формат, проверяем его целостность.
            if (
                (int) $stored_data['version'] !== 2
                || !isset($stored_data['attributes'])
                || !is_array($stored_data['attributes'])
            ) {
                return new \WP_Error(
                    'donel_attributes_meta_invalid',
                    'Обнаружены некорректные метаданные управления атрибутами Donel.'
                );
            }

            $previous_attributes = $stored_data['attributes'];
        } elseif (is_array($stored_data) && !empty($stored_data)) {
            // Миграция старого формата.
            foreach ($stored_data as $old_attribute_id) {
                $old_attribute_id = (int) $old_attribute_id;

                if ($old_attribute_id <= 0) {
                    continue;
                }

                $attribute_object = wc_get_attribute($old_attribute_id);

                if (!$attribute_object) {
                    return new \WP_Error(
                        'donel_migration_attribute_not_found',
                        'Не удалось мигрировать атрибут Donel с ID: '
                            . $old_attribute_id
                    );
                }

                $attribute_slug = (string) $attribute_object->slug;

                $taxonomy = str_starts_with($attribute_slug, 'pa_')
                    ? $attribute_slug
                    : wc_attribute_taxonomy_name($attribute_slug);

                if (!taxonomy_exists($taxonomy)) {
                    return new \WP_Error(
                        'donel_migration_taxonomy_not_found',
                        'Не найдена таксономия атрибута Donel: '
                            . $taxonomy
                    );
                }

                $term_ids = wp_get_object_terms(
                    $product_id,
                    $taxonomy,
                    ['fields' => 'ids']
                );

                if (is_wp_error($term_ids)) {
                    return $term_ids;
                }

                $previous_attributes[$old_attribute_id] = [
                    'taxonomy'       => $taxonomy,
                    'term_ids'       => array_map('intval', $term_ids),
                    'owns_attribute' => false,
                ];
            }
        }


        $product_attributes = $product->get_attributes();

        $new_managed_attributes = [];
        $processed_attributes = [];
        $term_operations = [];
        $position = 0;

        foreach ($properties as $property) {
            if (!is_array($property)) {
                continue;
            }

            $attribute_name = trim((string) ($property['name'] ?? ''));
            $value = trim((string) ($property['value'] ?? ''));
            $dimension = trim((string) ($property['dimension'] ?? ''));

            if (
                $attribute_name === ''
                || str_starts_with($attribute_name, '!_')
                || mb_strtolower($attribute_name) === 'видео'
                || $value === ''
            ) {
                continue;
            }

            if ($dimension !== '') {
                $value .= ' ' . $dimension;
            }

            $attribute_id = $this->get_or_create_attribute($attribute_name);

            if (is_wp_error($attribute_id)) {
                return $attribute_id;
            }

            $attribute_id = (int) $attribute_id;

            if (isset($processed_attributes[$attribute_id])) {
                continue;
            }

            $processed_attributes[$attribute_id] = true;

            $attribute_object = wc_get_attribute($attribute_id);

            if (!$attribute_object) {
                return new \WP_Error(
                    'donel_attribute_not_found',
                    'Не удалось получить глобальный атрибут: ' . $attribute_name
                );
            }

            $attribute_slug = (string) $attribute_object->slug;

            $taxonomy = str_starts_with($attribute_slug, 'pa_')
                ? $attribute_slug
                : wc_attribute_taxonomy_name($attribute_slug);

            if (!taxonomy_exists($taxonomy)) {
                register_taxonomy(
                    $taxonomy,
                    ['product'],
                    [
                        'hierarchical' => false,
                        'show_ui'      => false,
                        'query_var'    => true,
                        'rewrite'      => false,
                        'public'       => false,
                        'show_in_rest' => false,
                    ]
                );
            }

            $term = term_exists($value, $taxonomy);

            if (!$term) {
                $term = wp_insert_term($value, $taxonomy);
            }

            if (is_wp_error($term)) {
                return $term;
            }

            $term_id = is_array($term)
                ? (int) $term['term_id']
                : (int) $term;

            if ($term_id <= 0) {
                return new \WP_Error(
                    'donel_attribute_term_error',
                    'Не удалось получить значение атрибута: ' . $attribute_name
                );
            }

            $existing_attribute = null;
            $existing_attribute_key = null;

            foreach ($product_attributes as $key => $attribute) {
                if (
                    $attribute instanceof \WC_Product_Attribute
                    && (int) $attribute->get_id() === $attribute_id
                ) {
                    $existing_attribute = $attribute;
                    $existing_attribute_key = $key;
                    break;
                }
            }

            $current_term_ids = wp_get_object_terms(
                $product_id,
                $taxonomy,
                ['fields' => 'ids']
            );

            if (is_wp_error($current_term_ids)) {
                return $current_term_ids;
            }

            $current_term_ids = array_map('intval', $current_term_ids);

            $previous_data = $previous_attributes[$attribute_id] ?? [];

            $previous_managed_ids = [];

            if (
                is_array($previous_data)
                && isset($previous_data['term_ids'])
                && is_array($previous_data['term_ids'])
            ) {
                $previous_managed_ids = array_map(
                    'intval',
                    $previous_data['term_ids']
                );
            }

            if (
                is_array($previous_data)
                && array_key_exists('owns_attribute', $previous_data)
            ) {
                $owns_attribute = (bool) $previous_data['owns_attribute'];
            } else {
                $owns_attribute = (
                    $existing_attribute === null
                    && empty($current_term_ids)
                );
            }

            $new_managed_term_ids = [];
            $add_term_ids = [];

            if (in_array($term_id, $current_term_ids, true)) {
                if (in_array($term_id, $previous_managed_ids, true)) {
                    $new_managed_term_ids[] = $term_id;
                }
            } else {
                $add_term_ids[] = $term_id;
                $new_managed_term_ids[] = $term_id;
            }

            $obsolete_term_ids = array_values(
                array_diff($previous_managed_ids, [$term_id])
            );

            if (!isset($term_operations[$taxonomy])) {
                $term_operations[$taxonomy] = [
                    'taxonomy'        => $taxonomy,
                    'add_term_ids'    => [],
                    'remove_term_ids' => [],
                ];
            }

            $term_operations[$taxonomy]['add_term_ids'] = array_values(
                array_unique(
                    array_merge(
                        $term_operations[$taxonomy]['add_term_ids'],
                        $add_term_ids
                    )
                )
            );

            $term_operations[$taxonomy]['remove_term_ids'] = array_values(
                array_unique(
                    array_merge(
                        $term_operations[$taxonomy]['remove_term_ids'],
                        $obsolete_term_ids
                    )
                )
            );

            // Рассчитываем итоговый набор терминов до применения изменений.
            $final_term_ids = array_values(
                array_unique(
                    array_merge(
                        array_diff($current_term_ids, $obsolete_term_ids),
                        $add_term_ids
                    )
                )
            );

            $attribute = $existing_attribute ?: new \WC_Product_Attribute();

            $attribute->set_id($attribute_id);
            $attribute->set_name($taxonomy);
            $attribute->set_options($final_term_ids);

            if (!$existing_attribute) {
                $attribute->set_position($position);
                $attribute->set_visible(true);
                $attribute->set_variation(false);
            }

            if (
                $existing_attribute_key !== null
                && $existing_attribute_key !== $taxonomy
            ) {
                unset($product_attributes[$existing_attribute_key]);
            }

            $product_attributes[$taxonomy] = $attribute;

            $new_managed_attributes[$attribute_id] = [
                'taxonomy'       => $taxonomy,
                'term_ids'       => $new_managed_term_ids,
                'owns_attribute' => $owns_attribute,
            ];

            $position++;
        }

        // Обрабатываем атрибуты, которые раньше управлялись Donel,
        // но теперь отсутствуют в ответе API.
        foreach ($previous_attributes as $old_id => $old_data) {
            $old_id = (int) $old_id;

            if (
                $old_id <= 0
                || isset($new_managed_attributes[$old_id])
                || !is_array($old_data)
            ) {
                continue;
            }

            $old_taxonomy = $old_data['taxonomy'] ?? '';

            if (
                !is_string($old_taxonomy)
                || $old_taxonomy === ''
                || !taxonomy_exists($old_taxonomy)
            ) {
                continue;
            }

            $old_term_ids = $old_data['term_ids'] ?? [];

            if (!is_array($old_term_ids)) {
                $old_term_ids = [];
            }

            $old_term_ids = array_values(
                array_unique(array_map('intval', $old_term_ids))
            );

            if (!isset($term_operations[$old_taxonomy])) {
                $term_operations[$old_taxonomy] = [
                    'taxonomy'        => $old_taxonomy,
                    'add_term_ids'    => [],
                    'remove_term_ids' => [],
                ];
            }

            $term_operations[$old_taxonomy]['remove_term_ids'] = array_values(
                array_unique(
                    array_merge(
                        $term_operations[$old_taxonomy]['remove_term_ids'],
                        $old_term_ids
                    )
                )
            );

            $remaining_term_ids = wp_get_object_terms(
                $product_id,
                $old_taxonomy,
                ['fields' => 'ids']
            );

            if (is_wp_error($remaining_term_ids)) {
                return $remaining_term_ids;
            }

            $remaining_term_ids = array_values(
                array_diff(
                    array_map('intval', $remaining_term_ids),
                    $old_term_ids
                )
            );

            foreach ($product_attributes as $key => $attribute) {
                if (
                    !$attribute instanceof \WC_Product_Attribute
                    || (int) $attribute->get_id() !== $old_id
                ) {
                    continue;
                }

                $owns_attribute = !empty($old_data['owns_attribute']);

                if ($owns_attribute && empty($remaining_term_ids)) {
                    unset($product_attributes[$key]);
                    continue;
                }

                $attribute->set_options($remaining_term_ids);
                $product_attributes[$key] = $attribute;
            }
        }

        // Подготавливаем сериализуемое представление атрибутов товара.
        $attributes_data = [];

        foreach ($product_attributes as $key => $attribute) {
            if (!$attribute instanceof \WC_Product_Attribute) {
                continue;
            }

            $attributes_data[$key] = $attribute->get_data();
        }

        // Журнал содержит полный план, необходимый для повторного выполнения.
        $journal = [
            'version' => 1,
            'term_operations' => array_values($term_operations),
            'product_attributes' => $attributes_data,
            'managed_attributes' => [
                'version'    => 2,
                'attributes' => $new_managed_attributes,
            ],
        ];

        update_post_meta(
            $product_id,
            self::ATTRIBUTES_SYNC_JOURNAL_META_KEY,
            $journal
        );

        // Проверяем, что журнал действительно записан.
        $saved_journal = get_post_meta(
            $product_id,
            self::ATTRIBUTES_SYNC_JOURNAL_META_KEY,
            true
        );

        if ($saved_journal !== $journal) {
            return new \WP_Error(
                'donel_attribute_journal_save_failed',
                'Не удалось сохранить журнал синхронизации атрибутов.'
            );
        }

        return $this->apply_attribute_sync_journal(
            $product_id,
            $journal,
            $product
        );
    }

    /**
     * Восстановить незавершённую синхронизацию атрибутов.
     *
     * @return true|\WP_Error
     */
    private function recover_attribute_sync_journal(int $product_id)
    {
        $journal = get_post_meta(
            $product_id,
            self::ATTRIBUTES_SYNC_JOURNAL_META_KEY,
            true
        );

        if (empty($journal)) {
            return true;
        }

        if (
            !is_array($journal)
            || (int) ($journal['version'] ?? 0) !== 1
            || !isset($journal['term_operations'])
            || !is_array($journal['term_operations'])
            || !isset($journal['product_attributes'])
            || !is_array($journal['product_attributes'])
            || !isset($journal['managed_attributes'])
            || !is_array($journal['managed_attributes'])
        ) {
            return new \WP_Error(
                'donel_attribute_journal_invalid',
                'Обнаружен некорректный журнал синхронизации атрибутов Donel. '
                    . 'Автоматическое восстановление невозможно.'
            );
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            return new \WP_Error(
                'donel_attribute_product_not_found',
                'Не удалось загрузить товар для восстановления атрибутов.'
            );
        }

        return $this->apply_attribute_sync_journal(
            $product_id,
            $journal,
            $product
        );
    }


    /**
     * Применить или повторить операции из журнала атрибутов.
     *
     * @return true|\WP_Error
     */
    private function apply_attribute_sync_journal(
        int $product_id,
        array $journal,
        \WC_Product $product
    ) {
        // 1. Проверяем общую структуру журнала.
        if (
            (int) ($journal['version'] ?? 0) !== 1
            || !isset($journal['term_operations'])
            || !is_array($journal['term_operations'])
            || !isset($journal['product_attributes'])
            || !is_array($journal['product_attributes'])
            || !isset($journal['managed_attributes'])
            || !is_array($journal['managed_attributes'])
            || (int) ($journal['managed_attributes']['version'] ?? 0) !== 2
            || !isset($journal['managed_attributes']['attributes'])
            || !is_array($journal['managed_attributes']['attributes'])
        ) {
            return new \WP_Error(
                'donel_attribute_journal_invalid',
                'Некорректная структура журнала синхронизации атрибутов.'
            );
        }

        // 2. Полностью подготавливаем атрибуты товара.
        $product_attributes = [];

        foreach ($journal['product_attributes'] as $key => $data) {
            if (
                !is_array($data)
                || !isset($data['id'], $data['name'])
                || !isset($data['options'])
                || !is_array($data['options'])
            ) {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Не удалось восстановить атрибут товара из журнала.'
                );
            }

            $attribute_id = (int) $data['id'];
            $attribute_name = (string) $data['name'];

            if ($attribute_id < 0 || $attribute_name === '') {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Обнаружены некорректные данные атрибута товара.'
                );
            }

            $options = [];

            foreach ($data['options'] as $option) {
                if (!is_int($option) && !is_string($option)) {
                    return new \WP_Error(
                        'donel_attribute_journal_invalid',
                        'Обнаружено некорректное значение атрибута товара.'
                    );
                }

                $options[] = $option;
            }

            $attribute = new \WC_Product_Attribute();

            $attribute->set_id($attribute_id);
            $attribute->set_name($attribute_name);
            $attribute->set_options($options);
            $attribute->set_position((int) ($data['position'] ?? 0));
            $attribute->set_visible((bool) ($data['visible'] ?? false));
            $attribute->set_variation((bool) ($data['variation'] ?? false));

            $product_attributes[$key] = $attribute;
        }

        // 3. Проверяем все операции с терминами до изменения базы.
        $validated_operations = [];

        foreach ($journal['term_operations'] as $operation) {
            if (!is_array($operation)) {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Некорректная операция в журнале атрибутов.'
                );
            }

            $taxonomy = $operation['taxonomy'] ?? '';

            if (
                !is_string($taxonomy)
                || $taxonomy === ''
                || !taxonomy_exists($taxonomy)
            ) {
                return new \WP_Error(
                    'donel_attribute_journal_taxonomy_missing',
                    'Не найдена таксономия из журнала атрибутов: '
                        . (string) $taxonomy
                );
            }

            $add_term_ids = $operation['add_term_ids'] ?? [];
            $remove_term_ids = $operation['remove_term_ids'] ?? [];

            if (
                !is_array($add_term_ids)
                || !is_array($remove_term_ids)
            ) {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Некорректный список терминов в журнале атрибутов.'
                );
            }

            $normalize_term_ids = static function (array $ids): array {
                $normalized = [];

                foreach ($ids as $id) {
                    if (
                        (!is_int($id) && !is_string($id))
                        || !ctype_digit((string) $id)
                        || (int) $id <= 0
                    ) {
                        return [];
                    }

                    $normalized[] = (int) $id;
                }

                return array_values(array_unique($normalized));
            };

            $normalized_add_ids = $normalize_term_ids($add_term_ids);
            $normalized_remove_ids = $normalize_term_ids($remove_term_ids);

            if (
                count($normalized_add_ids) !== count($add_term_ids)
                || count($normalized_remove_ids) !== count($remove_term_ids)
            ) {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Журнал содержит некорректные ID терминов.'
                );
            }

            // Один термин не должен одновременно удаляться и добавляться.
            $normalized_remove_ids = array_values(
                array_diff($normalized_remove_ids, $normalized_add_ids)
            );

            // Проверяем существование всех терминов для добавления.
            foreach ($normalized_add_ids as $term_id) {
                $term = get_term($term_id, $taxonomy);

                if (!$term || is_wp_error($term)) {
                    return new \WP_Error(
                        'donel_attribute_journal_term_missing',
                        sprintf(
                            'Термин ID %d не найден в таксономии %s.',
                            $term_id,
                            $taxonomy
                        )
                    );
                }
            }

            $validated_operations[] = [
                'taxonomy'        => $taxonomy,
                'add_term_ids'    => $normalized_add_ids,
                'remove_term_ids' => $normalized_remove_ids,
            ];
        }

        // 4. Проверяем метаданные управления атрибутами.
        foreach (
            $journal['managed_attributes']['attributes']
            as $attribute_id => $attribute_data
        ) {
            if (
                !is_array($attribute_data)
                || !isset($attribute_data['taxonomy'])
                || !is_string($attribute_data['taxonomy'])
                || $attribute_data['taxonomy'] === ''
                || !isset($attribute_data['term_ids'])
                || !is_array($attribute_data['term_ids'])
                || !array_key_exists('owns_attribute', $attribute_data)
            ) {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Некорректные метаданные управления атрибутами.'
                );
            }

            if ((int) $attribute_id <= 0) {
                return new \WP_Error(
                    'donel_attribute_journal_invalid',
                    'Некорректный ID управляемого атрибута.'
                );
            }

            foreach ($attribute_data['term_ids'] as $term_id) {
                if (
                    (!is_int($term_id) && !is_string($term_id))
                    || !ctype_digit((string) $term_id)
                    || (int) $term_id <= 0
                ) {
                    return new \WP_Error(
                        'donel_attribute_journal_invalid',
                        'Некорректный ID управляемого термина.'
                    );
                }
            }
        }


        // Проверяем соответствие управляемых атрибутов атрибутам товара.
        $product_attributes_by_id = [];

        foreach ($product_attributes as $attribute) {
            $attribute_id = (int) $attribute->get_id();

            if ($attribute_id > 0) {
                $product_attributes_by_id[$attribute_id] = $attribute;
            }
        }

        foreach (
            $journal['managed_attributes']['attributes']
            as $attribute_id => $attribute_data
        ) {
            $attribute_id = (int) $attribute_id;
            $taxonomy = $attribute_data['taxonomy'];

            if (!taxonomy_exists($taxonomy)) {
                return new \WP_Error(
                    'donel_attribute_journal_taxonomy_missing',
                    'Не найдена таксономия управляемого атрибута: ' . $taxonomy
                );
            }

            if (!isset($product_attributes_by_id[$attribute_id])) {
                return new \WP_Error(
                    'donel_attribute_journal_mismatch',
                    'Управляемый атрибут отсутствует среди атрибутов товара. ID: '
                        . $attribute_id
                );
            }

            if ($product_attributes_by_id[$attribute_id]->get_name() !== $taxonomy) {
                return new \WP_Error(
                    'donel_attribute_journal_mismatch',
                    'Таксономия управляемого атрибута не совпадает с атрибутом товара. ID: '
                        . $attribute_id
                );
            }

            foreach ($attribute_data['term_ids'] as $term_id) {
                $term = get_term((int) $term_id, $taxonomy);

                if (!$term || is_wp_error($term)) {
                    return new \WP_Error(
                        'donel_attribute_journal_term_missing',
                        sprintf(
                            'Управляемый термин ID %d не найден в таксономии %s.',
                            $term_id,
                            $taxonomy
                        )
                    );
                }
            }
        }


        // 5. Все проверки пройдены. Применяем операции с терминами.
        foreach ($validated_operations as $operation) {
            $taxonomy = $operation['taxonomy'];
            $add_term_ids = $operation['add_term_ids'];
            $remove_term_ids = $operation['remove_term_ids'];

            if (!empty($remove_term_ids)) {
                $removed = wp_remove_object_terms(
                    $product_id,
                    $remove_term_ids,
                    $taxonomy
                );

                if (is_wp_error($removed)) {
                    return $removed;
                }
            }

            if (!empty($add_term_ids)) {
                $current_term_ids = wp_get_object_terms(
                    $product_id,
                    $taxonomy,
                    ['fields' => 'ids']
                );

                if (is_wp_error($current_term_ids)) {
                    return $current_term_ids;
                }

                $current_term_ids = array_map('intval', $current_term_ids);

                $missing_term_ids = array_values(
                    array_diff($add_term_ids, $current_term_ids)
                );

                if (!empty($missing_term_ids)) {
                    $result = wp_set_object_terms(
                        $product_id,
                        $missing_term_ids,
                        $taxonomy,
                        true
                    );

                    if (is_wp_error($result)) {
                        return $result;
                    }
                }
            }
        }

        // 6. Сохраняем атрибуты товара.
        $product->set_attributes($product_attributes);

        try {
            $saved_product_id = $product->save();
        } catch (\Throwable $exception) {
            return new \WP_Error(
                'donel_attribute_product_save_failed',
                'Не удалось сохранить атрибуты товара: '
                    . $exception->getMessage()
            );
        }

        if (!$saved_product_id) {
            return new \WP_Error(
                'donel_attribute_product_save_failed',
                'WooCommerce не подтвердил сохранение атрибутов товара.'
            );
        }

        // 7. Сохраняем метаданные управления атрибутами.
        update_post_meta(
            $product_id,
            self::ATTRIBUTES_META_KEY,
            $journal['managed_attributes']
        );

        $saved_managed_attributes = get_post_meta(
            $product_id,
            self::ATTRIBUTES_META_KEY,
            true
        );

        if ($saved_managed_attributes !== $journal['managed_attributes']) {
            return new \WP_Error(
                'donel_attribute_meta_save_failed',
                'Не удалось сохранить метаданные управления атрибутами.'
            );
        }

        // 8. Удаляем журнал только после успешного завершения.
        $deleted = delete_post_meta(
            $product_id,
            self::ATTRIBUTES_SYNC_JOURNAL_META_KEY
        );

        if (
            !$deleted
            && metadata_exists(
                'post',
                $product_id,
                self::ATTRIBUTES_SYNC_JOURNAL_META_KEY
            )
        ) {
            return new \WP_Error(
                'donel_attribute_journal_delete_failed',
                'Не удалось удалить журнал синхронизации атрибутов.'
            );
        }

        return true;
    }


    /**
     * Синхронизировать бренд и серию товара.
     *
     * @return true|\WP_Error
     */
    private function sync_brand_and_series(
        \WC_Product $product,
        array $data
    ) {
        $brand_name = isset($data['brand']) && is_string($data['brand'])
            ? trim($data['brand'])
            : '';

        // Если бренд отсутствует, существующие назначения не трогаем.
        if ($brand_name === '') {
            return true;
        }

        $series_name = isset($data['series']) && is_string($data['series'])
            ? trim($data['series'])
            : '';

        // Получаем справочник брендов и серий Donel.
        $brands = $this->get_brands_data();

        if (is_wp_error($brands)) {
            return $brands;
        }

        // Ищем бренд по точному названию.
        $matched_brands = [];

        foreach ($brands as $brand) {
            if (!is_array($brand)) {
                continue;
            }

            $name = trim((string) ($brand['name'] ?? ''));

            if (
                $name !== ''
                && $this->normalize_attribute_name($name)
                === $this->normalize_attribute_name($brand_name)
            ) {
                $matched_brands[] = $brand;
            }
        }

        if (count($matched_brands) === 0) {
            return new \WP_Error(
                'donel_brand_not_found',
                'Бренд не найден в справочнике Donel: ' . $brand_name
            );
        }

        if (count($matched_brands) > 1) {
            return new \WP_Error(
                'donel_brand_ambiguous',
                'В справочнике Donel найдено несколько брендов с названием: '
                    . $brand_name
            );
        }

        $brand_data = $matched_brands[0];
        $brand_guid = trim((string) ($brand_data['GUID'] ?? ''));

        if (!wp_is_uuid($brand_guid)) {
            return new \WP_Error(
                'donel_brand_invalid_guid',
                'У бренда Donel отсутствует корректный GUID: ' . $brand_name
            );
        }

        $series_guid = '';

        // Серия ищется только внутри найденного бренда.
        if ($series_name !== '') {
            $series_list = $brand_data['series'] ?? [];

            if (!is_array($series_list)) {
                return new \WP_Error(
                    'donel_series_list_invalid',
                    'Некорректный список серий бренда: ' . $brand_name
                );
            }

            $matched_series = [];

            foreach ($series_list as $series) {
                if (!is_array($series)) {
                    continue;
                }

                $name = trim((string) ($series['name'] ?? ''));

                if (
                    $name !== ''
                    && $this->normalize_attribute_name($name)
                    === $this->normalize_attribute_name($series_name)
                ) {
                    $matched_series[] = $series;
                }
            }

            if (count($matched_series) === 0) {
                return new \WP_Error(
                    'donel_series_not_found',
                    'Серия не найдена в справочнике бренда '
                        . $brand_name . ': ' . $series_name
                );
            }

            if (count($matched_series) > 1) {
                return new \WP_Error(
                    'donel_series_ambiguous',
                    'В справочнике бренда найдено несколько серий с названием: '
                        . $series_name
                );
            }

            $series_guid = trim(
                (string) ($matched_series[0]['GUID'] ?? '')
            );

            if (!wp_is_uuid($series_guid)) {
                return new \WP_Error(
                    'donel_series_invalid_guid',
                    'У серии Donel отсутствует корректный GUID: ' . $series_name
                );
            }
        }

        // Получаем или создаём термин бренда.
        $brand_term_id = $this->get_or_create_brand_term($brand_name);

        if (is_wp_error($brand_term_id)) {
            return $brand_term_id;
        }

        // Если серия отсутствует в ответе товара, её не меняем.
        $series_term_id = null;

        if ($series_name !== '') {
            $series_term_id = $this->get_or_create_series_term(
                $series_name,
                $brand_guid
            );

            if (is_wp_error($series_term_id)) {
                return $series_term_id;
            }
        }

        // Обновляем назначение бренда, сохраняя ручные термины.
        $result = $this->sync_managed_term(
            $product,
            self::BRAND_TAXONOMY,
            $brand_term_id,
            self::BRAND_TERM_META_KEY
        );

        if (is_wp_error($result)) {
            return $result;
        }

        $product->update_meta_data(
            self::BRAND_GUID_META_KEY,
            $brand_guid
        );

        // Обновляем серию только при наличии её в ответе API.
        if ($series_term_id !== null) {
            $result = $this->sync_managed_term(
                $product,
                self::SERIES_TAXONOMY,
                $series_term_id,
                self::SERIES_TERM_META_KEY
            );

            if (is_wp_error($result)) {
                return $result;
            }

            $product->update_meta_data(
                self::SERIES_GUID_META_KEY,
                $series_guid
            );
        }

        return true;
    }

    /**
     * Получить справочник брендов Donel с кешированием.
     *
     * @return array|\WP_Error
     */
    private function get_brands_data()
    {
        $cached = get_transient(self::BRANDS_CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $response = $this->api_client->get_brands();

        if (is_wp_error($response)) {
            return $response;
        }

        $brands = $response['data']['brand'] ?? null;

        if (!is_array($brands)) {
            return new \WP_Error(
                'donel_brands_invalid_response',
                'API Donel вернул некорректный список брендов.'
            );
        }

        set_transient(
            self::BRANDS_CACHE_KEY,
            $brands,
            self::BRANDS_CACHE_TTL
        );

        return $brands;
    }

    /**
     * Найти или создать термин бренда.
     *
     * @return int|\WP_Error
     */
    private function get_or_create_brand_term(string $name)
    {
        $terms = get_terms([
            'taxonomy'   => self::BRAND_TAXONOMY,
            'hide_empty' => false,
        ]);

        if (is_wp_error($terms)) {
            return $terms;
        }

        $matched = [];

        foreach ($terms as $term) {
            if (
                $this->normalize_attribute_name($term->name)
                === $this->normalize_attribute_name($name)
            ) {
                $matched[] = $term;
            }
        }

        if (count($matched) > 1) {
            return new \WP_Error(
                'donel_brand_term_ambiguous',
                'В WooCommerce найдено несколько терминов бренда: ' . $name
            );
        }

        if (count($matched) === 1) {
            return (int) $matched[0]->term_id;
        }

        $result = wp_insert_term(
            $name,
            self::BRAND_TAXONOMY,
            ['parent' => 0]
        );

        if (is_wp_error($result)) {
            // На случай, если термин был создан параллельно.
            $terms = get_terms([
                'taxonomy'   => self::BRAND_TAXONOMY,
                'hide_empty' => false,
            ]);

            if (!is_wp_error($terms)) {
                foreach ($terms as $term) {
                    if (
                        $this->normalize_attribute_name($term->name)
                        === $this->normalize_attribute_name($name)
                    ) {
                        return (int) $term->term_id;
                    }
                }
            }

            return $result;
        }

        return (int) $result['term_id'];
    }

    /**
     * Найти или создать термин серии.
     *
     * Slug включает GUID бренда, поэтому одинаковые названия серий
     * разных брендов не будут объединяться.
     *
     * @return int|\WP_Error
     */
    private function get_or_create_series_term(
        string $name,
        string $brand_guid
    ) {
        $series_slug = sanitize_title($name);

        if ($series_slug === '') {
            $series_slug = 'series';
        }

        $series_slug .= '-' . substr(
            md5(strtolower($brand_guid)),
            0,
            8
        );

        $existing = get_term_by(
            'slug',
            $series_slug,
            self::SERIES_TAXONOMY
        );

        if ($existing instanceof \WP_Term) {
            return (int) $existing->term_id;
        }

        $result = wp_insert_term(
            $name,
            self::SERIES_TAXONOMY,
            [
                'slug' => $series_slug,
            ]
        );

        if (is_wp_error($result)) {
            // Повторно проверяем термин на случай параллельного создания.
            $existing = get_term_by(
                'slug',
                $series_slug,
                self::SERIES_TAXONOMY
            );

            if ($existing instanceof \WP_Term) {
                return (int) $existing->term_id;
            }

            return $result;
        }

        return (int) $result['term_id'];
    }

    /**
     * Обновить назначение управляемого термина.
     *
     * Использует журнал для восстановления после аварийного завершения.
     * Ручные термины не удаляются.
     *
     * @return true|\WP_Error
     */
    private function sync_managed_term(
        \WC_Product $product,
        string $taxonomy,
        int $new_term_id,
        string $meta_key
    ) {
        $product_id = $product->get_id();

        // Сначала завершаем предыдущую незавершённую операцию.
        $recovery = $this->recover_term_sync_journal($product_id);

        if (is_wp_error($recovery)) {
            return $recovery;
        }

        $previous_term_id = absint(
            get_post_meta($product_id, $meta_key, true)
        );

        $current_term_ids = wp_get_object_terms(
            $product_id,
            $taxonomy,
            ['fields' => 'ids']
        );

        if (is_wp_error($current_term_ids)) {
            return $current_term_ids;
        }

        $current_term_ids = array_map('intval', $current_term_ids);

        // Если новый термин уже назначен вручную,
        // интеграция не должна получать право его удалять.
        $new_term_is_managed = (
            !in_array($new_term_id, $current_term_ids, true)
            || $previous_term_id === $new_term_id
        );

        // Сначала сохраняем журнал непосредственно в базу.
        $journal = [
            'taxonomy'          => $taxonomy,
            'meta_key'          => $meta_key,
            'old_term_id'       => $previous_term_id,
            'new_term_id'       => $new_term_id,
            'new_term_managed'  => $new_term_is_managed,
        ];

        update_post_meta(
            $product_id,
            self::TERM_SYNC_JOURNAL_META_KEY,
            $journal
        );

        // Выполняем операцию по сохранённому журналу.
        return $this->apply_term_sync_journal(
            $product_id,
            $journal
        );
    }

    /**
     * Восстановить незавершённую операцию синхронизации термина.
     *
     * @return true|\WP_Error
     */
    private function recover_term_sync_journal(int $product_id)
    {
        $journal = get_post_meta(
            $product_id,
            self::TERM_SYNC_JOURNAL_META_KEY,
            true
        );

        if (empty($journal)) {
            return true;
        }

        if (
            !is_array($journal)
            || empty($journal['taxonomy'])
            || empty($journal['meta_key'])
            || !isset($journal['old_term_id'])
            || !isset($journal['new_term_id'])
            || !isset($journal['new_term_managed'])
        ) {
            return new \WP_Error(
                'donel_term_journal_invalid',
                'Обнаружен некорректный журнал синхронизации терминов Donel. '
                    . 'Автоматическое восстановление невозможно.'
            );
        }

        return $this->apply_term_sync_journal(
            $product_id,
            $journal
        );
    }

    /**
     * Выполнить или повторить операцию из журнала.
     *
     * Операции идемпотентны: повторное выполнение не создаёт
     * повторных назначений и не удаляет ручные термины.
     *
     * @return true|\WP_Error
     */
    private function apply_term_sync_journal(
        int $product_id,
        array $journal
    ) {
        $taxonomy = (string) $journal['taxonomy'];
        $meta_key = (string) $journal['meta_key'];

        $old_term_id = absint($journal['old_term_id']);
        $new_term_id = absint($journal['new_term_id']);

        $new_term_is_managed = (bool) $journal['new_term_managed'];

        if (
            !taxonomy_exists($taxonomy)
            || $meta_key === ''
            || $new_term_id <= 0
        ) {
            return new \WP_Error(
                'donel_term_journal_invalid',
                'Данные журнала синхронизации терминов Donel некорректны.'
            );
        }

        $current_term_ids = wp_get_object_terms(
            $product_id,
            $taxonomy,
            ['fields' => 'ids']
        );

        if (is_wp_error($current_term_ids)) {
            return $current_term_ids;
        }

        $current_term_ids = array_map('intval', $current_term_ids);

        // Удаляем только прежний термин, которым управляла интеграция.
        if (
            $old_term_id > 0
            && $old_term_id !== $new_term_id
            && in_array($old_term_id, $current_term_ids, true)
        ) {
            $removed = wp_remove_object_terms(
                $product_id,
                [$old_term_id],
                $taxonomy
            );

            if (is_wp_error($removed)) {
                return $removed;
            }
        }

        // Добавляем новый термин только в том случае,
        // если интеграция должна им управлять.
        if ($new_term_is_managed) {
            $current_term_ids = wp_get_object_terms(
                $product_id,
                $taxonomy,
                ['fields' => 'ids']
            );

            if (is_wp_error($current_term_ids)) {
                return $current_term_ids;
            }

            $current_term_ids = array_map('intval', $current_term_ids);

            if (!in_array($new_term_id, $current_term_ids, true)) {
                $result = wp_set_object_terms(
                    $product_id,
                    [$new_term_id],
                    $taxonomy,
                    true
                );

                if (is_wp_error($result)) {
                    return $result;
                }
            }
        }

        // Фиксируем итоговое состояние непосредственно в базе.
        update_post_meta(
            $product_id,
            $meta_key,
            $new_term_is_managed ? $new_term_id : 0
        );

        // Журнал удаляем только после успешного завершения операции.
        delete_post_meta(
            $product_id,
            self::TERM_SYNC_JOURNAL_META_KEY
        );

        return true;
    }

    /**
     * Нормализовать название атрибута.
     */
    private function normalize_attribute_name(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+/u', ' ', $name);

        if (function_exists('mb_strtolower')) {
            return mb_strtolower($name, 'UTF-8');
        }

        return strtolower($name);
    }

    /**
     * Получить slug глобального атрибута.
     *
     * Сохраняем кириллицу и ограничиваем длину 28 байтами.
     */
    private function get_attribute_slug(string $name): string
    {
        $slug = $this->normalize_attribute_name($name);

        // Заменяем пробелы и прочие разделители дефисами.
        $slug = preg_replace('/[^\p{L}\p{N}_-]+/u', '-', $slug);
        $slug = trim($slug, '-');

        // WooCommerce допускает не более 28 байт для slug.
        $characters = preg_split('//u', $slug, -1, PREG_SPLIT_NO_EMPTY);

        $result = '';

        foreach ($characters as $character) {
            if (strlen($result . $character) > 28) {
                break;
            }

            $result .= $character;
        }

        return rtrim($result, '-');
    }

    /**
     * Найти существующий глобальный атрибут или создать новый.
     *
     * Сначала ищем по названию, чтобы повторно использовать
     * атрибуты, созданные предыдущими попытками синхронизации.
     *
     * @return int|\WP_Error
     */
    private function get_or_create_attribute(string $name)
    {
        $normalized_name = $this->normalize_attribute_name($name);

        $attributes = wc_get_attribute_taxonomies();

        // Ищем существующий атрибут по отображаемому названию.
        foreach ($attributes as $attribute) {
            if (
                $this->normalize_attribute_name($attribute->attribute_label)
                === $normalized_name
            ) {
                return (int) $attribute->attribute_id;
            }
        }

        $slug = $this->get_attribute_slug($name);

        $attribute_id = wc_create_attribute([
            'name'         => $name,
            'slug'         => $slug,
            'type'         => 'select',
            'order_by'     => 'menu_order',
            'has_archives' => false,
        ]);

        if (is_wp_error($attribute_id)) {
            return $attribute_id;
        }

        if (!$attribute_id) {
            return new \WP_Error(
                'donel_attribute_create_error',
                'Не удалось создать глобальный атрибут: ' . $name
            );
        }

        // Регистрируем таксономию созданного атрибута.
        $taxonomy = wc_attribute_taxonomy_name($slug);

        if (!taxonomy_exists($taxonomy)) {
            register_taxonomy(
                $taxonomy,
                ['product'],
                [
                    'hierarchical' => false,
                    'show_ui'      => false,
                    'query_var'    => true,
                    'rewrite'      => false,
                    'public'       => false,
                    'show_in_rest' => false,
                ]
            );
        }

        return (int) $attribute_id;
    }
}
