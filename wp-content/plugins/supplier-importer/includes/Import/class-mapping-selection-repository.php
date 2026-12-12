<?php

namespace Supplier_Importer\Import;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Хранение выбранных для импорта категорий и атрибутов поставщиков.
 *
 * Настройки хранятся отдельно от правил сопоставления:
 * отсутствие элемента в списке означает, что он не участвует в импорте.
 */
class Mapping_Selection_Repository
{
    /**
     * Получить выбранные элементы поставщика.
     *
     * @param string $supplier ID поставщика.
     * @return array
     */
    public function get($supplier)
    {
        $supplier = sanitize_key($supplier);

        if ($supplier === '') {
            return [
                'categories' => [],
                'attributes' => [],
            ];
        }

        $selection = get_option(
            $this->get_option_name($supplier),
            []
        );

        if (!is_array($selection)) {
            $selection = [];
        }

        return [
            'categories' => $this->normalize_list(
                $selection['categories'] ?? []
            ),
            'attributes' => $this->normalize_list(
                $selection['attributes'] ?? []
            ),
        ];
    }

    /**
     * Проверить, включён ли элемент для импорта.
     *
     * @param string $supplier ID поставщика.
     * @param string $type Тип: categories или attributes.
     * @param string $source_id ID категории или исходное имя атрибута.
     * @return bool
     */
    public function is_enabled($supplier, $type, $source_id)
    {
        $type = $this->normalize_type($type);
        $source_id = $this->normalize_source_id($source_id, $type);

        if ($type === '' || $source_id === '') {
            return false;
        }

        $selection = $this->get($supplier);

        return in_array(
            $source_id,
            $selection[$type],
            true
        );
    }

    /**
     * Включить или выключить элемент для импорта.
     *
     * @param string $supplier ID поставщика.
     * @param string $type Тип: categories или attributes.
     * @param string $source_id ID категории или исходное имя атрибута.
     * @param bool   $enabled Состояние элемента.
     * @return bool
     */
    public function set_enabled($supplier, $type, $source_id, $enabled)
    {
        $supplier = sanitize_key($supplier);
        $type = $this->normalize_type($type);
        $source_id = $this->normalize_source_id($source_id, $type);

        if (
            $supplier === ''
            || $type === ''
            || $source_id === ''
        ) {
            return false;
        }

        $selection = $this->get($supplier);
        $items = $selection[$type];

        if ($enabled) {
            if (!in_array($source_id, $items, true)) {
                $items[] = $source_id;
            }
        } else {
            $items = array_values(array_filter(
                $items,
                function ($item) use ($source_id) {
                    return $item !== $source_id;
                }
            ));
        }

        $selection[$type] = $items;

        return update_option(
            $this->get_option_name($supplier),
            $selection,
            false
        );
    }

    /**
     * Нормализовать тип списка.
     *
     * @param string $type Тип элемента.
     * @return string
     */
    private function normalize_type($type)
    {
        return in_array($type, ['categories', 'attributes'], true)
            ? $type
            : '';
    }

    /**
     * Нормализовать идентификатор элемента.
     *
     * Для атрибутов сохраняем исходное название без изменения регистра.
     *
     * @param string $source_id Идентификатор элемента.
     * @param string $type Тип элемента.
     * @return string
     */
    private function normalize_source_id($source_id, $type)
    {
        if (!is_scalar($source_id)) {
            return '';
        }

        $source_id = trim((string) $source_id);

        if ($source_id === '') {
            return '';
        }

        if ($type === 'categories') {
            return sanitize_text_field($source_id);
        }

        return sanitize_text_field($source_id);
    }

    /**
     * Очистить сохранённый список идентификаторов.
     *
     * @param mixed $items Список элементов.
     * @return array
     */
    private function normalize_list($items)
    {
        if (!is_array($items)) {
            return [];
        }

        $result = [];

        foreach ($items as $item) {
            if (!is_scalar($item)) {
                continue;
            }

            $item = trim((string) $item);

            if ($item !== '' && !in_array($item, $result, true)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * Сформировать имя option для поставщика.
     *
     * @param string $supplier ID поставщика.
     * @return string
     */
    private function get_option_name($supplier)
    {
        return 'supplier_importer_mapping_selection_' . $supplier;
    }
}
