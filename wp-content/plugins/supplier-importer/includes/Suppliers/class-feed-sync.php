<?php

namespace Supplier_Importer\Suppliers;

if (!defined('ABSPATH')) {
    exit;
}

use Supplier_Importer\Core\Plugin;
use Supplier_Importer\Core\Logger;
use Supplier_Importer\Import\Import_Repository;
use Supplier_Importer\Import\Yml_Validator;
use Supplier_Importer\Product\Product_Meta;
use Supplier_Importer\Import\Import_Session;
use Supplier_Importer\Import\Jsonl_Stager;
use Supplier_Importer\Import\Yml_Category_Reader;
use Supplier_Importer\Import\Yml_Category_Storage;
use Supplier_Importer\Import\Yml_Import_Processor;
use Supplier_Importer\Product\Product_Data;
use Supplier_Importer\Import\Mapping_Discovery_Repository;
use Supplier_Importer\Import\Yml_Analyzer;
use Supplier_Importer\Suppliers\Citilux\Citilux_Yml_Category_Reader;
use Supplier_Importer\Suppliers\Citilux\Citilux_Xml_Normalizer;
use Supplier_Importer\Import\Staging_Cleaner;

class Feed_Sync
{
    /**
     * Проверяет возможность обработки фида.
     *
     * @param string $supplier_id ID поставщика.
     * @param string $file        Путь к файлу.
     * @param mixed  $settings    Настройки фида.
     *
     * @return void
     */
    private function validate_feed(
        $supplier_id,
        $file,
        $settings,
        $import_id = 0
    ) {
        if ($supplier_id === '') {
            throw new \RuntimeException(
                'Не указан поставщик фида.'
            );
        }

        if (!is_file($file) || !is_readable($file)) {
            throw new \RuntimeException(
                'Файл фида недоступен для чтения.'
            );
        }

        if (!is_array($settings)) {
            throw new \InvalidArgumentException(
                'Настройки фида должны быть массивом.'
            );
        }

        $manager = Plugin::get_supplier_manager();

        if (!$manager || !$manager->has($supplier_id)) {
            throw new \RuntimeException(
                'Поставщик не зарегистрирован: ' . $supplier_id
            );
        }

        $format = strtolower(
            sanitize_key($settings['format'] ?? '')
        );

        $supported_formats = [
            'maytoni' => 'yml',
            'citilux' => 'xml',
            'lightstar' => 'yml',
            'crystal_lux' => 'yml',
        ];


        Logger::info(
            'Проверка формата фида.',
            [
                'supplier_id'       => $supplier_id,
                'settings_format'   => $settings['format'] ?? '(пусто)',
                'normalized_format' => $format,
                'supported_format'  => $supported_formats[$supplier_id] ?? '(не задан)',
                'import_id' => $import_id,
            ]
        );

        if (
            !isset($supported_formats[$supplier_id])
            || $supported_formats[$supplier_id] !== $format
        ) {
            throw new \RuntimeException(
                sprintf(
                    'Формат %s для поставщика %s не поддерживается.',
                    $format ?: '(не указан)',
                    $supplier_id
                )
            );
        }


        /*
 * Проверяем YML/XML существующим валидатором.
 */
        if (in_array($format, ['yml', 'xml'], true)) {
            $validator = new Yml_Validator();
            $validator->validate($file);
            return;
        }

        throw new \RuntimeException(
            sprintf('Проверка формата %s не реализована.', $format)
        );
    }


