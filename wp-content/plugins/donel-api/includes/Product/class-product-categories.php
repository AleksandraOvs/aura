<?php

namespace Donel_API\Product;

if (!defined('ABSPATH')) {
    exit;
}

use Donel_API\API\Api_Client;

class Product_Categories
{
    private Api_Client $api_client;

    private const STRUCTURE_CACHE_PREFIX = 'donel_api_structure_';

    private const STRUCTURE_CACHE_TTL = HOUR_IN_SECONDS;

    private const CATEGORY_MAPPING_META_PREFIX = '_donel_category_mapping_';

    private const CATEGORY_MAPPING_PREFIX = '_donel_api_category_';

    public function __construct(Api_Client $api_client)
    {
        $this->api_client = $api_client;
    }

    /**
     * Синхронизировать категории существующего товара.
     *
     * Только добавляет категории.
     * Существующие назначения не удаляет.
     *
     * @param int $product_id
     *
     * @return array|\WP_Error
     */
    public function sync_product_categories(int $product_id)
    {
        $product = wc_get_product($product_id);

        if (!$product) {
            return new \WP_Error(
                'donel_categories_product_not_found',
                'Товар WooCommerce не найден.'
            );
        }

        $product_guid = trim(
            (string) $product->get_meta('_donel_guid')
        );

        $brand_guid = trim(
            (string) $product->get_meta('_donel_brand_guid')
        );

        if ($product_guid === '' || !wp_is_uuid($product_guid)) {
            return new \WP_Error(
                'donel_categories_product_guid_missing',
                'У товара отсутствует корректный GUID Donel.'
            );
        }

        if ($brand_guid === '' || !wp_is_uuid($brand_guid)) {
            return new \WP_Error(
                'donel_categories_brand_guid_missing',
                'У товара отсутствует корректный GUID бренда Donel.'
            );
        }

        $parts = $this->get_brand_structure($brand_guid);

        if (is_wp_error($parts)) {
            return $parts;
        }

        $stats = [
            'created'  => 0,
            'reused'   => 0,
            'assigned' => 0,
        ];

        $category_ids = [];

        $result = $this->process_category_tree(
            $parts,
            $product_guid,
            $product->get_sku(),
            $brand_guid,
            0,
            [],
            $category_ids,
            $stats
        );

        if (is_wp_error($result)) {
            return $result;
        }

        if (!empty($category_ids)) {
            $assigned = wp_set_object_terms(
                $product_id,
                array_values(array_unique($category_ids)),
                'product_cat',
                true
            );

            if (is_wp_error($assigned)) {
                return $assigned;
            }

            $stats['assigned'] = count(array_unique($category_ids));
        }

        return $stats;
    }

