/**
 * Supplier Importer — сопоставления названий атрибутов.
 *
 * Позволяет сопоставлять атрибуты поставщика
 * с глобальными атрибутами WooCommerce.
 *
 * Значения атрибутов не изменяются.
 */
(function () {
    'use strict';

    const config = window.supplierImporter || {};

    const ACTIONS = {
        getAttributes: 'supplier_mapping_get_attributes',
        saveAttributes: 'supplier_mapping_save_attributes',
        getAttributeLabels: 'supplier_mapping_get_attribute_labels',
    };

    /**
     * AJAX-запрос.
     */
    async function request(action, data = {}) {
        if (!config.ajaxUrl || !config.nonce) {
            throw new Error('Не найдены настройки AJAX.');
        }

        const params = new URLSearchParams();

        params.append('action', action);
        params.append('nonce', config.nonce);

        Object.entries(data).forEach(([key, value]) => {
            params.append(key, value);
        });

        const response = await fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(
                result.data?.message || 'Ошибка AJAX-запроса.'
            );
        }

        return result.data;
    }

    /**
     * Получает список глобальных атрибутов WooCommerce.
     */
    async function loadTargetAttributes() {
        const result = await request(ACTIONS.getAttributeLabels);

        return Array.isArray(result.items)
            ? result.items
            : [];
    }

    /**
     * Получает сохранённые сопоставления поставщика.
     */
    async function loadMappings(supplier) {
        const result = await request(
            ACTIONS.getAttributes,
            { supplier }
        );

        return result.mappings || {};
    }

    /**
     * Закрывает список вариантов.
     */
    function closeOptions(container) {
        const options = container.querySelector(
            '[data-attribute-options]'
        );

        const input = container.querySelector(
            '[data-attribute-target-input]'
        );

        if (!options) {
            return;
        }

        options.hidden = true;

        if (input) {
            input.setAttribute('aria-expanded', 'false');
        }
    }

    /**
     * Показывает варианты выбора атрибута.
     */
    function renderOptions(container, attributes, query = '') {
        const options = container.querySelector(
            '[data-attribute-options]'
        );

        const input = container.querySelector(
            '[data-attribute-target-input]'
        );

        if (!options || !input) {
            return;
        }

        const normalizedQuery = query.trim().toLocaleLowerCase();

        const filtered = attributes.filter((attribute) => {
            const label = String(attribute.label || '').toLocaleLowerCase();
            const slug = String(attribute.slug || '').toLocaleLowerCase();

            return (
                label.includes(normalizedQuery)
                || slug.includes(normalizedQuery)
            );
        });

        options.replaceChildren();

        if (!filtered.length) {
            const empty = document.createElement('div');

            empty.className =
                'supplier-importer__attribute-option-empty';

            empty.textContent = 'Атрибуты не найдены';

            options.appendChild(empty);
        } else {
            filtered.forEach((attribute) => {
                const button = document.createElement('button');

                button.type = 'button';

                button.className =
                    'supplier-importer__attribute-option';

                button.textContent = attribute.label;

                button.addEventListener('click', () => {
                    selectAttribute(container, attribute);
                });

                options.appendChild(button);
            });
        }

        options.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    /**
     * Устанавливает выбранный атрибут.
     */
    function selectAttribute(container, attribute) {
        const input = container.querySelector(
            '[data-attribute-target-input]'
        );

        const hidden = container.querySelector(
            '[data-attribute-target-id]'
        );

        if (!input || !hidden) {
            return;
        }

        input.value = attribute.label;
        hidden.value = String(attribute.id);

        closeOptions(container);
    }

    /**
     * Инициализирует поле выбора атрибута.
     */
    function initAutocomplete(container, attributes) {
        const input = container.querySelector(
            '[data-attribute-target-input]'
        );

        const hidden = container.querySelector(
            '[data-attribute-target-id]'
        );

        if (!input || !hidden) {
            return;
        }

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');

        input.addEventListener('focus', () => {
            renderOptions(container, attributes, input.value);
        });

        input.addEventListener('input', () => {
            // Ручное изменение текста сбрасывает выбранный ID.
            hidden.value = '';

            renderOptions(container, attributes, input.value);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeOptions(container);
            }
        });
    }

    /**
     * Загружает сохранённое состояние строки.
     */
    function applyMapping(row, mapping, attributes) {
        if (!mapping || !mapping.target_id) {
            return;
        }

        const targetId = Number(mapping.target_id);

        const attribute = attributes.find(
            (item) => Number(item.id) === targetId
        );

        const container = row.querySelector(
            '.supplier-importer__attribute-autocomplete'
        );

        if (!container) {
            return;
        }

        const input = container.querySelector(
            '[data-attribute-target-input]'
        );

        const hidden = container.querySelector(
            '[data-attribute-target-id]'
        );

        if (!input || !hidden) {
            return;
        }

        input.value = attribute
            ? attribute.label
            : (mapping.target_name || '');

        hidden.value = String(targetId);
    }

    /**
     * Показывает сообщение пользователю.
     */
    function setStatus(root, message, isError = false) {
        const status = root.querySelector(
            '[data-attribute-mappings-status]'
        );

        if (!status) {
            return;
        }

        status.textContent = message;
        status.classList.toggle(
            'is-error',
            isError
        );
    }

    /**
     * Сохраняет сопоставления.
     */
    async function saveMappings(root, supplier) {
        const rows = Array.from(
            root.querySelectorAll('[data-attribute-mapping-row]')
        );

        const sources = [];
        const mappings = [];

        rows.forEach((row) => {
            const source = row.dataset.sourceValue || '';

            const targetInput = row.querySelector(
                '[data-attribute-target-id]'
            );

            if (!source) {
                return;
            }

            sources.push(source);

            const targetId = Number(targetInput?.value || 0);

            if (targetId) {
                mappings.push({
                    source_value: source,
                    target_id: targetId,
                });
            }
        });

        const button = root.querySelector(
            '[data-attribute-mappings-save]'
        );

        if (button) {
            button.disabled = true;
        }

        setStatus(root, 'Сохранение...');

        try {
            const result = await request(
                ACTIONS.saveAttributes,
                {
                    supplier,
                    sources: JSON.stringify(sources),
                    mappings: JSON.stringify(mappings),
                }
            );

            setStatus(
                root,
                result.message || 'Сопоставления сохранены.'
            );
        } catch (error) {
            setStatus(root, error.message, true);
        } finally {
            if (button) {
                button.disabled = false;
            }
        }
    }

    /**
     * Инициализирует сопоставления одного поставщика.
     */
    async function initSupplier(root) {
        const supplier = root.dataset.supplier;

        if (!supplier) {
            return;
        }

        const rows = Array.from(
            root.querySelectorAll('[data-attribute-mapping-row]')
        );

        if (!rows.length) {
            return;
        }

        try {
            const [attributes, mappings] = await Promise.all([
                loadTargetAttributes(),
                loadMappings(supplier),
            ]);

            rows.forEach((row) => {
                const source = row.dataset.sourceValue || '';

                const container = row.querySelector(
                    '.supplier-importer__attribute-autocomplete'
                );

                if (!container) {
                    return;
                }

                initAutocomplete(container, attributes);

                applyMapping(
                    row,
                    mappings[source],
                    attributes
                );
            });

            const saveButton = root.querySelector(
                '[data-attribute-mappings-save]'
            );

            if (saveButton) {
                saveButton.addEventListener('click', () => {
                    saveMappings(root, supplier);
                });
            }
        } catch (error) {
            setStatus(root, error.message, true);
        }
    }

    /**
     * Закрывает выпадающие списки при клике вне поля.
     */
    document.addEventListener('click', (event) => {
        document.querySelectorAll(
            '[data-attribute-mappings-list] ' +
            '.supplier-importer__attribute-autocomplete'
        ).forEach((container) => {
            if (!container.contains(event.target)) {
                closeOptions(container);
            }
        });
    });

    /**
     * Запуск.
     */
    function init() {
        document.querySelectorAll(
            '[data-attribute-mappings-list]'
        ).forEach(initSupplier);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