    /**
     * Формирует название источника для истории импорта.
     *
     * Полный URL не сохраняется, чтобы не записывать
     * возможные токены и параметры авторизации.
     *
     * @param string $file       Путь к файлу.
     * @param mixed  $settings   Настройки.
     * @param string $source     Источник запуска.
     * @param string $file_label Название файла.
     *
     * @return string
     */
    private function get_file_label(
        $file,
        $settings,
        $source,
        $file_label
    ) {
        if ($file_label !== '') {
            $label = sanitize_file_name(
                wp_basename($file_label)
            );
        } elseif (
            is_array($settings)
            && !empty($settings['url'])
        ) {
            $path = wp_parse_url(
                $settings['url'],
                PHP_URL_PATH
            );

            $label = $path
                ? sanitize_file_name(wp_basename($path))
                : 'feed';
        } else {
            $label = sanitize_file_name(
                wp_basename($file)
            );
        }

        if ($label === '') {
            $label = 'feed';
        }

        return sprintf(
            '%s (%s)',
            $label,
            $source === 'cron'
                ? 'Cron'
                : 'ручной запуск'
        );
    }


    /**
     * Скачать YML-фид и подготовить его к пакетному импорту.
     *
     * @param string $supplier_id ID поставщика.
     * @param array  $settings    Настройки фида.
     * @param string $source      Источник запуска.
     *
     * @return array
     */
    public function prepare_yml_import_from_url(
        $supplier_id,
        $settings,
        $source = 'cron'
    ) {
        if (
            !is_array($settings)
            || empty($settings['url'])
        ) {
            throw new \RuntimeException(
                'Не указан URL фида.'
            );
        }

        $supplier_id = sanitize_key($supplier_id);

        $source = 'cron';

        $repository = new Import_Repository();

        /*
     * Создаём запись истории до скачивания.
     */
        $file_label = $this->get_file_label(
            '',
            $settings,
            $source,
            ''
        );

        $run_id = wp_generate_uuid4();

        $session = new Import_Session(
            $supplier_id,
            $file_label,
            0
        );

        $session->set_process_categories(
            $settings['process_categories'] ?? true
        );

        $session->set_process_attributes(
            $settings['process_attributes'] ?? true
        );

        $session->set_run_id($run_id);
        $session->set_format(
            strtolower(sanitize_key($settings['format'] ?? ''))
        );
        $session->set_source($source);
        $session->set_phase('prepare');
        $session->start();

        $import_id = $repository->create($session);

        if (!$import_id) {
            throw new \RuntimeException(
                'Не удалось создать запись истории импорта.'
            );
        }

        Logger::info(
            'Начато скачивание YML-фида.',
            [
                'import_id' => $import_id,
                'supplier'  => $supplier_id,
                'source'    => $source,
                'run_id'    => $run_id,
                'file'      => $file_label,
            ]
        );

        $downloader = new Supplier_Feed_Downloader();
        $file = '';

        try {
            try {
                $file = $downloader->download(
                    $settings['url']
                );

                if (is_wp_error($file)) {
                    throw new \RuntimeException(
                        $file->get_error_message()
                    );
                }
            } catch (\Throwable $e) {
                /*
             * Ошибка скачивания — закрываем уже созданную сессию.
             */
                $session->fail();

                try {
                    $repository->update($session);
                } catch (\Throwable $storage_error) {
                    Logger::error(
                        'Не удалось сохранить статус failed после ошибки скачивания YML.',
                        [
                            'import_id' => $import_id,
                            'message'   => $storage_error->getMessage(),
                        ]
                    );
                }

                Logger::error(
                    'Ошибка скачивания YML-фида.',
                    [
                        'import_id' => $import_id,
                        'supplier'  => $supplier_id,
                        'source'    => $source,
                        'message'   => $e->getMessage(),
                    ]
                );

                throw $e;
            }

            /*
         * Передаём существующую сессию.
         * Новая запись истории создаваться не будет.
         */
            return $this->prepare_yml_import(
                $supplier_id,
                $file,
                $settings,
                $source,
                '',
                $session
            );
        } finally {
            if ($file && !is_wp_error($file)) {
                $downloader->delete_temp_file($file);
            }
        }
    }

