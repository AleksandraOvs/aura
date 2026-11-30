<?php

if (!defined('ABSPATH')) {
    exit;
}

class PWQB_Builder
{
    private const NONCE_ACTION = 'pwqb_save_builder';
    private const NONCE_NAME = 'pwqb_builder_nonce';

    public static function init(): void
    {
        add_action('add_meta_boxes', [self::class, 'add_meta_box']);
        add_action(
            'save_post_' . PWQB_Quiz::POST_TYPE,
            [self::class, 'save'],
            10,
            2
        );

        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_action('wp_ajax_pwqb_search_products', [self::class, 'ajax_search_products']);
        add_action('wp_ajax_pwqb_get_category_attributes', [self::class, 'ajax_get_category_attributes']);
    }

    /**
     * Добавление метабокса конструктора.
     */
    public static function add_meta_box(): void
    {
        add_meta_box(
            'pwqb_quiz_builder',
            'Конструктор квиза',
            [self::class, 'render'],
            PWQB_Quiz::POST_TYPE,
            'normal',
            'high'
        );
    }

    /**
     * Получение выбранных категорий и их подкатегорий.
     */
    private static function get_quiz_categories(int $quiz_id): array
    {
        $settings = self::get_settings($quiz_id);
        $category_ids = $settings['categories'] ?? [];

        if (empty($category_ids)) {
            return [];
        }

        $result = [];

        foreach ($category_ids as $category_id) {
            $term = get_term($category_id, 'product_cat');

            if (!$term || is_wp_error($term)) {
                continue;
            }

            $result[] = [
                'id'   => $term->term_id,
                'name' => $term->name,
            ];

            $children = get_term_children($term->term_id, 'product_cat');

            if (is_wp_error($children)) {
                continue;
            }

            foreach ($children as $child_id) {
                $child = get_term($child_id, 'product_cat');

                if (!$child || is_wp_error($child)) {
                    continue;
                }

                $result[] = [
                    'id'   => $child->term_id,
                    'name' => str_repeat('— ', count(get_ancestors($child->term_id, 'product_cat'))) . $child->name,
                ];
            }
        }

        return $result;
    }

    /**
     * Подключение ресурсов.
     */
    public static function enqueue_assets(string $hook): void
    {
        $screen = get_current_screen();

        if (
            !$screen ||
            $screen->post_type !== PWQB_Quiz::POST_TYPE ||
            !in_array($hook, ['post.php', 'post-new.php'], true)
        ) {
            return;
        }

        wp_enqueue_media();

        wp_enqueue_style(
            'pwqb-builder',
            PWQB_URL . 'admin/css/quiz-builder.css',
            [],
            PWQB_VERSION
        );

        wp_enqueue_script(
            'pwqb-builder',
            PWQB_URL . 'admin/js/quiz-builder.js',
            [],
            PWQB_VERSION,
            true
        );

        wp_localize_script(
            'pwqb-builder',
            'pwqbBuilderData',
            [
                'attributes' => self::get_product_attributes(),
                'ajaxUrl'    => admin_url('admin-ajax.php'),
                'searchNonce' => wp_create_nonce('pwqb_search_products'),
                'categoryAttributesNonce' => wp_create_nonce('pwqb_category_attributes'),
                'categories' => self::get_quiz_categories(
                    isset($_GET['post']) ? absint($_GET['post']) : 0
                ),
            ],

        );
    }

    private static function get_product_attributes(array $category_ids = []): array
    {
        if (!function_exists('wc_get_attribute_taxonomies')) {
            return [];
        }

        $product_ids = [];

        if (!empty($category_ids)) {
            $all_category_ids = $category_ids;

            foreach ($category_ids as $category_id) {
                $children = get_term_children($category_id, 'product_cat');

                if (!is_wp_error($children)) {
                    $all_category_ids = array_merge($all_category_ids, $children);
                }
            }

            $product_ids = get_objects_in_term(
                array_unique($all_category_ids),
                'product_cat'
            );

            if (is_wp_error($product_ids) || empty($product_ids)) {
                return [];
            }

            $product_ids = get_posts([
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'post__in'       => array_unique(array_map('absint', $product_ids)),
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]);

            if (empty($product_ids)) {
                return [];
            }
        }

        $result = [];

        foreach (wc_get_attribute_taxonomies() as $attribute) {
            $taxonomy = wc_attribute_taxonomy_name($attribute->attribute_name);

            if (!taxonomy_exists($taxonomy)) {
                continue;
            }

            // Если категории выбраны, проверяем наличие значений атрибута у товаров.
            if (!empty($category_ids)) {
                $used_terms = wp_get_object_terms($product_ids, $taxonomy, [
                    'fields' => 'ids',
                ]);

                if (is_wp_error($used_terms) || empty($used_terms)) {
                    continue;
                }
            }

            $terms = get_terms([
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
            ]);

            if (is_wp_error($terms)) {
                continue;
            }

            $result[] = [
                'taxonomy' => $taxonomy,
                'label'    => $attribute->attribute_label,
                'terms'    => array_map(
                    static function ($term) {
                        return [
                            'slug' => $term->slug,
                            'name' => $term->name,
                        ];
                    },
                    $terms
                ),
            ];
        }

        return $result;
    }

