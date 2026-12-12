
(() => {
    'use strict';

    const config = window.supplierImporterProgress;

    if (!config || !config.ajaxUrl || !config.nonce) {
        return;
    }

    const POLL_INTERVAL = 3000;

    const container = document.getElementById(
        'supplier-importer-global-progress'
    );

    if (!container) {
        return;
    }

    // ID раскрытых импортов.
    const expandedImports = new Set();

    const escapeHtml = (value) => {
        return String(value ?? '').replace(/[&<>"']/g, (char) => {
            const entities = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            };

            return entities[char];
        });
    };

    const formatNumber = (value) => {
        return Number(value || 0).toLocaleString('ru-RU');
    };

    const getSupplierName = (supplier) => {
        const names = {
            denkirs: 'Denkirs',
            maytoni: 'Maytoni',
            crystal_lux: 'Crystal Lux',
            citilux: 'CITILUX',
            lightstar: 'Lightstar',
        };

        return names[supplier] || supplier || 'Неизвестный поставщик';
    };

    const getPhaseLabel = (phase) => {
        const phases = {
            prepare: 'Подготовка файла',
            products: 'Импорт товаров',
            sync: 'Синхронизация каталога',
            completed: 'Завершение',
        };

        return phases[phase] || 'Импорт';
    };

    /**
     * Статистика импорта.
     */
    const renderStats = (item) => {
        return `
            <div class="supplier-importer-global-progress__stats">
                <span>Создано: <strong>${formatNumber(item.created)}</strong></span>
                <span>Обновлено: <strong>${formatNumber(item.updated)}</strong></span>
                <span>Пропущено: <strong>${formatNumber(item.skipped)}</strong></span>
                <span>Ошибки: <strong>${formatNumber(item.errors)}</strong></span>
            </div>
        `;
    };

    /**
     * Один импорт.
     */
    const renderImport = (item) => {
        const id = Number(item.id);
        const phase = item.phase || '';
        const processed = Number(item.processed || 0);
        const total = Number(item.total || 0);
        const isSync = phase === 'sync';
        const isExpanded = expandedImports.has(id);

        const percent = total > 0
            ? Math.min(100, Math.round(processed / total * 100))
            : 0;

        const supplier = getSupplierName(item.supplier);

        // Краткая строка.
        let summaryText;

        if (isSync) {
            summaryText = `Синхронизация (${supplier}): проверено ${formatNumber(item.sync_checked)}`;
        } else if (total > 0) {
            summaryText = `Импорт (${supplier}): ${formatNumber(processed)} / ${formatNumber(total)}`;
        } else {
            summaryText = `Импорт (${supplier}): подготовка`;
        }

        // Подробности.
        const progressText = isSync
            ? `Проверено товаров: ${formatNumber(item.sync_checked)}`
            : total > 0
                ? `Обработано: ${formatNumber(processed)} / ${formatNumber(total)}`
                : 'Подготовка импорта';

        const percentText = isSync
            ? 'Синхронизация'
            : total > 0
                ? `${percent}%`
                : '';

        const fileName = item.file
            ? item.file.split(/[\\/]/).pop()
            : '';

        const progressBar = isSync
            ? `
                <div class="supplier-importer-global-progress__bar supplier-importer-global-progress__bar--indeterminate">
                    <span></span>
                </div>
            `
            : `
                <div class="supplier-importer-global-progress__bar">
                    <span style="width: ${percent}%"></span>
                </div>
            `;

        return `
            <div
                class="supplier-importer-global-progress__item ${isExpanded ? 'is-expanded' : ''}"
                data-import-id="${id}">

                <button
                    type="button"
                    class="supplier-importer-global-progress__toggle"
                    aria-expanded="${isExpanded}"
                    aria-controls="supplier-importer-details-${id}">

                    <span class="supplier-importer-global-progress__summary">
                        ${escapeHtml(summaryText)}
                    </span>

                    <span
                        class="supplier-importer-global-progress__arrow"
                        aria-hidden="true">
                    </span>

                </button>

                <div
                    id="supplier-importer-details-${id}"
                    class="supplier-importer-global-progress__details"
                    ${isExpanded ? '' : 'hidden'}>

                    <div class="supplier-importer-global-progress__header">
                        <div class="supplier-importer-global-progress__title">
                            <strong>${escapeHtml(supplier)}</strong>
                            <span>${escapeHtml(getPhaseLabel(phase))}</span>
                        </div>

                        <span class="supplier-importer-global-progress__percent">
                            ${escapeHtml(percentText)}
                        </span>
                    </div>

                    ${fileName ? `
                        <div class="supplier-importer-global-progress__file">
                            ${escapeHtml(fileName)}
                        </div>
                    ` : ''}

                    <div class="supplier-importer-global-progress__info">
                        ${escapeHtml(progressText)}
                    </div>

                    ${progressBar}

                    ${renderStats(item)}

                </div>
            </div>
        `;
    };

    /**
     * Получение активных импортов.
     */
    const fetchImports = async () => {
        const body = new URLSearchParams({
            action: 'supplier_importer_get_active_imports',
            nonce: config.nonce,
        });

        try {

            const response = await fetch(config.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                body,
            });

            if (!response.ok) {
                throw new Error('Ошибка HTTP: ' + response.status);
            }

            const result = await response.json();

            if (!result.success || !result.data) {
                throw new Error(
                    result.data?.message || 'Не удалось получить активные импорты.'
                );
            }

            const imports = Array.isArray(result.data.imports)
                ? result.data.imports
                : [];

            // Удаляем из списка раскрытия уже завершившиеся импорты.
            const activeIds = new Set(
                imports.map((item) => Number(item.id))
            );

            expandedImports.forEach((id) => {
                if (!activeIds.has(id)) {
                    expandedImports.delete(id);
                }
            });

            if (imports.length === 0) {
                container.innerHTML = '';
                container.hidden = true;
                return;
            }

            container.innerHTML = imports
                .map(renderImport)
                .join('');

            container.hidden = false;

        } catch (error) {
            console.error(
                'Supplier Importer: ошибка получения прогресса.',
                error
            );
        }
    };

    /**
     * Переключение подробностей.
     */
    container.addEventListener('click', (event) => {
        const toggle = event.target instanceof Element
            ? event.target.closest('.supplier-importer-global-progress__toggle')
            : null;

        if (!toggle) {
            return;
        }

        const item = toggle.closest(
            '.supplier-importer-global-progress__item'
        );

        if (!item) {
            return;
        }

        const id = Number(item.dataset.importId);

        if (expandedImports.has(id)) {
            expandedImports.delete(id);
        } else {
            expandedImports.add(id);
        }

        const details = item.querySelector(
            '.supplier-importer-global-progress__details'
        );

        const isExpanded = expandedImports.has(id);

        item.classList.toggle('is-expanded', isExpanded);
        toggle.setAttribute('aria-expanded', String(isExpanded));

        if (details) {
            details.hidden = !isExpanded;
        }
    });

    fetchImports();

    window.setInterval(fetchImports, POLL_INTERVAL);

})();
