<?php

/**
 * Template Name: Каталог серий Donel
 */

defined('ABSPATH') || exit;

get_header();

/*
 * Получаем бренды Donel и Donolux.
 */

$brands = get_terms([
    'taxonomy'   => 'product_brand',
    'slug'       => ['donel', 'donolux'],
    'hide_empty' => false,
]);

$brand_ids = [];

if (!is_wp_error($brands)) {
    $brand_ids = wp_list_pluck($brands, 'term_id');
}

/*
 * Получаем товары обоих брендов.
 */

$products = [];

if ($brand_ids) {
    $products = get_posts([
        'post_type'      => 'product',
        'post_status'    => ['publish', 'draft'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
        'tax_query'      => [
            [
                'taxonomy' => 'product_brand',
                'field'    => 'term_id',
                'terms'    => $brand_ids,
                'operator' => 'IN',
            ],
        ],
    ]);
}

/*
 * Собираем товары по сериям и категориям.
 */

$series_data = [];

foreach ($products as $product_id) {

    $series_terms = wp_get_object_terms(
        $product_id,
        'product_series'
    );

    if (is_wp_error($series_terms)) {
        continue;
    }

    // Если серия не назначена.
    if (empty($series_terms)) {
        $series_terms = [
            (object) [
                'term_id' => 0,
                'name'    => 'Без серии',
            ],
        ];
    }

    $category_terms = wp_get_object_terms(
        $product_id,
        'product_cat'
    );

    if (is_wp_error($category_terms)) {
        $category_terms = [];
    }

    foreach ($series_terms as $series) {

        $series_id = (int) $series->term_id;

        if (!isset($series_data[$series_id])) {
            $series_data[$series_id] = [
                'name'     => $series->name,
                'products' => [],
            ];
        }

        foreach ($category_terms as $category) {

            $category_id = (int) $category->term_id;

            $series_data[$series_id]['products'][$category_id][] = $product_id;
        }
    }
}

/*
 * Сортируем серии по названию.
 */

uasort($series_data, function ($a, $b) {
    return strnatcasecmp($a['name'], $b['name']);
});

/*
 * Получаем все категории WooCommerce.
 * Фильтрация категорий будет выполняться отдельно
 * для каждой серии при построении дерева.
 */

$all_categories = get_terms([
    'taxonomy'   => 'product_cat',
    'hide_empty' => false,
    'orderby'    => 'name',
    'order'      => 'ASC',
]);

$categories_by_parent = [];

if (!is_wp_error($all_categories)) {
    foreach ($all_categories as $category) {
        $categories_by_parent[(int) $category->parent][] = $category;
    }
}

/*
 * Рекурсивный вывод категорий выбранной серии.
 *
 * Показываем категорию, только если в ней или
 * в её подкатегориях есть товары этой серии.
 *
 * Родительские категории сохраняются в дереве.
 */

$render_categories = function ($parent_id, $series_products) use (
    &$render_categories,
    $categories_by_parent
) {
    if (empty($categories_by_parent[$parent_id])) {
        return [
            'html'  => '',
            'count' => [],
        ];
    }

    $html = '';
    $all_product_ids = [];

    foreach ($categories_by_parent[$parent_id] as $category) {

        $category_id = (int) $category->term_id;

        // Товары выбранной серии непосредственно в категории.
        $product_ids = $series_products[$category_id] ?? [];

        // Получаем подкатегории с товарами этой серии.
        $children = $render_categories(
            $category_id,
            $series_products
        );

        // Объединяем товары текущей категории и потомков.
        $category_product_ids = array_unique(array_merge(
            $product_ids,
            $children['count']
        ));

        $count = count($category_product_ids);

        // Не показываем категории без товаров этой серии.
        if ($count === 0) {
            continue;
        }

        $category_link = get_term_link($category);

        $html .= '<div class="donel-category">';

        $html .= '<div class="donel-category__title">';

        if (!is_wp_error($category_link)) {
            $html .= '<a href="' . esc_url($category_link) . '">';
            $html .= esc_html($category->name);
            $html .= '</a>';
        } else {
            $html .= esc_html($category->name);
        }

        $html .= ' <span>(' . $count . ')</span>';

        $html .= '</div>';

        $html .= $children['html'];

        $html .= '</div>';

        $all_product_ids = array_merge(
            $all_product_ids,
            $category_product_ids
        );
    }

    return [
        'html'  => $html,
        'count' => array_unique($all_product_ids),
    ];
};

?>

<section class="page-title-block">
    <div class="fixed-container">
        <?php site_breadcrumbs() ?>
        <main class="donel-catalog">


            <h1 class="page-title" data-scroll-animation="fade-down">
                <?= the_title() ?>
            </h1>
            <div class="donel-catalog__inner">

                <?php if ($series_data) : ?>

                    <div class="donel-tabs" role="tablist">

                        <?php $index = 0; ?>

                        <?php foreach ($series_data as $series_id => $series) : ?>

                            <button
                                class="donel-tabs__button <?php echo $index === 0 ? 'is-active' : ''; ?>"
                                type="button"
                                role="tab"
                                id="donel-tab-<?php echo esc_attr($series_id); ?>"
                                aria-controls="donel-panel-<?php echo esc_attr($series_id); ?>"
                                aria-selected="<?php echo $index === 0 ? 'true' : 'false'; ?>"
                                data-donel-tab="<?php echo esc_attr($series_id); ?>">

                                <?php echo esc_html($series['name']); ?>

                            </button>

                            <?php $index++; ?>

                        <?php endforeach; ?>

                    </div>

                    <div class="donel-panels">

                        <?php $index = 0; ?>

                        <?php foreach ($series_data as $series_id => $series) : ?>

                            <div
                                class="donel-panel"
                                id="donel-panel-<?php echo esc_attr($series_id); ?>"
                                role="tabpanel"
                                aria-labelledby="donel-tab-<?php echo esc_attr($series_id); ?>"
                                <?php echo $index === 0 ? '' : 'hidden'; ?>>

                                <?php
                                $categories = $render_categories(
                                    0,
                                    $series['products']
                                );

                                echo $categories['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                ?>

                            </div>

                            <?php $index++; ?>

                        <?php endforeach; ?>

                    </div>

                <?php else : ?>

                    <p>Товары Donel и Donolux не найдены.</p>

                <?php endif; ?>

            </div>

        </main>
    </div>
</section>

<style>
    .donel-catalog {
        padding: 40px 0;
    }

    .donel-catalog__inner {
        width: 100%;
        margin: 0 auto;
        display: grid;
        grid-template-columns: 180px 1fr;
        gap: 2em;
    }

    .donel-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 3px;
        margin: 25px 0;
        flex-direction: column;
    }

    .donel-tabs__button {
        padding: 12px 20px;
        border: 0;
        border-bottom: 2px solid transparent;
        background: #f5f5f5;
        cursor: pointer;
        font: inherit;
    }

    .donel-tabs__button.is-active {
        border-bottom-color: #614881;
        color: #614881;
        background: #fff;
    }

    .donel-panel[hidden] {
        display: none;
    }

    .donel-category {
        margin: 12px 0;
        padding-left: 20px;
    }

    .donel-category__title {
        padding: 8px 0;
        font-weight: 500;
    }

    .donel-category__title a {
        color: inherit;
        text-decoration: none;
    }

    .donel-category__title a:hover {
        color: #614881;
    }

    .donel-category__title span {
        color: #888;
        font-weight: 400;
    }

    .donel-panel>.donel-category {
        padding-left: 0;
    }

    @media (max-width: 600px) {

        .donel-tabs__button {
            padding: 10px 12px;
        }

        .donel-category {
            padding-left: 12px;
        }

    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        const tabs = document.querySelectorAll('[data-donel-tab]');

        tabs.forEach(function(tab) {

            tab.addEventListener('click', function() {

                const seriesId = this.dataset.donelTab;

                tabs.forEach(function(item) {
                    item.classList.remove('is-active');
                    item.setAttribute('aria-selected', 'false');
                });

                document.querySelectorAll('.donel-panel').forEach(function(panel) {
                    panel.hidden = true;
                });

                this.classList.add('is-active');
                this.setAttribute('aria-selected', 'true');

                const panel = document.getElementById('donel-panel-' + seriesId);

                if (panel) {
                    panel.hidden = false;
                }

            });

        });

    });
</script>

<?php get_footer(); ?>