    /**
     * Подготовить YML-фид к пакетному импорту.
     *
     * Категории читаются один раз.
     * Товары преобразуются в JSONL.
     * Создаётся одна сессия на весь запуск.
     *
     * @param string $supplier_id ID поставщика.
     * @param string $file        Путь к исходному YML.
     * @param array  $settings    Настройки фида.
     * @param string $source      Источник запуска.
     * @param string $file_label  Название файла.
     * @param Import_Session|null $existing_session Уже созданная сессия.
     *
     * @return array
     */


    public function prepare_yml_import(
        $supplier_id,
        $file,
        $settings,
        $source = 'cron',
        $file_label = '',
        ?Import_Session $existing_session = null
    ) {

        if (!is_array($settings)) {
            throw new \InvalidArgumentException(
                'Настройки фида должны быть массивом.'
            );
        }
        $supplier_id = sanitize_key($supplier_id);

        $source = 'cron';

        $repository = new Import_Repository();

        $file_label = $this->get_file_label(
            $file,
            $settings,
            $source,
            $file_label
        );


        $staging_file = '';
        $categories_file = '';
        $normalized_file = '';

        if ($existing_session instanceof Import_Session) {
            /*
     * Используем сессию, созданную до скачивания фида.
     */
            $session = $existing_session;
            $import_id = $session->get_import_id();
            $run_id = $session->get_run_id();

            if (!$import_id) {
                throw new \RuntimeException(
                    'Переданная сессия импорта не содержит ID.'
                );
            }
        } else {
            /*
     * Обычный сценарий: создаём новую сессию.
     */
            $run_id = wp_generate_uuid4();

            $session = new Import_Session(
                $supplier_id,
                $file_label,
                0
            );

            $session->set_run_id($run_id);

            $format = strtolower(
                sanitize_key($settings['format'] ?? '')
            );

            $session->set_format($format);
            $session->set_source($source);
            $session->set_phase('prepare');
            $session->start();

            $session->set_process_categories(
                $settings['process_categories'] ?? true
            );

            $session->set_process_attributes(
                $settings['process_attributes'] ?? true
            );

            $import_id = $repository->create($session);

            if (!$import_id) {
                throw new \RuntimeException(
                    'Не удалось создать запись истории импорта.'
                );
            }
        }

        Logger::info(
            'Начата подготовка YML-импорта.',
            [
                'import_id'  => $import_id,
                'supplier'   => $supplier_id,
                'source'     => $source,
                'run_id'     => $run_id,
                'file'       => $file_label,
            ]
        );

        try {
            /*
         * Нормализуем только фид CITILUX.
         */
            $normalized_file = $this->prepare_supplier_file(
                $supplier_id,
                $file
            );

            if ($normalized_file !== '') {
                $file = $normalized_file;
            }

            /*
         * Проверяем исходный фид.
         */
            $this->validate_feed(
                $supplier_id,
                $file,
                $settings,
                $import_id
            );

            Logger::info(
                'Фид прошёл проверку.',
                [
                    'import_id' => $import_id,
                    'supplier'  => $supplier_id,
                ]
            );

            /*
         * Создаём каталог временных файлов.
         */
            $upload_dir = wp_upload_dir();

            if (!empty($upload_dir['error'])) {
                throw new \RuntimeException(
                    $upload_dir['error']
                );
            }

            $import_dir = trailingslashit(
                $upload_dir['basedir']
            ) . 'supplier-importer';

            if (
                !is_dir($import_dir)
                && !wp_mkdir_p($import_dir)
            ) {
                throw new \RuntimeException(
                    'Не удалось создать каталог импорта.'
                );
            }

            /*
         * Генерируем пути временных файлов.
         */
            $file_prefix = sanitize_file_name($run_id);

            $staging_file = trailingslashit($import_dir)
                . $file_prefix . '.jsonl';

            $categories_file = $staging_file
                . '.categories.json';

            /*
         * Анализируем категории и атрибуты.
         */
            $discovery = $this->analyze_and_save_discovery(
                $supplier_id,
                $file
            );

            $categories = $discovery['categories'];
            $analysis = $discovery['analysis'];

            Logger::info(
                'Анализ категорий и атрибутов завершён.',
                [
                    'import_id'       => $import_id,
                    'categories_count' => count($categories),
                ]
            );

            $category_storage = new Yml_Category_Storage();

            $category_storage->save(
                $categories_file,
                $categories
            );

            Logger::info(
                'Справочник категорий сохранён.',
                [
                    'import_id' => $import_id,
                ]
            );

            /*
         * Преобразуем товары в JSONL.
         */
            $stager = new Jsonl_Stager();

            $total = $stager->stage(
                $file,
                $staging_file
            );

            if ($total <= 0) {
                throw new \RuntimeException(
                    'Фид не содержит ни одной записи товара.'
                );
            }

            /*
         * Обновляем уже созданную сессию.
         */
            $session->set_total($total);
            $session->set_staging_file($staging_file);
            $session->set_phase('products');

            if (!$repository->update($session)) {

                $current_session = $repository->load_session($import_id);

                if (
                    $current_session instanceof Import_Session
                    && $current_session->get_status() === 'cancelled'
                ) {
                    if ($staging_file && is_file($staging_file)) {
                        @unlink($staging_file);
                    }

                    if ($categories_file && is_file($categories_file)) {
                        @unlink($categories_file);
                    }

                    return [
                        'import_id' => $import_id,
                        'run_id'    => $run_id,
                        'status'    => 'cancelled',
                        'phase'     => 'prepare',
                        'total'     => $total,
                        'analysis'  => $analysis,
                    ];
                }

                throw new \RuntimeException(
                    'Не удалось сохранить подготовленную сессию импорта.'
                );
            }

            Logger::info(
                'YML IMPORT PREPARED.',
                [
                    'import_id' => $import_id,
                    'supplier'  => $supplier_id,
                    'source'    => $source,
                    'run_id'    => $run_id,
                    'total'     => $total,
                ]
            );

            return [
                'import_id' => $import_id,
                'run_id'    => $run_id,
                'status'    => $session->get_status(),
                'phase'     => $session->get_phase(),
                'total'     => $total,
                'analysis'  => $analysis,
            ];
        } catch (\Throwable $e) {
            /*
         * Закрываем сессию со статусом failed.
         */
            $session->fail();

            try {
                $repository->update($session);
            } catch (\Throwable $storage_error) {
                Logger::error(
                    'Не удалось сохранить статус failed после ошибки подготовки YML.',
                    [
                        'import_id' => $import_id,
                        'message'   => $storage_error->getMessage(),
                    ]
                );
            }

            /*
         * Удаляем временные файлы неудачной подготовки.
         */
            if ($staging_file && is_file($staging_file)) {
                @unlink($staging_file);
            }

            if ($categories_file && is_file($categories_file)) {
                @unlink($categories_file);
            }

            Logger::error(
                'Ошибка подготовки YML-импорта.',
                [
                    'import_id' => $import_id,
                    'supplier'  => $supplier_id,
                    'source'    => $source,
                    'message'   => $e->getMessage(),
                ]
            );

            throw $e;
        } finally {
            $this->delete_normalized_file(
                $normalized_file,
                $import_id
            );
        }
    }



