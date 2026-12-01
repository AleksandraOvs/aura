/**
 * Передать настройки пропуска категорий и атрибутов.
 * Неотмеченный checkbox тоже должен отправляться со значением 0.
 */
function appendImportSkipOptions(form, formData) {
    ['skip_attributes', 'skip_categories'].forEach(function (name) {
        const checkbox = form.querySelector(
            `[name="${name}"]`
        );

        formData.append(
            name,
            checkbox && checkbox.checked ? '1' : '0'
        );
    });
}

document.addEventListener('DOMContentLoaded', function () {

    console.log('SUPPLIER IMPORTER JS LOADED');

    const form = document.querySelector('#supplier-import-form');
    const fileInput = document.querySelector('#supplier-import-file');
    const info = document.querySelector('#supplier-import-info');
    const progressBlock = document.querySelector(
        '#supplier-import-progress'
    );
    const progressBar = document.querySelector(
        '#supplier-import-progress-bar'
    );
    const progressPercent = document.querySelector(
        '#supplier-import-progress-percent'
    );
    const progressStats = document.querySelector(
        '#supplier-import-progress-stats'
    );
    const startButton = document.querySelector(
        '#supplier-import-start'
    );

    const errorsBlock = document.querySelector(
        '#supplier-import-errors'
    );

    const errorsList = document.querySelector(
        '#supplier-import-errors-list'
    );

    let currentImportId = null;
    let lastErrorsCount = 0;


    if (
        form
        && fileInput
        && info
        && progressBlock
        && progressBar
        && progressPercent
        && progressStats
        && startButton
    ) {
        console.log('SUPPLIER IMPORTER FORM HANDLER INIT');

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            const file = fileInput.files[0];

            if (!file) {
                return;
            }

            startButton.disabled = true;
            startButton.textContent = 'Создаём импорт...';

            info.hidden = false;
            info.textContent = 'Загружаем CSV-файл...';

            const formData = new FormData();

            formData.append(
                'action',
                'supplier_import_start'
            );

            formData.append(
                'nonce',
                supplierImporter.nonce
            );

            formData.append(
                'file',
                file
            );

            appendImportSkipOptions(form, formData);

            fetch(
                supplierImporter.ajaxUrl,
                {
                    method: 'POST',
                    body: formData
                }
            )
                .then(function (response) {
                    return response.json();
                })
                .then(function (result) {

                    if (!result.success) {
                        throw new Error(
                            result.data?.message
                            || 'Не удалось создать импорт.'
                        );
                    }

                    const data = result.data;
                    currentImportId = data.import_id;

                    console.log(
                        'Import ID:',
                        currentImportId
                    );


                    info.innerHTML = `
                    <p>
                        <strong>Поставщик:</strong>
                        ${data.supplier.name}
                    </p>

                    <p>
                        <strong>Товаров:</strong>
                        ${data.total}
                    </p>
                `;

                    progressBlock.hidden = true;

                    startButton.textContent = 'Продолжить';

                    return renderAnalysis(
                        data.analysis,
                        data.supplier.id
                    );
                })
                .catch(function (error) {

                    console.error(error);

                    info.hidden = false;
                    info.textContent = error.message;

                    startButton.disabled = false;
                    startButton.textContent = 'Начать импорт';
                });
        });
    }


    function processImport(importId) {
        console.log('PROCESS IMPORT CALLED:', importId);
        const formData = new FormData();

        formData.append(
            'action',
            'supplier_import_process'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'import_id',
            importId
        );

        fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Ошибка обработки импорта.'
                    );
                }

                const data = result.data;
                console.log('IMPORT AJAX RESPONSE:', data);
                console.log('IMPORT SERVER PROGRESS:', data.progress);

                updateProgress(data);

                if (!data.finished) {
                    setTimeout(function () {
                        processImport(importId);
                    }, 300);
                } else {
                    finishImport(data);
                }
            })
            .catch(function (error) {

                console.error(error);

                info.hidden = false;
                info.textContent = error.message;

                startButton.disabled = false;
                startButton.textContent = 'Начать импорт';
            });
    }

    function updateProgress(data) {
        console.log('UPDATE PROGRESS CALLED:', data);

        progressBlock.hidden = false;

        const progress = data.progress || {};

        const processed = Number(
            progress.processed || 0
        );

        const total = Number(
            progress.total || data.total || 0
        );
        const progressCount = document.querySelector(
            '#supplier-import-progress-count'
        );

        const percent = Number(
            progress.percent || 0
        );

        const errorsCount = Number(
            progress.errors || 0
        );

        console.log('IMPORT PROGRESS:', progress);
        console.log('ERRORS COUNT:', errorsCount);
        console.log('CURRENT IMPORT ID:', currentImportId);

        if (progressCount) {
            progressCount.textContent =
                processed + ' / ' + total;
        }

        progressBar.style.width =
            percent + '%';

        progressStats.innerHTML = `
        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Создано
            </span>

            <span class="supplier-importer__stat-value">
                ${progress.created}
            </span>
        </div>

        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Обновлено
            </span>

            <span class="supplier-importer__stat-value">
                ${progress.updated}
            </span>
        </div>

        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Пропущено
            </span>

            <span class="supplier-importer__stat-value">
                ${progress.skipped}
            </span>
        </div>

        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Ошибок
            </span>

            <span class="supplier-importer__stat-value">
                ${errorsCount}
            </span>
        </div>
    `;

        if (
            errorsCount > 0
            && currentImportId
            && errorsCount !== lastErrorsCount
        ) {
            lastErrorsCount = errorsCount;

            loadImportErrors(currentImportId);
        }
    }

    function finishImport(data) {

        const isCompleted = data.status === 'completed';

        startButton.disabled = false;
        startButton.textContent = 'Начать импорт';

        progressBlock.hidden = false;

        if (isCompleted) {
            progressPercent.textContent = '100%';
            progressBar.style.width = '100%';
        }

        const progress = data.progress || {};

        const progressCount = document.querySelector(
            '#supplier-import-progress-count'
        );

        if (progressCount) {
            progressCount.textContent =
                Number(progress.processed || 0)
                + ' / ' +
                Number(progress.total || data.total || 0);
        }

        progressStats.innerHTML = `
        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Создано
            </span>

            <span class="supplier-importer__stat-value">
                ${Number(progress.created || 0)}
            </span>
        </div>

        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Обновлено
            </span>

            <span class="supplier-importer__stat-value">
                ${Number(progress.updated || 0)}
            </span>
        </div>

        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Пропущено
            </span>

            <span class="supplier-importer__stat-value">
                ${Number(progress.skipped || 0)}
            </span>
        </div>

        <div class="supplier-importer__stat">
            <span class="supplier-importer__stat-label">
                Ошибок
            </span>

            <span class="supplier-importer__stat-value">
                ${Number(progress.errors || 0)}
            </span>
        </div>
    `;

        info.innerHTML = `
    <p>
        <strong>
            ${isCompleted
                ? 'Импорт успешно завершён.'
                : 'Импорт завершился с ошибкой.'}
        </strong>
    </p>
`;

        if (Number(progress.errors || 0) > 0) {
            loadImportErrors(data.import_id);
        }

        console.log(
            'Импорт завершён:',
            data
        );
    }

    function loadImportErrors(importId) {
        const formData = new FormData();

        formData.append(
            'action',
            'supplier_import_get_errors'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'import_id',
            importId
        );

        fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось получить ошибки.'
                    );
                }

                console.log(
                    'Ошибки импорта:',
                    result.data.errors
                );

                renderImportErrors(
                    result.data.errors || []
                );
            })
            .catch(function (error) {

                console.error(
                    'Ошибка получения ошибок импорта:',
                    error
                );

                if (errorsBlock && errorsList) {
                    errorsBlock.hidden = false;

                    errorsList.innerHTML = `
                    <p class="supplier-importer__mapping-error">
                        ${escapeHtml(error.message)}
                    </p>
                `;
                }
            });
    }

    function renderImportErrors(errors) {
        if (!errorsBlock || !errorsList) {
            return;
        }

        errorsBlock.hidden = false;

        if (!Array.isArray(errors) || !errors.length) {
            errorsList.innerHTML = `
            <p>Ошибок не найдено.</p>
        `;

            return;
        }

        errorsList.innerHTML = `
        <div class="supplier-importer__errors-summary">
            Найдено ошибок: <strong>${errors.length}</strong>
        </div>

        <div class="supplier-importer__errors-list">
            ${errors.map(function (error, index) {

            let rawData = {};

            if (error.raw_data) {
                try {
                    rawData =
                        typeof error.raw_data === 'string'
                            ? JSON.parse(error.raw_data)
                            : error.raw_data;
                } catch (parseError) {
                    console.error(
                        'Не удалось разобрать raw_data:',
                        parseError,
                        error.raw_data
                    );
                }
            }

            const rawDataHtml =
                rawData && typeof rawData === 'object'
                    ? Object.entries(rawData)
                        .map(function ([key, value]) {
                            return `
                                    <tr>
                                        <th>
                                            ${escapeHtml(key)}
                                        </th>

                                        <td>
                                            ${escapeHtml(
                                value === null
                                    ? ''
                                    : String(value)
                            )}
                                        </td>
                                    </tr>
                                `;
                        })
                        .join('')
                    : '';

            return `
                    <div class="supplier-importer__error-item">

                        <div class="supplier-importer__error-header">

                            <div>
                                <strong>
                                    Ошибка #${index + 1}
                                </strong>

                                <span>
                                    Строка CSV:
                                    ${escapeHtml(error.csv_row)}
                                </span>
                            </div>

                            <span
                                class="supplier-importer__error-type"
                            >
                                ${escapeHtml(
                error.error_type || 'unknown'
            )}
                            </span>

                        </div>

                        <div class="supplier-importer__error-info">

                            <div>
                                <span class="supplier-importer__error-label">
                                    Артикул
                                </span>

                                <strong>
                                    ${escapeHtml(
                error.sku || '—'
            )}
                                </strong>
                            </div>

                            <div>
                                <span class="supplier-importer__error-label">
                                    Строка CSV
                                </span>

                                <strong>
                                    ${escapeHtml(error.csv_row)}
                                </strong>
                            </div>

                        </div>

                        <div class="supplier-importer__error-message">

                            <span class="supplier-importer__error-label">
                                Причина ошибки
                            </span>

                            <div>
                                ${escapeHtml(
                error.message || 'Неизвестная ошибка'
            )}
                            </div>

                        </div>

                        ${rawDataHtml
                    ? `
                                    <button
                                        type="button"
                                        class="button supplier-importer__error-toggle"
                                    >
                                        Показать данные строки
                                    </button>

                                    <div
                                        class="supplier-importer__error-raw"
                                        hidden
                                    >
                                        <table class="widefat striped">
                                            <tbody>
                                                ${rawDataHtml}
                                            </tbody>
                                        </table>
                                    </div>
                                `
                    : ''
                }

                    </div>
                `;
        }).join('')}
        </div>
    `;

        initErrorToggles();
    }

    function initErrorToggles() {
        if (!errorsList) {
            return;
        }

        errorsList
            .querySelectorAll('.supplier-importer__error-toggle')
            .forEach(function (button) {

                button.addEventListener(
                    'click',
                    function () {

                        const rawBlock =
                            button.nextElementSibling;

                        if (!rawBlock) {
                            return;
                        }

                        const isHidden =
                            rawBlock.hidden;

                        rawBlock.hidden = !isHidden;

                        button.textContent =
                            isHidden
                                ? 'Скрыть данные строки'
                                : 'Показать данные строки';
                    }
                );
            });
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function loadCategoryMappings(supplier) {

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_get'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'supplier',
            supplier
        );

        return fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось загрузить сохранённые сопоставления.'
                    );
                }

                return result.data.mappings || {};
            });
    }

    function loadAttributeValueMappings(
        supplier,
        attributes,
        savedAttributeNameMappings = {}
    ) {
        const taxonomies = {};

        attributes.forEach(function (attribute) {
            const source = attribute.source;

            if (!source) {
                return;
            }

            const savedMapping = savedAttributeNameMappings[source];

            if (!savedMapping || !savedMapping.target_slug) {
                return;
            }

            const slug = savedMapping.target_slug.replace(/^pa_/, '');

            taxonomies[source] = 'pa_' + slug;
        });

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_get_attribute_values'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'supplier',
            supplier
        );

        formData.append(
            'taxonomies',
            JSON.stringify(taxonomies)
        );

        return fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {
                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось загрузить сохранённые сопоставления атрибутов.'
                    );
                }

                return result.data.mappings || {};
            });
    }

    function loadAttributeMappings(supplier) {

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_get_attributes'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'supplier',
            supplier
        );

        return fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось загрузить сопоставления названий атрибутов.'
                    );
                }

                return result.data.mappings || {};
            });
    }

    function loadAttributeLabels(mappingBlock) {
        const content = mappingBlock.querySelector(
            '[data-attribute-labels-content]'
        );

        const status = mappingBlock.querySelector(
            '[data-attribute-labels-status]'
        );

        if (!content) {
            return;
        }

        content.textContent = 'Загрузка атрибутов...';

        const params = new URLSearchParams({
            action: 'supplier_mapping_get_attribute_labels',
            nonce: supplierImporter.nonce,
        });

        fetch(supplierImporter.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: params.toString(),
        })
            .then((response) => response.json())
            .then((response) => {
                if (!response.success) {
                    throw new Error(
                        response.data?.message || 'Не удалось загрузить атрибуты.'
                    );
                }

                const items = response.data?.items || [];

                content.replaceChildren();

                if (!items.length) {
                    content.textContent =
                        'Глобальные атрибуты WooCommerce не найдены.';
                    return;
                }

                items.forEach((attribute) => {
                    const row = document.createElement('div');
                    row.className = 'supplier-importer__attribute-label-row';

                    const label = document.createElement('label');
                    label.className = 'supplier-importer__attribute-label-name';
                    label.textContent = attribute.label;
                    label.htmlFor = `attribute-label-${attribute.id}`;

                    const slug = document.createElement('code');
                    slug.className = 'supplier-importer__attribute-label-slug';
                    slug.textContent = `pa_${attribute.slug}`;

                    const input = document.createElement('input');
                    input.type = 'text';
                    input.className = 'regular-text';
                    input.id = `attribute-label-${attribute.id}`;
                    input.value = attribute.label;
                    input.dataset.attributeLabelId = attribute.id;
                    input.dataset.originalLabel = attribute.label;

                    row.append(label, slug, input);
                    content.append(row);
                });

                if (status) {
                    status.hidden = true;
                    status.textContent = '';
                }
            })
            .catch((error) => {
                content.textContent = error.message;

                if (status) {
                    status.hidden = false;
                    status.textContent = 'Ошибка загрузки.';
                }
            });
    }

    function initAttributeLabelsSave(mappingBlock) {
        const button = mappingBlock.querySelector(
            '[data-save-attribute-labels]'
        );

        const content = mappingBlock.querySelector(
            '[data-attribute-labels-content]'
        );

        const status = mappingBlock.querySelector(
            '[data-attribute-labels-status]'
        );

        if (!button || !content) {
            return;
        }

        button.addEventListener('click', async () => {
            const inputs = content.querySelectorAll(
                '[data-attribute-label-id]'
            );

            const labels = [];
            let hasInvalidLabel = false;

            inputs.forEach((input) => {
                const label = input.value.trim();

                if (!label) {
                    input.setCustomValidity('Введите название атрибута.');
                    input.reportValidity();
                    hasInvalidLabel = true;
                    return;
                }

                input.setCustomValidity('');

                if (label !== input.dataset.originalLabel) {
                    labels.push({
                        attribute_id: Number(input.dataset.attributeLabelId),
                        label,
                    });
                }
            });

            if (hasInvalidLabel) {
                return;
            }

            if (!labels.length) {
                if (status) {
                    status.hidden = false;
                    status.textContent = 'Изменений нет.';
                }
                return;
            }

            button.disabled = true;

            if (status) {
                status.hidden = false;
                status.textContent = 'Сохранение...';
            }

            const params = new URLSearchParams({
                action: 'supplier_mapping_save_attribute_labels',
                nonce: supplierImporter.nonce,
                labels: JSON.stringify(labels),
            });

            try {
                const response = await fetch(supplierImporter.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type':
                            'application/x-www-form-urlencoded; charset=UTF-8',
                    },
                    body: params.toString(),
                });

                const result = await response.json();

                if (!result.success) {
                    throw new Error(
                        result.data?.message || 'Не удалось сохранить названия.'
                    );
                }

                const data = result.data || {};
                const errors = data.errors || [];

                if (errors.length === 0) {
                    inputs.forEach((input) => {
                        input.dataset.originalLabel = input.value.trim();
                    });
                } else {
                    // При частичных ошибках повторно запрашиваем актуальные данные.
                    loadAttributeLabels(mappingBlock);
                }

                if (status) {
                    status.hidden = false;
                    status.textContent = errors.length
                        ? `${data.message || 'Сохранение завершено.'} Ошибок: ${errors.length}. ${errors.join(' ')}`
                        : data.message || 'Названия успешно сохранены.';
                }
            } catch (error) {
                if (status) {
                    status.hidden = false;
                    status.textContent = error.message;
                }
            } finally {
                button.disabled = false;
            }
        });
    }

    async function renderAnalysis(
        analysis,
        supplier,
        importId = currentImportId,
        importContext = { type: 'csv' }
    ) {
        console.log('[MAPPING] renderAnalysis вызвана', {
            supplier,
            importId,
            analysis
        });

        const mappingBlock = document.querySelector(
            '#supplier-import-mapping'
        );

        if (!mappingBlock) {
            throw new Error(
                'Не найден блок настройки импорта.'
            );
        }

        mappingBlock.hidden = false;
        mappingBlock.dataset.supplier = supplier;

        if (!analysis || typeof analysis !== 'object') {
            throw new Error(
                'Сервер не вернул корректные данные анализа файла поставщика.'
            );
        }

        const categories = Array.isArray(analysis.categories)
            ? analysis.categories
            : [];

        const attributes = Array.isArray(analysis.attributes)
            ? analysis.attributes
            : [];
        let savedMappings = {};
        let savedAttributeMappings = {};
        let savedAttributeNameMappings = {};

        let globalAttributes = [];

        try {
            globalAttributes = await loadGlobalAttributes();

            console.log(
                'Глобальные атрибуты WooCommerce:',
                globalAttributes
            );
        } catch (error) {
            console.error(
                'Ошибка загрузки глобальных атрибутов:',
                error
            );
        }

        try {
            savedMappings = await loadCategoryMappings(supplier);

            console.log(
                'Сохранённые сопоставления категорий:',
                savedMappings
            );
        } catch (error) {
            console.error(
                'Ошибка загрузки сохранённых категорий:',
                error
            );
        }

        try {
            savedAttributeNameMappings = await loadAttributeMappings(
                supplier
            );

            console.log(
                'Сохранённые сопоставления названий атрибутов:',
                savedAttributeNameMappings
            );
        } catch (error) {
            console.error(
                'Ошибка загрузки сопоставлений названий атрибутов:',
                error
            );
        }

        try {
            savedAttributeMappings = await loadAttributeValueMappings(
                supplier,
                attributes,
                savedAttributeNameMappings
            );

            console.log(
                'Сохранённые сопоставления атрибутов:',
                savedAttributeMappings
            );
        } catch (error) {
            console.error(
                'Ошибка загрузки сохранённых сопоставлений атрибутов:',
                error
            );
        }



        mappingBlock.innerHTML = `
        <h3>Настройка импорта</h3>

        <nav class="nav-tab-wrapper supplier-importer__inner-tabs">
            <button
                type="button"
                class="nav-tab nav-tab-active"
                data-import-tab="categories"
            >
                Категории
            </button>

            <button
                type="button"
                class="nav-tab"
                data-import-tab="attributes"
            >
                Атрибуты
            </button>
        </nav>

        <!-- Вкладка «Категории» -->
        <div data-import-panel="categories">
<h3>Категории</h3>
            <div class="supplier-importer__mapping-section">
            
                <h4>Сопоставление категорий</h4>
                <p class="supplier-importer__section-description">
    Для каждой категории поставщика выберите соответствующую категорию
    вашего сайта. При импорте товары будут распределены по выбранным категориям.
</p>

                <div class="supplier-importer__mapping-categories">
                    ${categories.map(function (category, index) {
            const saved =
                savedMappings[category.source] || null;

            const savedTargetId = saved
                ? Number(saved.target_id)
                : 0;

            const savedTargetName = saved
                ? saved.target_name
                : '';

            return `
                            <div
                                class="supplier-importer__mapping-item"
                                data-category-index="${index}"
                            >
                                <div class="supplier-importer__mapping-source">
                                    <span class="supplier-importer__mapping-label">
                                        Категория поставщика
                                    </span>

                                    <strong>
                                        ${escapeHtml(category.source)}
                                    </strong>

                                    <span>
                                        Товаров: ${Number(category.count || 0)}
                                    </span>
                                </div>

                                <div class="supplier-importer__mapping-search">
                                    <label>Категория на сайте</label>

                                    <input
                                        type="text"
                                        class="supplier-importer__mapping-input"
                                        placeholder="Выберите категорию сайта..."
                                        autocomplete="off"
                                        readonly
                                    >

                                    <div
                                        class="supplier-importer__mapping-results"
                                        hidden
                                    ></div>
                                </div>

                                <div
                                    class="supplier-importer__mapping-selected"
                                    data-target-id="${savedTargetId}"
                                    ${savedTargetId ? '' : 'hidden'}
                                >
                                    ${savedTargetId
                    ? `
                                            <span>
                                                Выбрано:
                                                <strong>
                                                    ${escapeHtml(savedTargetName)}
                                                </strong>
                                            </span>

                                            <button
                                                type="button"
                                                class="supplier-importer__mapping-clear"
                                            >
                                                Изменить
                                            </button>
                                        `
                    : ''
                }
                                </div>
                            </div>
                        `;
        }).join('')}
                </div>
            </div>
        </div>

        <!-- Вкладка «Атрибуты» -->
        <div data-import-panel="attributes" class="panel-attributes" hidden>
 <h3>Атрибуты</h3>
 <div class="panel-attributes__inner">
 <div class="supplier-importer__mapping-section">

    <h4>Сопоставление названий атрибутов</h4>

    <p class="supplier-importer__section-description">
        Выберите глобальный атрибут WooCommerce,
        которому соответствует каждый атрибут поставщика.
    </p>

    <div class="supplier-importer__mapping-attribute-names">
        ${renderAttributeNameMappings(
            attributes,
            savedAttributeNameMappings
        )}
    </div>

</div>
            <div class="supplier-importer__mapping-section">
           
                <h4>Сопоставление значений атрибутов</h4>
                <p class="supplier-importer__section-description">
    Свяжите значения из файла поставщика с существующими значениями
    на сайте. Это поможет избежать дублей и сохранить единообразие каталога.
</p>

                <div class="supplier-importer__mapping-attributes">
                    ${renderAttributes(
            attributes,
            savedAttributeMappings,
            savedAttributeNameMappings
        )}
                </div>
            </div>

            <div class="supplier-importer__mapping-section">
                <h4>Названия атрибутов WooCommerce</h4>
<p class="supplier-importer__section-description">
    Измените названия атрибутов, которые отображаются покупателям
    на сайте. Технические идентификаторы и slug при этом не изменятся.
</p>
                <p>
                    Здесь можно изменить отображаемые названия,
                    не меняя технические slug атрибутов.
                </p>

                <div data-attribute-labels-content>
                    Загрузка атрибутов...
                </div>

                <button
                    type="button"
                    class="button button-primary"
                    data-save-attribute-labels
                >
                    Сохранить названия
                </button>

                <span
                    class="supplier-importer__mapping-status"
                    data-attribute-labels-status
                    hidden
                ></span>
            </div>
            </div>
        </div>

        <!-- Общие действия вне вкладок -->
        <div class="supplier-importer__mapping-actions">
            <button
                type="button"
                class="button button-primary"
                id="supplier-import-mapping-save"
            >
                Сохранить и начать импорт
            </button>

            <span
                class="supplier-importer__mapping-status"
                data-mapping-status
                hidden
            ></span>
        </div>
    `;

        initCategorySearch(mappingBlock);
        initAttributeSearch(mappingBlock);
        initAttributeNameSearch(mappingBlock, globalAttributes);
        initImportTabs(mappingBlock);

        loadAttributeLabels(mappingBlock);
        initAttributeLabelsSave(mappingBlock);

        initMappingSave(
            mappingBlock,
            importId,
            importContext
        );
    }


    window.supplierImporterRenderAnalysis = renderAnalysis;


    function initImportTabs(mappingBlock) {
        const tabs = mappingBlock.querySelectorAll('[data-import-tab]');
        const panels = mappingBlock.querySelectorAll('[data-import-panel]');

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                const target = tab.dataset.importTab;

                tabs.forEach(function (item) {
                    item.classList.toggle(
                        'nav-tab-active',
                        item === tab
                    );
                });

                panels.forEach(function (panel) {
                    panel.hidden = panel.dataset.importPanel !== target;
                });
            });
        });
    }

    function renderAttributes(attributes, savedMappings = {},
        savedNameMappings = {}) {

        if (!attributes.length) {
            return `
            <p>
                Атрибутов для сопоставления не найдено.
            </p>
        `;
        }

        return attributes.map(function (attribute, attributeIndex) {

            const values = Array.isArray(attribute.values)
                ? attribute.values
                : [];

            const sourceParent = attribute.source;
            const savedName = savedNameMappings[sourceParent] || null;

            const taxonomy = savedName && savedName.target_slug
                ? 'pa_' + String(savedName.target_slug).replace(/^pa_/, '')
                : '';

            return `
            <div
                class="supplier-importer__attribute"
                data-attribute-index="${attributeIndex}"
                data-source="${escapeHtml(sourceParent)}"
                data-taxonomy="${escapeHtml(taxonomy)}"
            >

                <div class="supplier-importer__attribute-header">

                    <strong>
                        ${escapeHtml(attribute.label || sourceParent)}
                    </strong>

                    <span>
                        Товаров: ${Number(attribute.count || 0)}
                    </span>

                </div>

                <div class="supplier-importer__attribute-values">

                    ${values.map(function (item, valueIndex) {

                const sourceValue =
                    item && typeof item === 'object'
                        ? item.value
                        : item;

                const count =
                    typeof item === 'object'
                        ? Number(item.count || 0)
                        : 0;

                const saved =
                    savedMappings[sourceParent]?.[sourceValue] || null;

                const targetId = saved
                    ? Number(saved.target_id)
                    : 0;

                const targetName = saved
                    ? saved.target_name
                    : '';

                return `
                            <div
                                class="supplier-importer__mapping-item supplier-importer__attribute-value"
                                data-attribute="${escapeHtml(sourceParent)}"
                                data-value-index="${valueIndex}"
                            >

                                <div class="supplier-importer__mapping-source">

                                    <span class="supplier-importer__mapping-label">
                                        Значение поставщика
                                    </span>

                                    <strong>
                                        ${escapeHtml(sourceValue)}
                                    </strong>

                                    <span>
                                        Товаров: ${count}
                                    </span>

                                </div>

                                <div class="supplier-importer__mapping-search">

                                    <label>
                                        Значение на сайте
                                    </label>

                                    <input
                                        type="text"
                                        class="supplier-importer__mapping-input"
                                        placeholder="Начните вводить название..."
                                        autocomplete="off"
                                    >

                                    <div
                                        class="supplier-importer__mapping-results"
                                        hidden
                                    ></div>

                                </div>

                                <div
                                    class="supplier-importer__mapping-selected"
                                    data-target-id="${targetId}"
                                    data-taxonomy="${escapeHtml(taxonomy)}"
                                    ${targetId ? '' : 'hidden'}
                                >
                                    ${targetId
                        ? `
                                            <span>
                                                Выбрано:
                                                <strong>
                                                    ${escapeHtml(targetName)}
                                                </strong>
                                            </span>

                                            <button
                                                type="button"
                                                class="supplier-importer__mapping-clear"
                                            >
                                                Изменить
                                            </button>
                                        `
                        : ''
                    }
                                </div>

                            </div>
                        `;

            }).join('')}

                </div>

            </div>
        `;

        }).join('');
    }

    function renderAttributeNameMappings(
        attributes,
        savedMappings = {}
    ) {
        if (!attributes.length) {
            return `
            <p>Атрибутов для сопоставления не найдено.</p>
        `;
        }

        return attributes.map(function (attribute) {
            const source = attribute.source || '';
            const saved = savedMappings[source] || null;

            const targetId = saved
                ? Number(saved.target_id)
                : 0;

            const targetName = saved
                ? saved.target_name
                : '';

            const targetSlug = saved?.target_slug || '';

            return `
            <div
                class="supplier-importer__mapping-item supplier-importer__attribute-name"
                data-source="${escapeHtml(source)}"
            >
                <div class="supplier-importer__mapping-source">
                    <span class="supplier-importer__mapping-label">
                        Атрибут поставщика
                    </span>

                    <strong>
                        ${escapeHtml(attribute.label || source)}
                    </strong>

                    <span>
                        Товаров: ${Number(attribute.count || 0)}
                    </span>
                </div>

                <div class="supplier-importer__mapping-search">
                    <label>
                        Глобальный атрибут WooCommerce
                    </label>

                    <input
                        type="text"
                        class="supplier-importer__attribute-name-input"
                        placeholder="Выберите атрибут..."
                        autocomplete="off"
                    >

                    <div
                        class="supplier-importer__attribute-name-results"
                        hidden
                    ></div>
                </div>

                <div
                    class="supplier-importer__attribute-name-selected"
                    data-target-id="${targetId}"
                    data-target-slug="${escapeHtml(targetSlug)}"
                    ${targetId ? '' : 'hidden'}
                >
                    ${targetId
                    ? `
                            <span>
                                Выбрано:
                                <strong>${escapeHtml(targetName)}</strong>
                            </span>

                            <button
                                type="button"
                                class="supplier-importer__attribute-name-clear"
                            >
                                Изменить
                            </button>
                        `
                    : ''
                }
                </div>
            </div>
        `;
        }).join('');
    }

    function initCategorySearch(mappingBlock) {
        const items = mappingBlock.querySelectorAll(
            '.supplier-importer__mapping-categories > .supplier-importer__mapping-item'
        );

        let categoryTreePromise = null;

        function loadCategoryTree() {
            if (categoryTreePromise) {
                return categoryTreePromise;
            }

            const formData = new FormData();

            formData.append(
                'action',
                'supplier_mapping_get_category_tree'
            );

            formData.append(
                'nonce',
                supplierImporter.nonce
            );

            categoryTreePromise = fetch(
                supplierImporter.ajaxUrl,
                {
                    method: 'POST',
                    body: formData,
                }
            )
                .then(function (response) {
                    return response.json();
                })
                .then(function (result) {
                    if (!result.success) {
                        throw new Error(
                            result.data?.message
                            || 'Не удалось загрузить категории.'
                        );
                    }

                    return Array.isArray(result.data.items)
                        ? result.data.items
                        : [];
                })
                .catch(function (error) {
                    // Разрешаем повторную загрузку после ошибки.
                    categoryTreePromise = null;

                    throw error;
                });

            return categoryTreePromise;
        }

        function buildCategoryTree(items) {
            const nodes = new Map();

            items.forEach(function (item) {
                nodes.set(Number(item.id), {
                    id: Number(item.id),
                    name: item.name,
                    count: Number(item.count || 0),
                    parent_id: Number(item.parent_id || 0),
                    children: [],
                });
            });

            const roots = [];

            nodes.forEach(function (node) {
                const parent = nodes.get(node.parent_id);

                if (parent && parent.id !== node.id) {
                    parent.children.push(node);
                } else {
                    roots.push(node);
                }
            });

            return roots;
        }

        function renderCategoryNodes(nodes) {
            return nodes.map(function (node) {
                const hasChildren = node.children.length > 0;

                const childrenHtml = hasChildren
                    ? `
                    <div
                        class="supplier-importer__tree-children"
                        hidden
                    >
                        ${renderCategoryNodes(node.children)}
                    </div>
                `
                    : '';

                return `
                <div class="supplier-importer__tree-item">
                    <div class="supplier-importer__tree-line">
                        ${hasChildren
                        ? `
                                    <button
                                        type="button"
                                        class="supplier-importer__tree-toggle"
                                        aria-expanded="false"
                                        aria-label="Раскрыть подкатегории"
                                    >+</button>
                                `
                        : `
                                    <span class="supplier-importer__tree-spacer"></span>
                                `
                    }

                        <button
                            type="button"
                            class="supplier-importer__tree-category"
                            data-id="${node.id}"
                            data-name="${escapeHtml(node.name)}"
                        >
                            ${escapeHtml(node.name)}
                        </button>

                        <small>${node.count} товаров</small>
                    </div>

                    ${childrenHtml}
                </div>
            `;
            }).join('');
        }

        items.forEach(function (item) {
            const input = item.querySelector(
                '.supplier-importer__mapping-input'
            );

            const results = item.querySelector(
                '.supplier-importer__mapping-results'
            );

            const selected = item.querySelector(
                '.supplier-importer__mapping-selected'
            );

            if (!input || !results || !selected) {
                return;
            }

            function openTree() {
                results.hidden = false;

                results.innerHTML = `
                <div class="supplier-importer__mapping-loading">
                    Загружаем категории...
                </div>
            `;

                loadCategoryTree()
                    .then(function (categories) {
                        const tree = buildCategoryTree(categories);

                        if (!tree.length) {
                            results.innerHTML = `
                            <div class="supplier-importer__mapping-empty">
                                Категории не найдены.
                            </div>
                        `;

                            return;
                        }

                        results.innerHTML = `
                        <div class="supplier-importer__tree">
                            ${renderCategoryNodes(tree)}
                        </div>
                    `;
                    })
                    .catch(function (error) {
                        console.error(
                            'Ошибка загрузки дерева категорий:',
                            error
                        );

                        results.innerHTML = `
                        <div class="supplier-importer__mapping-error">
                            ${escapeHtml(error.message)}
                        </div>
                    `;
                    });
            }

            input.addEventListener('click', function () {
                if (results.hidden) {
                    openTree();
                } else {
                    results.hidden = true;
                }
            });

            selected.addEventListener('click', function (event) {
                const changeButton = event.target.closest(
                    '.supplier-importer__mapping-clear'
                );

                if (!changeButton) {
                    return;
                }

                event.preventDefault();

                delete selected.dataset.targetId;

                selected.hidden = true;
                selected.innerHTML = '';

                openTree();
            });

            results.addEventListener('click', function (event) {
                const toggle = event.target.closest(
                    '.supplier-importer__tree-toggle'
                );

                if (toggle) {
                    const treeItem = toggle.closest(
                        '.supplier-importer__tree-item'
                    );

                    const children = treeItem.querySelector(
                        ':scope > .supplier-importer__tree-children'
                    );

                    if (!children) {
                        return;
                    }

                    const isExpanded = !children.hidden;

                    children.hidden = isExpanded;
                    toggle.textContent = isExpanded ? '+' : '−';
                    toggle.setAttribute(
                        'aria-expanded',
                        String(!isExpanded)
                    );

                    return;
                }

                const categoryButton = event.target.closest(
                    '.supplier-importer__tree-category'
                );

                if (!categoryButton) {
                    return;
                }

                const id = Number(categoryButton.dataset.id);
                const name = categoryButton.dataset.name;

                if (!id) {
                    return;
                }

                input.value = name;

                selected.dataset.targetId = String(id);
                selected.hidden = false;

                selected.innerHTML = `
                <span>
                    Выбрано:
                    <strong>${escapeHtml(name)}</strong>
                </span>

                <button
                    type="button"
                    class="supplier-importer__mapping-clear"
                >
                    Изменить
                </button>
            `;

                results.hidden = true;
                results.innerHTML = '';
            });
        });

        items.forEach(function (item) {
            document.addEventListener('click', function (event) {
                if (item.contains(event.target)) {
                    return;
                }

                const results = item.querySelector(
                    '.supplier-importer__mapping-results'
                );

                if (results) {
                    results.hidden = true;
                }
            });
        });
    }

    function searchCategories(
        search,
        results,
        selected,
        input
    ) {
        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_search_categories'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'search',
            search
        );

        results.hidden = false;

        results.innerHTML = `
        <div class="supplier-importer__mapping-loading">
            Поиск...
        </div>
    `;

        fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось выполнить поиск.'
                    );
                }

                const items = Array.isArray(
                    result.data.items
                )
                    ? result.data.items
                    : [];

                if (!items.length) {
                    results.innerHTML = `
                    <div class="supplier-importer__mapping-empty">
                        Ничего не найдено.
                    </div>
                `;

                    return;
                }

                results.innerHTML = items.map(
                    function (item) {
                        return `
                        <button
                            type="button"
                            class="supplier-importer__mapping-result"
                            data-id="${item.id}"
                            data-name="${escapeHtml(
                            item.name
                        )}"
                        >
                            <span>
                                ${escapeHtml(
                            item.name
                        )}
                            </span>

                            <small>
                                ${item.count} товаров
                            </small>
                        </button>
                    `;
                    }
                ).join('');

                results
                    .querySelectorAll(
                        '.supplier-importer__mapping-result'
                    )
                    .forEach(function (button) {

                        button.addEventListener(
                            'click',
                            function () {

                                const id =
                                    Number(
                                        button.dataset.id
                                    );

                                const name =
                                    button.dataset.name;

                                input.value = name;

                                results.innerHTML = '';

                                results.hidden = true;

                                selected.hidden = false;

                                selected.innerHTML = `
                                <span>
                                    Выбрано:
                                    <strong>
                                        ${escapeHtml(
                                    name
                                )}
                                    </strong>
                                </span>

                                <button
                                    type="button"
                                    class="supplier-importer__mapping-clear"
                                >
                                    Изменить
                                </button>
                            `;

                                selected.dataset.targetId =
                                    id;
                            }
                        );
                    });
            })
            .catch(function (error) {

                console.error(
                    'Ошибка поиска категорий:',
                    error
                );

                results.innerHTML = `
                <div class="supplier-importer__mapping-error">
                    ${escapeHtml(
                    error.message
                )}
                </div>
            `;
            });
    }

    function initAttributeSearch(mappingBlock) {

        const items = mappingBlock.querySelectorAll(
            '.supplier-importer__attribute-value'
        );

        items.forEach(function (item) {

            const input = item.querySelector(
                '.supplier-importer__mapping-input'
            );

            const results = item.querySelector(
                '.supplier-importer__mapping-results'
            );

            const selected = item.querySelector(
                '.supplier-importer__mapping-selected'
            );

            if (
                !input
                || !results
                || !selected
            ) {
                return;
            }

            let timeout = null;

            input.addEventListener(
                'input',
                function () {

                    const search =
                        input.value.trim();

                    clearTimeout(timeout);

                    if (search.length < 2) {
                        results.innerHTML = '';
                        results.hidden = true;

                        return;
                    }

                    timeout = setTimeout(
                        function () {

                            const taxonomy = item.closest(
                                '.supplier-importer__attribute'
                            )?.dataset.taxonomy;

                            if (!taxonomy) {
                                return;
                            }

                            searchAttributeTerms(
                                taxonomy,
                                search,
                                results,
                                selected,
                                input
                            );

                        },
                        300
                    );
                }
            );
            selected.addEventListener('click', function (event) {

                const changeButton = event.target.closest(
                    '.supplier-importer__mapping-clear'
                );

                if (!changeButton) {
                    return;
                }

                event.preventDefault();

                selected.hidden = true;
                selected.innerHTML = '';

                delete selected.dataset.targetId;
                delete selected.dataset.taxonomy;

                input.focus();
            });
        });
    }

    function initAttributeNameSearch(mappingBlock, globalAttributes) {

        const items = mappingBlock.querySelectorAll(
            '.supplier-importer__attribute-name'
        );

        function resetAttributeValueMappings(attributeBlock) {

            if (!attributeBlock) {
                return;
            }

            attributeBlock.dataset.taxonomy = '';

            const valueItems = attributeBlock.querySelectorAll(
                '.supplier-importer__attribute-value'
            );

            valueItems.forEach(function (valueItem) {

                const results = valueItem.querySelector(
                    '.supplier-importer__mapping-results'
                );

                if (results) {
                    results.hidden = true;
                    results.innerHTML = '';
                }

                const selected = valueItem.querySelector(
                    '.supplier-importer__mapping-selected'
                );

                if (selected) {
                    selected.hidden = true;
                    selected.dataset.targetId = '';
                    selected.dataset.taxonomy = '';
                    selected.innerHTML = '';
                }

                const input = valueItem.querySelector(
                    '.supplier-importer__mapping-input'
                );

                if (input) {
                    input.value = '';
                }

            });
        }

        items.forEach(function (item) {

            const input = item.querySelector(
                '.supplier-importer__attribute-name-input'
            );

            const results = item.querySelector(
                '.supplier-importer__attribute-name-results'
            );

            const selected = item.querySelector(
                '.supplier-importer__attribute-name-selected'
            );

            const clearButton = item.querySelector(
                '.supplier-importer__attribute-name-clear'
            );

            if (!input || !results || !selected) {
                return;
            }

            input.addEventListener('click', function () {

                if (selected.hidden) {
                    renderResults('');
                }

            });

            input.addEventListener('input', function () {
                renderResults(input.value);
            });

            function renderResults(search) {

                const query = search.trim().toLowerCase();

                const filtered = globalAttributes.filter(function (attribute) {
                    return String(attribute.label || '')
                        .toLowerCase()
                        .includes(query);
                });

                results.innerHTML = '';

                if (!filtered.length) {
                    results.innerHTML = `
                    <div class="supplier-importer__mapping-empty">
                        Атрибуты не найдены.
                    </div>
                `;
                }

                filtered.forEach(function (attribute) {

                    const option = document.createElement('button');

                    option.type = 'button';
                    option.className = 'supplier-importer__mapping-result';
                    option.textContent = attribute.label;

                    option.addEventListener('click', function () {

                        selected.dataset.targetId = attribute.id;
                        selected.dataset.targetSlug = attribute.slug;

                        const source = item.dataset.source;

                        const attributeBlock = mappingBlock.querySelector(
                            `.supplier-importer__attribute[data-source="${CSS.escape(source)}"]`
                        );

                        if (attributeBlock) {
                            resetAttributeValueMappings(attributeBlock);

                            const taxonomy =
                                'pa_' + String(attribute.slug).replace(/^pa_/, '');

                            attributeBlock.dataset.taxonomy = taxonomy;
                        }

                        selected.innerHTML = `
                        <span>
                            Выбрано:
                            <strong>${escapeHtml(attribute.label)}</strong>
                        </span>

                        <button
                            type="button"
                            class="supplier-importer__attribute-name-clear"
                        >
                            Изменить
                        </button>
                    `;

                        selected.hidden = false;
                        input.value = '';
                        results.hidden = true;

                        initAttributeNameClear(selected, input);
                    });

                    results.appendChild(option);
                });

                results.hidden = false;
            }

            function initAttributeNameClear(selected, input) {

                const button = selected.querySelector(
                    '.supplier-importer__attribute-name-clear'
                );

                if (!button) {
                    return;
                }

                button.addEventListener('click', function () {

                    const item = selected.closest(
                        '.supplier-importer__attribute-name'
                    );

                    if (item) {
                        const source = item.dataset.source || '';

                        const attributeBlock = mappingBlock.querySelector(
                            `.supplier-importer__attribute[data-source="${CSS.escape(source)}"]`
                        );

                        resetAttributeValueMappings(attributeBlock);
                    }

                    selected.hidden = true;
                    selected.dataset.targetId = '';
                    selected.innerHTML = '';
                    selected.dataset.targetSlug = '';

                    input.value = '';
                    input.focus();
                });
            }

            if (clearButton) {
                clearButton.addEventListener('click', function () {

                    const source = item.dataset.source || '';

                    const attributeBlock = mappingBlock.querySelector(
                        `.supplier-importer__attribute[data-source="${CSS.escape(source)}"]`
                    );

                    resetAttributeValueMappings(attributeBlock);

                    selected.hidden = true;
                    selected.dataset.targetId = '';
                    selected.innerHTML = '';
                    selected.dataset.targetSlug = '';

                    input.value = '';
                    input.focus();
                });
            }

        });
    }

    function searchAttributeTerms(
        taxonomy,
        search,
        results,
        selected,
        input
    ) {

        if (!taxonomy) {
            results.hidden = false;
            results.textContent = 'Для атрибута не настроена таксономия.';
            return;
        }

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_search_attribute_terms'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'taxonomy',
            taxonomy
        );

        formData.append(
            'search',
            search
        );

        results.hidden = false;

        results.innerHTML = `
        <div class="supplier-importer__mapping-loading">
            Поиск...
        </div>
    `;

        fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось выполнить поиск.'
                    );
                }

                const items =
                    Array.isArray(result.data.items)
                        ? result.data.items
                        : [];

                if (!items.length) {

                    results.innerHTML = `
                    <div class="supplier-importer__mapping-empty">
                        Ничего не найдено.
                    </div>
                `;

                    return;
                }

                results.innerHTML =
                    items.map(function (term) {

                        return `
                        <button
                            type="button"
                            class="supplier-importer__mapping-result"
                            data-id="${term.id}"
                            data-name="${escapeHtml(term.name)}"
                        >
                            ${escapeHtml(term.name)}
                        </button>
                    `;

                    }).join('');

                results
                    .querySelectorAll(
                        '.supplier-importer__mapping-result'
                    )
                    .forEach(function (button) {

                        button.addEventListener(
                            'click',
                            function () {

                                const id =
                                    Number(
                                        button.dataset.id
                                    );

                                const name =
                                    button.dataset.name;

                                input.value = name;

                                results.innerHTML = '';
                                results.hidden = true;

                                selected.hidden = false;

                                selected.innerHTML = `
                                <span>
                                    Выбрано:
                                    <strong>
                                        ${escapeHtml(name)}
                                    </strong>
                                </span>

                                <button
                                    type="button"
                                    class="supplier-importer__mapping-clear"
                                >
                                    Изменить
                                </button>
                            `;

                                selected.dataset.targetId =
                                    id;

                                selected.dataset.taxonomy =
                                    taxonomy;
                            }
                        );
                    });
            })
            .catch(function (error) {

                console.error(
                    'Ошибка поиска атрибутов:',
                    error
                );

                results.innerHTML = `
                <div class="supplier-importer__mapping-error">
                    ${escapeHtml(error.message)}
                </div>
            `;
            });
    }


    function initMappingSave(
        mappingBlock,
        importId,
        importContext = { type: 'csv' }
    ) {
        const button = mappingBlock.querySelector(
            '#supplier-import-mapping-save'
        );

        const status = mappingBlock.querySelector(
            '[data-mapping-status]'
        );

        if (!button) {
            return;
        }

        button.addEventListener('click', function () {
            const supplier = mappingBlock.dataset.supplier;

            const items = mappingBlock.querySelectorAll(
                '.supplier-importer__mapping-categories > .supplier-importer__mapping-item'
            );

            const mappings = [];
            const sources = [];

            items.forEach(function (item) {
                const sourceElement = item.querySelector(
                    '.supplier-importer__mapping-source strong'
                );

                const selected = item.querySelector(
                    '.supplier-importer__mapping-selected'
                );

                if (!sourceElement || !selected) {
                    return;
                }

                const sourceValue = sourceElement.textContent.trim();

                if (!sourceValue) {
                    return;
                }

                sources.push(sourceValue);

                const targetId = Number(selected.dataset.targetId);

                if (targetId > 0) {
                    mappings.push({
                        source_value: sourceValue,
                        target_id: targetId
                    });
                }
            });

            saveMappings(
                supplier,
                mappings,
                mappingBlock,
                importId,
                button,
                status,
                importContext,
                sources
            );
        });
    }

    function saveMappings(
        supplier,
        mappings,
        mappingBlock,
        importId,
        button,
        status,
        importContext = { type: 'csv' },
        sources = []
    ) {

        if (!Array.isArray(sources)) {
            console.error('Некорректный список исходных категорий.');
            button.disabled = false;
            return;
        }

        if (!status) {
            button.disabled = false;
            console.error('Не найден блок статуса сопоставлений.');
            return;
        }

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_save'
        );

        formData.append(
            'sources',
            JSON.stringify(sources)
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'supplier',
            supplier
        );

        formData.append(
            'mappings',
            JSON.stringify(mappings)
        );

        button.disabled = true;

        status.hidden = false;
        status.textContent = 'Сохраняем...';



        fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(async function (response) {
                let result;

                try {
                    result = await response.json();
                } catch (error) {
                    throw new Error(
                        'Сервер вернул некорректный JSON. HTTP: '
                        + response.status
                    );
                }

                if (!response.ok) {
                    throw new Error(
                        result.data?.message
                        || 'Ошибка HTTP: ' + response.status
                    );
                }

                return result;
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось сохранить сопоставления.'
                    );
                }


                console.log(
                    'Сохранено mappings:',
                    result.data.saved
                );
                status.textContent =
                    'Категории сохранены. Сохраняем названия атрибутов...';

                return saveAttributeNameMappings(
                    supplier,
                    mappingBlock
                );

            })

            .then(function (result) {

                console.log(
                    'Сохранено названий атрибутов:',
                    result.saved
                );

                status.textContent =
                    'Названия атрибутов сохранены.';

                return saveAttributeMappings(
                    supplier,
                    mappingBlock,
                    importId,
                    button,
                    status,
                    importContext
                );

            })


            .catch(function (error) {

                console.error(
                    'Ошибка сохранения mappings:',
                    error
                );

                status.textContent =
                    error.message;

                button.disabled = false;
            });
    }

    function saveAttributeMappings(
        supplier,
        mappingBlock,
        importId,
        button,
        status,
        importContext = { type: 'csv' }
    ) {

        if (!status || !button) {
            throw new Error(
                'Не удалось получить элементы управления импортом.'
            );
        }

        const items =
            mappingBlock.querySelectorAll(
                '.supplier-importer__attribute-value'
            );

        const mappings = [];

        items.forEach(function (item) {

            const selected =
                item.querySelector(
                    '.supplier-importer__mapping-selected'
                );

            const sourceValue =
                item.querySelector(
                    '.supplier-importer__mapping-source strong'
                );

            if (
                !selected
                || selected.hidden
                || !sourceValue
            ) {
                return;
            }

            const targetId =
                Number(
                    selected.dataset.targetId
                );

            const taxonomy =
                selected.dataset.taxonomy || '';

            const sourceParent =
                (item.dataset.attribute || '').trim();

            if (
                !targetId
                || !taxonomy
                || !sourceParent
            ) {
                return;
            }

            mappings.push({

                source_parent:
                    sourceParent,

                source_value:
                    sourceValue.textContent.trim(),

                target_id:
                    targetId,

                taxonomy:
                    taxonomy
            });
        });

        const sources = [];

        items.forEach(function (item) {
            const sourceValue = item.querySelector(
                '.supplier-importer__mapping-source strong'
            );

            const sourceParent = (
                item.dataset.attribute || ''
            ).trim();

            const value = sourceValue
                ? sourceValue.textContent.trim()
                : '';

            if (!sourceParent || !value) {
                return;
            }

            sources.push({
                source_parent: sourceParent,
                source_value: sourceValue.textContent.trim(),
            });
        });

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_save_attribute_values'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'supplier',
            supplier
        );

        formData.append(
            'mappings',
            JSON.stringify(mappings)
        );

        formData.append(
            'sources',
            JSON.stringify(sources)
        );

        status.textContent =
            'Сохраняем атрибуты...';

        return fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(async function (response) {
                let result;

                try {
                    result = await response.json();
                } catch (error) {
                    throw new Error(
                        'Сервер вернул некорректный JSON. HTTP: '
                        + response.status
                    );
                }

                if (!response.ok) {
                    throw new Error(
                        result.data?.message
                        || 'Ошибка HTTP: ' + response.status
                    );
                }

                return result;
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось сохранить атрибуты.'
                    );
                }

                status.textContent =
                    'Сохранено: '
                    + Number(result.data.saved || 0)
                    + ', удалено: '
                    + Number(result.data.deleted || 0)
                    + '. Запускаем импорт...';

                return startImportByContext(
                    importId,
                    importContext,
                    status
                );
            })
            .catch(function (error) {

                console.error(
                    'Ошибка сохранения атрибутов:',
                    error
                );

                status.textContent =
                    error.message;

                button.disabled = false;

                throw error;
            });
    }

    function startImportByContext(
        importId,
        importContext = { type: 'csv' },
        status
    ) {
        if (!Number(importId)) {
            throw new Error('Не передан ID импорта.');
        }

        if (importContext.type === 'yml') {

            if (
                typeof window.supplierImporterProcessFeedImport
                !== 'function'
            ) {
                throw new Error(
                    'Не удалось запустить обработчик YML-импорта.'
                );
            }

            return window.supplierImporterProcessFeedImport(
                importId,
                importContext.info
            ).then(function (result) {

                if (!result) {
                    throw new Error(
                        'Обработчик YML-импорта не вернул результат.'
                    );
                }

                const progress = result.progress || {};

                status.textContent =
                    result.status === 'completed'
                        ? 'Импорт успешно завершён. '
                        : 'Импорт завершился с ошибкой. ';

                status.textContent +=
                    'Создано: ' + Number(progress.created || 0)
                    + ', обновлено: ' + Number(progress.updated || 0)
                    + ', пропущено: ' + Number(progress.skipped || 0)
                    + ', ошибок: ' + Number(progress.errors || 0);

                return result;
            });
        }

        processImport(importId);

        return Promise.resolve();
    }

    function saveAttributeNameMappings(
        supplier,
        mappingBlock
    ) {
        const items = mappingBlock.querySelectorAll(
            '.supplier-importer__attribute-name'
        );

        const mappings = [];

        items.forEach(function (item) {
            const source = (item.dataset.source || '').trim();

            const selected = item.querySelector(
                '.supplier-importer__attribute-name-selected'
            );

            if (!source || !selected || selected.hidden) {
                return;
            }

            const targetId = Number(
                selected.dataset.targetId || 0
            );

            if (!targetId) {
                return;
            }

            mappings.push({
                source_value: source,
                target_id: targetId
            });
        });

        const sources = Array.from(items)
            .map(function (item) {
                return (item.dataset.source || '').trim();
            })
            .filter(Boolean);

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_save_attributes'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'supplier',
            supplier
        );

        formData.append(
            'mappings',
            JSON.stringify(mappings)
        );

        formData.append(
            'sources',
            JSON.stringify(sources)
        );

        return fetch(supplierImporter.ajaxUrl, {
            method: 'POST',
            body: formData
        })
            .then(async function (response) {
                let result;

                try {
                    result = await response.json();
                } catch (error) {
                    throw new Error(
                        'Сервер вернул некорректный JSON. HTTP: '
                        + response.status
                    );
                }

                if (!response.ok) {
                    throw new Error(
                        result.data?.message
                        || 'Ошибка HTTP: ' + response.status
                    );
                }

                return result;
            })
            .then(function (result) {
                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось сохранить названия атрибутов.'
                    );
                }

                return result.data;
            });
    }

    function loadGlobalAttributes() {

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_mapping_get_attribute_labels'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        return fetch(
            supplierImporter.ajaxUrl,
            {
                method: 'POST',
                body: formData
            }
        )
            .then(function (response) {
                return response.json();
            })
            .then(function (result) {

                if (!result.success) {
                    throw new Error(
                        result.data?.message
                        || 'Не удалось загрузить атрибуты WooCommerce.'
                    );
                }

                return result.data.items || [];
            });
    }
});

