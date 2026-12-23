<?php

/**
 * Template Name: Каталог серий Donel
 */

defined('ABSPATH') || exit;

get_header();

$brand = get_term_by('slug', 'donel', 'product_brand');

$products = [];

if ($brand && !is_wp_error($brand)) {
    $products = get_posts([
        'post_type'      => 'product',
        'post_status' => ['publish', 'draft'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
        'tax_query'      => [
            [
                'taxonomy' => 'product_brand',
                'field'    => 'term_id',
                'terms'    => $brand->term_id,
            ],
        ],
    ]);
}

/*
 * Собираем товары по сериям и категориям.
 */

$series_data = [];
$used_categories = [];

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

        if (empty($category_terms)) {
            $series_data[$series_id]['products'][0][] = $product_id;
            continue;
        }

        foreach ($category_terms as $category) {

            $category_id = (int) $category->term_id;

            $series_data[$series_id]['products'][$category_id][] = $product_id;

            $used_categories[$category_id] = true;

            // Добавляем родителей категории, чтобы сохранить дерево.
            $ancestors = get_ancestors(
                $category_id,
                'product_cat',
                'taxonomy'
            );

            foreach ($ancestors as $ancestor_id) {
                $used_categories[$ancestor_id] = true;
            }
        }
    }
}

uasort($series_data, function ($a, $b) {
    return strnatcasecmp($a['name'], $b['name']);
});

/*
 * Получаем дерево категорий.
 */

$all_categories = get_terms([
    'taxonomy'   => 'product_cat',
    'hide_empty' => false,
]);

$categories_by_parent = [];

if (!is_wp_error($all_categories)) {
    foreach ($all_categories as $category) {

        $category_id = (int) $category->term_id;

        if (!isset($used_categories[$category_id])) {
            continue;
        }

        $categories_by_parent[$category->parent][] = $category;
    }
}

/*
 * Рекурсивный вывод категорий и товаров.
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

        // Товары, назначенные непосредственно этой категории.
        $product_ids = $series_products[$category_id] ?? [];

        // Вложенные категории.
        $children = $render_categories(
            $category_id,
            $series_products
        );

        // Объединяем товары категории и всех её потомков.
        $category_product_ids = array_unique(array_merge(
            $product_ids,
            $children['count']
        ));

        $count = count($category_product_ids);

        // Не выводим пустые категории.
        if ($count === 0) {
            continue;
        }

        $all_product_ids = array_merge(
            $all_product_ids,
            $category_product_ids
        );

        $html .= '<div class="donel-category">';

        $html .= '<div class="donel-category__title">';
        $html .= esc_html($category->name);
        $html .= ' <span>(' . $count . ')</span>';
        $html .= '</div>';

        $html .= $children['html'];

        $html .= '</div>';
    }

    return [
        'html'  => $html,
        'count' => array_unique($all_product_ids),
    ];
};
?>

<main class="donel-catalog">

    <div class="donel-catalog__inner">

        <h1><?php the_title(); ?></h1>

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

                        echo $categories['html'];
                        ?>
                    </div>

                    <?php $index++; ?>

                <?php endforeach; ?>

            </div>

        <?php else : ?>

            <p>Товары Donel не найдены.</p>

        <?php endif; ?>

    </div>

</main>

<style>
    .donel-catalog {
        padding: 40px 0;
    }

    .donel-catalog__inner {
        width: min(1200px, calc(100% - 30px));
        margin: 0 auto;
    }

    .donel-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin: 25px 0;
        border-bottom: 1px solid #ddd;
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

    .donel-category__title span {
        color: #888;
        font-weight: 400;
    }

    .donel-category>.donel-category {
        margin-left: 15px;
    }

    .donel-panel>.donel-category {
        padding-left: 0;
    }

    .donel-products {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        gap: 20px;
    }

    .donel-product {
        min-width: 0;
    }

    .donel-product__image {
        display: block;
        margin-bottom: 10px;
    }

    .donel-product__image img {
        display: block;
        width: 100%;
        height: auto;
    }

    .donel-product__title {
        display: block;
        color: inherit;
        text-decoration: none;
    }

    .donel-product__sku {
        margin-top: 6px;
        color: #777;
        font-size: 13px;
    }

    @media (max-width: 600px) {
        .donel-tabs__button {
            padding: 10px 12px;
        }

        .donel-category .donel-category {
            margin-left: 12px;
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