    /**
     * Обработать очередной пакет YML-товаров.
     *
     * @param int $import_id  ID импорта.
     * @param int $batch_size Размер пакета.
     *
     * @return array
     */


    public function process_yml_batch(
        $import_id,
        $batch_size = 3
    ) {
        $repository = new Import_Repository();

        $session = $repository->load_session($import_id);

        if (!$session instanceof Import_Session) {
            throw new \RuntimeException(
                'Сессия импорта не найдена.'
            );
        }

        $format = $session->get_format();

        if (!in_array($format, ['yml', 'xml'], true)) {
            throw new \InvalidArgumentException(
                'Сессия имеет неподдерживаемый формат.'
            );
        }

        if ($session->get_phase() !== 'products') {
            throw new \RuntimeException(
                'Сессия не находится на этапе импорта товаров.'
            );
        }

        if (
            !in_array(
                $session->get_status(),
                ['pending', 'running'],
                true
            )
        ) {
            throw new \RuntimeException(
                'Сессия не находится в активном состоянии.'
            );
        }

        try {
            Logger::info(
                'YML PRODUCTS BATCH: подготовка пакета.',
                [
                    'import_id' => $session->get_import_id(),
                    'supplier'  => $session->get_supplier(),
                    'cursor'    => $session->get_cursor(),
                    'total'     => $session->get_total(),
                ]
            );

            /*
         * Восстанавливаем справочник категорий.
         */
            $staging_file = $session->get_staging_file();

            $categories_file = $staging_file
                . '.categories.json';

            $category_storage = new Yml_Category_Storage();

            $categories = $category_storage->load(
                $categories_file
            );

            /*
         * Создаём mapper без повторного чтения YML.
         */
            $factory = new Feed_Mapper_Factory();

            $mapper = $factory->create(
                $session->get_supplier(),
                $format,
                $staging_file,
                $categories
            );

            /*
         * Callback сохраняет метку текущего запуска
         * на успешно импортированном товаре.
         */
            $run_id = $session->get_run_id();
            $supplier_id = $session->get_supplier();

            $product_meta = new Product_Meta();

            $on_success = function (
                $product,
                $product_data,
                $action
            ) use (
                $run_id,
                $supplier_id,
                $product_meta
            ) {
                if (!$product instanceof \WC_Product) {
                    throw new \RuntimeException(
                        'Импортёр вернул некорректный объект товара.'
                    );
                }

                if (!$product_data instanceof Product_Data) {
                    throw new \RuntimeException(
                        'Импортёр вернул некорректные данные товара.'
                    );
                }

                if (
                    $product_data->get_supplier() !== $supplier_id
                ) {
                    throw new \RuntimeException(
                        'Поставщик товара не совпадает с поставщиком фида.'
                    );
                }

                $product_meta->set_feed_run(
                    $product,
                    $run_id
                );

                if (
                    $product_meta->get_feed_run($product) !== $run_id
                ) {
                    throw new \RuntimeException(
                        sprintf(
                            'Не удалось сохранить метку запуска фида для товара ID %d.',
                            $product->get_id()
                        )
                    );
                }
            };

            /*
         * Запускаем обработку пакета.
         */
            $processor = new Yml_Import_Processor(
                $session,
                $mapper,
                $on_success
            );

            return $processor->process(
                max(1, absint($batch_size))
            );
        } catch (\Throwable $e) {

            $import_id = $session->get_import_id();

            $current_session = $repository->load_session($import_id);

            $session_saved = false;

            if ($current_session instanceof Import_Session) {

                if ($current_session->get_status() === 'cancelled') {

                    Staging_Cleaner::clean($current_session);
                } elseif (!$current_session->is_finished()) {

                    $current_session->fail();

                    try {
                        $session_saved = $repository->update($current_session);
                    } catch (\Throwable $storage_error) {
                        Logger::error(
                            'Не удалось сохранить статус failed после ошибки подготовки пакета.',
                            [
                                'import_id' => $import_id,
                                'message'   => $storage_error->getMessage(),
                            ]
                        );
                    }

                    if ($session_saved) {
                        Staging_Cleaner::clean($current_session);
                    }
                }
            }

            Logger::error(
                'Ошибка подготовки пакетного импорта YML.',
                [
                    'import_id' => $import_id,
                    'supplier'  => $session->get_supplier(),
                    'message'   => $e->getMessage(),
                ]
            );

            throw $e;
        }
    }