    /**
     * AJAX-поиск товаров для ручного добавления в результат квиза.
     */
    public static function ajax_search_products(): void
    {
        if (
            !isset($_POST['nonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['nonce'])),
                'pwqb_search_products'
            )
        ) {
            wp_send_json_error([
                'message' => 'Ошибка проверки безопасности.',
            ], 403);
        }

        $quiz_id = isset($_POST['quiz_id'])
            ? absint($_POST['quiz_id'])
            : 0;

        if ($quiz_id) {
            if (
                get_post_type($quiz_id) !== PWQB_Quiz::POST_TYPE ||
                !current_user_can('edit_post', $quiz_id)
            ) {
                wp_send_json_error([
                    'message' => 'Нет доступа к этому квизу.',
                ], 403);
            }
        } elseif (!current_user_can('edit_posts')) {
            wp_send_json_error([
                'message' => 'Недостаточно прав для поиска товаров.',
            ], 403);
        }

        if (!class_exists('WooCommerce')) {
            wp_send_json_error([
                'message' => 'WooCommerce не активен.',
            ], 400);
        }

        $search = isset($_POST['search'])
            ? sanitize_text_field(wp_unslash($_POST['search']))
            : '';

        if (mb_strlen($search) < 2) {
            wp_send_json_success([
                'products' => [],
            ]);
        }

        $query = new WP_Query([
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            's'              => $search,
            'orderby'        => 'relevance',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);

        $products = [];

        foreach ($query->posts as $product_id) {
            $product = wc_get_product($product_id);

            if (!$product || !$product->is_visible()) {
                continue;
            }

            $image = get_the_post_thumbnail_url($product_id, 'thumbnail');

            if (!$image) {
                $image = wc_placeholder_img_src('woocommerce_thumbnail');
            }

            $products[] = [
                'id'    => $product_id,
                'name'  => $product->get_name(),
                'image' => $image,
            ];
        }

        wp_send_json_success([
            'products' => $products,
        ]);
    }

    /**
     * Получение настроек квиза.
     */
    private static function get_settings(int $post_id): array
    {
        $settings = get_post_meta(
            $post_id,
            PWQB_Quiz::META_SETTINGS,
            true
        );

        if (!is_array($settings)) {
            $settings = [];
        }

        // Поддержка описаний, сохранённых старой версией плагина.
        if (!isset($settings['description'])) {
            $settings['description'] = get_post_meta(
                $post_id,
                PWQB_Quiz::META_DESCRIPTION,
                true
            );
        }

        $settings['categories'] = isset($settings['categories'])
            && is_array($settings['categories'])
            ? array_map('absint', $settings['categories'])
            : [];

        $settings['result_mode'] = isset($settings['result_mode'])
            && $settings['result_mode'] === 'closed'
            ? 'closed'
            : 'open';

        $settings['questions'] = isset($settings['questions'])
            && is_array($settings['questions'])
            ? $settings['questions']
            : [];

        $settings['priority_products'] = isset($settings['priority_products'])
            && is_array($settings['priority_products'])
            ? array_values(array_unique(array_filter(array_map('absint', $settings['priority_products']))))
            : [];

        $settings['priority_products'] = array_slice(
            $settings['priority_products'],
            0,
            10
        );

        return $settings;
    }

    /**
     * Вывод конструктора.
     */
    public static function render(WP_Post $post): void
    {
        wp_nonce_field(
            self::NONCE_ACTION,
            self::NONCE_NAME
        );

        $settings = self::get_settings($post->ID);
        $description = $settings['description'];

        $priority_products = [];

        if (function_exists('wc_get_product')) {
            foreach ($settings['priority_products'] as $product_id) {
                $product = wc_get_product($product_id);

                if (!$product || !$product->is_visible()) {
                    continue;
                }

                $priority_products[] = $product;
            }
        }

?>
        <div class="pwqb-builder">
            <div class="pwqb-builder__tabs" role="tablist">
                <button
                    type="button"
                    class="pwqb-builder__tab is-active"
                    id="pwqb-tab-questions"
                    role="tab"
                    aria-selected="true"
                    aria-controls="pwqb-panel-questions"
                    data-pwqb-tab="questions">
                    Вопросы
                </button>

                <button
                    type="button"
                    class="pwqb-builder__tab"
                    id="pwqb-tab-scheme"
                    role="tab"
                    aria-selected="false"
                    aria-controls="pwqb-panel-scheme"
                    data-pwqb-tab="scheme">
                    Схема квиза
                </button>
            </div>

            <div
                class="pwqb-builder__tab-panel"
                id="pwqb-panel-questions"
                role="tabpanel"
                aria-labelledby="pwqb-tab-questions"
                data-pwqb-panel="questions">

                <div class="pwqb-builder__layout">
                    <div class="pwqb-builder__main">
                        <section class="pwqb-builder__section">
                            <div class="pwqb-builder__heading">
                                <h2>Вопросы</h2>

                                <button
                                    type="button"
                                    class="button button-primary"
                                    data-pwqb-add-question>
                                    Добавить вопрос
                                </button>
                            </div>

                            <div class="pwqb-questions" data-pwqb-questions>
                                <?php
                                $quiz_categories = self::get_quiz_categories($post->ID);

                                foreach ($settings['questions'] as $index => $question) {
                                    self::render_question(
                                        $question,
                                        (int) $index,
                                        $quiz_categories
                                    );
                                }
                                ?>
                            </div>

                            <div class="pwqb-empty" data-pwqb-empty <?php echo !empty($settings['questions']) ? 'hidden' : ''; ?>>
                                Пока нет вопросов. Добавьте первый вопрос.
                            </div>
                        </section>

                    </div>
                    <aside class="pwqb-builder__sidebar">
                        <section class="pwqb-builder__section">
                            <h2>Описание квиза</h2>

                            <textarea
                                name="pwqb_settings[description]"
                                rows="3"
                                class="widefat"
                                placeholder="Расскажите, что поможет подобрать этот квиз."><?php echo esc_textarea($description); ?></textarea>
                        </section>


                        <section class="pwqb-builder__section pwqb-builder__section--results">
                            <h2>Результат квиза</h2>

                            <p class="description">
                                Выберите, что увидит посетитель после прохождения квиза.
                            </p>

                            <label>
                                <input
                                    type="checkbox"
                                    name="pwqb_settings[result_mode]"
                                    value="closed"
                                    <?php checked($settings['result_mode'], 'closed'); ?>>

                                <strong>Закрытый ответ</strong>
                            </label>

                            <p class="description">
                                Если включено, вместо результата посетителю будет показана форма
                                для отправки контактных данных.
                            </p>

                            <hr>

                            <h3>Товары, которые нужно показать в первую очередь</h3>

                            <p class="description">
                                Выбранные товары будут показаны первыми, а оставшиеся места
                                заполнятся автоматически. Всего — не более 10 товаров.
                            </p>

                            <?php if (class_exists('WooCommerce')) : ?>

                                <div class="pwqb-priority-products" data-pwqb-priority-products>

                                    <input
                                        type="search"
                                        class="widefat"
                                        placeholder="Начните вводить название товара..."
                                        autocomplete="off"
                                        data-pwqb-product-search>

                                    <div
                                        class="pwqb-priority-products__search-results"
                                        data-pwqb-product-search-results
                                        hidden>
                                    </div>

                                    <div
                                        class="pwqb-priority-products__selected"
                                        data-pwqb-priority-products-list>

                                        <?php foreach ($priority_products as $product) : ?>

                                            <div
                                                class="pwqb-priority-product"
                                                data-pwqb-priority-product>

                                                <input
                                                    type="hidden"
                                                    name="pwqb_settings[priority_products][]"
                                                    value="<?php echo esc_attr($product->get_id()); ?>">

                                                <span class="pwqb-priority-product__image">
                                                    <?php echo wp_kses_post($product->get_image('thumbnail')); ?>
                                                </span>

                                                <span class="pwqb-priority-product__name">
                                                    <?php echo esc_html($product->get_name()); ?>
                                                </span>

                                                <button
                                                    type="button"
                                                    class="button-link-delete"
                                                    data-pwqb-remove-priority-product
                                                    aria-label="Удалить товар">
                                                    Удалить
                                                </button>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                </div>

                            <?php else : ?>

                                <p>Для выбора товаров необходимо установить WooCommerce.</p>

                            <?php endif; ?>
                        </section>


                        <section class="pwqb-builder__section pwqb-builder__section--categories">
                            <h2>Категории товаров</h2>

                            <p class="description">
                                Выберите категории, в которых нужно искать товары.
                                Если ничего не выбрано, ограничение по категориям применяться не будет.
                            </p>

                            <div class="pwqb-builder__categories">
                                <?php if (class_exists('WooCommerce')) : ?>

                                    <?php
                                    wp_terms_checklist(0, [
                                        'taxonomy'      => 'product_cat',
                                        'selected_cats' => $settings['categories'],
                                        'checked_ontop' => false,
                                    ]);
                                    ?>

                                <?php else : ?>

                                    <p>Для выбора категорий необходимо установить WooCommerce.</p>

                                <?php endif; ?>
                            </div>
                        </section>

                    </aside>
                </div>
            </div>

            <div
                class="pwqb-builder__tab-panel"
                id="pwqb-panel-scheme"
                role="tabpanel"
                aria-labelledby="pwqb-tab-scheme"
                data-pwqb-panel="scheme"
                hidden>

                <div class="pwqb-scheme">
                    <div class="pwqb-scheme__header">
                        <h2>Схема квиза</h2>
                        <p class="description">
                            Здесь будет отображаться структура вопросов и переходов между ними.
                        </p>
                    </div>

                    <div class="pwqb-scheme__canvas" data-pwqb-scheme-canvas>
                        <p class="description">
                            Схема пока не построена.
                        </p>
                    </div>
                </div>

            </div>
        </div>
    <?php

        self::render_templates();
    }

    /**
     * Вывод одного вопроса.
     */
    private static function render_question(
        array $question,
        int $index,
        array $quiz_categories
    ): void {
        $id = isset($question['id'])
            ? sanitize_key($question['id'])
            : 'q_' . wp_generate_password(8, false, false);

        $title = isset($question['title'])
            ? $question['title']
            : '';

        $description = isset($question['description'])
            ? $question['description']
            : '';

        $image_id = isset($question['image_id'])
            ? absint($question['image_id'])
            : 0;

        $type = isset($question['type'])
            && $question['type'] === 'multiple'
            ? 'multiple'
            : 'single';

        $answers = isset($question['answers']) && is_array($question['answers'])
            ? $question['answers']
            : [];

    ?>
        <div class="pwqb-question is-collapsed" data-pwqb-question>

            <input
                type="hidden"
                name="pwqb_settings[questions][<?php echo esc_attr($index); ?>][id]"
                value="<?php echo esc_attr($id); ?>"
                data-field="id">

            <div class="pwqb-question__header">
                <div class="pwqb-question__info">
                    <strong class="pwqb-question__number">
                        Вопрос <?php echo esc_html($index + 1); ?>
                    </strong>

                    <span class="pwqb-question__title" data-pwqb-question-title>
                        <?php echo esc_html($title ?: 'Новый вопрос'); ?>
                    </span>

                    <span class="pwqb-question__answer-count" data-pwqb-answer-count>
                        <?php
                        printf(
                            esc_html(_n('%s ответ', '%s ответов', count($answers), 'purple-web-quiz-builder')),
                            number_format_i18n(count($answers))
                        );
                        ?>
                    </span>
                </div>

                <div class="pwqb-question__actions">
                    <button type="button" class="button" data-pwqb-up>↑</button>
                    <button type="button" class="button" data-pwqb-down>↓</button>
                    <button type="button" class="button" data-pwqb-remove-question>
                        Удалить
                    </button>
                </div>
            </div>

            <div class="pwqb-question__body">

                <p>
                    <label><strong>Текст вопроса</strong></label>
                    <input
                        type="text"
                        class="widefat"
                        name="pwqb_settings[questions][<?php echo esc_attr($index); ?>][title]"
                        value="<?php echo esc_attr($title); ?>"
                        data-field="title">
                </p>

                <p>
                    <label><strong>Описание вопроса</strong></label>
                    <textarea
                        class="widefat"
                        rows="2"
                        name="pwqb_settings[questions][<?php echo esc_attr($index); ?>][description]"
                        data-field="description"><?php echo esc_textarea($description); ?></textarea>
                </p>

                <?php self::render_image_field($image_id, "pwqb_settings[questions][$index][image_id]", 'Изображение вопроса', 'question-image'); ?>

                <p>
                    <label><strong>Тип ответа</strong></label>
                    <select
                        name="pwqb_settings[questions][<?php echo esc_attr($index); ?>][type]"
                        data-field="type">
                        <option value="single" <?php selected($type, 'single'); ?>>
                            Один вариант
                        </option>
                        <option value="multiple" <?php selected($type, 'multiple'); ?>>
                            Несколько вариантов
                        </option>
                    </select>
                </p>

                <div class="pwqb-answers">
                    <div class="pwqb-answers__heading">
                        <strong>Варианты ответов</strong>

                        <button
                            type="button"
                            class="button"
                            data-pwqb-add-answer>
                            Добавить ответ
                        </button>
                    </div>

                    <div data-pwqb-answers>
                        <?php
                        foreach ($answers as $answer_index => $answer) {
                            self::render_answer(
                                $answer,
                                $index,
                                (int) $answer_index,
                                $quiz_categories
                            );
                        }
                        ?>
                    </div>
                </div>

            </div>
        </div>
    <?php
    }

    /**
     * Вывод одного ответа.
     */
    private static function render_answer(
        array $answer,
        int $question_index,
        int $answer_index,
        array $quiz_categories
    ): void {
        $id = isset($answer['id'])
            ? sanitize_key($answer['id'])
            : 'a_' . wp_generate_password(8, false, false);

        $title = isset($answer['title'])
            ? $answer['title']
            : '';

        $description = isset($answer['description'])
            ? $answer['description']
            : '';

        $image_id = isset($answer['image_id'])
            ? absint($answer['image_id'])
            : 0;

        $next_question = isset($answer['next_question'])
            ? sanitize_key($answer['next_question'])
            : '';

        $categories = isset($answer['categories']) && is_array($answer['categories'])
            ? array_map('absint', $answer['categories'])
            : [];

        // Настройки фильтра по цене.
        $price_filter = !empty($answer['price_filter']);
        $price_from = $answer['price_from'] ?? '';
        $price_to = $answer['price_to'] ?? '';


    ?>
        <div class="pwqb-answer" data-pwqb-answer>

            <input
                type="hidden"
                name="pwqb_settings[questions][<?php echo esc_attr($question_index); ?>][answers][<?php echo esc_attr($answer_index); ?>][id]"
                value="<?php echo esc_attr($id); ?>"
                data-field="id">

            <div class="pwqb-answer__content">

                <p>
                    <label><strong>Текст ответа</strong></label>
                    <input
                        type="text"
                        class="widefat"
                        name="pwqb_settings[questions][<?php echo esc_attr($question_index); ?>][answers][<?php echo esc_attr($answer_index); ?>][title]"
                        value="<?php echo esc_attr($title); ?>"
                        data-field="title">
                </p>

                <p>
                    <label><strong>Пояснение</strong></label>
                    <textarea
                        class="widefat"
                        rows="2"
                        name="pwqb_settings[questions][<?php echo esc_attr($question_index); ?>][answers][<?php echo esc_attr($answer_index); ?>][description]"
                        data-field="description"><?php echo esc_textarea($description); ?></textarea>
                </p>

                <?php
                self::render_image_field(
                    $image_id,
                    "pwqb_settings[questions][$question_index][answers][$answer_index][image_id]",
                    'Изображение ответа',
                    'answer-image'
                );
                ?>

                <p>
                    <label><strong>Следующий вопрос</strong></label>

                    <select
                        name="pwqb_settings[questions][<?php echo esc_attr($question_index); ?>][answers][<?php echo esc_attr($answer_index); ?>][next_question]"
                        data-field="next_question"
                        data-initial-value="<?php echo esc_attr($next_question); ?>">
                        <option value="">Следующий по порядку</option>

                        <?php
                        // Список вопросов будет сформирован при следующем этапе.
                        ?>
                    </select>
                </p>

                <div class="pwqb-answer__attributes">
                    <strong>Критерии подбора товаров</strong>

                    <p class="description">
                        Выберите атрибуты и значения, которым должны соответствовать товары.
                    </p>

                    <p>
                        <label><strong>Категории товаров</strong></label>
                        <select
                            name="pwqb_settings[questions][<?php echo esc_attr($question_index); ?>][answers][<?php echo esc_attr($answer_index); ?>][categories][]"
                            data-field="categories"
                            multiple>
                            <?php foreach ($quiz_categories as $category) : ?>
                                <option
                                    value="<?php echo esc_attr($category['id']); ?>"
                                    <?php selected(in_array((int) $category['id'], $categories, true)); ?>>
                                    <?php echo esc_html($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>

                    <div class="pwqb-answer__attributes__list" data-pwqb-attribute-rules>
                        <?php
                        $attributes = isset($answer['attributes']) && is_array($answer['attributes'])
                            ? $answer['attributes']
                            : [];

                        foreach ($attributes as $criterion_index => $criterion) :
                            $taxonomy = $criterion['attribute'] ?? '';
                            $values = $criterion['values'] ?? [];

                            if (!$taxonomy || !is_array($values)) {
                                continue;
                            }

                            $attribute_label = wc_attribute_label($taxonomy);
                        ?>
                            <div
                                class="pwqb-attribute-criterion"
                                data-pwqb-criterion
                                data-taxonomy="<?php echo esc_attr($taxonomy); ?>">

                                <input
                                    type="hidden"
                                    value="<?php echo esc_attr($taxonomy); ?>"
                                    data-pwqb-criterion-attribute>

                                <?php foreach ($values as $value) : ?>
                                    <input
                                        type="hidden"
                                        value="<?php echo esc_attr($value); ?>"
                                        data-pwqb-criterion-value>
                                <?php endforeach; ?>

                                <strong><?php echo esc_html($attribute_label); ?></strong>

                                <div class="pwqb-attribute-criterion__values">
                                    <?php foreach ($values as $value) :
                                        $term = get_term_by('slug', $value, $taxonomy);

                                        if (!$term || is_wp_error($term)) {
                                            continue;
                                        }
                                    ?>
                                        <span class="pwqb-attribute-criterion__tag">
                                            <?php echo esc_html($term->name); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <button type="button" class="button" data-pwqb-remove-criterion>
                                    <svg width="13" height="13" viewBox="0 0 13 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M6.8125 6.10156L12.2031 11.5L11.5 12.2031L6.10156 6.8125L0.703125 12.2031L0 11.5L5.39062 6.10156L0 0.703125L0.703125 0L6.10156 5.39062L11.5 0L12.2031 0.703125L6.8125 6.10156Z" fill="#BE4949" />
                                    </svg>
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button
                        type="button"
                        class="button"
                        data-pwqb-add-attribute>
                        Добавить критерий
                    </button>

                    <div class="pwqb-answer__price">
                        <label class="pwqb-price-filter__toggle">
                            <input
                                type="checkbox"
                                value="1"
                                data-field="price_filter"
                                <?php checked($price_filter); ?>>
                            <span>Фильтр по цене</span>
                        </label>

                        <div
                            class="pwqb-answer__price-fields"
                            data-pwqb-price-fields
                            <?php echo $price_filter ? '' : 'hidden'; ?>>

                            <label>
                                От
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value="<?php echo esc_attr($price_from); ?>"
                                    data-field="price_from">
                            </label>

                            <label>
                                До
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value="<?php echo esc_attr($price_to); ?>"
                                    data-field="price_to">
                            </label>
                        </div>
                    </div>
                </div>

            </div>

            <button
                type="button"
                class="button remove-answer"
                data-pwqb-remove-answer>
                <svg width="13" height="13" viewBox="0 0 13 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M6.8125 6.10156L12.2031 11.5L11.5 12.2031L6.10156 6.8125L0.703125 12.2031L0 11.5L5.39062 6.10156L0 0.703125L0.703125 0L6.10156 5.39062L11.5 0L12.2031 0.703125L6.8125 6.10156Z" fill="#FFFFFF" />
                </svg>

            </button>

        </div>
    <?php
    }

    /**
     * Поле выбора изображения.
     */
    private static function render_image_field(
        int $image_id,
        string $name,
        string $label,
        string $class
    ): void {
        $image_url = $image_id
            ? wp_get_attachment_image_url($image_id, 'thumbnail')
            : '';

    ?>
        <div class="pwqb-image-field" data-pwqb-image>
            <strong><?php echo esc_html($label); ?></strong>

            <input
                type="hidden"
                name="<?php echo esc_attr($name); ?>"
                value="<?php echo esc_attr($image_id); ?>"
                data-field="image_id">

            <div class="pwqb-image-field__preview" data-image-preview>
                <?php if ($image_url) : ?>
                    <img src="<?php echo esc_url($image_url); ?>" alt="">
                <?php else : ?>
                    <span>Изображение не выбрано</span>
                <?php endif; ?>
            </div>

            <button type="button" class="button" data-pwqb-select-image>
                Выбрать изображение
            </button>

            <button
                type="button"
                class="button"
                data-pwqb-remove-image
                <?php echo !$image_id ? 'hidden' : ''; ?>>
                Удалить изображение
            </button>
        </div>
    <?php
    }

    /**
     * HTML-шаблоны для динамического добавления вопросов и ответов.
     */
    private static function render_templates(): void
    {
    ?>
        <script type="text/html" id="tmpl-pwqb-question">
            <div class="pwqb-question is-collapsed" data-pwqb-question>
                <input type="hidden" data-field="id">

                <div class="pwqb-question__header">
                    <strong class="pwqb-question__number"></strong>
                    <div class="pwqb-question__actions">
                        <button type="button" class="button" data-pwqb-up>↑</button>
                        <button type="button" class="button" data-pwqb-down>↓</button>
                        <button type="button" class="button" data-pwqb-remove-question>Удалить</button>
                    </div>
                </div>

                <div class="pwqb-question__body">
                    <p>
                        <label><strong>Текст вопроса</strong></label>
                        <input type="text" class="widefat" data-field="title">
                    </p>

                    <p>
                        <label><strong>Описание вопроса</strong></label>
                        <textarea class="widefat" rows="2" data-field="description"></textarea>
                    </p>

                    <div class="pwqb-image-field" data-pwqb-image>
                        <strong>Изображение вопроса</strong>
                        <input type="hidden" data-field="image_id" value="0">
                        <div class="pwqb-image-field__preview" data-image-preview>
                            <span>Изображение не выбрано</span>
                        </div>
                        <button type="button" class="button" data-pwqb-select-image>Выбрать изображение</button>
                        <button type="button" class="button" data-pwqb-remove-image hidden>Удалить изображение</button>
                    </div>

                    <p>
                        <label><strong>Тип ответа</strong></label>
                        <select data-field="type">
                            <option value="single">Один вариант</option>
                            <option value="multiple">Несколько вариантов</option>
                        </select>
                    </p>

                    <div class="pwqb-answers">
                        <div class="pwqb-answers__heading">
                            <strong>Варианты ответов</strong>
                            <button type="button" class="button" data-pwqb-add-answer>Добавить ответ</button>
                        </div>
                        <div data-pwqb-answers></div>
                    </div>
                </div>
            </div>
        </script>

        <script type="text/html" id="tmpl-pwqb-answer">
            <div class="pwqb-answer" data-pwqb-answer>
                <input type="hidden" data-field="id">

                <div class="pwqb-answer__content">
                    <p>
                        <label><strong>Текст ответа</strong></label>
                        <input type="text" class="widefat" data-field="title">
                    </p>

                    <p>
                        <label><strong>Описание ответа</strong></label>
                        <textarea class="widefat" rows="2" data-field="description"></textarea>
                    </p>

                    <div class="pwqb-image-field" data-pwqb-image>
                        <strong>Изображение ответа</strong>
                        <input type="hidden" data-field="image_id" value="0">
                        <div class="pwqb-image-field__preview" data-image-preview>
                            <span>Изображение не выбрано</span>
                        </div>
                        <button type="button" class="button" data-pwqb-select-image>Выбрать изображение</button>
                        <button type="button" class="button" data-pwqb-remove-image hidden>Удалить изображение</button>
                    </div>

                    <p>
                        <label><strong>Следующий вопрос</strong></label>
                        <select data-field="next_question">
                            <option value="">Следующий по порядку</option>
                        </select>
                    </p>
                    <div class="pwqb-answer__attributes">
                        <strong>Критерии подбора товаров</strong>

                        <p class="description">
                            Выберите атрибуты и значения, которым должны соответствовать товары.
                        </p>

                        <p>
                            <label><strong>Категории товаров</strong></label>
                            <select data-field="categories" multiple>
                            </select>
                        </p>

                        <div data-pwqb-attribute-rules></div>

                        <button
                            type="button"
                            class="button add-criteria"
                            data-pwqb-add-attribute>
                            Добавить критерий (по атрибуту)
                        </button>

                        <div class="pwqb-answer__price">
                            <label class="pwqb-price-filter__toggle">
                                <input
                                    type="checkbox"
                                    value="1"
                                    data-field="price_filter">
                                <span>Фильтр по цене</span>
                            </label>

                            <div
                                class="pwqb-answer__price-fields"
                                data-pwqb-price-fields
                                hidden>

                                <label>
                                    От
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value=""
                                        data-field="price_from">
                                </label>

                                <label>
                                    До
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value=""
                                        data-field="price_to">
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <button type="button delete-criteria" class="button" data-pwqb-remove-answer>Удалить ответ</button>
            </div>
        </script>

        <script type="text/html" id="tmpl-pwqb-attribute-rule">
            <div class="pwqb-attribute-rule" data-pwqb-attribute-rule>

                <p>
                    <label><strong>Атрибут</strong></label>
                    <select data-field="attribute">
                        <option value="">Выберите атрибут</option>
                    </select>
                </p>

                <p>
                    <label><strong>Значения</strong></label>
                    <select data-field="values" multiple disabled>
                    </select>
                </p>

                <button
                    type="button"
                    class="button"
                    data-pwqb-remove-attribute>
                    Удалить критерий
                </button>

            </div>
        </script>

<?php
    }

    /**
     * Сохранение настроек конструктора.
     */
    public static function save(int $post_id, WP_Post $post): void
    {
        if (
            !isset($_POST[self::NONCE_NAME]) ||
            !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST[self::NONCE_NAME])),
                self::NONCE_ACTION
            )
        ) {
            return;
        }

        if (
            (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) ||
            wp_is_post_revision($post_id) ||
            !current_user_can('edit_post', $post_id)
        ) {
            return;
        }

        $raw = isset($_POST['pwqb_settings']) && is_array($_POST['pwqb_settings'])
            ? wp_unslash($_POST['pwqb_settings'])
            : [];

        $settings = [
            'description' => isset($raw['description'])
                ? sanitize_textarea_field($raw['description'])
                : '',

            'result_mode' => isset($raw['result_mode'])
                && $raw['result_mode'] === 'closed'
                ? 'closed'
                : 'open',

            'categories'  => self::sanitize_categories($_POST['tax_input']['product_cat'] ?? []),

            'priority_products' => self::sanitize_priority_products(
                $raw['priority_products'] ?? []
            ),

            'questions'   => self::sanitize_questions($raw['questions'] ?? []),
        ];

        update_post_meta(
            $post_id,
            PWQB_Quiz::META_SETTINGS,
            $settings
        );

        // Обновляем старое поле, чтобы старые интеграции продолжали работать.
        update_post_meta(
            $post_id,
            PWQB_Quiz::META_DESCRIPTION,
            $settings['description']
        );
    }