    /**
     * Получить структуру категорий бренда.
     *
     * Запрашиваем товары во всех категориях.
     * Результат кешируется на один час.
     *
     * @param string $brand_guid
     *
     * @return array|\WP_Error
     */
    private function get_brand_structure(string $brand_guid)
    {
        $cache_key = self::STRUCTURE_CACHE_PREFIX . md5(
            strtolower($brand_guid)
        );

        $cached = get_transient($cache_key);

        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        $response = $this->api_client->get_structure(
            $brand_guid,
            true
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $parts = $response['data']['parts']
            ?? $response['data'];

        if (!is_array($parts)) {
            return new \WP_Error(
                'donel_categories_invalid_structure',
                'API Donel вернул некорректную структуру категорий.'
            );
        }

        set_transient(
            $cache_key,
            $parts,
            self::STRUCTURE_CACHE_TTL
        );

        return $parts;
    }

    /**
     * Рекурсивно обработать дерево категорий.
     *
     * Обрабатываем только категории, в которых находится
     * нужный товар или в дочерних категориях которых он есть.
     *
     * @param array  $categories
     * @param string $product_guid
     * @param string $article
     * @param string $brand_guid
     * @param int    $parent_id
     * @param array  $parent_path
     * @param array  $category_ids
     * @param array  $stats
     *
     * @return true|\WP_Error
     */
    private function process_category_tree(
        array $categories,
        string $product_guid,
        string $article,
        string $brand_guid,
        int $parent_id,
        array $parent_path,
        array &$category_ids,
        array &$stats
    ) {
        foreach ($categories as $category) {
            if (!is_array($category)) {
                continue;
            }

            if (!$this->category_contains_product(
                $category,
                $product_guid,
                $article
            )) {
                continue;
            }

            $name = trim((string) ($category['name'] ?? ''));

            if ($name === '') {
                return new \WP_Error(
                    'donel_categories_empty_name',
                    'В структуре Donel обнаружена категория без названия.'
                );
            }

            $path = array_merge($parent_path, [$name]);

            $outer_key = trim(
                (string) ($category['outer_key'] ?? '')
            );

            $term_result = $this->find_or_create_category(
                $name,
                $parent_id,
                $brand_guid,
                $path,
                $outer_key
            );

            if (is_wp_error($term_result)) {
                return $term_result;
            }

            $term = $term_result['term'];

            if ($term_result['created']) {
                $stats['created']++;
            } else {
                $stats['reused']++;
            }

            // Назначаем категорию, только если товар указан
            // непосредственно в products этой категории.
            $products = $category['products'] ?? [];

            if (is_array($products)) {
                foreach ($products as $item) {
                    if (
                        is_array($item)
                        && $this->product_matches(
                            $item,
                            $product_guid,
                            $article
                        )
                    ) {
                        $category_ids[] = (int) $term->term_id;
                        break;
                    }
                }
            }

            $children = $category['children'] ?? [];

            if (is_array($children) && !empty($children)) {
                $result = $this->process_category_tree(
                    $children,
                    $product_guid,
                    $article,
                    $brand_guid,
                    (int) $term->term_id,
                    $path,
                    $category_ids,
                    $stats
                );

                if (is_wp_error($result)) {
                    return $result;
                }
            }
        }

        return true;
    }

    /**
     * Проверить, находится ли товар в категории
     * или в одной из её дочерних категорий.
     *
     * @param array  $category
     * @param string $product_guid
     * @param string $article
     *
     * @return bool
     */
    private function category_contains_product(
        array $category,
        string $product_guid,
        string $article
    ): bool {
        $products = $category['products'] ?? [];

        if (is_array($products)) {
            foreach ($products as $item) {
                if (
                    is_array($item)
                    && $this->product_matches(
                        $item,
                        $product_guid,
                        $article
                    )
                ) {
                    return true;
                }
            }
        }

        $children = $category['children'] ?? [];

        if (!is_array($children)) {
            return false;
        }

        foreach ($children as $child) {
            if (
                is_array($child)
                && $this->category_contains_product(
                    $child,
                    $product_guid,
                    $article
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Сопоставить товар из структуры с товаром WooCommerce.
     *
     * Сначала GUID, затем артикул.
     *
     * @param array  $item
     * @param string $product_guid
     * @param string $article
     *
     * @return bool
     */
    private function product_matches(
        array $item,
        string $product_guid,
        string $article
    ): bool {
        $item_guid = trim((string) ($item['GUID'] ?? ''));

        if (
            $item_guid !== ''
            && strtolower($item_guid) === strtolower($product_guid)
        ) {
            return true;
        }

        $item_article = trim((string) ($item['article'] ?? ''));

        return (
            $article !== ''
            && $item_article !== ''
            && strcasecmp($item_article, $article) === 0
        );
    }

    /**
     * Найти существующую категорию или создать новую.
     *
     * Порядок:
     * 1. По сохранённой связи с Donel.
     * 2. По точному названию и родительской категории.
     * 3. Создание новой категории.
     *
     * Существующие категории не перемещаются и не переименовываются.
     *
     * @param string $name
     * @param int    $parent_id
     * @param string $brand_guid
     * @param array  $path
     * @param string $outer_key
     *
     * @return array|\WP_Error
     */
    private function find_or_create_category(
        string $name,
        int $parent_id,
        string $brand_guid,
        array $path,
        string $outer_key
    ) {
        $path_json = wp_json_encode($path);

        // Основная идентификация — GUID категории Donel.
        // Если GUID отсутствует, используем полный путь.
        $identity = 'outer:' . strtolower($outer_key)
            . '|path:' . $path_json;

        $mapping_key = self::CATEGORY_MAPPING_PREFIX . md5(
            strtolower($brand_guid) . '|' . $identity
        );

        // Сначала ищем ранее сопоставленный термин.
        $mapped_terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'number'     => 2,
            'meta_query' => [
                [
                    'key'     => $mapping_key,
                    'compare' => 'EXISTS',
                ],
            ],
        ]);

        if (is_wp_error($mapped_terms)) {
            return $mapped_terms;
        }

        if (count($mapped_terms) > 1) {
            return new \WP_Error(
                'duplicate_category_mapping',
                sprintf(
                    'Найдено несколько категорий с одной связью Donel: %s.',
                    $name
                )
            );
        }

        if (count($mapped_terms) === 1) {
            // Не проверяем и не меняем родителя:
            // термин мог быть вручную перемещён в WooCommerce.
            return [
                'term'    => $mapped_terms[0],
                'created' => false,
            ];
        }

        // Ищем существующую категорию с таким названием
        // непосредственно среди дочерних категорий указанного родителя.
        $existing_terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'parent'     => $parent_id,
            'name'       => $name,
        ]);

        if (is_wp_error($existing_terms)) {
            return $existing_terms;
        }

        $existing_terms = array_values(array_filter(
            $existing_terms,
            static function ($term) use ($name, $parent_id) {
                return $term->name === $name
                    && (int) $term->parent === $parent_id;
            }
        ));

        if (count($existing_terms) > 1) {
            return new \WP_Error(
                'duplicate_category',
                sprintf(
                    'Найдено несколько категорий «%s» с родителем ID %d.',
                    $name,
                    $parent_id
                )
            );
        }

        if (count($existing_terms) === 1) {
            $term = $existing_terms[0];

            $this->save_category_mapping(
                (int) $term->term_id,
                $mapping_key,
                $brand_guid,
                $path,
                $outer_key
            );

            return [
                'term'    => $term,
                'created' => false,
            ];
        }

        // Категории нет — создаём новую.
        $inserted = wp_insert_term(
            $name,
            'product_cat',
            [
                'parent' => $parent_id,
            ]
        );

        if (is_wp_error($inserted)) {
            return $inserted;
        }

        $term_id = (int) $inserted['term_id'];

        $this->save_category_mapping(
            $term_id,
            $mapping_key,
            $brand_guid,
            $path,
            $outer_key
        );

        $term = get_term($term_id, 'product_cat');

        if (is_wp_error($term) || !$term) {
            return new \WP_Error(
                'donel_category_term_not_found',
                'Не удалось получить созданную категорию.'
            );
        }

        return [
            'term'    => $term,
            'created' => true,
        ];
    }

    /**
     * Сохранить внутреннюю связь категории с Donel.
     *
     * Используем отдельный meta key для каждой пары
     * бренд + полный путь категории.
     *
     * Это позволяет одной WooCommerce категории
     * соответствовать нескольким брендам Donel.
     *
     * @param int    $term_id
     * @param string $mapping_key
     * @param string $brand_guid
     * @param array  $path
     * @param string $outer_key
     *
     * @return true|\WP_Error
     */
    private function save_category_mapping(
        int $term_id,
        string $mapping_key,
        string $brand_guid,
        array $path,
        string $outer_key
    ): void {
        update_term_meta(
            $term_id,
            $mapping_key,
            [
                'brand_guid' => strtolower($brand_guid),
                'path'       => $path,
                'outer_key'  => $outer_key,
            ]
        );
    }
}