    /**
     * Обработать очередную порцию синхронизации товаров.
     *
     * @param int $import_id  ID импорта.
     * @param int $batch_size Размер порции.
     *
     * @return array
     */
    public function process_yml_sync_batch(
        $import_id,
        $batch_size = 100
    ) {
        $repository = new Import_Repository();

        $session = $repository->load_session($import_id);

        if (!$session instanceof Import_Session) {
            throw new \RuntimeException(
                'Сессия импорта не найдена.'
            );
        }

        if (!in_array($session->get_format(), ['yml', 'xml'], true)) {
            throw new \InvalidArgumentException(
                'Сессия имеет неподдерживаемый формат.'
            );
        }

        if ($session->get_phase() !== 'sync') {
            throw new \RuntimeException(
                'Сессия не находится на этапе синхронизации.'
            );
        }

        if (
            !in_array(
                $session->get_status(),
                ['pending', 'running'],
                true
            )
        ) {
            throw new \RuntimeException(
                'Сессия не находится в активном состоянии.'
            );
        }

        /*
 * Дополнительная защита:
 * синхронизация запрещена, если были ошибки импорта товаров.
 */
        $progress = $session->get_progress();

        if (
            $session->get_sync_unprotected_errors() > 0
            || $session->get_total() <= 0
            || $progress->get_processed() !== $session->get_total()
        ) {
            $session->fail();

            try {
                $repository->update($session);
            } catch (\Throwable $storage_error) {
                Logger::error(
                    'Не удалось сохранить статус failed: импорт товаров обработан не полностью.',
                    [
                        'import_id' => $session->get_import_id(),
                        'message'   => $storage_error->getMessage(),
                    ]
                );

                throw $storage_error;
            }

            Staging_Cleaner::clean($session);

            throw new \RuntimeException(
                'Синхронизация отменена: импорт товаров завершился с ошибками или обработан не полностью.'
            );
        }

        $session->start();

        try {
            $sync = new Feed_Product_Sync();

            $batch = $sync->sync_missing_products_batch(
                $session->get_supplier(),
                $session->get_run_id(),
                $session->get_sync_cursor(),
                max(1, absint($batch_size)),
                $session->get_sync_protected_ids()
            );
            if (!is_array($batch)) {
                throw new \RuntimeException(
                    'Метод синхронизации вернул некорректный результат.'
                );
            }

            $required_keys = [
                'last_product_id',
                'checked',
                'unpublished',
                'republished',
                'finished',
            ];

            foreach ($required_keys as $key) {
                if (!array_key_exists($key, $batch)) {
                    throw new \RuntimeException(
                        sprintf(
                            'Результат синхронизации не содержит поле "%s".',
                            $key
                        )
                    );
                }
            }

            if (
                !is_numeric($batch['last_product_id'])
                || !is_numeric($batch['checked'])
                || !is_numeric($batch['unpublished'])
                || !is_numeric($batch['republished'])
                || !is_bool($batch['finished'])
            ) {
                throw new \RuntimeException(
                    'Метод синхронизации вернул некорректные данные.'
                );
            }

            if (
                (float) $batch['last_product_id'] < 0
                || (float) $batch['checked'] < 0
                || (float) $batch['unpublished'] < 0
                || (float) $batch['republished'] < 0
                || (float) $batch['last_product_id'] != (int) $batch['last_product_id']
                || (float) $batch['checked'] != (int) $batch['checked']
                || (float) $batch['unpublished'] != (int) $batch['unpublished']
                || (float) $batch['republished'] != (int) $batch['republished']
            ) {
                throw new \RuntimeException(
                    'Метод синхронизации вернул некорректные числовые значения.'
                );
            }

            if (
                (int) $batch['last_product_id']
                < (int) $session->get_sync_cursor()
            ) {
                throw new \RuntimeException(
                    'Курсор синхронизации не может уменьшаться.'
                );
            }

            /*
         * Сохраняем курсор и накопленную статистику.
         */
            $session->set_sync_cursor(
                $batch['last_product_id']
            );

            $session->increment_sync_checked(
                $batch['checked']
            );

            $session->increment_sync_unpublished(
                $batch['unpublished']
            );

            $session->increment_sync_republished(
                $batch['republished']
            );

            /*
         * Синхронизация закончена — завершаем импорт.
         */
            if ($batch['finished']) {
                $session->complete();
            }

            $repository->update($session);

            /*
 * Удаляем временные файлы после полного завершения импорта.
 */
            if (
                $batch['finished']
                && $session->get_status() === 'completed'
            ) {
                Staging_Cleaner::clean($session);
            }

            Logger::info(
                'YML SYNC BATCH: END',
                [
                    'import_id'   => $session->get_import_id(),
                    'cursor'      => $session->get_sync_cursor(),
                    'checked'     => $session->get_sync_checked(),
                    'unpublished' => $session->get_sync_unpublished(),
                    'republished' => $session->get_sync_republished(),
                    'finished'    => $batch['finished'],
                ]
            );

            return [
                'session' => $session->to_array(),
                'phase'   => $session->get_phase(),
                'sync'    => [
                    'checked'     => $session->get_sync_checked(),
                    'unpublished' => $session->get_sync_unpublished(),
                    'republished' => $session->get_sync_republished(),
                    'last_product_id' => $session->get_sync_cursor(),
                    'finished'    => $batch['finished'],
                ],
            ];
        } catch (\Throwable $e) {

            $session = $repository->load_session(
                $session->get_import_id()
            );

            $session_saved = false;

            if ($session instanceof Import_Session) {

                if ($session->get_status() === 'cancelled') {

                    Staging_Cleaner::clean($session);
                } elseif (!$session->is_finished()) {

                    $session->fail();

                    try {
                        $session_saved = $repository->update($session);
                    } catch (\Throwable $storage_error) {

                        Logger::error(
                            'Не удалось сохранить статус failed после ошибки синхронизации.',
                            [
                                'import_id' => $session->get_import_id(),
                                'message'   => $storage_error->getMessage(),
                            ]
                        );
                    }

                    if ($session_saved) {
                        Staging_Cleaner::clean($session);
                    }
                }
            }

            Logger::error(
                'Ошибка пакетной синхронизации товаров.',
                [
                    'import_id' => $session->get_import_id(),
                    'message'   => $e->getMessage(),
                ]
            );

            throw $e;
        }
    }


