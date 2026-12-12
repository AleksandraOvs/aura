
/**
 * Управление вкладкой постоянных сопоставлений.
 * Аккордеоны поставщиков и атрибутов, поиск и сохранение участия в импорте.
 */
document.addEventListener('DOMContentLoaded', function () {
    const mappings = document.querySelector('.supplier-importer');

    if (!mappings) {
        return;
    }

    // Аккордеоны.
    mappings.addEventListener('click', function (event) {
        const supplierButton = event.target instanceof Element
            ? event.target.closest('.supplier-importer__supplier-toggle')
            : null;

        if (supplierButton && mappings.contains(supplierButton)) {
            const panelId = supplierButton.getAttribute('aria-controls');
            const panel = panelId ? document.getElementById(panelId) : null;

            if (!panel) return;

            const expanded = supplierButton.getAttribute('aria-expanded') === 'true';

            supplierButton.setAttribute('aria-expanded', String(!expanded));
            supplierButton.classList.toggle('is-open', !expanded);
            panel.hidden = expanded;

            return;
        }

        const attributeButton = event.target instanceof Element
            ? event.target.closest('.supplier-importer__mapping-toggle')
            : null;

        if (attributeButton && mappings.contains(attributeButton)) {
            const panelId = attributeButton.getAttribute('aria-controls');
            const panel = panelId ? document.getElementById(panelId) : null;

            if (!panel) return;

            const expanded = attributeButton.getAttribute('aria-expanded') === 'true';

            attributeButton.setAttribute('aria-expanded', String(!expanded));
            attributeButton.classList.toggle('is-open', !expanded);
            panel.hidden = expanded;
        }
    });

    function normalize(value) {
        return String(value || '').trim().toLocaleLowerCase();
    }

    function setSupplierExpanded(supplierPanel, expanded, automatic = false) {
        const button = supplierPanel.querySelector('.supplier-importer__supplier-toggle');
        const panelId = button?.getAttribute('aria-controls');
        const content = panelId ? document.getElementById(panelId) : null;

        if (!button || !content) return;

        if (automatic && button.getAttribute('aria-expanded') !== 'true') {
            supplierPanel.dataset.searchOpened = '1';
        }

        button.setAttribute('aria-expanded', String(expanded));
        button.classList.toggle('is-open', expanded);
        content.hidden = !expanded;
    }

    function setAttributeExpanded(item, expanded, automatic = false) {
        const button = item.querySelector('.supplier-importer__mapping-toggle');
        const panelId = button?.getAttribute('aria-controls');
        const content = panelId ? document.getElementById(panelId) : null;

        if (!button || !content) return;

        if (automatic && button.getAttribute('aria-expanded') !== 'true') {
            item.dataset.searchOpened = '1';
        }

        button.setAttribute('aria-expanded', String(expanded));
        button.classList.toggle('is-open', expanded);
        content.hidden = !expanded;
    }

    function applyMappingFilters() {
        const search = mappings.querySelector('[data-mappings-search]');
        const supplierFilter = mappings.querySelector('[data-mappings-supplier-filter]');
        const status = mappings.querySelector('[data-mappings-search-status]');

        const query = normalize(search?.value);
        const selectedSupplier = supplierFilter?.value || '';
        const searching = Boolean(query);

        let visibleSuppliers = 0;
        let visibleCategories = 0;
        let visibleAttributes = 0;
        let visibleValues = 0;

        mappings.querySelectorAll('[data-supplier-panel]').forEach(function (supplierPanel) {
            const supplierMatches = !selectedSupplier
                || supplierPanel.dataset.supplier === selectedSupplier;

            if (!supplierMatches) {
                supplierPanel.hidden = true;
                return;
            }

            const categoryRows = supplierPanel.querySelectorAll(
                '.supplier-importer__mapping-section:first-of-type [data-mapping-search-item]'
            );

            let supplierHasMatches = false;

            // Категории.
            categoryRows.forEach(function (row) {
                const text = normalize(row.dataset.searchText || row.textContent);
                const matches = !searching || text.includes(query);

                row.hidden = !matches;

                if (matches) {
                    supplierHasMatches = true;
                    visibleCategories++;
                }
            });

            // Атрибуты и их значения.
            supplierPanel.querySelectorAll('.supplier-importer__mapping-item').forEach(function (item) {
                const title = normalize(
                    item.querySelector('.supplier-importer__mapping-title')?.textContent
                );

                const titleMatches = !searching || title.includes(query);

                const valueRows = item.querySelectorAll('[data-mapping-value-row]');
                let matchingValues = 0;

                valueRows.forEach(function (row) {
                    const valueText = normalize(row.dataset.searchText || row.textContent);
                    const valueMatches = !searching || valueText.includes(query);

                    // Если совпало название атрибута — показываем все значения.
                    // Иначе оставляем только совпавшие значения.
                    const visible = !searching || titleMatches || valueMatches;

                    row.hidden = !visible;

                    if (visible && searching && !titleMatches && valueMatches) {
                        matchingValues++;
                    }
                });

                const hasValueMatch = matchingValues > 0;
                const matches = !searching || titleMatches || hasValueMatch;

                item.hidden = !matches;

                if (!matches) {
                    return;
                }

                supplierHasMatches = true;
                visibleAttributes++;

                if (searching) {
                    if (titleMatches) {
                        visibleValues += valueRows.length;
                    } else {
                        visibleValues += matchingValues;
                    }

                    setAttributeExpanded(item, true, true);
                }
            });

            const visible = !searching || supplierHasMatches;

            supplierPanel.hidden = !visible;

            if (visible) {
                visibleSuppliers++;

                if (searching) {
                    setSupplierExpanded(supplierPanel, true, true);
                }
            }
        });

        // При очистке поиска восстанавливаем автоматически раскрытые разделы.
        if (!searching) {
            mappings.querySelectorAll('[data-supplier-panel]').forEach(function (supplierPanel) {
                if (supplierPanel.dataset.searchOpened === '1') {
                    setSupplierExpanded(supplierPanel, false);
                    delete supplierPanel.dataset.searchOpened;
                }

                supplierPanel.querySelectorAll('.supplier-importer__mapping-item').forEach(function (item) {
                    if (item.dataset.searchOpened === '1') {
                        setAttributeExpanded(item, false);
                        delete item.dataset.searchOpened;
                    }
                });
            });
        }

        if (status) {
            if (!searching && !selectedSupplier) {
                status.textContent = '';
            } else if (searching && visibleSuppliers === 0) {
                status.textContent = 'Ничего не найдено.';
            } else if (searching) {
                status.textContent =
                    'Найдено: поставщиков — ' + visibleSuppliers
                    + ', категорий — ' + visibleCategories
                    + ', атрибутов — ' + visibleAttributes
                    + ', значений — ' + visibleValues + '.';
            } else {
                status.textContent = 'Поставщиков: ' + visibleSuppliers + '.';
            }
        }
    }

    mappings.querySelector('[data-mappings-search]')
        ?.addEventListener('input', applyMappingFilters);

    mappings.querySelector('[data-mappings-supplier-filter]')
        ?.addEventListener('change', applyMappingFilters);

    // Сохранение участия категории или атрибута в импорте.
    mappings.addEventListener('change', async function (event) {
        const checkbox = event.target instanceof Element
            ? event.target.closest('[data-selection-toggle]')
            : null;

        if (!checkbox || !mappings.contains(checkbox)) return;

        const config = window.supplierImporter || {};

        if (!config.ajaxUrl || !config.nonce) {
            checkbox.checked = !checkbox.checked;
            window.alert('Не удалось сохранить настройку: отсутствуют параметры AJAX.');
            return;
        }

        const previousValue = !checkbox.checked;
        const status = checkbox.closest('.supplier-importer__mapping-section')
            ?.querySelector('[data-selection-status]');

        const formData = new FormData();

        formData.append('action', 'supplier_mapping_save_selection');
        formData.append('nonce', config.nonce);
        formData.append('supplier', checkbox.dataset.supplier || '');
        formData.append('type', checkbox.dataset.type || '');
        formData.append('source_id', checkbox.dataset.sourceId || '');
        formData.append('enabled', checkbox.checked ? '1' : '0');

        checkbox.disabled = true;

        if (status) {
            status.textContent = 'Сохранение…';
            status.classList.remove('is-error');
        }

        try {
            const response = await fetch(config.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.data?.message || 'Не удалось сохранить настройку.');
            }

            if (status) {
                status.textContent = 'Настройка сохранена.';
            }
        } catch (error) {
            checkbox.checked = previousValue;

            if (status) {
                status.textContent = error.message || 'Ошибка сохранения настройки.';
                status.classList.add('is-error');
            } else {
                window.alert(error.message || 'Ошибка сохранения настройки.');
            }
        } finally {
            checkbox.disabled = false;
        }
    });
});
