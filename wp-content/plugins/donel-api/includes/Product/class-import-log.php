<?php

namespace Donel_API\Product;

if (!defined('ABSPATH')) {
    exit;
}

class Import_Log
{
    /**
     * Таблица запусков импорта.
     */
    public static function get_runs_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'donel_api_import_runs';
    }

    /**
     * Таблица событий импорта.
     */
    public static function get_log_table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'donel_api_import_log';
    }

    /**
     * Создать таблицы журнала.
     */
    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        $runs_table = self::get_runs_table();
        $log_table = self::get_log_table();

        $sql_runs = "CREATE TABLE {$runs_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_id varchar(36) NOT NULL,
            source varchar(20) NOT NULL DEFAULT 'manual',
            status varchar(20) NOT NULL DEFAULT 'running',
            started_at datetime NOT NULL,
            finished_at datetime DEFAULT NULL,
            total int(10) unsigned NOT NULL DEFAULT 0,
            created int(10) unsigned NOT NULL DEFAULT 0,
            updated int(10) unsigned NOT NULL DEFAULT 0,
            errors int(10) unsigned NOT NULL DEFAULT 0,
            partial int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY run_id (run_id),
            KEY status (status),
            KEY started_at (started_at)
        ) {$charset_collate};";

        $sql_log = "CREATE TABLE {$log_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_id varchar(36) NOT NULL,
            event_type varchar(30) NOT NULL,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            sku varchar(100) NOT NULL DEFAULT '',
            product_name text NOT NULL,
            message text NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY run_id (run_id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_runs);
        dbDelta($sql_log);
    }

    /**
     * Начать новую запись об импорте.
     */
    public static function start_run(string $source = 'manual'): string
    {
        global $wpdb;

        $run_id = wp_generate_uuid4();

        $wpdb->insert(
            self::get_runs_table(),
            [
                'run_id'     => $run_id,
                'source'     => $source,
                'status'     => 'running',
                'started_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s']
        );

        return $wpdb->insert_id ? $run_id : '';
    }

    /**
     * Записать событие импорта.
     */
    public static function add_event(
        string $run_id,
        string $event_type,
        string $sku = '',
        string $product_name = '',
        string $message = '',
        int $product_id = 0
    ): void {
        global $wpdb;

        if ($run_id === '') {
            return;
        }

        $wpdb->insert(
            self::get_log_table(),
            [
                'run_id'      => $run_id,
                'event_type'  => $event_type,
                'product_id'  => $product_id,
                'sku'         => $sku,
                'product_name' => $product_name,
                'message'     => $message,
                'created_at'  => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%s', '%s', '%s', '%s']
        );
    }

    /**
     * Обновить текущую статистику запуска импорта.
     */
    public static function update_run_progress(
        string $run_id,
        array $data
    ): void {
        global $wpdb;

        if ($run_id === '') {
            return;
        }

        $wpdb->update(
            self::get_runs_table(),
            [
                'status'  => $data['status'] ?? 'running',
                'total'   => (int) ($data['total'] ?? 0),
                'created' => (int) ($data['created'] ?? 0),
                'updated' => (int) ($data['updated'] ?? 0),
                'errors'  => (int) ($data['errors'] ?? 0),
                'partial' => (int) ($data['partial'] ?? 0),
            ],
            ['run_id' => $run_id],
            ['%s', '%d', '%d', '%d', '%d', '%d'],
            ['%s']
        );
    }

    /**
     * Завершить запись об импорте.
     */
    public static function finish_run(
        string $run_id,
        array $data
    ): void {
        global $wpdb;

        if ($run_id === '') {
            return;
        }

        $wpdb->update(
            self::get_runs_table(),
            [
                'status'   => $data['status'] ?? 'completed',
                'finished_at' => current_time('mysql'),
                'total'    => (int) ($data['total'] ?? 0),
                'created'  => (int) ($data['created'] ?? 0),
                'updated'  => (int) ($data['updated'] ?? 0),
                'errors'   => (int) ($data['errors'] ?? 0),
                'partial'  => (int) ($data['partial'] ?? 0),
            ],
            ['run_id' => $run_id],
            ['%s', '%s', '%d', '%d', '%d', '%d', '%d'],
            ['%s']
        );
    }

    /**
     * Получить историю запусков.
     */
    public static function get_runs(int $limit = 20): array
    {
        global $wpdb;

        $table = self::get_runs_table();

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY started_at DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Получить события конкретного типа.
     */
    public static function get_events(
        string $event_type,
        int $page = 1,
        int $per_page = 30
    ): array {
        global $wpdb;

        $table = self::get_log_table();

        $offset = ($page - 1) * $per_page;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
            WHERE event_type = %s
            ORDER BY created_at DESC, id DESC
            LIMIT %d OFFSET %d",
                $event_type,
                $per_page,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Получить количество событий конкретного типа.
     */
    public static function count_events(string $event_type): int
    {
        global $wpdb;

        $table = self::get_log_table();

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE event_type = %s",
                $event_type
            )
        );
    }

    /**
     * Очистить журнал.
     */
    public static function clear(): bool
    {
        global $wpdb;

        $runs_deleted = $wpdb->query(
            'DELETE FROM ' . self::get_runs_table()
        );

        $events_deleted = $wpdb->query(
            'DELETE FROM ' . self::get_log_table()
        );

        return $runs_deleted !== false && $events_deleted !== false;
    }

    /**
     * Получить события нескольких типов.
     */
    public static function get_events_by_types(
        array $event_types,
        int $page = 1,
        int $per_page = 30
    ): array {
        global $wpdb;

        $event_types = array_values(array_filter(
            $event_types,
            'is_string'
        ));

        if (empty($event_types)) {
            return [];
        }

        $page = max(1, $page);
        $per_page = max(1, min(100, $per_page));
        $offset = ($page - 1) * $per_page;

        $table = self::get_log_table();

        $placeholders = implode(
            ', ',
            array_fill(0, count($event_types), '%s')
        );

        $sql = "SELECT *
        FROM {$table}
        WHERE event_type IN ({$placeholders})
        ORDER BY created_at DESC, id DESC
        LIMIT %d OFFSET %d";

        $args = array_merge(
            $event_types,
            [$per_page, $offset]
        );

        return $wpdb->get_results(
            $wpdb->prepare($sql, $args),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Получить количество событий нескольких типов.
     */
    public static function count_events_by_types(
        array $event_types
    ): int {
        global $wpdb;

        $event_types = array_values(array_filter(
            $event_types,
            'is_string'
        ));

        if (empty($event_types)) {
            return 0;
        }

        $table = self::get_log_table();

        $placeholders = implode(
            ', ',
            array_fill(0, count($event_types), '%s')
        );

        $sql = "SELECT COUNT(*)
        FROM {$table}
        WHERE event_type IN ({$placeholders})";

        return (int) $wpdb->get_var(
            $wpdb->prepare($sql, $event_types)
        );
    }
}