/**
 * DOM: Сброс статистики импорта
 *
 * Обрабатывает кнопку сброса статистики:
 * - подтверждает действие пользователя;
 * - отправляет AJAX-запрос;
 * - сбрасывает статистику;
 * - перезагружает страницу после успешного выполнения.
 */

document.addEventListener('DOMContentLoaded', () => {

    const resetButton = document.querySelector(
        '#supplier-importer-reset-statistics'
    );

    if (!resetButton) {
        return;
    }

    const message = document.querySelector(
        '#supplier-importer-statistics-message'
    );

    resetButton.addEventListener('click', async () => {

        const confirmed = window.confirm(
            'Вы действительно хотите сбросить всю статистику импорта?'
        );

        if (!confirmed) {
            return;
        }

        resetButton.disabled = true;
        resetButton.textContent = 'Сбрасываем...';

        try {

            const formData = new FormData();

            formData.append(
                'action',
                'supplier_importer_reset_statistics'
            );

            formData.append(
                'nonce',
                supplierImporter.nonce
            );

            const response = await fetch(supplierImporter.ajaxUrl, {
                method: 'POST',
                body: formData
            });

            const responseText = await response.text();

            console.log('=== IMPORT AJAX RAW RESPONSE ===');
            console.log(responseText);

            let data;

            try {
                data = JSON.parse(responseText);
            } catch (error) {
                console.error('=== JSON PARSE ERROR ===');
                console.error(error);
                console.error('RAW RESPONSE:', responseText);

                throw error;
            }

            if (!data.success) {
                throw new Error(
                    data.data?.message ||
                    'Не удалось сбросить статистику.'
                );
            }

            window.location.reload();

        } catch (error) {

            console.error(
                'Ошибка сброса статистики:',
                error
            );

            if (message) {
                message.textContent = error.message;
                message.hidden = false;
            }

            resetButton.disabled = false;
            resetButton.textContent = 'Сбросить статистику';
        }

    });

});


