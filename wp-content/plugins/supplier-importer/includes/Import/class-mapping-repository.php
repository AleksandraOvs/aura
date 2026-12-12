<?php

namespace Supplier_Importer\Import;

if (!defined('ABSPATH')) {
    exit;
}

class Mapping_Repository
{
    private $table;

    public function __construct()
    {
        global $wpdb;

        $this->table =
            $wpdb->prefix . 'supplier_mappings';
    }

    /**
     * Найти mapping.
     */
    public function find(
        $supplier,
        $type,
        $source_value,
        $source_parent = ''
    ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                FROM {$this->table}
                WHERE supplier = %s
                AND type = %s
                AND source_parent = %s
                AND source_value = %s
                LIMIT 1",
                $supplier,
                $type,
                (string) $source_parent,
                $source_value
            ),
            ARRAY_A
        );
    }

    /**
     * Получить mappings поставщика.
     */
    public function get_by_supplier(
        $supplier,
        $type = ''
    ) {
        global $wpdb;

        if ($type !== '') {
            return $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT *
                    FROM {$this->table}
                    WHERE supplier = %s
                    AND type = %s
                    ORDER BY source_parent ASC, source_value ASC",
                    $supplier,
                    $type
                ),
                ARRAY_A
            );
        }

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT *
                FROM {$this->table}
                WHERE supplier = %s
                ORDER BY type ASC, source_parent ASC, source_value ASC",
                $supplier
            ),
            ARRAY_A
        );
    }

    /**
     * Сохранить mapping.
     *
     * Существующий needs_review сохраняется.
     * Для снятия отметки использовать save_reviewed().
     */
    public function save(
        $supplier,
        $type,
        $source_value,
        $target_id,
        $source_parent = ''
    ) {
        global $wpdb;

        $source_parent = (string) $source_parent;

        $existing = $this->find(
            $supplier,
            $type,
            $source_value,
            $source_parent
        );

        if ($existing) {
            $result = $wpdb->update(
                $this->table,
                [
                    'target_id' => $target_id
                        ? (int) $target_id
                        : null,
                    'is_excluded' => 0,
                ],
                [
                    'id' => (int) $existing['id'],
                ],
                [
                    $target_id ? '%d' : null,
                    '%d',
                ],
                [
                    '%d',
                ]
            );

            if ($result === false) {
                return false;
            }

            return (int) $existing['id'];
        }

        $data = [
            'supplier'      => (string) $supplier,
            'type'          => (string) $type,
            'source_parent' => $source_parent,
            'source_value'  => (string) $source_value,
            'target_id'     => $target_id
                ? (int) $target_id
                : null,
            'needs_review'  => 0,
            'is_excluded'   => 0,
        ];

        $formats = [
            '%s',
            '%s',
            '%s',
            '%s',
            $target_id ? '%d' : null,
            '%d',
            '%d',
        ];

        $result = $wpdb->insert(
            $this->table,
            $data,
            $formats
        );

        if ($result === false) {
            return false;
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Сохранить проверенное правило.
     *
     * Явно снимает needs_review.
     */
    public function save_reviewed(
        $supplier,
        $type,
        $source_value,
        $target_id,
        $source_parent = ''
    ) {
        global $wpdb;

        $source_parent = (string) $source_parent;

        $existing = $this->find(
            $supplier,
            $type,
            $source_value,
            $source_parent
        );

        if ($existing) {
            $result = $wpdb->update(
                $this->table,
                [
                    'target_id'    => $target_id
                        ? (int) $target_id
                        : null,
                    'needs_review' => 0,
                    'is_excluded'  => 0,
                ],
                [
                    'id' => (int) $existing['id'],
                ],
                [
                    $target_id ? '%d' : null,
                    '%d',
                    '%d',
                ],
                [
                    '%d',
                ]
            );

            if ($result === false) {
                return false;
            }

            return (int) $existing['id'];
        }

        $data = [
            'supplier'      => (string) $supplier,
            'type'          => (string) $type,
            'source_parent' => $source_parent,
            'source_value'  => (string) $source_value,
            'target_id'     => $target_id
                ? (int) $target_id
                : null,
            'needs_review'  => 0,
            'is_excluded' => 0,
        ];

        $formats = [
            '%s',
            '%s',
            '%s',
            '%s',
            $target_id ? '%d' : null,
            '%d',
            '%d',
        ];

        $result = $wpdb->insert(
            $this->table,
            $data,
            $formats
        );

        if ($result === false) {
            return false;
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Сохранить правило исключения из импорта.
     *
     * @return int|false ID правила или false при ошибке.
     */
    public function save_excluded(
        $supplier,
        $type,
        $source_value,
        $source_parent = ''
    ) {
        global $wpdb;

        $source_parent = (string) $source_parent;

        $existing = $this->find(
            $supplier,
            $type,
            $source_value,
            $source_parent
        );

        if ($existing) {
            $result = $wpdb->update(
                $this->table,
                [
                    'target_id'   => null,
                    'is_excluded' => 1,
                ],
                [
                    'id' => (int) $existing['id'],
                ],
                [
                    null,
                    '%d',
                ],
                [
                    '%d',
                ]
            );

            if ($result === false) {
                return false;
            }

            return (int) $existing['id'];
        }

        $result = $wpdb->insert(
            $this->table,
            [
                'supplier'      => (string) $supplier,
                'type'          => (string) $type,
                'source_parent' => $source_parent,
                'source_value'  => (string) $source_value,
                'target_id'     => null,
                'is_excluded'   => 1,
            ],
            [
                '%s',
                '%s',
                '%s',
                '%s',
                null,
                '%d',
            ]
        );

        if ($result === false) {
            return false;
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Пометить значения атрибута как требующие проверки.
     *
     * Индивидуальные правила поставщика помечаются напрямую.
     * Глобальные правила копируются для поставщика,
     * чтобы не затронуть остальных поставщиков.
     *
     * @return int|false Количество затронутых записей или false при ошибке.
     */
    public function mark_attribute_values_for_review(
        $supplier,
        $source_attribute
    ) {
        global $wpdb;

        $supplier = (string) $supplier;
        $source_attribute = (string) $source_attribute;

        if (
            $supplier === ''
            || $supplier === '*'
            || $source_attribute === ''
        ) {
            return false;
        }

        // Помечаем существующие индивидуальные правила.
        $updated = $wpdb->update(
            $this->table,
            [
                'needs_review' => 1,
            ],
            [
                'supplier'      => $supplier,
                'type'          => 'attribute_value',
                'source_parent' => $source_attribute,
            ],
            [
                '%d',
            ],
            [
                '%s',
                '%s',
                '%s',
            ]
        );

        if ($updated === false) {
            return false;
        }

        // Если индивидуальное правило уже существует,
        // обновляем только needs_review,
        // сохраняя target_id и is_excluded.
        $sql = $wpdb->prepare(
            "INSERT INTO {$this->table} (
    supplier,
    type,
    source_value,
    source_parent,
    target_id,
    needs_review,
    is_excluded
)
SELECT
    %s,
    type,
    source_value,
    source_parent,
    target_id,
    1,
    is_excluded
            FROM {$this->table}
            WHERE supplier = '*'
            AND type = 'attribute_value'
            AND source_parent = %s
            ON DUPLICATE KEY UPDATE
                needs_review = 1",
            $supplier,
            $source_attribute
        );

        $inserted = $wpdb->query($sql);

        if ($inserted === false) {
            return false;
        }

        return (int) $updated + (int) $inserted;
    }

    /**
     * Удалить mapping.
     */
    public function delete(
        $supplier,
        $type,
        $source_value,
        $source_parent = ''
    ) {
        global $wpdb;

        return $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$this->table}
                WHERE supplier = %s
                AND type = %s
                AND source_parent = %s
                AND source_value = %s",
                $supplier,
                $type,
                (string) $source_parent,
                $source_value
            )
        );
    }

    /**
     * Найти сопоставление с учётом глобальных правил.
     *
     * Приоритет:
     * 1. Индивидуальное правило поставщика.
     * 2. Глобальное правило (*).
     *
     * Индивидуальное правило с needs_review = 1
     * также перекрывает глобальное.
     *
     * @return array|null
     */
    public function find_with_fallback(
        $supplier,
        $type,
        $source_value,
        $source_parent = ''
    ) {
        $mapping = $this->find(
            $supplier,
            $type,
            $source_value,
            $source_parent
        );

        if ($mapping) {
            return $mapping;
        }

        return $this->find(
            '*',
            $type,
            $source_value,
            $source_parent
        );
    }

    /**
     * Получить индивидуальные и глобальные сопоставления.
     *
     * Индивидуальные правила имеют приоритет над глобальными.
     *
     * @return array
     */
    public function get_by_supplier_with_fallback(
        $supplier,
        $type = ''
    ) {
        $global_mappings = $this->get_by_supplier(
            '*',
            $type
        );

        $supplier_mappings = $this->get_by_supplier(
            $supplier,
            $type
        );

        $result = [];

        // Сначала добавляем глобальные правила.
        foreach ($global_mappings as $mapping) {
            $key = serialize([
                $mapping['type'],
                $mapping['source_parent'],
                $mapping['source_value'],
            ]);

            $result[$key] = $mapping;
        }

        // Индивидуальные правила перекрывают глобальные.
        foreach ($supplier_mappings as $mapping) {
            $key = serialize([
                $mapping['type'],
                $mapping['source_parent'],
                $mapping['source_value'],
            ]);

            $result[$key] = $mapping;
        }

        return array_values($result);
    }
}