    /**
     * Проверка товаров, выбранных вручную для результата.
     */
    private static function sanitize_priority_products($products): array
    {
        if (!is_array($products) || !function_exists('wc_get_product')) {
            return [];
        }

        $result = [];

        foreach ($products as $product_id) {
            $product_id = absint($product_id);

            if (!$product_id || in_array($product_id, $result, true)) {
                continue;
            }

            $product = wc_get_product($product_id);

            if (!$product || !$product->is_visible()) {
                continue;
            }

            $result[] = $product_id;

            if (count($result) >= 10) {
                break;
            }
        }

        return $result;
    }

    /**
     * Проверка категорий WooCommerce.
     */
    private static function sanitize_categories($categories): array
    {
        if (!is_array($categories)) {
            return [];
        }

        $result = [];

        foreach ($categories as $category_id) {
            $category_id = absint($category_id);

            if (
                $category_id &&
                term_exists($category_id, 'product_cat')
            ) {
                $result[] = $category_id;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * Проверка вопросов и ответов.
     */
    private static function sanitize_questions($questions): array
    {
        if (!is_array($questions)) {
            return [];
        }

        $result = [];
        $used_ids = [];

        foreach ($questions as $question) {
            if (!is_array($question)) {
                continue;
            }

            $question_id = isset($question['id'])
                ? sanitize_key($question['id'])
                : '';

            if (!$question_id || isset($used_ids[$question_id])) {
                $question_id = 'q_' . wp_generate_password(8, false, false);
            }

            $used_ids[$question_id] = true;

            $type = isset($question['type']) && $question['type'] === 'multiple'
                ? 'multiple'
                : 'single';

            $answers = [];

            if (isset($question['answers']) && is_array($question['answers'])) {
                $used_answer_ids = [];

                foreach ($question['answers'] as $answer) {
                    if (!is_array($answer)) {
                        continue;
                    }

                    $attributes = [];

                    $categories = [];

                    if (isset($answer['categories']) && is_array($answer['categories'])) {
                        foreach ($answer['categories'] as $category_id) {
                            $category_id = absint($category_id);

                            if (!$category_id) {
                                continue;
                            }

                            $term = get_term($category_id, 'product_cat');

                            if (!$term || is_wp_error($term)) {
                                continue;
                            }

                            if (!in_array($category_id, $categories, true)) {
                                $categories[] = $category_id;
                            }
                        }
                    }

                    if (
                        isset($answer['attributes']) &&
                        is_array($answer['attributes']) &&
                        function_exists('wc_attribute_taxonomy_id_by_name')
                    ) {
                        foreach ($answer['attributes'] as $criterion) {
                            if (!is_array($criterion)) {
                                continue;
                            }

                            $taxonomy = isset($criterion['attribute'])
                                ? sanitize_text_field($criterion['attribute'])
                                : '';

                            // Проверяем, что это существующий атрибут WooCommerce.
                            if (
                                !$taxonomy ||
                                !taxonomy_exists($taxonomy) ||
                                strpos($taxonomy, 'pa_') !== 0
                            ) {
                                continue;
                            }

                            $attribute_name = substr($taxonomy, 3);

                            if (!wc_attribute_taxonomy_id_by_name($attribute_name)) {
                                continue;
                            }

                            $values = [];

                            if (isset($criterion['values']) && is_array($criterion['values'])) {
                                foreach ($criterion['values'] as $value) {
                                    $value = sanitize_title($value);

                                    $term = $value ? get_term_by('slug', $value, $taxonomy) : false;

                                    if (!$term || is_wp_error($term)) {
                                        continue;
                                    }

                                    if (!in_array($value, $values, true)) {
                                        $values[] = $value;
                                    }
                                }
                            }

                            if (!$values) {
                                continue;
                            }

                            $attributes[] = [
                                'attribute' => $taxonomy,
                                'values'    => $values,
                            ];
                        }
                    }

                    $answer_id = isset($answer['id'])
                        ? sanitize_key($answer['id'])
                        : '';

                    if (!$answer_id || isset($used_answer_ids[$answer_id])) {
                        $answer_id = 'a_' . wp_generate_password(8, false, false);
                    }

                    $used_answer_ids[$answer_id] = true;

                    $price_filter = isset($answer['price_filter']) && $answer['price_filter'] === '1';

                    $price_from = isset($answer['price_from']) && $answer['price_from'] !== ''
                        ? max(0, (float) str_replace(',', '.', $answer['price_from']))
                        : '';

                    $price_to = isset($answer['price_to']) && $answer['price_to'] !== ''
                        ? max(0, (float) str_replace(',', '.', $answer['price_to']))
                        : '';

                    $answers[] = [
                        'id'            => $answer_id,
                        'title'         => isset($answer['title'])
                            ? sanitize_text_field($answer['title'])
                            : '',
                        'description' => isset($answer['description'])
                            ? sanitize_textarea_field($answer['description'])
                            : '',
                        'image_id'      => self::sanitize_image_id($answer['image_id'] ?? 0),
                        'next_question' => isset($answer['next_question'])
                            ? sanitize_key($answer['next_question'])
                            : '',
                        'attributes'    => $attributes,
                        'categories'    => $categories,
                        'price_filter'  => $price_filter,
                        'price_from'    => $price_from,
                        'price_to'      => $price_to,
                    ];
                }
            }

            $result[] = [
                'id'          => $question_id,
                'title'       => isset($question['title'])
                    ? sanitize_text_field($question['title'])
                    : '',
                'description' => isset($question['description'])
                    ? sanitize_textarea_field($question['description'])
                    : '',
                'image_id'    => self::sanitize_image_id($question['image_id'] ?? 0),
                'type'        => $type,
                'answers'     => $answers,
            ];
        }

        // Проверяем, что переходы ведут только к последующим вопросам.
        $question_positions = [];

        foreach ($result as $index => $question) {
            $question_positions[$question['id']] = $index;
        }

        foreach ($result as $index => &$question) {
            foreach ($question['answers'] as &$answer) {
                $next_question = $answer['next_question'];

                if ($next_question === '' || $next_question === 'result') {
                    continue;
                }

                // Проверяем существование целевого вопроса.
                if (!isset($question_positions[$next_question])) {
                    $answer['next_question'] = '';
                    continue;
                }

                // Запрещаем переход к текущему или предыдущему вопросу.
                if ($question_positions[$next_question] <= $index) {
                    $answer['next_question'] = '';
                }
            }

            unset($answer);
        }

        unset($question);

        return $result;
    }

    /**
     * Проверка изображения.
     */
    private static function sanitize_image_id($image_id): int
    {
        $image_id = absint($image_id);

        if (!$image_id || !wp_attachment_is_image($image_id)) {
            return 0;
        }

        return $image_id;
    }

    public static function ajax_get_category_attributes(): void
    {
        check_ajax_referer('pwqb_category_attributes', 'nonce');

        $quiz_id = absint($_POST['quiz_id'] ?? 0);

        if (!$quiz_id || !current_user_can('edit_post', $quiz_id)) {
            wp_send_json_error([
                'message' => 'Недостаточно прав.',
            ], 403);
        }

        $category_ids = isset($_POST['categories'])
            ? array_map('absint', (array) $_POST['categories'])
            : [];

        $attributes = self::get_product_attributes($category_ids);

        wp_send_json_success([
            'attributes' => $attributes,
        ]);
    }
}