/**
 * DOM: Загрузка YML и ручной запуск фида
 *
 * Обрабатывает два сценария:
 * - загрузка YML-файла с компьютера и запуск импорта;
 * - ручной запуск импорта фида по URL выбранного поставщика.
 *
 * При запуске по URL выполняет пакетную обработку товаров
 * через AJAX с отображением прогресса.
 */
document.addEventListener('DOMContentLoaded', function () {

    /**
     * Показать сообщение в информационном блоке.
     */
    function showFeedMessage(element, message, type = 'info') {
        if (!element) {
            return;
        }

        element.hidden = false;
        element.className = 'supplier-importer__info supplier-importer__info--' + type;
        element.textContent = message;
    }

    /**
     * Получить текст ошибки из ответа AJAX.
     */
    function getAjaxError(response) {
        if (response && response.data && response.data.message) {
            return response.data.message;
        }

        return 'Не удалось выполнить запрос.';
    }

    /**
     * Сформировать сообщение с результатами импорта.
     */
    function getImportResultMessage(data) {
        const result = data.result || data;
        const total = Number(result.total || 0);
        const created = Number(result.created || 0);
        const updated = Number(result.updated || 0);
        const skipped = Number(result.skipped || 0);
        const errors = Number(result.errors || 0);

        return [
            'Импорт завершён.',
            'Всего: ' + total,
            'Создано: ' + created,
            'Обновлено: ' + updated,
            'Пропущено: ' + skipped,
            'Ошибок: ' + errors
        ].join('\n');
    }

    /**
     * Отправить AJAX-запрос.
     */
    async function sendImportRequest(formData) {
        const response = await fetch(supplierImporter.ajaxUrl, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(getAjaxError(data));
        }

        return data.data || {};
    }

    /**
 * Пакетная обработка подготовленного YML-фида.
 */
    async function processFeedImport(importId, info) {

        let data;

        while (true) {
            const formData = new FormData();

            formData.append('action', 'supplier_import_process');
            formData.append('nonce', supplierImporter.nonce);
            formData.append('import_id', importId);

            data = await sendImportRequest(formData);

            const progress = data.progress || {};

            const processed = Number(progress.processed || 0);
            const total = Number(progress.total || data.total || 0);

            showFeedMessage(
                info,
                `Импорт товаров: ${processed} / ${total}`,
                'info'
            );

            if (data.finished) {
                return data;
            }

            await new Promise(function (resolve) {
                setTimeout(resolve, 300);
            });
        }
    }

    window.supplierImporterProcessFeedImport = processFeedImport;
    // ------------------------------------------
    // Загрузка YML-файла
    // ------------------------------------------

    const ymlForm = document.getElementById('supplier-yml-upload-form');

    if (ymlForm) {
        const fileInput = document.getElementById('supplier-yml-upload-file');
        const button = document.getElementById('supplier-yml-upload-start');
        const info = document.getElementById('supplier-yml-upload-info');

        ymlForm.addEventListener('submit', async function (event) {
            event.preventDefault();

            if (!fileInput.files.length) {
                showFeedMessage(info, 'Выберите YML-файл.', 'error');
                return;
            }

            const file = fileInput.files[0];

            if (!/\.(yml|yaml)$/i.test(file.name)) {
                showFeedMessage(info, 'Выберите файл с расширением .yml или .yaml.', 'error');
                return;
            }

            const formData = new FormData();

            formData.append('action', 'supplier_import_yml_upload_start');
            formData.append('nonce', supplierImporter.nonce);
            formData.append('file', file);

            appendImportSkipOptions(ymlForm, formData);

            button.disabled = true;
            showFeedMessage(info, 'Загрузка файла и импорт. Не закрывайте страницу...', 'info');

            try {
                const data = await sendImportRequest(formData);

                const importId = Number(data.import_id);

                if (!importId) {
                    throw new Error(
                        'Сервер не вернул ID созданного импорта.'
                    );
                }

                if (!data.analysis) {
                    throw new Error(
                        'Сервер не вернул данные анализа YML-файла.'
                    );
                }

                const supplier = data.supplier?.id || 'maytoni';

                if (
                    typeof window.supplierImporterRenderAnalysis
                    !== 'function'
                ) {
                    throw new Error(
                        'Не удалось открыть окно сопоставления.'
                    );
                }

                fileInput.value = '';

                showFeedMessage(
                    info,
                    `YML-файл подготовлен. Найдено товаров: ${Number(data.total || 0)}. Настройте сопоставления и запустите импорт.`,
                    'success'
                );

                await window.supplierImporterRenderAnalysis(
                    data.analysis,
                    supplier,
                    importId,
                    {
                        type: 'yml',
                        info: info
                    }
                );
            } catch (error) {
                showFeedMessage(
                    info,
                    error.message || 'Ошибка при импорте YML.',
                    'error'
                );
            } finally {
                button.disabled = false;
            }
        });
    }

    // ------------------------------------------
    // Ручной запуск фида по URL
    // ------------------------------------------

    const feedForm = document.getElementById('supplier-feed-run-form');

    if (feedForm) {
        const supplierSelect = document.getElementById('supplier-feed-run-supplier');
        const button = document.getElementById('supplier-feed-run-start');
        const info = document.getElementById('supplier-feed-run-info');

        feedForm.addEventListener('submit', async function (event) {
            event.preventDefault();

            const supplierId = supplierSelect.value;

            if (!supplierId) {
                showFeedMessage(info, 'Выберите поставщика.', 'error');
                return;
            }

            const formData = new FormData();

            formData.append('action', 'supplier_import_feed_start');
            formData.append('nonce', supplierImporter.nonce);
            formData.append('supplier_id', supplierId);

            appendImportSkipOptions(feedForm, formData);

            button.disabled = true;
            showFeedMessage(info, 'Запуск импорта по URL. Дождитесь завершения...', 'info');

            try {
                const prepared = await sendImportRequest(formData);

                const importId = Number(prepared.import_id);

                if (!importId) {
                    throw new Error('Не удалось получить ID подготовленного импорта.');
                }

                if (
                    !prepared.analysis
                    || typeof prepared.analysis !== 'object'
                ) {
                    throw new Error(
                        'Сервер не вернул данные анализа фида для сопоставления.'
                    );
                }

                const supplier = prepared.supplier || supplierId;

                showFeedMessage(
                    info,
                    `Фид подготовлен. Найдено товаров: ${prepared.total}. Настройте сопоставление.`,
                    'info'
                );

                console.log('[FEED URL] перед вызовом renderAnalysis', {
                    prepared,
                    renderAnalysisType: typeof window.supplierImporterRenderAnalysis
                });

                const format = String(prepared.format || 'yml').toLowerCase();

                const importContext = format === 'csv'
                    ? { type: 'csv' }
                    : {
                        type: 'yml',
                        info: info
                    };

                await window.supplierImporterRenderAnalysis(
                    prepared.analysis,
                    supplier,
                    importId,
                    importContext
                );

                console.log('[FEED URL] renderAnalysis завершена');

            } catch (error) {
                showFeedMessage(
                    info,
                    error.message || 'Ошибка при запуске фида.',
                    'error'
                );
            } finally {
                button.disabled = false;
            }
        });
    }

});


