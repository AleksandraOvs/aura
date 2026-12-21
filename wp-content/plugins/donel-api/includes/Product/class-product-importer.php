<?php

namespace Donel_API\Product;

if (!defined('ABSPATH')) {
    exit;
}

use Donel_API\API\Api_Client;

class Product_Importer
{
    private Api_Client $api_client;
    private Product_Sync $product_sync;

    private ?string $lock_token = null;

    private const STATE_OPTION = 'donel_api_import_state';
    private const CONTROL_OPTION = 'donel_api_import_control';
    private const LOCK_OPTION = 'donel_api_import_lock';

    /**
     * Время жизни блокировки — 30 минут.
     */
    private const LOCK_TIMEOUT = 1800;

    public function __construct(
        Api_Client $api_client,
        Product_Sync $product_sync
    ) {
        $this->api_client = $api_client;
        $this->product_sync = $product_sync;

        add_filter('cron_schedules', [$this, 'register_cron_schedules']);

        add_action(
            'donel_api_scheduled_import',
            [$this, 'run_scheduled_import']
        );

        add_action(
            'donel_api_import_worker',
            [$this, 'run_import_worker']
        );
    }

    /**
     * Зарегистрировать дополнительные интервалы Cron.
     */
    public function register_cron_schedules(array $schedules): array
    {
        $schedules['donel_weekly'] = [
            'interval' => WEEK_IN_SECONDS,
            'display'  => 'Раз в неделю',
        ];

        return $schedules;
    }

    /**
     * Настроить расписание автоматического импорта.
     */
    public function schedule_import(
        string $schedule,
        string $time
    ) {
        if (!in_array($schedule, ['daily', 'donel_weekly'], true)) {
            return new \WP_Error(
                'donel_invalid_schedule',
                'Некорректное расписание импорта.'
            );
        }

        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return new \WP_Error(
                'donel_invalid_time',
                'Укажите корректное время запуска.'
            );
        }

        $timezone = wp_timezone();
        $now = new \DateTimeImmutable('now', $timezone);

        [$hour, $minute] = array_map('intval', explode(':', $time));

        $next_run = $now->setTime($hour, $minute, 0);

        if ($schedule === 'daily') {
            if ($next_run <= $now) {
                $next_run = $next_run->modify('+1 day');
            }
        } else {
            // День недели фиксируется в момент сохранения расписания.
            if ($next_run <= $now) {
                $next_run = $next_run->modify('+7 days');
            }
        }

        $this->unschedule_import();

        $result = wp_schedule_event(
            $next_run->getTimestamp(),
            $schedule,
            'donel_api_scheduled_import'
        );

        if ($result === false || is_wp_error($result)) {
            return new \WP_Error(
                'donel_import_schedule_failed',
                'Не удалось создать расписание автоматического импорта.'
            );
        }

