document.addEventListener('DOMContentLoaded', () => {
    // Проверка подключения.
    const connectionButton = document.querySelector('#donel-api-test-connection');
    const connectionResult = document.querySelector('#donel-api-connection-result');

    if (connectionButton && connectionResult) {
        connectionButton.addEventListener('click', async () => {
            connectionButton.disabled = true;
            connectionButton.textContent = 'Проверяем...';

            connectionResult.textContent = '';

            const formData = new FormData();

            formData.append('action', 'donel_api_test_connection');
            formData.append('nonce', DonelApiAdmin.nonce);

            try {
                const response = await fetch(DonelApiAdmin.ajaxUrl, {
                    method: 'POST',
                    body: formData,
                });

                const data = await response.json();

                connectionResult.textContent = data.data?.message
                    || 'Не удалось получить ответ от сервера.';

                connectionResult.className = data.success
                    ? 'notice notice-success'
                    : 'notice notice-error';

            } catch (error) {
                connectionResult.textContent = 'Ошибка соединения с сервером WordPress.';
                connectionResult.className = 'notice notice-error';
            } finally {
                connectionButton.disabled = false;
                connectionButton.textContent = 'Проверить подключение';
            }
        });
    }

    // Синхронизация одного товара.
    const syncButton = document.querySelector('#donel-api-sync-product');
    const syncResult = document.querySelector('#donel-api-sync-result');
    const skuInput = document.querySelector('#donel-api-product-sku');

    if (syncButton && syncResult && skuInput) {
        syncButton.addEventListener('click', async () => {
            const sku = skuInput.value.trim();

            syncResult.textContent = '';
            syncResult.className = '';

            if (!sku) {
                syncResult.textContent = 'Укажи артикул товара.';
                syncResult.className = 'notice notice-error';
                return;
            }

            syncButton.disabled = true;
            syncButton.textContent = 'Синхронизируем...';

            const formData = new FormData();

            formData.append('action', 'donel_api_sync_product');
            formData.append('nonce', DonelApiAdmin.nonce);
            formData.append('sku', sku);

            try {
                const response = await fetch(DonelApiAdmin.ajaxUrl, {
                    method: 'POST',
                    body: formData,
                });

                const data = await response.json();

                if (!data.success) {
                    syncResult.textContent = data.data?.message
                        || 'Не удалось синхронизировать товар.';

                    syncResult.className = 'notice notice-error';
                    return;
                }

                const message = data.data?.message
                    || 'Основные данные товара синхронизированы.';

                const brand = data.data?.brand;
                const attributes = data.data?.attributes;
                const categories = data.data?.categories;
                const images = data.data?.images;

                const messages = [message];

                if (brand?.message) {
                    messages.push(brand.message);
                }

                if (attributes?.message) {
                    messages.push(attributes.message);
                }

                if (categories?.message) {
                    messages.push(categories.message);
                }

                if (images?.message) {
                    messages.push(images.message);
                }

                const hasError =
                    brand?.success === false
                    || attributes?.success === false
                    || categories?.success === false
                    || images?.success === false;

                syncResult.textContent = messages.join(' ');
                syncResult.className = hasError
                    ? 'notice notice-warning'
                    : 'notice notice-success';

            } catch (error) {
                syncResult.textContent = 'Ошибка соединения с сервером WordPress.';
                syncResult.className = 'notice notice-error';
            } finally {
                syncButton.disabled = false;
                syncButton.textContent = 'Синхронизировать товар';
            }
        });
    }


    // Статистика и журнал импорта.
    const logContent = document.querySelector('#donel-api-log-content');
    const logTabs = document.querySelectorAll('[data-log-tab]');
    const logClearButton = document.querySelector('#donel-api-log-clear');
    const logResult = document.querySelector('#donel-api-log-result');

    if (logContent && logTabs.length) {
        let currentLogTab = 'overview';
        let currentLogPage = 1;

        const logTabTitles = {
            overview: 'История запусков',
            created: 'Созданные товары',
            updated: 'Обновлённые товары',
            errors: 'Ошибки импорта',
        };

        async function logRequest(action, params = {}) {
            const formData = new FormData();

            formData.append('action', action);
            formData.append('nonce', DonelApiAdmin.nonce);

            Object.entries(params).forEach(([key, value]) => {
                formData.append(key, value);
            });

            const response = await fetch(DonelApiAdmin.ajaxUrl, {
                method: 'POST',
                body: formData,
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.data?.message || 'Не удалось загрузить журнал.'
                );
            }

            return result.data;
        }

        function createLogElement(tag, text, className = '') {
            const element = document.createElement(tag);

            element.textContent = text ?? '';

            if (className) {
                element.className = className;
            }

            return element;
        }

        function formatLogDate(value) {
            if (!value) {
                return '—';
            }

            const date = new Date(String(value).replace(' ', 'T'));

            if (Number.isNaN(date.getTime())) {
                return value;
            }

            return date.toLocaleString('ru-RU');
        }

        function formatDuration(start, finish) {
            if (!start) {
                return '—';
            }

            const startDate = new Date(String(start).replace(' ', 'T'));
            const endDate = finish
                ? new Date(String(finish).replace(' ', 'T'))
                : null;

            if (Number.isNaN(startDate.getTime())) {
                return '—';
            }

            const seconds = Math.max(
                0,
                Math.floor(
                    ((endDate && !Number.isNaN(endDate.getTime())
                        ? endDate.getTime()
                        : Date.now()) - startDate.getTime()) / 1000
                )
            );

            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            const remainingSeconds = seconds % 60;

            if (hours) {
                return `${hours} ч ${minutes} мин`;
            }

            if (minutes) {
                return `${minutes} мин ${remainingSeconds} сек`;
            }

            return `${remainingSeconds} сек`;
        }

        function createLogTable(headers, rows) {
            const table = document.createElement('table');
            table.className = 'widefat striped';

            const thead = document.createElement('thead');
            const headerRow = document.createElement('tr');

            headers.forEach(header => {
                headerRow.appendChild(
                    createLogElement('th', header)
                );
            });

            thead.appendChild(headerRow);
            table.appendChild(thead);

            const tbody = document.createElement('tbody');

            if (!rows.length) {
                const row = document.createElement('tr');
                const cell = createLogElement(
                    'td',
                    'Записей пока нет.'
                );

                cell.colSpan = headers.length;
                row.appendChild(cell);
                tbody.appendChild(row);
            } else {
                rows.forEach(cells => {
                    const row = document.createElement('tr');

                    cells.forEach(value => {
                        row.appendChild(
                            createLogElement('td', value)
                        );
                    });

                    tbody.appendChild(row);
                });
            }

            table.appendChild(tbody);

            return table;
        }

        function renderOverview(items) {
            const headers = [
                'Дата запуска',
                'Источник',
                'Статус',
                'Длительность',
                'Всего',
                'Создано',
                'Обновлено',
                'Ошибки',
                'Частичные ошибки',
            ];

            const statusLabels = {
                running: 'Выполняется',
                collecting: 'Сбор товаров',
                importing: 'Импорт',
                completed: 'Завершён',
                stopped: 'Остановлен',
                error: 'Ошибка',
            };

            const sourceLabels = {
                manual: 'Вручную',
                cron: 'По расписанию',
            };

            const rows = items.map(item => [
                formatLogDate(item.started_at),
                sourceLabels[item.source] || item.source,
                statusLabels[item.status] || item.status,
                formatDuration(item.started_at, item.finished_at),
                item.total,
                item.created,
                item.updated,
                item.errors,
                item.partial,
            ]);

            logContent.appendChild(
                createLogTable(headers, rows)
            );
        }

        function renderEvents(items) {
            const headers = [
                'Дата',
                'Тип',
                'Артикул',
                'Название товара',
                'ID товара',
                'Сообщение',
            ];

            const eventLabels = {
                created: 'Создан',
                updated: 'Обновлён',
                error: 'Ошибка',
                partial_error: 'Частичная ошибка',
            };

            const rows = items.map(item => [
                formatLogDate(item.created_at),
                eventLabels[item.event_type] || item.event_type,
                item.sku,
                item.product_name,
                item.product_id || '—',
                item.message,
            ]);

            logContent.appendChild(
                createLogTable(headers, rows)
            );
        }

        function renderPagination(data) {
            if (data.totalPages <= 1) {
                return;
            }

            const pagination = document.createElement('div');
            pagination.className = 'donel-api-log__pagination';

            const info = createLogElement(
                'span',
                `Страница ${data.page} из ${data.totalPages}. Всего записей: ${data.total}`
            );

            const previousButton = createLogElement(
                'button',
                'Назад',
                'button'
            );

            previousButton.type = 'button';
            previousButton.disabled = data.page <= 1;

            previousButton.addEventListener('click', () => {
                loadLog(currentLogTab, data.page - 1);
            });

            const nextButton = createLogElement(
                'button',
                'Вперёд',
                'button'
            );

            nextButton.type = 'button';
            nextButton.disabled = data.page >= data.totalPages;

            nextButton.addEventListener('click', () => {
                loadLog(currentLogTab, data.page + 1);
            });

            pagination.append(
                previousButton,
                info,
                nextButton
            );

            logContent.appendChild(pagination);
        }

        function updateLogTabs() {
            logTabs.forEach(button => {
                const active = button.dataset.logTab === currentLogTab;

                button.classList.toggle('button-primary', active);
                button.setAttribute('aria-pressed', String(active));
            });
        }

        async function loadLog(tab = currentLogTab, page = 1) {
            currentLogTab = tab;
            currentLogPage = page;

            updateLogTabs();

            logContent.replaceChildren(
                createLogElement('p', 'Загрузка журнала...')
            );

            try {
                const data = await logRequest(
                    'donel_api_log_get',
                    {
                        tab,
                        page,
                    }
                );

                logContent.replaceChildren();

                logContent.appendChild(
                    createLogElement('h3', logTabTitles[tab])
                );

                if (tab === 'overview') {
                    renderOverview(data.items);
                } else {
                    renderEvents(data.items);
                    renderPagination(data);
                }
            } catch (error) {
                logContent.replaceChildren(
                    createLogElement(
                        'p',
                        error.message,
                        'notice notice-error'
                    )
                );
            }
        }

        logTabs.forEach(button => {
            button.addEventListener('click', () => {
                loadLog(button.dataset.logTab, 1);
            });
        });

        if (logClearButton && logResult) {
            logClearButton.addEventListener('click', async () => {
                if (!window.confirm(
                    'Удалить всю историю запусков и события импорта? Это действие нельзя отменить.'
                )) {
                    return;
                }

                logClearButton.disabled = true;
                logResult.textContent = 'Очищаем журнал...';

                try {
                    const data = await logRequest(
                        'donel_api_log_clear'
                    );

                    logResult.textContent = data.message;

                    await loadLog(currentLogTab, 1);
                } catch (error) {
                    logResult.textContent = error.message;
                } finally {
                    logClearButton.disabled = false;
                }
            });
        }

        loadLog();
    }


    // Массовый импорт.
    const importStartButton = document.querySelector('#donel-api-import-start');
    const importPauseButton = document.querySelector('#donel-api-import-pause');
    const importResumeButton = document.querySelector('#donel-api-import-resume');
    const importStopButton = document.querySelector('#donel-api-import-stop');
    const importStatusElement = document.querySelector('#donel-api-import-status');

    if (
        !importStartButton
        || !importPauseButton
        || !importResumeButton
        || !importStopButton
        || !importStatusElement
    ) {
        return;
    }

    let currentState = null;
    let workerRunning = false;

    const ACTIVE_STATUSES = ['collecting', 'importing'];
    const TERMINAL_STATUSES = ['completed', 'stopped', 'error'];

    function sleep(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    async function importRequest(action) {
        const formData = new FormData();

        formData.append('action', action);
        formData.append('nonce', DonelApiAdmin.nonce);

        const response = await fetch(DonelApiAdmin.ajaxUrl, {
            method: 'POST',
            body: formData,
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(
                data.data?.message || 'Ошибка выполнения запроса импорта.'
            );
        }

        return data.data;
    }

    function extractState(payload) {
        if (!payload || typeof payload !== 'object') {
            throw new Error('Сервер вернул некорректный статус импорта.');
        }

        // Поддерживаем как прямой ответ со state, так и вложенный.
        if (payload.state && typeof payload.state === 'object') {
            return payload.state;
        }

        if (payload.status && typeof payload.status === 'object') {
            return payload.status;
        }

        return payload;
    }

    function updateState(payload) {
        currentState = extractState(payload);
        renderStatus();

        return currentState;
    }



    function renderStatus() {
        if (!currentState) {
            return;
        }

        const state = currentState;
        const stats = state.stats || {};
        const status = state.status || 'unknown';

        const statusLabels = {
            idle: 'Не запущен',
            collecting: 'Сбор товаров',
            importing: 'Импорт товаров',
            paused: 'Приостановлен',
            completed: 'Завершён',
            stopped: 'Остановлен',
            error: 'Ошибка',
        };

        const lines = [
            `Статус: ${statusLabels[status] || status}`,
            `Создано товаров: ${stats.created || 0}`,
            `Обновлено товаров: ${stats.updated || 0}`,
            `Ошибок: ${stats.errors || 0}`,
            `Частичных ошибок: ${stats.partial || 0}`,
        ];

        if (status === 'collecting') {
            lines.push(
                `Сбор структуры брендов: ${state.brand_index || 0} из ${(state.brands || []).length}`
            );
        }

        if (
            status === 'importing'
            || status === 'paused' && state.phase === 'importing'
            || status === 'completed' && state.total > 0
        ) {
            lines.push(
                `Обработка товаров: ${state.position || 0} из ${state.total || 0}`
            );
        }

        if (Array.isArray(state.errors) && state.errors.length) {
            lines.push(`Записей об ошибках: ${state.errors.length}`);
        }

        if (Array.isArray(state.partial_errors) && state.partial_errors.length) {
            lines.push(`Записей о частичных ошибках: ${state.partial_errors.length}`);
        }

        importStatusElement.replaceChildren();

        lines.forEach(line => {
            const item = document.createElement('div');
            item.className = 'donel-api-import-status__item';
            item.textContent = line;

            importStatusElement.appendChild(item);
        });

        importStatusElement.className = 'notice';

        if (status === 'completed') {
            importStatusElement.classList.add('notice-success');
        } else if (status === 'error') {
            importStatusElement.classList.add('notice-error');
        } else if (status === 'paused' || status === 'stopped') {
            importStatusElement.classList.add('notice-warning');
        } else {
            importStatusElement.classList.add('notice-info');
        }

        updateButtons();
    }



    function updateButtons() {
        const status = currentState?.status || 'idle';
        const active = ACTIVE_STATUSES.includes(status);
        const paused = status === 'paused';

        importStartButton.disabled = active || paused || workerRunning;
        importPauseButton.disabled = !active;
        importResumeButton.disabled = !paused;
        importStopButton.disabled = !active && !paused;
    }

    function showImportError(error) {
        importStatusElement.textContent = error.message
            || 'Не удалось выполнить импорт.';

        importStatusElement.className = 'notice notice-error';
    }

    // Обработка очереди. Одновременно выполняется только один process-запрос.
    async function runWorker() {
        if (workerRunning) {
            return;
        }

        workerRunning = true;
        updateButtons();

        try {
            while (true) {
                const status = currentState?.status;

                if (!ACTIVE_STATUSES.includes(status)) {
                    break;
                }

                const payload = await importRequest('donel_api_import_process');
                const state = updateState(payload);

                if (state.busy) {
                    await sleep(1200);
                    continue;
                }

                if (!ACTIVE_STATUSES.includes(state.status)) {
                    break;
                }

                await sleep(300);
            }
        } catch (error) {
            showImportError(error);
        } finally {
            workerRunning = false;
            updateButtons();
        }
    }

    // Запуск нового импорта.
    importStartButton.addEventListener('click', async () => {
        importStartButton.disabled = true;

        try {
            const payload = await importRequest('donel_api_import_start');
            const state = updateState(payload);

            if (ACTIVE_STATUSES.includes(state.status)) {
                runWorker();
            }
        } catch (error) {
            showImportError(error);
        } finally {
            updateButtons();
        }
    });

    // Пауза. Текущий шаг завершится на стороне PHP.
    importPauseButton.addEventListener('click', async () => {
        importPauseButton.disabled = true;

        try {
            const payload = await importRequest('donel_api_import_pause');
            updateState(payload);
        } catch (error) {
            showImportError(error);
        } finally {
            updateButtons();
        }
    });

    // Продолжение с сохранённой позиции.
    importResumeButton.addEventListener('click', async () => {
        importResumeButton.disabled = true;

        try {
            const payload = await importRequest('donel_api_import_resume');
            const state = updateState(payload);

            if (ACTIVE_STATUSES.includes(state.status)) {
                runWorker();
            }
        } catch (error) {
            showImportError(error);
        } finally {
            updateButtons();
        }
    });


    // Остановка импорта.
    importStopButton.addEventListener('click', async () => {
        importStopButton.disabled = true;

        try {
            const payload = await importRequest('donel_api_import_stop');
            let state = updateState(payload);

            if (state.status === 'paused') {
                // Дожидаемся завершения уже выполняющегося запроса.
                while (workerRunning) {
                    await sleep(100);
                }

                // Применяем команду остановки из состояния паузы.
                const processPayload = await importRequest('donel_api_import_process');
                state = updateState(processPayload);
            } else if (
                ACTIVE_STATUSES.includes(state.status)
                && !workerRunning
            ) {
                // Если worker не запущен, запускаем обработку команды.
                runWorker();
            }
        } catch (error) {
            showImportError(error);
        } finally {
            updateButtons();
        }
    });


    // Восстановление состояния после перезагрузки страницы.
    async function restoreImportState() {
        try {
            const payload = await importRequest('donel_api_import_status');
            const state = updateState(payload);

            if (ACTIVE_STATUSES.includes(state.status)) {
                runWorker();
            }
        } catch (error) {
            showImportError(error);
        }
    }

    restoreImportState();

    // Настройка автоматического импорта.
    const scheduleSelect = document.querySelector('#donel-api-import-schedule');
    const scheduleSaveButton = document.querySelector('#donel-api-import-schedule-save');
    const scheduleDisableButton = document.querySelector('#donel-api-import-schedule-disable');
    const scheduleResult = document.querySelector('#donel-api-import-schedule-result');

    async function sendScheduleRequest(action, schedule = '') {
        const scheduleTime = document.querySelector('#donel-api-import-time');
        const formData = new FormData();

        formData.append('action', action);
        formData.append('nonce', DonelApiAdmin.nonce);

        if (schedule) {
            formData.append('schedule', schedule);
            formData.append(
                'time',
                scheduleTime ? scheduleTime.value : '03:00'
            );
        }

        scheduleResult.textContent = 'Выполняем запрос...';

        try {
            const response = await fetch(DonelApiAdmin.ajaxUrl, {
                method: 'POST',
                body: formData,
            });

            const result = await response.json();

            if (!result.success) {
                throw new Error(
                    result.data?.message || 'Не удалось выполнить запрос.'
                );
            }

            scheduleResult.textContent = result.data.message;

            window.location.reload();
        } catch (error) {
            scheduleResult.textContent = error.message;
        }
    }

    if (
        scheduleSelect &&
        scheduleSaveButton &&
        scheduleDisableButton &&
        scheduleResult
    ) {
        scheduleSaveButton.addEventListener('click', () => {
            sendScheduleRequest(
                'donel_api_schedule_import',
                scheduleSelect.value
            );
        });

        scheduleDisableButton.addEventListener('click', () => {
            sendScheduleRequest('donel_api_unschedule_import');
        });
    }
});
