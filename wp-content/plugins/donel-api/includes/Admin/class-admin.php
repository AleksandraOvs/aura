<?php

namespace Donel_API\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use Donel_API\API\Api_Client;
use Donel_API\Product\Product_Sync;
use Donel_API\Product\Product_Importer;
use Donel_API\Product\Import_Log;

class Admin
{
    private string $option_name = 'donel_api_settings';
    private Product_Sync $product_sync;
    private Product_Importer $product_importer;

    public function __construct(
        Product_Sync $product_sync,
        Product_Importer $product_importer
    ) {
        $this->product_sync = $product_sync;
        $this->product_importer = $product_importer;

        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        add_action(
            'admin_post_donel_api_save_settings',
            [$this, 'save_settings']
        );

        add_action(
            'wp_ajax_donel_api_test_connection',
            [$this, 'ajax_test_connection']
        );

        add_action(
            'wp_ajax_donel_api_sync_product',
            [$this, 'ajax_sync_product']
        );

        add_action(
            'wp_ajax_donel_api_import_start',
            [$this, 'ajax_import_start']
        );

        add_action(
            'wp_ajax_donel_api_import_process',
            [$this, 'ajax_import_process']
        );

        add_action(
            'wp_ajax_donel_api_import_pause',
            [$this, 'ajax_import_pause']
        );

        add_action(
            'wp_ajax_donel_api_import_resume',
            [$this, 'ajax_import_resume']
        );

        add_action(
            'wp_ajax_donel_api_import_stop',
            [$this, 'ajax_import_stop']
        );

        add_action(
            'wp_ajax_donel_api_import_status',
            [$this, 'ajax_import_status']
        );

        add_action(
            'wp_ajax_donel_api_schedule_import',
            [$this, 'ajax_schedule_import']
        );

        add_action(
            'wp_ajax_donel_api_unschedule_import',
            [$this, 'ajax_unschedule_import']
        );
        add_action(
            'wp_ajax_donel_api_log_clear',
            [$this, 'ajax_log_clear']
        );
        add_action(
            'wp_ajax_donel_api_log_get',
            [$this, 'ajax_log_get']
        );
    }

    /**
     * Зарегистрировать страницу плагина.
     */
    public function register_menu(): void
    {
        add_menu_page(
            'Donel API',
            'Donel API',
            'manage_woocommerce',
            'donel-api',
            [$this, 'render_page'],
            'dashicons-cloud',
            56
        );
    }

    /**
     * Подключить административные скрипты.
     */
    public function enqueue_assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_donel-api') {
            return;
        }

        wp_enqueue_style(
            'donel-api-style',
            plugin_dir_url(dirname(__FILE__, 2)) . 'assets/css/donel-api-style.css',
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'donel-api-admin',
            DONEL_API_URL . 'assets/js/admin.js',
            [],
            DONEL_API_VERSION,
            true
        );

        wp_localize_script('donel-api-admin', 'DonelApiAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('donel_api_admin'),
        ]);
    }

    /**
     * Сохранить настройки.
     */
    public function save_settings(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Недостаточно прав.');
        }

        check_admin_referer('donel_api_save_settings');

        $token = isset($_POST['api_token'])
            ? sanitize_text_field(wp_unslash($_POST['api_token']))
            : '';

        update_option($this->option_name, [
            'api_token' => $token,
        ]);

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'    => 'donel-api',
                    'updated' => '1',
                ],
                admin_url('admin.php')
            )
        );

        exit;
    }



    /**
     * AJAX: проверить подключение к API.
     */
    public function ajax_test_connection(): void
    {
        check_ajax_referer('donel_api_admin', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'message' => 'Недостаточно прав.',
            ], 403);
        }

        $settings = get_option($this->option_name, []);
        $token = $settings['api_token'] ?? '';

        if ($token === '') {
            wp_send_json_error([
                'message' => 'Сначала укажи и сохрани API-токен.',
            ]);
        }

        $client = new Api_Client($token);

        // Проверяем подключение к API через запрос /brands.
        $result = $client->test_connection();

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }

        wp_send_json_success([
            'message' => 'Подключение к API Donel успешно установлено.',
        ]);
    }

    /**
     * Вывести страницу настроек.
     */
    public function render_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $settings = get_option($this->option_name, []);
        $token = $settings['api_token'] ?? '';