        update_option('donel_api_import_schedule_time', $time);
        return true;
    }

    /**
     * Отключить автоматический импорт.
     */
    public function unschedule_import(): void
    {
        wp_clear_scheduled_hook('donel_api_scheduled_import');

        delete_option('donel_api_import_schedule_time');
    }

    /**
     * Запустить импорт по расписанию.
     */
    public function run_scheduled_import(): void
    {
        $state = $this->get_status();

        // Не перезаписываем уже выполняющийся или приостановленный импорт.
        if (in_array(
            $state['status'],
            ['collecting', 'importing', 'paused'],
            true
        )) {
            return;
        }

        $result = $this->start('cron');

        if (is_wp_error($result)) {
            return;
        }

        // Запланируем фоновую обработку очереди.
        if (!wp_next_scheduled('donel_api_import_worker')) {
            wp_schedule_single_event(
                time() + 5,
                'donel_api_import_worker'
            );
        }
    }

    /**
     * Фоновая обработка импорта через Cron.
     */
    public function run_import_worker(): void
    {
        $max_steps = 5;

        for ($i = 0; $i < $max_steps; $i++) {
            $state = $this->get_status();

            // Не продолжаем обработку при паузе или остановке.
            if (!in_array(
                $state['status'],
                ['collecting', 'importing', 'paused'],
                true
            )) {
                return;
            }

            $state = $this->process_next();

            // Другая операция уже использует импорт.
            if (!empty($state['busy'])) {
                $this->schedule_import_worker(15);
                return;
            }

            if (!in_array(
                $state['status'],
                ['collecting', 'importing'],
                true
            )) {
                return;
            }
        }

        // Продолжаем импорт следующей порцией.
        $this->schedule_import_worker(5);
    }

    /**
     * Запланировать следующий шаг фонового импорта.
     */
    private function schedule_import_worker(int $delay = 5): void
    {
        if (!wp_next_scheduled('donel_api_import_worker')) {
            wp_schedule_single_event(
                time() + $delay,
                'donel_api_import_worker'
            );
        }
    }
    /**
     * Начать новый импорт.
     */
    public function start(string $source = 'manual')
    {
        if (!$this->acquire_lock()) {
            return new \WP_Error(
                'donel_import_busy',
                'Сейчас выполняется другая операция импорта. Попробуй позже.'
            );
        }

        try {
            $state = $this->get_status();

            if (in_array(
                $state['status'],
                ['collecting', 'importing', 'paused'],
                true
            )) {
                return new \WP_Error(
                    'donel_import_already_running',
                    'Импорт уже запущен или приостановлен.'
                );
            }

            $response = $this->api_client->get_brands();

            if (is_wp_error($response)) {
                return $response;
            }

            $brands = $response['data']['brand'] ?? [];

            if (!is_array($brands) || empty($brands)) {
                return new \WP_Error(
                    'donel_import_brands_empty',
                    'Не удалось получить список брендов Donel.'
                );
            }

            $valid_brands = [];

            foreach ($brands as $brand) {
                if (!is_array($brand)) {
                    continue;
                }

                $guid = trim((string) ($brand['GUID'] ?? ''));

                if (!wp_is_uuid($guid)) {
                    continue;
                }

                $valid_brands[] = [
                    'guid' => $guid,
                    'name' => sanitize_text_field(
                        $brand['name'] ?? ''
                    ),
                ];
            }

            if (empty($valid_brands)) {
                return new \WP_Error(
                    'donel_import_brands_invalid',
                    'В ответе Donel не найдено корректных брендов.'
                );
            }

            delete_option(self::CONTROL_OPTION);

            $source = in_array($source, ['manual', 'cron'], true)
                ? $source
                : 'manual';

            $run_id = Import_Log::start_run($source);

            $new_state = [
                'run_id'          => $run_id,
                'source'          => $source,
                'started_at'      => time(),
                'status'          => 'collecting',
                'phase'           => 'collecting',
                'brands'          => $valid_brands,
                'brand_index'     => 0,
                'queue'           => [],
                'position'        => 0,
                'total'           => 0,
                'stats'           => [
                    'created' => 0,
                    'updated' => 0,
                    'errors'  => 0,
                    'partial' => 0,
                ],
                'errors'          => [],
                'partial_errors'  => [],
                'updated_at'      => time(),
            ];

            return $this->save_state($new_state);
        } finally {
            $this->release_lock();
        }
    }

    /**
     * Обработать один шаг импорта.
     *
     * Один шаг — сбор структуры одного бренда
     * или синхронизация одного товара.
     */
    public function process_next()
    {
        if (!$this->acquire_lock()) {
            $state = $this->get_status();
            $state['busy'] = true;

            return $state;
        }

        try {
            $state = $this->get_status();

            if (!in_array(
                $state['status'],
                ['collecting', 'importing', 'paused'],
                true
            )) {
                return $state;
            }

            // Проверяем команды до начала обработки.
            $state = $this->apply_control($state);

            if (!in_array(
                $state['status'],
                ['collecting', 'importing'],
                true
            )) {
                return $state;
            }

            if ($state['phase'] === 'collecting') {
                $state = $this->collect_brand($state);
            } elseif ($state['phase'] === 'importing') {
                $state = $this->import_product($state);
            }

            // Проверяем команды после завершения текущего шага.
            $state = $this->apply_control($state);

            return $state;
        } finally {
            $this->release_lock();
        }
    }

    /**
     * Собрать товары одного бренда.
     */
    private function collect_brand(array $state): array
    {
        $index = (int) $state['brand_index'];

        if (!isset($state['brands'][$index])) {
            $state['phase'] = 'importing';
            $state['status'] = 'importing';

            $state['queue'] = array_values($state['queue']);
            $state['total'] = count($state['queue']);

            if ($state['total'] === 0) {
                $state['status'] = 'completed';
            }

            return $this->save_state($state);
        }

        $brand = $state['brands'][$index];

        $response = $this->api_client->get_structure(
            $brand['guid'],
            true
        );

        if (is_wp_error($response)) {
            $this->record_error(
                $state,
                'brand',
                $brand['name'],
                $response->get_error_message()
            );
        } else {
            $parts = $response['data'] ?? null;

            if (!is_array($parts)) {
                $this->record_error(
                    $state,
                    'brand',
                    $brand['name'],
                    'API Donel вернул некорректную структуру бренда.'
                );
            } else {
                $products = [];

                $this->collect_products(
                    $parts,
                    $brand['guid'],
                    $products
                );

                foreach ($products as $key => $product) {
                    if (!isset($state['queue'][$key])) {
                        $state['queue'][$key] = $product;
                    }
                }
            }
        }

        $state['brand_index']++;

        if ($state['brand_index'] >= count($state['brands'])) {
            $state['queue'] = array_values($state['queue']);
            $state['total'] = count($state['queue']);
            $state['phase'] = 'importing';

            $state['status'] = $state['total'] > 0
                ? 'importing'
                : 'completed';
        }

        return $this->save_state($state);
    }

    /**
     * Рекурсивно собрать товары из дерева категорий.
     */
    private function collect_products(
        array $categories,
        string $brand_guid,
        array &$products
    ): void {
        foreach ($categories as $category) {
            if (!is_array($category)) {
                continue;
            }

            $items = $category['products'] ?? [];

            if (is_array($items)) {
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }

                    $guid = trim((string) ($item['GUID'] ?? ''));
                    $article = trim((string) ($item['article'] ?? ''));

                    if (!wp_is_uuid($guid) || $article === '') {
                        continue;
                    }

                    $key = strtolower($guid);

                    $products[$key] = [
                        'guid'       => $guid,
                        'article'    => $article,
                        'brand_guid' => $brand_guid,
                    ];
                }
            }

            $children = $category['children'] ?? [];

            if (is_array($children) && !empty($children)) {
                $this->collect_products(
                    $children,
                    $brand_guid,
                    $products
                );
            }
        }
    }

    /**
     * Импортировать один товар.
     */
    private function import_product(array $state): array
    {
        $position = (int) $state['position'];

        if (!isset($state['queue'][$position])) {
            $state['status'] = 'completed';

            return $this->save_state($state);
        }

        $item = $state['queue'][$position];

        $article = $item['article'];
        $guid = $item['guid'];

        $product_id = $this->find_product(
            $article,
            $guid
        );

        if (is_wp_error($product_id)) {
            $this->record_error(
                $state,
                'product',
                $article,
                $product_id->get_error_message()
            );

            $state['position']++;

            return $this->finish_product_step($state);
        }

        $created = false;

        if (!$product_id) {
            $product = new \WC_Product_Simple();

            $product->set_name($article);
            $product->set_sku($article);
            $product->set_status('draft');

            $product_id = $product->save();

            if (!$product_id) {
                $this->record_error(
                    $state,
                    'product',
                    $article,
                    'Не удалось создать товар WooCommerce.'
                );

                $state['position']++;

                return $this->finish_product_step($state);
            }

            $created = true;

            // Учитываем создание, даже если дальнейшая синхронизация
            // завершится ошибкой. При повторном запуске товар найдётся по SKU.
            $state['stats']['created']++;
        }

        $result = $this->product_sync->sync_product(
            (int) $product_id
        );

        if (is_wp_error($result)) {
            $this->record_error(
                $state,
                'product',
                $article,
                $result->get_error_message()
            );
        } elseif (
            !is_array($result)
            || (
                isset($result['success'])
                && $result['success'] === false
            )
        ) {
            $this->record_error(
                $state,
                'product',
                $article,
                is_array($result)
                    ? ($result['message'] ?? 'Не удалось синхронизировать товар.')
                    : 'Получен некорректный результат синхронизации.'
            );
        } else {
            if (!$created) {
                $state['stats']['updated']++;
            }

            Import_Log::add_event(
                $state['run_id'] ?? '',
                $created ? 'created' : 'updated',
                $article,
                $article,
                $created
                    ? 'Товар успешно создан и синхронизирован.'
                    : 'Товар успешно обновлён.',
                (int) $product_id
            );

            $sections = [
                'brand',
                'attributes',
                'categories',
                'images',
            ];

            $has_partial_errors = false;

            foreach ($sections as $section) {
                if (
                    isset($result[$section]['success'])
                    && $result[$section]['success'] === false
                ) {
                    $has_partial_errors = true;

                    $this->record_partial_error(
                        $state,
                        $section,
                        $article,
                        $result[$section]['message']
                            ?? 'Ошибка синхронизации.'
                    );
                }
            }

            if ($has_partial_errors) {
                $state['stats']['partial']++;
            }
        }

        $state['position']++;

        return $this->finish_product_step($state);
    }

    /**
     * Найти товар по SKU или GUID Donel.
     *
     * Если SKU принадлежит товару с другим GUID,
     * такой товар не перезаписываем.
     */
    private function find_product(
        string $article,
        string $guid
    ) {
        $product_id = wc_get_product_id_by_sku($article);

        if ($product_id) {
            $existing_guid = trim((string) get_post_meta(
                $product_id,
                '_donel_guid',
                true
            ));

            if (
                $existing_guid !== ''
                && strtolower($existing_guid) !== strtolower($guid)
            ) {
                return new \WP_Error(
                    'donel_import_sku_guid_conflict',
                    'Артикул уже принадлежит товару с другим GUID Donel. '
                        . 'Товар пропущен во избежание перезаписи.'
                );
            }

            return (int) $product_id;
        }

        $products = wc_get_products([
            'status'     => ['publish', 'private', 'draft', 'pending'],
            'limit'      => 1,
            'return'     => 'ids',
            'meta_key'   => '_donel_guid',
            'meta_value' => $guid,
        ]);

        if (!empty($products)) {
            $product_id = (int) $products[0];
            $product = wc_get_product($product_id);

            if (!$product) {
                return new \WP_Error(
                    'donel_import_product_not_found',
                    'Не удалось загрузить найденный товар WooCommerce.'
                );
            }

            $existing_sku = (string) $product->get_sku();

            if ($existing_sku !== $article) {
                return new \WP_Error(
                    'donel_import_guid_sku_conflict',
                    'GUID Donel уже привязан к товару с другим SKU. '
                        . 'Товар пропущен, чтобы не изменить его артикул.'
                );
            }

            return $product_id;
        }

        return 0;
    }

    /**
     * Завершить шаг обработки товара.
     */
    private function finish_product_step(array $state): array
    {
        if ($state['position'] >= $state['total']) {
            $state['status'] = 'completed';
        }

        return $this->save_state($state);
    }

    /**
     * Запросить паузу.
     */
    public function pause()
    {
        $state = $this->get_status();

        if (!in_array(
            $state['status'],
            ['collecting', 'importing'],
            true
        )) {
            return new \WP_Error(
                'donel_import_not_running',
                'Нет активного импорта.'
            );
        }

        $this->set_control('pause');

        return $this->get_status();
    }

    /**
     * Продолжить импорт.
     */
    /**
     * Продолжить импорт.
     */
    public function resume()
    {
        $state = $this->get_status();

        if ($state['status'] !== 'paused') {
            return new \WP_Error(
                'donel_import_not_paused',
                'Импорт не находится на паузе.'
            );
        }

        $this->set_control('resume');

        // Запускаем фоновую обработку после снятия паузы.
        $this->schedule_import_worker(5);

        return $this->get_status();
    }

    /**
     * Запросить остановку импорта.
     *
     * Текущий шаг будет завершён, после чего очередь очистится.
     */
    public function stop()
    {
        $state = $this->get_status();

        if (in_array(
            $state['status'],
            ['idle', 'completed', 'stopped'],
            true
        )) {
            return $state;
        }

        $this->set_control('stop');

        // Запускаем worker, чтобы применить остановку.
        $this->schedule_import_worker(5);

        return $this->get_status();
    }

    /**
     * Применить команду управления.
     */
    private function apply_control(array $state): array
    {
        $control = get_option(self::CONTROL_OPTION, []);

        if (
            !is_array($control)
            || empty($control['action'])
            || empty($control['id'])
        ) {
            return $state;
        }

        $action = $control['action'];

        if ($action === 'pause') {
            if (in_array(
                $state['status'],
                ['collecting', 'importing'],
                true
            )) {
                $state['status'] = 'paused';
            }
        } elseif ($action === 'resume') {
            if ($state['status'] === 'paused') {
                $state['status'] = $state['phase'];
            }
        } elseif ($action === 'stop') {
            if (!in_array(
                $state['status'],
                ['idle', 'completed', 'stopped'],
                true
            )) {
                $state['status'] = 'stopped';
                $state['phase'] = 'stopped';
                $state['brands'] = [];
                $state['queue'] = [];
                $state['position'] = 0;
                $state['total'] = 0;
                $state['brand_index'] = 0;
            }
        } else {
            return $state;
        }

        $state = $this->save_state($state);

        // Удаляем только ту команду, которую прочитали.
        // Новая команда, поступившая во время обработки,
        // останется в базе.
        $this->clear_control_if_matches($control);

        return $state;
    }

    /**
     * Установить команду управления с уникальным ID.
     */
    private function set_control(string $action): void
    {
        update_option(
            self::CONTROL_OPTION,
            [
                'action' => $action,
                'id'     => wp_generate_uuid4(),
            ],
            false
        );
    }

    /**
     * Удалить команду, только если она не была заменена новой.
     */
    private function clear_control_if_matches(array $control): void
    {
        global $wpdb;

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options}
                WHERE option_name = %s
                AND option_value = %s",
                self::CONTROL_OPTION,
                maybe_serialize($control)
            )
        );

        wp_cache_delete(self::CONTROL_OPTION, 'options');
    }

    /**
     * Записать обычную ошибку товара или бренда.
     */
    private function record_error(
        array &$state,
        string $type,
        string $identifier,
        string $message
    ): void {
        $state['stats']['errors']++;

        $state['errors'][] = [
            'type'       => $type,
            'identifier' => $identifier,
            'message'    => $message,
        ];

        Import_Log::add_event(
            $state['run_id'] ?? '',
            'error',
            $identifier,
            $identifier,
            '[' . $type . '] ' . $message
        );
    }

    /**
     * Записать частичную ошибку синхронизации.
     */
    private function record_partial_error(
        array &$state,
        string $type,
        string $identifier,
        string $message
    ): void {
        $state['partial_errors'][] = [
            'type'       => $type,
            'identifier' => $identifier,
            'message'    => $message,
        ];

        Import_Log::add_event(
            $state['run_id'] ?? '',
            'partial_error',
            $identifier,
            $identifier,
            '[' . $type . '] ' . $message
        );
    }

    /**
     * Получить состояние импорта.
     */
    public function get_status(): array
    {
        $default_state = [
            'status'         => 'idle',
            'phase'          => 'idle',
            'brands'         => [],
            'brand_index'    => 0,
            'queue'          => [],
            'position'       => 0,
            'total'          => 0,
            'stats'          => [
                'created' => 0,
                'updated' => 0,
                'errors'  => 0,
                'partial' => 0,
            ],
            'errors'         => [],
            'partial_errors' => [],
            'updated_at'     => 0,
        ];

        $state = get_option(self::STATE_OPTION, []);

        if (!is_array($state) || empty($state)) {
            return $default_state;
        }

        return array_replace_recursive(
            $default_state,
            $state
        );
    }

    /**
     * Сохранить состояние импорта.
     */
    private function save_state(array $state): array
    {
        $state['updated_at'] = time();

        update_option(
            self::STATE_OPTION,
            $state,
            false
        );

        $log_data = [
            'status'  => $state['status'] ?? 'running',
            'total'   => $state['total'] ?? 0,
            'created' => $state['stats']['created'] ?? 0,
            'updated' => $state['stats']['updated'] ?? 0,
            'errors'  => $state['stats']['errors'] ?? 0,
            'partial' => $state['stats']['partial'] ?? 0,
        ];

        $run_id = $state['run_id'] ?? '';

        if (in_array(
            $state['status'] ?? '',
            ['completed', 'stopped', 'error'],
            true
        )) {
            Import_Log::finish_run($run_id, $log_data);
        } else {
            Import_Log::update_run_progress($run_id, $log_data);
        }

        return $state;
    }

    /**
     * Получить блокировку обработки.
     */
    private function acquire_lock(): bool
    {
        global $wpdb;

        $lock = get_option(self::LOCK_OPTION, false);

        if ($lock !== false) {
            $expires_at = is_array($lock)
                ? (int) ($lock['expires_at'] ?? 0)
                : 0;

            if ($expires_at > time()) {
                return false;
            }

            // Удаляем устаревшую блокировку только при условии,
            // что её значение не изменилось с момента чтения.
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options}
                    WHERE option_name = %s
                    AND option_value = %s",
                    self::LOCK_OPTION,
                    maybe_serialize($lock)
                )
            );

            wp_cache_delete(self::LOCK_OPTION, 'options');

            if ($deleted !== 1) {
                return false;
            }
        }

        $token = wp_generate_uuid4();

        $new_lock = [
            'token'      => $token,
            'expires_at' => time() + self::LOCK_TIMEOUT,
        ];

        if (!add_option(
            self::LOCK_OPTION,
            $new_lock,
            '',
            false
        )) {
            return false;
        }

        $this->lock_token = $token;

        register_shutdown_function(function (): void {
            $this->release_lock();
        });

        return true;
    }

    /**
     * Освободить только собственную блокировку.
     */
    private function release_lock(): void
    {
        global $wpdb;

        if ($this->lock_token === null) {
            return;
        }

        $lock = get_option(self::LOCK_OPTION, false);

        if (
            !is_array($lock)
            || ($lock['token'] ?? '') !== $this->lock_token
        ) {
            $this->lock_token = null;

            return;
        }

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options}
                WHERE option_name = %s
                AND option_value = %s",
                self::LOCK_OPTION,
                maybe_serialize($lock)
            )
        );

        wp_cache_delete(self::LOCK_OPTION, 'options');

        $this->lock_token = null;
    }
}
