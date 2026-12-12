
<?php

/**
 * Проверка и восстановление структуры БД Supplier Importer.
 *
 * Запуск проверки:
 * wp eval-file wp-content/plugins/supplier-importer/tools/migrate-database.php
 *
 * Применение изменений:
 * wp eval-file wp-content/plugins/supplier-importer/tools/migrate-database.php -- --apply
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit("Этот скрипт можно запускать только через WP-CLI.\n");
}

global $wpdb;

// По умолчанию только проверка.
// Изменения разрешены исключительно с аргументом --apply.
$script_args = isset($args) && is_array($args) ? $args : [];
$apply = in_array('--apply', $script_args, true);

$tables = [
    $wpdb->prefix . 'supplier_imports' => [
        'cursor' => [
            'definition' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'after' => 'staging_file',
        ],
        'sync_cursor' => [
            'definition' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'after' => 'cursor',
        ],
        'sync_checked' => [
            'definition' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'after' => 'sync_cursor',
        ],
        'sync_unpublished' => [
            'definition' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'after' => 'sync_checked',
        ],
        'sync_republished' => [
            'definition' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
            'after' => 'sync_unpublished',
        ],
        'sync_protected_ids' => [
            'definition' => 'LONGTEXT NULL',
            'after' => 'sync_republished',
        ],
        'sync_unprotected_errors' => [
            'definition' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'after' => 'sync_protected_ids',
        ],
    ],

    $wpdb->prefix . 'supplier_mappings' => [
        'is_excluded' => [
            'definition' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'after' => 'needs_review',
        ],
    ],
];

WP_CLI::log('Supplier Importer: проверка структуры БД');
WP_CLI::log('Режим: ' . ($apply ? 'ПРИМЕНЕНИЕ ИЗМЕНЕНИЙ' : 'ПРОВЕРКА БЕЗ ИЗМЕНЕНИЙ'));
WP_CLI::log('');

$added = 0;
$existing = 0;
$errors = 0;

foreach ($tables as $table => $columns) {
    WP_CLI::log("Таблица: {$table}");

    // Проверяем существование таблицы.
    $table_exists = $wpdb->get_var(
        $wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($table)
        )
    );

    if ($table_exists !== $table) {
        WP_CLI::warning("Таблица не найдена: {$table}");
        $errors++;
        continue;
    }

    foreach ($columns as $column => $config) {
        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SHOW COLUMNS FROM `{$table}` LIKE %s",
                $column
            )
        );

        if ($exists) {
            WP_CLI::log("  [OK] {$column} — уже существует");
            $existing++;
            continue;
        }

        if (!$apply) {
            WP_CLI::log("  [DRY RUN] {$column} — будет добавлена");
            continue;
        }

        $after = $config['after'];
        $definition = $config['definition'];

        $sql = "ALTER TABLE `{$table}`
                ADD COLUMN `{$column}` {$definition}
                AFTER `{$after}`";

        $result = $wpdb->query($sql);

        if ($result === false) {
            WP_CLI::warning(
                "  [ERROR] {$column}: " . $wpdb->last_error
            );
            $errors++;
            continue;
        }

        // Проверяем, что колонка действительно появилась.
        $verified = $wpdb->get_var(
            $wpdb->prepare(
                "SHOW COLUMNS FROM `{$table}` LIKE %s",
                $column
            )
        );

        if ($verified) {
            WP_CLI::success("  [ADDED] {$column}");
            $added++;
        } else {
            WP_CLI::warning(
                "  [ERROR] {$column}: колонка не найдена после ALTER TABLE"
            );
            $errors++;
        }
    }

    WP_CLI::log('');
}

WP_CLI::log('ИТОГ');
WP_CLI::log("Уже существовало: {$existing}");
WP_CLI::log("Добавлено: {$added}");
WP_CLI::log("Ошибок: {$errors}");

if (!$apply) {
    WP_CLI::log('');
    WP_CLI::log('Это была только проверка. База данных не изменялась.');
    WP_CLI::log('Для применения изменений используй аргумент --apply.');
}

if ($errors > 0) {
    WP_CLI::halt(1);
}

WP_CLI::success('Проверка завершена.');
