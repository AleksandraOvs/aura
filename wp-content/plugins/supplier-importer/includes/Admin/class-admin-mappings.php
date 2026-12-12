<?php

namespace Supplier_Importer\Admin;

use Supplier_Importer\Import\Mapping_Discovery_Repository;
use Supplier_Importer\Import\Mapping_Selection_Repository;

if (!defined('ABSPATH')) {
    exit;
}

class Admin_Mappings
{
    private $discovery_repository;
    private $selection_repository;

    public function __construct()
    {
        $this->discovery_repository = new Mapping_Discovery_Repository();
        $this->selection_repository = new Mapping_Selection_Repository();
    }

    public function render()
    {
        $manager = \Supplier_Importer\Core\Plugin::get_supplier_manager();
        $suppliers = $manager ? $manager->all() : [];
?>
        <div class="supplier-importer__card supplier-importer__mappings-toolbar">
            <h2>Постоянные сопоставления</h2>
            <p>Настройте категории и атрибуты отдельно для каждого поставщика.</p>
            <div class="supplier-importer__mappings-filters">
                <label class="supplier-importer__mappings-search">
                    <span class="screen-reader-text">Поиск по поставщикам, категориям и атрибутам</span>
                    <input type="search" class="regular-text" data-mappings-search placeholder="Поиск по категориям и атрибутам…">
                </label>
                <label>
                    <span class="screen-reader-text">Фильтр по поставщику</span>
                    <select data-mappings-supplier-filter>
                        <option value="">Все поставщики</option>
                        <?php foreach ($suppliers as $supplier) : ?>
                            <option value="<?php echo esc_attr($supplier->get_id()); ?>">
                                <?php echo esc_html($supplier->get_name()); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <p class="description" data-mappings-search-status aria-live="polite"></p>
        </div>

        <?php if (empty($suppliers)) : ?>
            <div class="notice notice-warning inline">
                <p>Поставщики не зарегистрированы.</p>
            </div>
        <?php else : ?>
            <div class="supplier-importer__supplier-list" data-supplier-list>
                <?php foreach ($suppliers as $supplier_object) : ?>
                    <?php
                    $supplier = $supplier_object->get_id();
                    $supplier_name = $supplier_object->get_name();
                    $discovery = $this->discovery_repository->get($supplier);
                    $selection = $this->selection_repository->get($supplier);
                    $categories = $discovery['categories'] ?? [];
                    $attributes = $discovery['attributes'] ?? [];
                    $updated_at = $discovery['updated_at'] ?? '';

                    $panel_id = 'supplier-importer-supplier-' . sanitize_html_class($supplier);
                    ?>
                    <section class="supplier-importer__supplier" data-supplier-panel data-supplier="<?php echo esc_attr($supplier); ?>">
                        <h2 class="supplier-importer__supplier-heading">
                            <button
                                type="button"
                                class="supplier-importer__supplier-toggle"
                                aria-expanded="false"
                                aria-controls="<?php echo esc_attr($panel_id); ?>">
                                <span><?php echo esc_html($supplier_name); ?></span>
                                <span class="supplier-importer__supplier-meta">
                                    <?php echo esc_html(sprintf('%d категорий · %d атрибутов', count($categories), count($attributes))); ?>
                                </span>
                                <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                            </button>
                        </h2>

                        <div id="<?php echo esc_attr($panel_id); ?>" class="supplier-importer__supplier-content" data-supplier-content hidden>
                            <?php if (empty($updated_at)) : ?>
                                <div class="notice notice-warning inline">
                                    <p>Данные ещё не обнаружены. Сначала необходимо обработать фид поставщика.</p>
                                </div>
                            <?php else : ?>
                                <p class="description">Последнее обновление: <?php echo esc_html($updated_at); ?></p>
                            <?php endif; ?>


                            <div class="supplier-importer__card supplier-importer__mapping-section" data-category-mappings>
                                <h3>Категории</h3>
                                <p class="description">
                                    Отметьте категории, которые будут применяться в импорте, и выберите для каждой целевую категорию сайта.
                                </p>

                                <?php if (empty($categories)) : ?>
                                    <p>Категории пока не обнаружены.</p>
                                <?php else : ?>
                                    <div
                                        class="supplier-importer__category-mappings"
                                        data-category-mappings-list
                                        data-supplier="<?php echo esc_attr($supplier); ?>">

                                        <table class="widefat striped">
                                            <thead>
                                                <tr>
                                                    <th>Участвует в импорте</th>
                                                    <th>Категория поставщика</th>
                                                    <th>Товаров</th>
                                                    <th class="cats-rules-head">Правило
                                                        <div class="icon-description">
                                                            <span>?</span>
                                                            <p class="tooltip">
                                                                Выбор категории сайта, в которую будут импортироваться товары
                                                                этой категории поставщика. Иначе, сохранится категория поставщика.
                                                            </p>
                                                        </div>



                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($categories as $category) : ?>
                                                    <?php
                                                    $category_id = (string) ($category['category_id'] ?? '');
                                                    $category_source = trim((string) ($category['source'] ?? ''));
                                                    $category_enabled = $category_id !== ''
                                                        && in_array($category_id, $selection['categories'], true);
                                                    ?>
                                                    <tr
                                                        data-mapping-search-item
                                                        data-category-mapping-row
                                                        data-source-value="<?php echo esc_attr($category_source); ?>"
                                                        data-source-parent=""
                                                        data-search-text="<?php echo esc_attr($category_source); ?>">

                                                        <td>
                                                            <?php if ($category_id !== '') : ?>
                                                                <label class="supplier-importer__selection-control">
                                                                    <input
                                                                        type="checkbox"
                                                                        data-selection-toggle
                                                                        data-supplier="<?php echo esc_attr($supplier); ?>"
                                                                        data-type="categories"
                                                                        data-source-id="<?php echo esc_attr($category_id); ?>"
                                                                        <?php checked($category_enabled); ?>>
                                                                </label>
                                                            <?php else : ?>
                                                                —
                                                            <?php endif; ?>
                                                        </td>

                                                        <td><?php echo esc_html($category_source); ?></td>

                                                        <td>
                                                            <?php echo esc_html(
                                                                number_format_i18n((int) ($category['count'] ?? 0))
                                                            ); ?>
                                                        </td>

                                                        <td>
                                                            <div class="supplier-importer__category-picker">
                                                                <input
                                                                    type="text"
                                                                    class="regular-text"
                                                                    data-category-target-input
                                                                    placeholder="Выбрать категорию сайта"
                                                                    autocomplete="off">

                                                                <input
                                                                    type="hidden"
                                                                    data-category-target-id
                                                                    value="">

                                                                <div
                                                                    class="supplier-importer__category-tree"
                                                                    data-category-tree
                                                                    hidden>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="supplier-importer__mapping-actions">
                                        <p
                                            class="supplier-importer__category-mappings-status"
                                            data-category-mappings-status
                                            aria-live="polite">
                                        </p>

                                        <button
                                            type="button"
                                            class="button button-primary"
                                            data-category-mappings-save>
                                            Сохранить сопоставления
                                        </button>
                                    </div>
                                <?php endif; ?>

                                <p class="supplier-importer__selection-status" data-selection-status aria-live="polite"></p>
                            </div>
                            <div class="supplier-importer__card supplier-importer__mapping-section">
                                <h3>Атрибуты</h3>

                                <p class="description">
                                    Отметьте атрибуты, которые будут применяться при импорте.
                                    При необходимости выберите соответствующий атрибут сайта.
                                    Значения поставщика сохраняются без изменений.
                                </p>

                                <?php if (empty($attributes)) : ?>
                                    <p>Атрибуты пока не обнаружены.</p>
                                <?php else : ?>

                                    <div
                                        class="supplier-importer__attribute-mappings"
                                        data-attribute-mappings-list
                                        data-supplier="<?php echo esc_attr($supplier); ?>">
                                        <?php foreach ($attributes as $index => $attribute) : ?>
                                            <?php
                                            $source_attribute = (string) ($attribute['source'] ?? '');

                                            $attribute_enabled = (
                                                $source_attribute !== ''
                                                && in_array(
                                                    $source_attribute,
                                                    $selection['attributes'],
                                                    true
                                                )
                                            );

                                            $values = is_array($attribute['values'] ?? null)
                                                ? $attribute['values']
                                                : [];
                                            ?>

                                            <div
                                                class="supplier-importer__mapping-item supplier-importer__attribute-mapping-item"
                                                data-attribute-mapping-row
                                                data-source-value="<?php echo esc_attr($source_attribute); ?>"
                                                data-mapping-search-item>
                                                <div class="supplier-importer__mapping-heading">
                                                    <span class="supplier-importer__mapping-title">
                                                        <?php echo esc_html($source_attribute); ?>
                                                    </span>

                                                    <label class="supplier-importer__selection-control">
                                                        <input
                                                            type="checkbox"
                                                            data-selection-toggle
                                                            data-supplier="<?php echo esc_attr($supplier); ?>"
                                                            data-type="attributes"
                                                            data-source-id="<?php echo esc_attr($source_attribute); ?>"
                                                            <?php checked($attribute_enabled); ?>>
                                                        <span>Участвует в импорте</span>
                                                    </label>
                                                </div>

                                                <p class="description">
                                                    Товаров: <?php
                                                                echo esc_html(
                                                                    number_format_i18n(
                                                                        (int) ($attribute['count'] ?? 0)
                                                                    )
                                                                );
                                                                ?>
                                                    · Значений: <?php
                                                                echo esc_html(
                                                                    number_format_i18n(count($values))
                                                                );
                                                                ?>
                                                </p>

                                                <div class="supplier-importer__attribute-mapping-control">
                                                    <label class="supplier-importer__attribute-mapping-label">
                                                        Атрибут сайта
                                                    </label>

                                                    <div class="supplier-importer__attribute-autocomplete">
                                                        <input
                                                            type="text"
                                                            class="regular-text"
                                                            data-attribute-target-input
                                                            placeholder="Найти атрибут сайта..."
                                                            autocomplete="off">

                                                        <input
                                                            type="hidden"
                                                            data-attribute-target-id
                                                            value="">

                                                        <div
                                                            class="supplier-importer__attribute-options"
                                                            data-attribute-options
                                                            hidden></div>
                                                    </div>

                                                    <p class="description">
                                                        Если не выбирать атрибут, будет использовано
                                                        исходное название поставщика.
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>

                                        <div class="supplier-importer__mapping-actions">
                                            <p
                                                class="supplier-importer__selection-status"
                                                data-attribute-mappings-status
                                                aria-live="polite">
                                            </p>

                                            <button
                                                type="button"
                                                class="button button-primary"
                                                data-attribute-mappings-save>
                                                Сохранить сопоставления
                                            </button>
                                        </div>

                                        <p
                                            class="supplier-importer__selection-status"
                                            data-attribute-mappings-status
                                            aria-live="polite"></p>

                                    </div>

                                <?php endif; ?>
                            </div>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
<?php
    }
}