?>
        <div class="wrap">
            <h1>Donel API</h1>

            <?php if (isset($_GET['updated'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>Настройки сохранены.</p>
                </div>
            <?php endif; ?>

            <div class="donel-api-settings">

                <div class="donel-api-settings__settings">
                    <h2>Настройки подключения</h2>

                    <form
                        method="post"
                        action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input
                            type="hidden"
                            name="action"
                            value="donel_api_save_settings">

                        <?php wp_nonce_field('donel_api_save_settings'); ?>

                        <div class="form-table">

                            <label for="donel-api-token">
                                API-токен
                            </label>

                            <input
                                type="password"
                                id="donel-api-token"
                                name="api_token"
                                value="<?php echo esc_attr($token); ?>"
                                class="regular-text"
                                autocomplete="new-password">

                            <p class="description">
                                Токен авторизации для API Donel.
                            </p>

                        </div>

                        <?php submit_button('Сохранить настройки'); ?>
                    </form>
                </div>

                <div class="donel-api-settings__test-connect">
                    <h2>Проверка подключения</h2>

                    <p>
                        Для проверки используется запрос к API
                        <code>/brands</code>.
                    </p>

                    <button
                        type="button"
                        class="button button-secondary"
                        id="donel-api-test-connection"
                        <?php disabled(empty($token)); ?>>
                        Проверить подключение
                    </button>

                    <p id="donel-api-connection-result" aria-live="polite"></p>
                </div>

                <div class="donel-api-settings__one-product">
                    <h2>Синхронизация товара</h2>

                    <p>
                        Обновление названия и полного описания товара
                        по данным Donel API. Товар должен существовать в WooCommerce.
                    </p>

                    <div class="form-table">

                        <label for="donel-api-product-sku">
                            Артикул (SKU)
                        </label>

                        <input
                            type="text"
                            id="donel-api-product-sku"
                            class="regular-text"
                            placeholder="Например, DE22935">

                        <p class="description">
                            Цена, остатки и краткое описание не изменяются.
                        </p>

                    </div>

                    <button
                        type="button"
                        class="button button-primary"
                        id="donel-api-sync-product"
                        <?php disabled(empty($token)); ?>>
                        Синхронизировать товар
                    </button>

                    <p id="donel-api-sync-result" aria-live="polite"></p>
                </div>


            </div>

            <h2>Массовый импорт товаров</h2>

            <p>
                Импорт товаров из каталога Donel в WooCommerce.
                Новые товары создаются в статусе «Черновик».
                Обработка выполняется небольшими порциями.
            </p>

            <div class="donel-api__buttons">
                <button
                    type="button"
                    class="button button-primary"
                    id="donel-api-import-start"
                    <?php disabled(empty($token)); ?>>
                    Запустить импорт
                </button>

                <button
                    type="button"
                    class="button"
                    id="donel-api-import-pause"
                    disabled>
                    Приостановить
                </button>

                <button
                    type="button"
                    class="button"
                    id="donel-api-import-resume"
                    disabled>
                    Продолжить
                </button>

                <button
                    type="button"
                    class="button button-secondary"
                    id="donel-api-import-stop"
                    disabled>
                    Остановить
                </button>
            </div>

            <?php
            $current_schedule = wp_get_schedule('donel_api_scheduled_import');
            $current_time = get_option('donel_api_import_schedule_time', '03:00');
            $next_import = wp_next_scheduled('donel_api_scheduled_import');
            ?>


            <div class="donel-api-cron-settings">
                <h2>Автоматический импорт</h2>

                <div class="donel-api-cron-settings__options">

                    <div class="donel-api-cron-settings__options__schedule">
                        <label for="donel-api-import-schedule">
                            Расписание:
                        </label>

                        <select id="donel-api-import-schedule">
                            <option value="daily" <?php selected($current_schedule, 'daily'); ?>>
                                Ежедневно
                            </option>

                            <option value="donel_weekly" <?php selected($current_schedule, 'donel_weekly'); ?>>
                                Раз в неделю
                            </option>
                        </select>
                    </div>

                    <div class="donel-api-cron-settings__options__time">
                        <label for="donel-api-import-time">
                            Время запуска:
                        </label>

                        <input
                            type="time"
                            id="donel-api-import-time"
                            value="<?php echo esc_attr($current_time); ?>"
                            required>
                    </div>

                    <button
                        type="button"
                        class="button button-primary"
                        id="donel-api-import-schedule-save">
                        Сохранить расписание
                    </button>

                    <button
                        type="button"
                        class="button"
                        id="donel-api-import-schedule-disable">
                        Отключить
                    </button>
                </div>

                <p id="donel-api-import-schedule-result"></p>

                <p>
                    <strong>Текущее расписание:</strong>

                    <?php if ($current_schedule === 'daily') : ?>
                        Ежедневно
                    <?php elseif ($current_schedule === 'donel_weekly') : ?>
                        Раз в неделю
                    <?php else : ?>
                        Не настроено
                    <?php endif; ?>
                </p>

                <?php if ($next_import) : ?>
                    <p>
                        <strong>Следующий запуск:</strong>
                        <?php echo esc_html(wp_date('d.m.Y H:i', $next_import)); ?>
                    </p>
                <?php endif; ?>

                <div id="donel-api-import-status" aria-live="polite">
                    <p>Импорт не запущен.</p>
                </div>

                <div class="donel-api-log">
                    <h2>Статистика и журнал импорта</h2>

                    <div class="donel-api-log__tabs">
                        <button
                            type="button"
                            class="button button-primary"
                            data-log-tab="overview">
                            Обзор
                        </button>

                        <button
                            type="button"
                            class="button"
                            data-log-tab="created">
                            Создано
                        </button>

                        <button
                            type="button"
                            class="button"
                            data-log-tab="updated">
                            Обновлено
                        </button>

                        <button
                            type="button"
                            class="button"
                            data-log-tab="errors">
                            Ошибки
                        </button>
                    </div>

                    <div
                        id="donel-api-log-content"
                        aria-live="polite">
                        <p>Загрузка журнала...</p>
                    </div>

                    <div class="donel-api-log__actions">
                        <button
                            type="button"
                            class="button button-secondary"
                            id="donel-api-log-clear">
                            Удалить журнал
                        </button>

                        <p
                            id="donel-api-log-result"
                            aria-live="polite">
                        </p>
                    </div>
                </div>

            </div>


        </div>
<?php
    }

    /**
     * AJAX: синхронизировать товар по SKU.
     */
    public function ajax_sync_product(): void
    {
        check_ajax_referer('donel_api_admin', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'message' => 'Недостаточно прав.',
            ], 403);
        }

        $sku = isset($_POST['sku'])
            ? sanitize_text_field(wp_unslash($_POST['sku']))
            : '';

        if ($sku === '') {
            wp_send_json_error([
                'message' => 'Укажи артикул товара.',
            ]);
        }

        if (!function_exists('wc_get_product_id_by_sku')) {
            wp_send_json_error([
                'message' => 'WooCommerce недоступен.',
            ]);
        }

        $product_id = wc_get_product_id_by_sku($sku);

        if (!$product_id) {
            wp_send_json_error([
                'message' => 'Товар с артикулом ' . $sku . ' не найден.',
            ]);
        }

        $result = $this->product_sync->sync_product((int) $product_id);

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }
        $brand = $result['brand'] ?? [];
        $attributes = $result['attributes'] ?? [];
        $images = $result['images'] ?? [];
        $categories = $result['categories'] ?? [];

        wp_send_json_success([
            'message'    => 'Основные данные товара успешно синхронизированы.',
            'brand'      => $brand,
            'attributes' => $attributes,
            'categories' => $categories,
            'images'     => $images,
            'product'    => $result,
        ]);
    }

    /**
     * Проверить права и nonce для AJAX импорта.
     */
    private function check_import_ajax(): void
    {
        check_ajax_referer('donel_api_admin', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error([
                'message' => 'Недостаточно прав.',
            ], 403);
        }
    }

    /**
     * AJAX: начать импорт.
     */
    public function ajax_import_start(): void
    {
        $this->check_import_ajax();

        $result = $this->product_importer->start();

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }

        wp_send_json_success([
            'message' => 'Импорт запущен.',
            'status'  => $this->product_importer->get_status(),
        ]);
    }


    /**
     * AJAX: обработать один шаг импорта.
     */
    public function ajax_import_process(): void
    {
        $this->check_import_ajax();

        $result = $this->product_importer->process_next();

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
                'status'  => $this->product_importer->get_status(),
            ]);
        }

        wp_send_json_success([
            'status' => $result,
        ]);
    }

    /**
     * AJAX: приостановить импорт.
     */
    public function ajax_import_pause(): void
    {
        $this->check_import_ajax();

        $result = $this->product_importer->pause();

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }

        wp_send_json_success([
            'message' => 'Запрошена пауза импорта.',
            'status'  => $this->product_importer->get_status(),
        ]);
    }

    /**
     * AJAX: продолжить импорт.
     */
    public function ajax_import_resume(): void
    {
        $this->check_import_ajax();

        $result = $this->product_importer->resume();

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }

        wp_send_json_success([
            'message' => 'Импорт продолжен.',
            'status'  => $this->product_importer->get_status(),
        ]);
    }

    /**
     * AJAX: остановить импорт.
     */
    public function ajax_import_stop(): void
    {
        $this->check_import_ajax();

        $result = $this->product_importer->stop();

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }

        wp_send_json_success([
            'message' => 'Запрошена остановка импорта.',
            'status'  => $this->product_importer->get_status(),
        ]);
    }

    /**
     * AJAX: получить состояние импорта.
     */
    public function ajax_import_status(): void
    {
        $this->check_import_ajax();

        wp_send_json_success([
            'status' => $this->product_importer->get_status(),
        ]);
    }

    /**
     * AJAX: сохранить расписание автоматического импорта.
     */
    public function ajax_schedule_import(): void
    {
        $this->check_import_ajax();

        $schedule = isset($_POST['schedule'])
            ? sanitize_key(wp_unslash($_POST['schedule']))
            : '';

        $time = isset($_POST['time'])
            ? sanitize_text_field(wp_unslash($_POST['time']))
            : '';

        $result = $this->product_importer->schedule_import(
            $schedule,
            $time
        );

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
            ]);
        }

        wp_send_json_success([
            'message' => 'Расписание автоматического импорта сохранено.',
        ]);
    }

    /**
     * AJAX: отключить автоматический импорт.
     */
    public function ajax_unschedule_import(): void
    {
        $this->check_import_ajax();

        $this->product_importer->unschedule_import();

        wp_send_json_success([
            'message' => 'Автоматический импорт отключён.',
        ]);
    }

    /**
     * AJAX: получить данные журнала импорта.
     */
    public function ajax_log_get(): void
    {
        $this->check_import_ajax();

        $tab = isset($_POST['tab'])
            ? sanitize_key(wp_unslash($_POST['tab']))
            : 'overview';

        $page = isset($_POST['page'])
            ? max(1, absint($_POST['page']))
            : 1;

        $per_page = 30;

        if ($tab === 'overview') {
            $items = Import_Log::get_runs(20);

            wp_send_json_success([
                'tab'       => $tab,
                'items'     => $items,
                'total'     => count($items),
                'page'      => 1,
                'perPage'   => 20,
                'totalPages' => 1,
            ]);
        }

        $event_types = [];

        switch ($tab) {
            case 'created':
                $event_types = ['created'];
                break;

            case 'updated':
                $event_types = ['updated'];
                break;

            case 'errors':
                $event_types = ['error', 'partial_error'];
                break;

            default:
                wp_send_json_error([
                    'message' => 'Неизвестная вкладка журнала.',
                ]);
        }

        $total = Import_Log::count_events_by_types($event_types);

        $items = Import_Log::get_events_by_types(
            $event_types,
            $page,
            $per_page
        );

        wp_send_json_success([
            'tab'        => $tab,
            'items'      => $items,
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $per_page,
            'totalPages' => (int) ceil($total / $per_page),
        ]);
    }

    /**
     * Очистить журнал импорта.
     */
    public function ajax_log_clear(): void
    {
        $this->check_import_ajax();

        // Не очищаем журнал во время активного импорта.
        $state = $this->product_importer->get_status();

        if (in_array(
            $state['status'] ?? '',
            ['collecting', 'importing', 'paused'],
            true
        )) {
            wp_send_json_error([
                'message' => 'Нельзя очистить журнал во время активного импорта.'
            ]);
        }

        if (Import_Log::clear()) {
            wp_send_json_success([
                'message' => 'Журнал импорта успешно очищен.'
            ]);
        }

        wp_send_json_error([
            'message' => 'Не удалось очистить журнал импорта.'
        ]);
    }
}