/**
 * DOM: Подробный журнал импорта
 *
 * Загружает все записи журнала выбранного импорта
 * и отображает их в модальном окне.
 */
document.addEventListener('DOMContentLoaded', function () {

    // Создаём окно один раз.
    const dialog = document.createElement('dialog');
    dialog.className = 'supplier-importer__logs-dialog';

    const header = document.createElement('div');
    header.className = 'supplier-importer__logs-header';

    const title = document.createElement('h2');
    title.textContent = 'Журнал импорта';

    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'button';
    closeButton.textContent = 'Закрыть';

    const content = document.createElement('div');
    content.className = 'supplier-importer__logs-content';

    const tabs = document.createElement('div');
    tabs.className = 'supplier-importer__logs-tabs';

    const infoTab = document.createElement('button');
    infoTab.type = 'button';
    infoTab.className = 'button supplier-importer__logs-tab';
    infoTab.textContent = 'INFO';

    const errorsTab = document.createElement('button');
    errorsTab.type = 'button';
    errorsTab.className = 'button supplier-importer__logs-tab';
    errorsTab.textContent = 'ERRORS';

    tabs.append(infoTab, errorsTab);

    header.append(title, closeButton);
    dialog.append(header, tabs, content);
    document.body.append(dialog);

    function closeDialog() {
        if (dialog.open) {
            dialog.close();
        }
    }

    closeButton.addEventListener('click', closeDialog);

    // Закрытие при клике на фон.
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) {
            closeDialog();
        }
    });

    let allLogs = [];
    let activeLogTab = 'ERRORS';

    function renderCurrentLogs() {
        const errors = allLogs.filter(function (log) {
            const level = String(log.level || 'INFO').toUpperCase();

            return [
                'ERROR',
                'CRITICAL',
                'ALERT',
                'EMERGENCY',
                'FATAL'
            ].includes(level);
        });

        const logs = activeLogTab === 'ERRORS'
            ? errors
            : allLogs.filter(function (log) {
                const level = String(log.level || 'INFO').toUpperCase();

                return ![
                    'ERROR',
                    'CRITICAL',
                    'ALERT',
                    'EMERGENCY',
                    'FATAL'
                ].includes(level);
            });

        infoTab.textContent = 'INFO (' + (allLogs.length - errors.length) + ')';
        errorsTab.textContent = 'ERRORS (' + errors.length + ')';

        infoTab.classList.toggle(
            'is-active',
            activeLogTab === 'INFO'
        );

        errorsTab.classList.toggle(
            'is-active',
            activeLogTab === 'ERRORS'
        );

        content.replaceChildren();

        if (!logs.length) {
            const empty = document.createElement('p');

            empty.textContent = activeLogTab === 'ERRORS'
                ? 'Ошибок нет.'
                : 'Записей INFO пока нет.';

            content.append(empty);
            return;
        }

        logs.forEach(function (log) {
            const item = document.createElement('article');
            item.className = 'supplier-importer__log-item';

            const meta = document.createElement('div');
            meta.className = 'supplier-importer__log-meta';

            const date = document.createElement('time');
            date.textContent = log.created_at || 'Дата не указана';

            const level = document.createElement('span');
            const safeLevel = String(log.level || 'INFO')
                .toUpperCase()
                .replace(/[^A-Z0-9_-]/g, '');

            level.className =
                'supplier-importer__log-level supplier-importer__log-level--'
                + safeLevel.toLowerCase();

            level.textContent = safeLevel || 'INFO';

            const message = document.createElement('div');
            message.className = 'supplier-importer__log-message';
            message.textContent = log.message || '';

            meta.append(date, level);
            item.append(meta, message);

            if (
                log.context
                && (
                    typeof log.context === 'object'
                    || String(log.context).trim() !== ''
                )
            ) {
                const details = document.createElement('details');
                details.className = 'supplier-importer__log-context';

                const summary = document.createElement('summary');
                summary.textContent = 'Контекст';

                const pre = document.createElement('pre');

                pre.textContent =
                    typeof log.context === 'object'
                        ? JSON.stringify(log.context, null, 2)
                        : String(log.context);

                details.append(summary, pre);
                item.append(details);
            }

            content.append(item);
        });
    }

    function renderLogs(logs) {
        allLogs = Array.isArray(logs) ? logs : [];

        // Если есть ошибки — сразу открываем вкладку ERRORS.
        const hasErrors = allLogs.some(function (log) {
            return [
                'ERROR',
                'CRITICAL',
                'ALERT',
                'EMERGENCY',
                'FATAL'
            ].includes(String(log.level || 'INFO').toUpperCase());
        });

        activeLogTab = hasErrors ? 'ERRORS' : 'INFO';

        renderCurrentLogs();
    }

    infoTab.addEventListener('click', function () {
        activeLogTab = 'INFO';
        renderCurrentLogs();
    });

    errorsTab.addEventListener('click', function () {
        activeLogTab = 'ERRORS';
        renderCurrentLogs();
    });

    async function loadLogs(importId, button) {
        const formData = new FormData();

        formData.append(
            'action',
            'supplier_importer_get_logs'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'import_id',
            importId
        );

        button.disabled = true;
        button.textContent = 'Загрузка...';

        title.textContent = 'Журнал импорта #' + importId;
        content.textContent = 'Загружаем записи...';

        if (!dialog.open) {
            dialog.showModal();
        }

        try {
            const response = await fetch(supplierImporter.ajaxUrl, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.data?.message
                    || 'Не удалось загрузить журнал импорта.'
                );
            }

            renderLogs(result.data.logs || []);

        } catch (error) {
            console.error('Ошибка загрузки журнала:', error);

            content.textContent = error.message;

        } finally {
            button.disabled = false;
            button.textContent = 'Подробности';
        }
    }

    // Делегирование: работает и для кнопок в динамически обновлённой таблице.
    document.addEventListener('click', function (event) {
        const button = event.target.closest(
            '.js-importer-show-logs'
        );

        if (!button) {
            return;
        }

        const importId = Number(button.dataset.importId);

        if (!importId || button.disabled) {
            return;
        }

        loadLogs(importId, button);
    });
});

