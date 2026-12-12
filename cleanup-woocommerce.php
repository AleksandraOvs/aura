
<?php

/**
 * Полная очистка тестового каталога WooCommerce.
 *
 * Удаляет:
 * - все товары и вариации;
 * -  * - изображения, используемые товарами (главные изображения и галереи);
 * - все категории товаров, кроме категории по умолчанию;
 * - все глобальные атрибуты и их значения.
 *
 * Сохраняет:
 * - страницы и записи;
 * - пользователей;
 * - заказы;
 * - настройки WordPress и WooCommerce;
 * - остальные файлы медиатеки.
 */

if (!defined('WP_CLI') || !WP_CLI) {
    exit('Этот скрипт можно запускать только через WP-CLI.');
}

// Защита от запуска не на тестовом сайте.
if (home_url() !== 'https://aura.local') {
    WP_CLI::error('Неверный сайт! Очистка отменена.');
}

if (!class_exists('WooCommerce')) {
    WP_CLI::error('WooCommerce не активен.');
}

WP_CLI::log('Начинаем очистку WooCommerce...');

// --------------------------------------------------
// Получение изображений товаров до их удаления
// --------------------------------------------------

$product_ids = get_posts([
    'post_type'      => ['product', 'product_variation'],
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);

$product_image_ids = [];

foreach ($product_ids as $product_id) {

    // Главное изображение товара или вариации.
    $thumbnail_id = (int) get_post_meta(
        $product_id,
        '_thumbnail_id',
        true
    );

    if ($thumbnail_id) {
        $product_image_ids[] = $thumbnail_id;
    }

    // Галерея товара.
    $gallery = get_post_meta(
        $product_id,
        '_product_image_gallery',
        true
    );

    if ($gallery) {
        $gallery_ids = array_map(
            'intval',
            explode(',', $gallery)
        );

        $product_image_ids = array_merge(
            $product_image_ids,
            $gallery_ids
        );
    }
}

// Убираем дубликаты и пустые значения.
$product_image_ids = array_unique(
    array_filter($product_image_ids)
);

WP_CLI::log(
    'Найдено изображений товаров: ' . count($product_image_ids)
);

// --------------------------------------------------
// 1. Удаление товаров и вариаций
// --------------------------------------------------

$statuses = array_values(get_post_stati());

$variations = get_posts([
    'post_type'      => 'product_variation',
    'post_status'    => $statuses,
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);

$products = get_posts([
    'post_type'      => 'product',
    'post_status'    => $statuses,
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);

$deleted_products = 0;

// Сначала удаляем вариации.
foreach ($variations as $id) {
    $product = wc_get_product($id);

    if ($product && $product->delete(true)) {
        $deleted_products++;
    }
}

// Затем родительские товары.
foreach ($products as $id) {
    $product = wc_get_product($id);

    if ($product && $product->delete(true)) {
        $deleted_products++;
    }
}

WP_CLI::log("Удалено товаров и вариаций: {$deleted_products}");

// --------------------------------------------------
// 2. Удаление всех категорий товаров
// --------------------------------------------------

$default_category = (int) get_option('default_product_cat');

if (!$default_category && function_exists('wc_get_default_product_cat_id')) {
    $default_category = (int) wc_get_default_product_cat_id();
}

$categories = get_terms([
    'taxonomy'   => 'product_cat',
    'hide_empty' => false,
]);

$deleted_categories = 0;

if (!is_wp_error($categories)) {
    foreach ($categories as $category) {
        if ((int) $category->term_id === $default_category) {
            continue;
        }

        $result = wp_delete_term(
            $category->term_id,
            'product_cat'
        );

        if (!is_wp_error($result) && $result !== false) {
            $deleted_categories++;
        }
    }
}

WP_CLI::log("Удалено категорий: {$deleted_categories}");

// --------------------------------------------------
// 3. Удаление глобальных атрибутов WooCommerce
// --------------------------------------------------

$attributes = wc_get_attribute_taxonomies();

$deleted_attributes = 0;

foreach ($attributes as $attribute) {
    $result = wc_delete_attribute(
        (int) $attribute->attribute_id
    );

    if ($result !== false) {
        $deleted_attributes++;
    }
}

WP_CLI::log("Удалено глобальных атрибутов: {$deleted_attributes}");

// --------------------------------------------------
// 4. Удаление изображений товаров
// --------------------------------------------------

$deleted_images = 0;

foreach ($product_image_ids as $image_id) {

    // Проверяем, что это действительно изображение.
    if (get_post_type($image_id) !== 'attachment') {
        continue;
    }

    if (!wp_attachment_is_image($image_id)) {
        continue;
    }

    if (wp_delete_attachment($image_id, true)) {
        $deleted_images++;
    }
}

WP_CLI::log(
    "Удалено изображений товаров: {$deleted_images}"
);

// --------------------------------------------------
// 5. Очистка кеша
// --------------------------------------------------

wp_cache_flush();

if (function_exists('wc_delete_product_transients')) {
    wc_delete_product_transients();
}

// --------------------------------------------------
// 6. Итоговый отчёт
// --------------------------------------------------

WP_CLI::success('Очистка завершена!');

WP_CLI::log('------------------------------');
WP_CLI::log("Товары и вариации: {$deleted_products}");
WP_CLI::log("Категории: {$deleted_categories}");
WP_CLI::log("Атрибуты: {$deleted_attributes}");
WP_CLI::log("Изображения: {$deleted_images}");
WP_CLI::log('------------------------------');