    /**
     * Анализирует фид и сохраняет обнаруженные категории и атрибуты.
     *
     * @param string $supplier_id ID поставщика.
     * @param string $file        Путь к файлу.
     *
     * @return array
     */
    private function analyze_and_save_discovery(
        $supplier_id,
        $file
    ) {
        if ($supplier_id === 'citilux') {
            $category_reader = new Citilux_Yml_Category_Reader();
        } else {
            $category_reader = new Yml_Category_Reader();
        }

        $categories = $category_reader->read($file);

        $analyzer = new Yml_Analyzer();

        $analysis = $analyzer->analyze(
            $file,
            $categories
        );

        $discovery_repository = new Mapping_Discovery_Repository();

        $discovery_repository->save(
            $supplier_id,
            $analysis
        );

        return [
            'categories' => $categories,
            'analysis'   => $analysis,
        ];
    }


    /**
     * Подготовить файл поставщика к обработке.
     *
     * Нормализация применяется только к CITILUX.
     *
     * @param string $supplier_id
     * @param string $file
     *
     * @return string Путь к временному файлу или исходному файлу.
     */
    private function prepare_supplier_file($supplier_id, $file)
    {
        if ($supplier_id !== 'citilux') {
            return '';
        }

        $normalizer = new Citilux_Xml_Normalizer();

        return $normalizer->normalize($file);
    }

    /**
     * Удалить временный нормализованный файл.
     *
     * @param string $file
     *
     * @return void
     */
    private function delete_normalized_file(
        $file,
        $import_id = 0
    ) {
        if (
            $file
            && is_file($file)
            && !@unlink($file)
        ) {
            Logger::warning(
                'Не удалось удалить временный нормализованный XML-файл.',
                [
                    'import_id' => $import_id,
                    'file'      => $file,
                ]
            );
        }
    }
}
