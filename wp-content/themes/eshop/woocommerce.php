<?php

/**
 * WooCommerce main template
 *
 * Используется для:
 * – shop
 * – product category
 * – product tag
 * – single product
 * – cart / checkout / account
 */

defined('ABSPATH') || exit;

get_header('shop');
?>

<?php
/**
 * Хуки WooCommerce для уведомлений, хлебных крошек и открытия контейнера
 */
do_action('woocommerce_before_main_content');
?>

<?php //get_template_part('template-parts/page-header') 
$post_status = current_user_can('manage_woocommerce')
    ? ['publish', 'draft']
    : ['publish'];
?>
<?php
if (is_shop()) {

    $shop_page_id = wc_get_page_id('shop');
    if (get_field('hero_show', $shop_page_id)) {
        get_template_part('woocommerce/shop-page-hero');
    } else {
?>
        <section class="page-title-block catalog-title-block">
            <div class="fixed-container">
                <?php //site_breadcrumbs() 
                ?>
                <h1 class="page-title catalog-title" data-scroll-animation="fade-down">
                    Каталог
                </h1>
            </div>
        </section>


        <?php
    }

    /*
     * Настройка WooCommerce:
     *
     * ''              — только товары
     * 'subcategories' — только категории
     * 'both'          — категории и товары
     */
    $shop_page_display = get_option('woocommerce_shop_page_display', '');




    /*
     * ============================================================
     * КАТЕГОРИИ
     * ============================================================
     *
     * Показываем categories-section:
     *
     * subcategories — да
     * both          — да
     * ''            — нет
     */

    if (
        $shop_page_display === 'subcategories' ||
        $shop_page_display === 'both'
    ) {
        get_template_part('sections/categories-section');
    }


    /*
     * ============================================================
     * SHOP + ТОВАРЫ
     * ============================================================
     *
     * Показываем:
     *
     * ''     — да
     * both   — да
     * subcategories — нет
     */
    echo '<div class="container">';
    if (
        $shop_page_display === '' ||
        $shop_page_display === 'both'
    ) {

        echo '<div class="shop-inner">';
        /*
         * SHOP HEADER
         */

        echo '<div class="shop-inner__left">';

        // Родительские категории
        $categories = get_terms([
            'taxonomy'   => 'product_cat',
            'parent'     => 0,
            'hide_empty' => true,
        ]);

        // Фильтры
        echo do_shortcode('[shop_filters]');

        echo '</div>';


        echo '<div class="shop-inner__products">';
        /*
         * ТОВАРЫ
         */

        $products = new WP_Query([
            'post_type'      => 'product',
            'post_status' => $post_status,
            'posts_per_page' => 18,
            'paged'          => 1,
            'orderby'        => 'menu_order',
            'order'          => 'ASC',
        ]);

        if ($products->have_posts()) {

            $columns = wc_get_loop_prop('columns');

            if (!$columns) {
                $columns = 4;
            }
        ?>

            <ul
                class="products products-<?php echo esc_attr($columns); ?> js-products-list"
                data-page-type="shop"
                data-category-id="0"
                data-page="1"
                data-has-more="<?php echo $products->found_posts > 18 ? '1' : '0'; ?>">

                <?php while ($products->have_posts()) : ?>

                    <?php $products->the_post(); ?>

                    <?php wc_get_template_part('content', 'product'); ?>

                <?php endwhile; ?>

            </ul>
            <div class="products-loader" hidden>
                <span class="loading-dots" aria-label="Загрузка">
                    <span></span>
                    <span></span>
                    <span></span>
                </span>
            </div>
            <div class="products-load-more-trigger" aria-hidden="true"></div>

    <?php
        }

        wp_reset_postdata();
    }
    echo '</div>';
    echo '</div>';



    echo '</div>';
    get_template_part('sections/offer');
} elseif (is_tax('product_brand')) {
    ?>
    <section class="page-title-block">
        <div class="fixed-container">
            <?php site_breadcrumbs(); ?>

            <h1 class="page-title" data-scroll-animation="fade-down">
                <?php echo esc_html(woocommerce_page_title('', false)); ?>
            </h1>
        </div>
    </section>
    <?php

    $current_brand = get_queried_object();

    echo '<div class="container">';

    $args = [
        'post_type'      => 'product',
        'post_status' => $post_status,
        'posts_per_page' => 18,
        'paged'          => 1,
        'orderby'        => 'menu_order',
        'order'          => 'ASC',
        'tax_query'      => [
            [
                'taxonomy' => 'product_brand',
                'field'    => 'term_id',
                'terms'    => $current_brand->term_id,
            ],
        ],
    ];

    $products = new WP_Query($args);

    if ($products->have_posts()) {
        $columns = wc_get_loop_prop('columns');

        if (!$columns) {
            $columns = 4;
        }

        echo '<div class="shop-inner">';
        echo '<div class="shop-inner__left">';
        echo do_shortcode('[shop_filters]');
        echo '</div>';

        echo '<div class="shop-inner__products">';
    ?>
        <ul
            class="products products-<?php echo esc_attr($columns); ?> js-products-list"
            data-page-type="brand"
            data-brand-id="<?php echo esc_attr($current_brand->term_id); ?>"
            data-page="1"
            data-has-more="<?php echo $products->found_posts > 18 ? '1' : '0'; ?>">

            <?php while ($products->have_posts()) : $products->the_post(); ?>
                <?php wc_get_template_part('content', 'product'); ?>
            <?php endwhile; ?>

        </ul>

        <div class="products-loader" hidden>
            <span class="loading-dots" aria-label="Загрузка">
                <span></span>
                <span></span>
                <span></span>
            </span>
        </div>

        <div class="products-load-more-trigger" aria-hidden="true"></div>
    <?php

        echo '</div>';
        echo '</div>';
    } else {
        echo '<div class="empty-wl"><p>Здесь пока нет товаров ...</p></div>';
    }

    wp_reset_postdata();

    echo '</div>';
} elseif (is_product_taxonomy()) {
    ?>
    <section class="page-title-block">
        <div class="fixed-container">
            <?php site_breadcrumbs() ?>

            <?php if (!is_product()): ?>
                <h1 class="page-title" data-scroll-animation="fade-down">
                    <?= esc_html(woocommerce_page_title('', false)); ?>
                </h1>
            <?php endif; ?>


        </div>
    </section>
    <?php
    $current_cat = get_queried_object();
    $parent_id = $current_cat->term_id;

    // Получаем дочерние категории
    $categories = get_terms([
        'taxonomy'   => 'product_cat',
        'parent'     => $parent_id,
        'hide_empty' => true,
    ]);
    echo '<div class="container">';

    if (!empty($categories) && !is_wp_error($categories)) {
        echo '<div class="categories-grid">';
        foreach ($categories as $cat) {
            $cat_link = get_term_link($cat);
            if (!is_wp_error($cat_link)) {
    ?>
                <a class="category-item__link" href="<?php echo esc_url($cat_link); ?>">
                    <div class="category-title hover-effect"><?php echo esc_html($cat->name); ?></div>
                </a>
        <?php
            }
        }
        echo '</div>';
    }
    //echo do_shortcode('[shop_filters]');

    // Показываем товары текущей категории
    $args = [
        'post_type'      => 'product',
        'post_status' => $post_status,
        'posts_per_page' => 18,
        'paged'          => 1,
        'orderby'        => 'menu_order',
        'order'          => 'ASC',
        'tax_query'      => [
            [
                'taxonomy' => 'product_cat',
                'field'    => 'term_id',
                'terms'    => $current_cat->term_id,
            ]
        ],
    ];
    $products = new WP_Query($args);

    if ($products->have_posts()) { ?>
        <?php
        // Получаем количество колонок (2,3,4,5 и т.д.)
        $columns = wc_get_loop_prop('columns');

        // Фолбек (если вдруг не задано)
        if (!$columns) {
            $columns = 4;
        }
        ?>
        <?php
        echo '<div class="shop-inner">';
        /*
         * SHOP HEADER
         */

        echo '<div class="shop-inner__left">';

        // Фильтры
        echo do_shortcode('[shop_filters]');

        echo '</div>';


        echo '<div class="shop-inner__products">';
        ?>

        <ul
            class="products products-<?php echo esc_attr($columns); ?> js-products-list"
            data-page-type="category"
            data-category-id="<?php echo esc_attr($current_cat->term_id); ?>"
            data-page="1"
            data-has-more="<?php echo $products->found_posts > 18 ? '1' : '0'; ?>">
            <?php while ($products->have_posts()) : $products->the_post(); ?>
                <?php wc_get_template_part('content', 'product'); ?>
            <?php endwhile; ?>
        </ul>
        <div class="products-loader" hidden>
            <span class="loading-dots" aria-label="Загрузка">
                <span></span>
                <span></span>
                <span></span>
            </span>
        </div>
        <div class="products-load-more-trigger" aria-hidden="true"></div>

        <?php
        echo '</div>';
        echo '</div>';



        echo '</div>';
        ?>
    <?php } else {
        echo '<div class="empty-wl">
                    <p>Здесь пока нет товаров ...</p>


                </div>';
    }
    wp_reset_postdata();
    echo '</div>';
} elseif (is_search() && get_query_var('post_type') === 'product') {

    get_template_part('search');
} else {
    ?>
    <section class="page-title-block">
        <div class="fixed-container">
            <?php site_breadcrumbs() ?>

            <?php if (!is_product()): ?>
                <h1 class="page-title" data-scroll-animation="fade-down">
                    <?= esc_html(woocommerce_page_title('', false)); ?>
                </h1>



            <?php endif; ?>


        </div>
    </section>
<?php
    // Для других страниц WooCommerce (cart, checkout, account)
    woocommerce_content();
}
?>


<?php
/**
 * Хуки WooCommerce для закрытия контейнера и других действий
 */
do_action('woocommerce_after_main_content');

get_footer('shop');