/**
 * DOM: Отмена автоматического YML/XML-импорта
 */
document.addEventListener('DOMContentLoaded', function () {

    document.addEventListener('click', async function (event) {

        const button = event.target.closest(
            '.js-importer-cancel'
        );

        if (!button || button.disabled) {
            return;
        }

        const confirmed = window.confirm(
            'Отменить автоматический импорт?'
        );

        if (!confirmed) {
            return;
        }

        const importId = Number(button.dataset.importId);

        if (!importId) {
            return;
        }

        const originalText = button.textContent;

        button.disabled = true;
        button.textContent = 'Отменяем...';

        const formData = new FormData();

        formData.append(
            'action',
            'supplier_importer_cancel_import'
        );

        formData.append(
            'nonce',
            supplierImporter.nonce
        );

        formData.append(
            'import_id',
            importId
        );

        try {
            const response = await fetch(
                supplierImporter.ajaxUrl,
                {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin'
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.data?.message
                    || 'Не удалось отменить импорт.'
                );
            }

            const cell = button.closest('td');

            const status = cell?.querySelector(
                '.supplier-importer__status-label'
            );

            if (status) {
                status.textContent = 'Отменён';
            }

            button.remove();

        } catch (error) {

            console.error(
                'Ошибка отмены импорта:',
                error
            );

            button.disabled = false;
            button.textContent = originalText;

            window.alert(error.message);
        }
    });
});

document.addEventListener('DOMContentLoaded', function () {
    const mappings = document.querySelector('.supplier-importer');

    if (!mappings) {
        return;
    }

    mappings.addEventListener('click', function (event) {
        const button = event.target.closest(
            '.supplier-importer__mapping-toggle'
        );

        if (!button || !mappings.contains(button)) {
            return;
        }

        const panelId = button.getAttribute('aria-controls');
        const panel = panelId
            ? document.getElementById(panelId)
            : null;

        if (!panel) {
            return;
        }

        const isExpanded = button.getAttribute('aria-expanded') === 'true';

        button.setAttribute('aria-expanded', String(!isExpanded));
        button.classList.toggle('is-open', !isExpanded);
        panel.hidden = isExpanded;
    });
});