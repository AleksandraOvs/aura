
document.addEventListener('DOMContentLoaded', () => {
    const builder = document.querySelector('.pwqb-builder');

    if (!builder) {
        return;
    }

    // Переключение вкладок конструктора.
    const tabs = builder.querySelectorAll('[data-pwqb-tab]');
    const panels = builder.querySelectorAll('[data-pwqb-panel]');

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const target = tab.dataset.pwqbTab;

            tabs.forEach((item) => {
                const isActive = item === tab;

                item.classList.toggle('is-active', isActive);
                item.setAttribute('aria-selected', String(isActive));
            });

            panels.forEach((panel) => {
                panel.hidden = panel.dataset.pwqbPanel !== target;
            });

            if (target === 'scheme') {
                requestAnimationFrame(() => {
                    renderScheme();
                });
            }
        });
    });

    const questionsContainer = builder.querySelector('[data-pwqb-questions]');

    if (!questionsContainer) {
        return;
    }

    questionsContainer.addEventListener('click', (event) => {
        const header = event.target.closest('.pwqb-question__header');

        if (!header || event.target.closest('.pwqb-question__actions')) {
            return;
        }

        const question = header.closest('[data-pwqb-question]');

        if (question) {
            question.classList.toggle('is-collapsed');
        }
    });

    const emptyMessage = builder.querySelector('[data-pwqb-empty]');

    const questionTemplate = document.getElementById('tmpl-pwqb-question');
    const answerTemplate = document.getElementById('tmpl-pwqb-answer');

    const attributeRuleTemplate = document.getElementById('tmpl-pwqb-attribute-rule');

    if (!questionsContainer || !questionTemplate || !answerTemplate || !attributeRuleTemplate) {
        return;
    }

    const builderForm = builder.closest('form');

    if (builderForm) {
        builderForm.addEventListener('submit', () => {
            const formData = new FormData(builderForm);

            console.log('PWQB: поля критериев перед отправкой');

            for (const [name, value] of formData.entries()) {
                if (name.includes('[attributes]')) {
                    console.log(name, value);
                }
            }
        });
    }

    /**
 * Ручной выбор товаров для результата квиза.
 */
    const initPriorityProducts = () => {
        const container = builder.querySelector('[data-pwqb-priority-products]');

        if (!container) {
            return;
        }

        const search = container.querySelector('[data-pwqb-product-search]');
        const results = container.querySelector('[data-pwqb-product-search-results]');
        const selectedList = container.querySelector('[data-pwqb-priority-products-list]');

        if (!search || !results || !selectedList) {
            return;
        }

        let searchTimeout = null;
        let requestNumber = 0;

        /**
         * Получение уже выбранных ID.
         */
        const getSelectedIds = () => {
            return new Set(
                [...selectedList.querySelectorAll('[data-pwqb-priority-product] input')]
                    .map((input) => Number(input.value))
            );
        };

        /**
         * Добавление товара в выбранные.
         */
        const addProduct = (product) => {
            const selectedIds = getSelectedIds();

            if (selectedIds.has(Number(product.id))) {
                return;
            }

            if (selectedIds.size >= 10) {
                results.replaceChildren();

                const limitMessage = document.createElement('div');
                limitMessage.className = 'pwqb-priority-products__empty';
                limitMessage.textContent = 'Можно выбрать не более 10 товаров.';

                results.append(limitMessage);
                results.hidden = false;

                return;
            }

            const item = document.createElement('div');
            item.className = 'pwqb-priority-product';
            item.dataset.pwqbPriorityProduct = '';

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'pwqb_settings[priority_products][]';
            hidden.value = product.id;

            const imageWrapper = document.createElement('span');
            imageWrapper.className = 'pwqb-priority-product__image';

            if (product.image) {
                const image = document.createElement('img');
                image.src = product.image;
                image.alt = '';
                image.loading = 'lazy';

                imageWrapper.append(image);
            }

            const name = document.createElement('span');
            name.className = 'pwqb-priority-product__name';
            name.textContent = product.name;

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'button-link-delete';
            remove.textContent = 'Удалить';
            remove.dataset.pwqbRemovePriorityProduct = '';
            remove.setAttribute('aria-label', 'Удалить товар');

            item.append(hidden, imageWrapper, name, remove);

            selectedList.append(item);
        };

        /**
         * Вывод результатов поиска.
         */
        const renderResults = (products) => {
            results.replaceChildren();

            const selectedIds = getSelectedIds();

            const availableProducts = products.filter((product) => {
                return !selectedIds.has(Number(product.id));
            });

            if (!availableProducts.length) {
                const empty = document.createElement('div');
                empty.className = 'pwqb-priority-products__empty';
                empty.textContent = 'Товары не найдены';

                results.append(empty);
                results.hidden = false;

                return;
            }

            availableProducts.forEach((product) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'pwqb-priority-products__result';

                if (product.image) {
                    const image = document.createElement('img');
                    image.src = product.image;
                    image.alt = '';
                    image.loading = 'lazy';

                    button.append(image);
                }

                const name = document.createElement('span');
                name.textContent = product.name;

                button.append(name);

                button.addEventListener('click', () => {
                    addProduct(product);

                    search.value = '';
                    results.replaceChildren();
                    results.hidden = true;
                    search.focus();
                });

                results.append(button);
            });

            results.hidden = false;
        };

        /**
         * AJAX-поиск.
         */
        const searchProducts = async (term, currentRequest) => {
            const formData = new FormData();

            formData.append('action', 'pwqb_search_products');
            formData.append('nonce', pwqbBuilderData.searchNonce);
            formData.append('quiz_id', builderForm?.querySelector('#post_ID')?.value || '');
            formData.append('search', term);

            try {
                const response = await fetch(pwqbBuilderData.ajaxUrl, {
                    method: 'POST',
                    body: formData,
                });

                const data = await response.json();

                // Игнорируем устаревшие ответы поиска.
                if (currentRequest !== requestNumber) {
                    return;
                }

                if (!data.success) {
                    console.error('PWQB: Ошибка поиска товаров.', data.data);
                    return;
                }

                renderResults(data.data.products || []);

            } catch (error) {
                if (currentRequest !== requestNumber) {
                    return;
                }

                console.error('PWQB: Не удалось выполнить поиск товаров.', error);
            }
        };

        /**
         * Обработка ввода поискового запроса.
         */
        search.addEventListener('input', () => {
            clearTimeout(searchTimeout);

            const term = search.value.trim();
            const currentRequest = ++requestNumber;

            results.replaceChildren();

            if (term.length < 2) {
                results.hidden = true;
                return;
            }

            const loading = document.createElement('div');
            loading.className = 'pwqb-priority-products__empty';
            loading.textContent = 'Поиск...';

            results.append(loading);
            results.hidden = false;

            searchTimeout = setTimeout(() => {
                searchProducts(term, currentRequest);
            }, 300);
        });

        /**
         * Удаление выбранного товара.
         */
        selectedList.addEventListener('click', (event) => {
            const button = event.target.closest('[data-pwqb-remove-priority-product]');

            if (!button) {
                return;
            }

            button.closest('[data-pwqb-priority-product]').remove();
        });

        /**
         * Закрытие результатов при клике за пределами блока.
         */
        document.addEventListener('click', (event) => {
            if (!container.contains(event.target)) {
                results.hidden = true;
            }
        });
    };

    initPriorityProducts();

    const createId = (prefix) => {
        return prefix + '_' + Math.random().toString(36).slice(2, 10);
    };

    /**
     * Создание HTML из шаблона.
     */
    const createElementFromTemplate = (template) => {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = template.innerHTML.trim();

        return wrapper.firstElementChild;
    };

    /**
     * Установка имени полей.
     */
    const setFieldNames = (container, prefix) => {
        container.querySelectorAll('[data-field]').forEach((field) => {
            const key = field.dataset.field;

            if (key === 'id') {
                return;
            }

            field.name = `${prefix}[${key}]`;
        });
    };

    /**
 * Обновление заголовка вопроса.
 */
    const updateQuestionHeader = (question, questionIndex) => {
        const titleInput = question.querySelector('[data-field="title"]');
        const titleElement = question.querySelector('[data-pwqb-question-title]');
        const numberElement = question.querySelector('.pwqb-question__number');

        const title = titleInput?.value.trim() || '';

        if (numberElement) {
            numberElement.textContent = `Вопрос ${questionIndex + 1}`;
        }

        if (titleElement) {
            titleElement.textContent = title || 'Новый вопрос';
        }
    };

    /**
     * Обновление количества ответов.
     */
    const updateAnswerCount = (question) => {
        const countElement = question.querySelector('[data-pwqb-answer-count]');
        const answersContainer = question.querySelector('[data-pwqb-answers]');

        if (!countElement || !answersContainer) {
            return;
        }

        const count = answersContainer.querySelectorAll('[data-pwqb-answer]').length;

        const forms = ['ответ', 'ответа', 'ответов'];
        const mod10 = count % 10;
        const mod100 = count % 100;

        let form = forms[2];

        if (mod10 === 1 && mod100 !== 11) {
            form = forms[0];
        } else if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
            form = forms[1];
        }

        countElement.textContent = `${count} ${form}`;
    };

    /**
 * Перенумерация вопросов и ответов.
 */
    const reindex = () => {
        const questions = [...questionsContainer.querySelectorAll('[data-pwqb-question]')];

        questions.forEach((question, questionIndex) => {
            updateQuestionHeader(question, questionIndex);
            updateAnswerCount(question);

            const questionPrefix = `pwqb_settings[questions][${questionIndex}]`;

            const questionId = question.querySelector('[data-field="id"]');
            questionId.name = `${questionPrefix}[id]`;

            const questionBody = question.querySelector('.pwqb-question__body');

            // Назначаем имена полям вопроса.
            questionBody.querySelectorAll(':scope > p [data-field]').forEach((field) => {
                field.name = `${questionPrefix}[${field.dataset.field}]`;
            });

            // Отдельно назначаем имя изображению вопроса.
            const questionImage = questionBody.querySelector(
                ':scope > [data-pwqb-image] [data-field="image_id"]'
            );

            if (questionImage) {
                questionImage.name = `${questionPrefix}[image_id]`;
            }

            const answersContainer = question.querySelector('[data-pwqb-answers]');

            [...answersContainer.querySelectorAll('[data-pwqb-answer]')].forEach((answer, answerIndex) => {
                const answerPrefix = `${questionPrefix}[answers][${answerIndex}]`;

                answer.querySelectorAll('[data-field]').forEach((field) => {
                    field.name = `${answerPrefix}[${field.dataset.field}]`;
                });

                const categoriesSelect = answer.querySelector('[data-field="categories"]');

                if (categoriesSelect) {
                    categoriesSelect.name = `${answerPrefix}[categories][]`;
                }

                // Назначаем имена полям критериев подбора.
                answer.querySelectorAll('[data-pwqb-criterion]').forEach((criterion, criterionIndex) => {
                    const criterionPrefix = `${answerPrefix}[attributes][${criterionIndex}]`;

                    const attributeInput = criterion.querySelector(
                        '[data-pwqb-criterion-attribute]'
                    );

                    if (attributeInput) {
                        attributeInput.name = `${criterionPrefix}[attribute]`;
                    }

                    criterion.querySelectorAll('[data-pwqb-criterion-value]').forEach((input) => {
                        input.name = `${criterionPrefix}[values][]`;
                    });
                });
            });
        });

        if (emptyMessage) {
            emptyMessage.hidden = questions.length > 0;
        }

        updateQuestionSelects();
        renderScheme();

        console.log('PWQB: критерии подбора', [...questionsContainer.querySelectorAll('[data-pwqb-answer]')].map((answer, answerIndex) => ({
            answerIndex,
            criteria: [...answer.querySelectorAll('[data-pwqb-criterion]')].map((criterion) => ({
                attribute: criterion.querySelector('[data-pwqb-criterion-attribute]')?.value,
                values: [...criterion.querySelectorAll('[data-pwqb-criterion-value]')].map((input) => input.value)
            }))
        })));
    };

    /**
  * Обновление списков переходов между вопросами.
  * Разрешаем переход только к последующим вопросам.
  */
    const updateQuestionSelects = () => {
        const questions = [...questionsContainer.querySelectorAll('[data-pwqb-question]')];

        questions.forEach((question, questionIndex) => {
            question.querySelectorAll('[data-field="next_question"]').forEach((select) => {
                const selectedValue = select.dataset.initialValue ?? select.value;

                delete select.dataset.initialValue;

                select.replaceChildren();

                const defaultOption = document.createElement('option');
                defaultOption.value = '';
                defaultOption.textContent = 'Следующий по порядку';

                select.append(defaultOption);

                const resultOption = document.createElement('option');
                resultOption.value = 'result';
                resultOption.textContent = 'Завершить квиз — показать результат';

                select.append(resultOption);

                // Добавляем только вопросы, расположенные ниже текущего.
                questions.forEach((targetQuestion, targetIndex) => {
                    if (targetIndex <= questionIndex) {
                        return;
                    }

                    const targetId = targetQuestion.querySelector('[data-field="id"]').value;

                    const option = document.createElement('option');
                    option.value = targetId;
                    option.textContent =
                        targetQuestion.querySelector('[data-field="title"]').value ||
                        `Вопрос ${targetIndex + 1}`;

                    select.append(option);
                });

                // Восстанавливаем выбор, если он всё ещё допустим.
                const hasSelectedOption = [...select.options].some(
                    (option) => option.value === selectedValue
                );

                select.value = hasSelectedOption ? selectedValue : '';
            });
        });
    };

    /**
 * Получение данных для схемы квиза.
 */
    const getSchemeData = () => {
        return [...questionsContainer.querySelectorAll('[data-pwqb-question]')].map((question, index) => {
            const id = question.querySelector('[data-field="id"]')?.value || '';

            const title = question.querySelector('[data-field="title"]')?.value.trim()
                || `Вопрос ${index + 1}`;

            const answers = [...question.querySelectorAll('[data-pwqb-answer]')].map((answer) => {
                return {
                    id: answer.querySelector('[data-field="id"]')?.value || '',
                    title: answer.querySelector('[data-field="title"]')?.value.trim() || 'Без названия',
                    nextQuestion: answer.querySelector('[data-field="next_question"]')?.value || ''
                };
            });

            return {
                id,
                title,
                index,
                answers
            };
        });
    };

    /**
 * Отображение карточек вопросов на схеме.
 */
    const renderScheme = () => {
        const canvas = builder.querySelector('[data-pwqb-scheme-canvas]');

        if (!canvas) {
            return;
        }

        const questions = getSchemeData();

        canvas.replaceChildren();

        if (!questions.length) {
            const empty = document.createElement('p');
            empty.className = 'description';
            empty.textContent = 'Добавьте вопросы, чтобы построить схему квиза.';

            canvas.append(empty);
            return;
        }

        const list = document.createElement('div');
        list.className = 'pwqb-scheme__questions';

        questions.forEach((question) => {
            const card = document.createElement('article');
            card.className = 'pwqb-scheme__question';
            card.dataset.questionId = question.id;

            const title = document.createElement('strong');
            title.className = 'pwqb-scheme__question-title';

            const number = document.createElement('span');
            number.className = 'pwqb-scheme__question-number';
            number.textContent = question.index + 1;

            const titleText = document.createElement('span');
            titleText.textContent = question.title;

            title.append(number, titleText);

            const answers = document.createElement('div');
            answers.className = 'pwqb-scheme__answers';

            question.answers.forEach((answer) => {
                const item = document.createElement('div');
                item.className = 'pwqb-scheme__answer';
                item.dataset.answerId = answer.id;

                const answerTitle = document.createElement('span');
                answerTitle.className = 'pwqb-scheme__answer-title';
                answerTitle.textContent = answer.title;

                const transition = document.createElement('select');
                transition.className = 'pwqb-scheme__transition';

                const status = document.createElement('span');
                status.className = 'pwqb-scheme__status';

                const resultOption = document.createElement('option');
                resultOption.value = '';
                resultOption.textContent = 'Показать результат';

                transition.append(resultOption);

                const explicitResultOption = document.createElement('option');
                explicitResultOption.value = 'result';
                explicitResultOption.textContent = 'Завершить квиз';

                transition.append(explicitResultOption);

                questions.forEach((target) => {
                    if (target.index <= question.index) {
                        return;
                    }

                    const option = document.createElement('option');
                    option.value = target.id;
                    option.textContent = target.title;

                    transition.append(option);
                });

                transition.value = answer.nextQuestion;

                const updateStatus = () => {
                    status.classList.remove('is-result', 'is-finish');

                    if (transition.value === '') {
                        status.textContent = 'Результат';
                        status.classList.add('is-result');
                    } else if (transition.value === 'result') {
                        status.textContent = 'Завершение';
                        status.classList.add('is-finish');
                    } else {
                        status.textContent = '';
                    }

                    status.hidden = !status.textContent;
                };

                updateStatus();

                transition.addEventListener('change', () => {
                    const questionElement = [...questionsContainer.querySelectorAll('[data-pwqb-question]')]
                        .find((element) => {
                            return element.querySelector('[data-field="id"]')?.value === question.id;
                        });
                    const answerElement = [...(questionElement?.querySelectorAll('[data-pwqb-answer]') || [])]
                        .find((element) => {
                            return element.querySelector('[data-field="id"]')?.value === answer.id;
                        });

                    const originalSelect = answerElement?.querySelector(
                        '[data-field="next_question"]'
                    );

                    if (!originalSelect) {
                        return;
                    }

                    originalSelect.value = transition.value;

                    updateStatus();

                    item.dataset.targetQuestion = transition.value;

                    requestAnimationFrame(() => {
                        drawSchemeConnections();
                    });
                });

                item.append(answerTitle, transition, status);

                item.addEventListener('mouseenter', () => {
                    const connection = canvas.querySelector(
                        `.pwqb-scheme__connection[data-answer-id="${answer.id}"]`
                    );

                    const target = canvas.querySelector(
                        `.pwqb-scheme__question[data-question-id="${item.dataset.targetQuestion}"]`
                    );

                    connection?.classList.add('is-highlighted');
                    target?.classList.add('is-highlighted');
                });

                item.addEventListener('mouseleave', () => {
                    const connection = canvas.querySelector(
                        `.pwqb-scheme__connection[data-answer-id="${answer.id}"]`
                    );

                    const target = canvas.querySelector(
                        `.pwqb-scheme__question[data-question-id="${item.dataset.targetQuestion}"]`
                    );

                    connection?.classList.remove('is-highlighted');
                    target?.classList.remove('is-highlighted');
                });

                answers.append(item);
            });

            card.append(title, answers);
            list.append(card);
        });

        const connections = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'svg'
        );

        connections.classList.add('pwqb-scheme__connections');
        connections.setAttribute('aria-hidden', 'true');

        canvas.append(connections, list);

        requestAnimationFrame(() => {
            drawSchemeConnections();
        });
    };

    /**
 * Построение соединительных линий между ответами и вопросами.
 */
    const drawSchemeConnections = () => {
        const canvas = builder.querySelector('[data-pwqb-scheme-canvas]');
        const svg = canvas?.querySelector('.pwqb-scheme__connections');

        if (!canvas || !svg) {
            return;
        }

        const canvasRect = canvas.getBoundingClientRect();

        svg.replaceChildren();

        const defs = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'defs'
        );

        const marker = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'marker'
        );

        marker.setAttribute('id', 'pwqb-scheme-arrow');
        marker.setAttribute('viewBox', '0 0 10 10');
        marker.setAttribute('refX', '9');
        marker.setAttribute('refY', '5');
        marker.setAttribute('markerWidth', '6');
        marker.setAttribute('markerHeight', '6');
        marker.setAttribute('orient', 'auto-start-reverse');

        const arrow = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'path'
        );

        arrow.setAttribute('d', 'M 0 0 L 10 5 L 0 10 z');
        arrow.setAttribute('fill', 'context-stroke');

        marker.append(arrow);
        defs.append(marker);
        svg.append(defs);

        const svgWidth = canvas.scrollWidth;
        const svgHeight = canvas.scrollHeight;

        svg.setAttribute('width', svgWidth);
        svg.setAttribute('height', svgHeight);
        svg.setAttribute('viewBox', `0 0 ${svgWidth} ${svgHeight}`);

        svg.style.width = `${svgWidth}px`;
        svg.style.height = `${svgHeight}px`;

        const questions = getSchemeData();

        questions.forEach((question) => {
            question.answers.forEach((answer) => {
                if (!answer.nextQuestion || answer.nextQuestion === 'result') {
                    return;
                }

                const answerElement = canvas.querySelector(
                    `[data-answer-id="${answer.id}"]`
                );

                const targetElement = canvas.querySelector(
                    `[data-question-id="${answer.nextQuestion}"]`
                );


                if (!answerElement || !targetElement) {
                    return;
                }

                const sourceRect = answerElement.getBoundingClientRect();
                const targetRect = targetElement.getBoundingClientRect();

                const isBelow = targetRect.top > sourceRect.top + sourceRect.height;

                let startX;
                let startY;
                let endX;
                let endY;
                let pathData;

                if (isBelow) {
                    // Переход к вопросу в следующей строке.
                    startX = sourceRect.left + sourceRect.width / 2 - canvasRect.left + canvas.scrollLeft;
                    startY = sourceRect.bottom - canvasRect.top + canvas.scrollTop;

                    endX = targetRect.left + targetRect.width / 2 - canvasRect.left + canvas.scrollLeft;
                    endY = targetRect.top - canvasRect.top + canvas.scrollTop;

                    const middleY = startY + (endY - startY) / 2;

                    pathData = `M ${startX} ${startY} C ${startX} ${middleY}, ${endX} ${middleY}, ${endX} ${endY}`;
                } else {
                    // Переход к вопросу в той же строке.
                    startX = sourceRect.right - canvasRect.left + canvas.scrollLeft;
                    startY = sourceRect.top + sourceRect.height / 2 - canvasRect.top + canvas.scrollTop;

                    endX = targetRect.left - canvasRect.left + canvas.scrollLeft;
                    endY = targetRect.top + targetRect.height / 2 - canvasRect.top + canvas.scrollTop;

                    const middleX = startX + (endX - startX) / 2;

                    pathData = `M ${startX} ${startY} C ${middleX} ${startY}, ${middleX} ${endY}, ${endX} ${endY}`;
                }

                const path = document.createElementNS(
                    'http://www.w3.org/2000/svg',
                    'path'
                );

                path.setAttribute('d', pathData);

                path.setAttribute('fill', 'none');
                path.classList.add('pwqb-scheme__connection');
                path.setAttribute('stroke-width', '2');

                path.setAttribute(
                    'marker-end',
                    'url(#pwqb-scheme-arrow)'
                );

                path.dataset.answerId = answer.id;
                path.dataset.targetQuestion = answer.nextQuestion;

                svg.append(path);

            });
        });
    };

    /**
     * Добавление вопроса.
     */
    const addQuestion = () => {
        const question = createElementFromTemplate(questionTemplate);

        question.querySelector('[data-field="id"]').value = createId('q');

        questionsContainer.append(question);

        reindex();

        addAnswer(question);
    };

    /**
   * Добавление ответа.
   */
    const addAnswer = (question) => {
        const answersContainer = question.querySelector('[data-pwqb-answers]');

        if (!answersContainer) {
            return;
        }

        const answer = createElementFromTemplate(answerTemplate);

        answer.querySelector('[data-field="id"]').value = createId('a');



        const categoriesSelect = answer.querySelector('[data-field="categories"]');
        const categories = Array.isArray(window.pwqbBuilderData?.categories)
            ? window.pwqbBuilderData.categories
            : [];

        categories.forEach((category) => {
            const option = document.createElement('option');

            option.value = category.id;
            option.textContent = category.name;

            categoriesSelect.append(option);
        });

        answersContainer.append(answer);

        reindex();
    };



    const createSearchSelect = (container, items, placeholder, multiple = false) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'pwqb-search-select';

        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'widefat';
        search.placeholder = placeholder;
        search.autocomplete = 'off';

        const selectedList = document.createElement('div');
        selectedList.className = 'pwqb-search-select__selected';

        const list = document.createElement('div');
        list.className = 'pwqb-search-select__list';
        list.hidden = true;

        const selected = new Set();

        const closeList = () => {
            list.hidden = true;
            wrapper.classList.remove('is-open');
        };

        const openList = () => {
            list.hidden = false;
            wrapper.classList.add('is-open');
            renderItems();
        };

        const renderSelected = () => {
            selectedList.replaceChildren();

            selected.forEach((value) => {
                const item = items.find((item) => item.value === value);

                if (!item) {
                    return;
                }

                const tag = document.createElement('span');
                tag.className = 'pwqb-search-select__tag';

                const text = document.createElement('span');
                text.textContent = item.name;

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = '×';
                remove.setAttribute('aria-label', 'Удалить ' + item.name);

                remove.addEventListener('click', () => {
                    selected.delete(value);
                    renderSelected();
                    renderItems();

                    wrapper.dispatchEvent(
                        new CustomEvent('pwqb:change', { bubbles: true })
                    );
                });

                tag.append(text, remove);
                selectedList.append(tag);
            });
        };

        const renderItems = () => {
            const query = search.value.trim().toLowerCase();

            list.replaceChildren();

            const filtered = items.filter((item) => {
                return item.name.toLowerCase().includes(query);
            });

            if (!filtered.length) {
                const empty = document.createElement('p');
                empty.textContent = 'Ничего не найдено';
                list.append(empty);
                return;
            }

            filtered.forEach((item) => {
                const label = document.createElement('label');
                label.className = 'pwqb-search-select__item';

                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.checked = selected.has(item.value);

                const text = document.createElement('span');
                text.textContent = item.name;

                checkbox.addEventListener('change', () => {
                    if (!multiple) {
                        selected.clear();
                    }

                    if (checkbox.checked) {
                        selected.add(item.value);
                    } else {
                        selected.delete(item.value);
                    }

                    renderSelected();
                    renderItems();

                    wrapper.dispatchEvent(
                        new CustomEvent('pwqb:change', { bubbles: true })
                    );

                    // Закрываем список после выбора.
                    search.value = '';
                    openList();
                });

                label.append(checkbox, text);
                list.append(label);
            });
        };

        search.addEventListener('focus', openList);

        search.addEventListener('input', () => {
            openList();
            renderItems();
        });

        // Закрываем список при клике за пределами поля.
        document.addEventListener('click', (event) => {
            if (!wrapper.contains(event.target)) {
                closeList();
            }
        });

        wrapper.append(search, selectedList, list);
        container.append(wrapper);

        renderItems();

        return {
            getSelected: () => [...selected],

            setSelected: (values) => {
                selected.clear();
                values.forEach((value) => selected.add(value));
                renderSelected();
                renderItems();
            },

            clear: () => {
                selected.clear();
                search.value = '';
                renderSelected();
                renderItems();
                closeList();
            }
        };
    };

    /**
 * Добавление готового критерия подбора.
 */
    const addAttributeRule = (answer) => {
        const rulesContainer = answer.querySelector('[data-pwqb-attribute-rules]');

        if (!rulesContainer) {
            return;
        }

        // Не открываем второй редактор, пока не закрыт первый.
        if (rulesContainer.querySelector('.pwqb-attribute-editor')) {
            return;
        }

        const attributes = Array.isArray(window.pwqbBuilderData?.attributes)
            ? window.pwqbBuilderData.attributes
            : [];

        // Исключаем атрибуты, которые уже добавлены к этому ответу.
        const usedTaxonomies = [
            ...rulesContainer.querySelectorAll('[data-pwqb-criterion]')
        ].map((item) => item.dataset.taxonomy);

        const availableAttributes = attributes.filter((attribute) => {
            return !usedTaxonomies.includes(attribute.taxonomy);
        });

        const editor = document.createElement('div');
        editor.className = 'pwqb-attribute-editor';

        const attributeTitle = document.createElement('strong');
        attributeTitle.textContent = 'Атрибут';

        const attributeContainer = document.createElement('div');

        const valuesTitle = document.createElement('strong');
        valuesTitle.textContent = 'Значения';

        const valuesContainer = document.createElement('div');

        const actions = document.createElement('div');
        actions.className = 'pwqb-attribute-editor__actions';

        const addButton = document.createElement('button');
        addButton.type = 'button';
        addButton.className = 'button button-primary';
        addButton.textContent = 'Добавить критерий';
        addButton.disabled = true;

        const cancelButton = document.createElement('button');
        cancelButton.type = 'button';
        cancelButton.className = 'button';
        cancelButton.innerHTML = `
    <svg width="13" height="13" viewBox="0 0 13 13" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M6.8125 6.10156L12.2031 11.5L11.5 12.2031L6.10156 6.8125L0.703125 12.2031L0 11.5L5.39062 6.10156L0 0.703125L0.703125 0L6.10156 5.39062L11.5 0L12.2031 0.703125L6.8125 6.10156Z" fill="#FFFFFF"/>
    </svg>
`;

        actions.append(addButton, cancelButton);

        editor.append(
            attributeTitle,
            attributeContainer,
            valuesTitle,
            valuesContainer,
            actions
        );

        rulesContainer.append(editor);

        const attributeSearch = createSearchSelect(
            attributeContainer,
            availableAttributes.map((attribute) => ({
                value: attribute.taxonomy,
                name: attribute.label
            })),
            'Найти атрибут'
        );

        let selectedAttribute = null;
        let valuesSearch = null;

        const updateAddButton = () => {
            const selectedValues = valuesSearch
                ? valuesSearch.getSelected()
                : [];

            addButton.disabled = !selectedAttribute || !selectedValues.length;
        };

        // После выбора атрибута показываем его значения.
        attributeContainer.addEventListener('pwqb:change', () => {
            selectedAttribute = attributeSearch.getSelected()[0] || null;

            valuesContainer.replaceChildren();
            valuesSearch = null;

            if (!selectedAttribute) {
                updateAddButton();
                return;
            }

            const attribute = attributes.find((item) => {
                return item.taxonomy === selectedAttribute;
            });

            if (!attribute) {
                updateAddButton();
                return;
            }

            valuesSearch = createSearchSelect(
                valuesContainer,
                attribute.terms.map((term) => ({
                    value: term.slug,
                    name: term.name
                })),
                'Найти значения',
                true
            );

            valuesSearch.setSelected(
                attribute.terms.map((term) => term.slug)
            );

            const valuesInput = valuesContainer.querySelector('input[type="search"]');

            if (valuesInput) {
                valuesInput.focus();
            }

            updateAddButton();
        });

        // Проверяем, выбрано ли хотя бы одно значение.
        valuesContainer.addEventListener('pwqb:change', updateAddButton);

        // Добавляем готовый критерий.
        addButton.addEventListener('click', () => {
            if (!selectedAttribute || !valuesSearch) {
                return;
            }

            const selectedValues = valuesSearch.getSelected();

            if (!selectedValues.length) {
                return;
            }

            const attribute = attributes.find((item) => {
                return item.taxonomy === selectedAttribute;
            });

            if (!attribute) {
                return;
            }

            const criterion = document.createElement('div');
            criterion.className = 'pwqb-attribute-criterion';
            criterion.dataset.pwqbCriterion = '';
            criterion.dataset.taxonomy = attribute.taxonomy;

            // Скрытое поле с таксономией атрибута.
            const attributeInput = document.createElement('input');
            attributeInput.type = 'hidden';
            attributeInput.value = attribute.taxonomy;
            attributeInput.dataset.pwqbCriterionAttribute = '';

            criterion.append(attributeInput);

            const title = document.createElement('strong');
            title.textContent = attribute.label;

            const valuesList = document.createElement('div');
            valuesList.className = 'pwqb-attribute-criterion__values';

            selectedValues.forEach((value) => {
                const term = attribute.terms.find((item) => {
                    return item.slug === value;
                });

                if (!term) {
                    return;
                }

                // Скрытое поле со slug выбранного значения.
                const valueInput = document.createElement('input');
                valueInput.type = 'hidden';
                valueInput.value = term.slug;
                valueInput.dataset.pwqbCriterionValue = '';

                criterion.append(valueInput);

                const tag = document.createElement('span');
                tag.className = 'pwqb-search-select__tag';
                tag.textContent = term.name;

                valuesList.append(tag);
            });

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'button-link-delete';
            removeButton.innerHTML = `
    <svg width="13" height="13" viewBox="0 0 13 13" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M6.8125 6.10156L12.2031 11.5L11.5 12.2031L6.10156 6.8125L0.703125 12.2031L0 11.5L5.39062 6.10156L0 0.703125L0.703125 0L6.10156 5.39062L11.5 0L12.2031 0.703125L6.8125 6.10156Z" fill="#FFFFFF"/>
    </svg>
`;

            removeButton.addEventListener('click', () => {
                criterion.remove();
            });

            criterion.append(title, valuesList, removeButton);

            rulesContainer.insertBefore(criterion, editor);
            editor.remove();

            // Обновляем имена полей для отправки формы.
            reindex();
        });

        // Отмена создания критерия.
        cancelButton.addEventListener('click', () => {
            editor.remove();
        });
    };

    /**
     * Перемещение вопроса.
     */
    const moveQuestion = (question, direction) => {
        const sibling = direction === 'up'
            ? question.previousElementSibling
            : question.nextElementSibling;

        if (!sibling) {
            return;
        }

        if (direction === 'up') {
            questionsContainer.insertBefore(question, sibling);
        } else {
            questionsContainer.insertBefore(sibling, question);
        }

        reindex();
    };

    /**
     * Работа с медиабиблиотекой.
     */
    const selectImage = (field) => {
        if (!window.wp || !wp.media) {
            return;
        }

        const frame = wp.media({
            title: 'Выберите изображение',
            button: {
                text: 'Использовать изображение'
            },
            library: {
                type: 'image'
            },
            multiple: false
        });

        frame.on('select', () => {
            const attachment = frame.state().get('selection').first().toJSON();

            const input = field.querySelector('[data-field="image_id"]');
            const preview = field.querySelector('[data-image-preview]');
            const removeButton = field.querySelector('[data-pwqb-remove-image]');

            input.value = attachment.id;

            const image = document.createElement('img');
            image.src = attachment.sizes?.thumbnail?.url || attachment.url;
            image.alt = '';

            preview.replaceChildren(image);
            removeButton.hidden = false;
        });

        frame.open();
    };

    /**
     * Удаление изображения.
     */
    const removeImage = (field) => {
        const input = field.querySelector('[data-field="image_id"]');
        const preview = field.querySelector('[data-image-preview]');
        const removeButton = field.querySelector('[data-pwqb-remove-image]');

        input.value = 0;

        const placeholder = document.createElement('span');
        placeholder.textContent = 'Изображение не выбрано';

        preview.replaceChildren(placeholder);
        removeButton.hidden = true;
    };

    /**
     * Обработка действий.
     */
    builder.addEventListener('click', (event) => {
        const target = event.target;

        if (target.closest('[data-pwqb-add-question]')) {
            addQuestion();
            return;
        }

        if (target.closest('[data-pwqb-add-answer]')) {
            const question = target.closest('[data-pwqb-question]');
            addAnswer(question);
            return;
        }

        if (target.closest('[data-pwqb-add-attribute]')) {
            addAttributeRule(target.closest('[data-pwqb-answer]'));
            return;
        }

        if (target.closest('[data-pwqb-remove-criterion]')) {
            const criterion = target.closest('[data-pwqb-criterion]');

            if (criterion) {
                criterion.remove();
                reindex();
            }

            return;
        }

        if (target.closest('[data-pwqb-remove-question]')) {
            target.closest('[data-pwqb-question]').remove();
            reindex();
            return;
        }

        if (target.closest('[data-pwqb-remove-answer]')) {
            target.closest('[data-pwqb-answer]').remove();
            reindex();
            return;
        }

        if (target.closest('[data-pwqb-up]')) {
            moveQuestion(target.closest('[data-pwqb-question]'), 'up');
            return;
        }

        if (target.closest('[data-pwqb-down]')) {
            moveQuestion(target.closest('[data-pwqb-question]'), 'down');
            return;
        }

        if (target.closest('[data-pwqb-select-image]')) {
            selectImage(target.closest('[data-pwqb-image]'));
            return;
        }

        if (target.closest('[data-pwqb-remove-image]')) {
            removeImage(target.closest('[data-pwqb-image]'));
        }
    });

    /**
  * Обновление подписей переходов и заголовков вопросов.
  */
    builder.addEventListener('input', (event) => {
        if (event.target.matches('[data-field="title"]')) {
            const question = event.target.closest('[data-pwqb-question]');

            if (question) {
                const questionIndex = [...questionsContainer.querySelectorAll('[data-pwqb-question]')]
                    .indexOf(question);

                updateQuestionHeader(question, questionIndex);
            }

            updateQuestionSelects();
        }
    });

    /**
 * Раскрытие и сворачивание дочерних категорий товаров.
 */
    const initCategoryTree = () => {
        const categoriesContainer = builder.querySelector(
            '.pwqb-builder__categories'
        );

        if (!categoriesContainer) {
            return;
        }

        const categoryItems = categoriesContainer.querySelectorAll('li');

        categoryItems.forEach((item) => {
            const children = [...item.children].find((child) => {
                return child.tagName === 'UL' && child.classList.contains('children');
            });

            if (!children) {
                return;
            }

            // Создаём кнопку раскрытия.
            const toggle = document.createElement('button');

            toggle.type = 'button';
            toggle.className = 'pwqb-category-toggle';
            toggle.setAttribute('aria-label', 'Раскрыть подкатегории');
            toggle.setAttribute('aria-expanded', 'false');

            // Ставим кнопку перед названием категории.
            const label = [...item.children].find((child) => {
                return child.tagName === 'LABEL';
            });

            if (label) {
                item.insertBefore(toggle, label);
            } else {
                item.insertBefore(toggle, children);
            }

            // Сворачиваем дочерние категории.


            toggle.addEventListener('click', () => {
                const isExpanded = toggle.getAttribute('aria-expanded') === 'true';

                toggle.setAttribute('aria-expanded', String(!isExpanded));
                toggle.setAttribute(
                    'aria-label',
                    isExpanded ? 'Раскрыть подкатегории' : 'Свернуть подкатегории'
                );

                toggle.classList.toggle('is-expanded', !isExpanded);
                item.classList.toggle('is-expanded', !isExpanded);

            });
        });
    };

    initCategoryTree();

    async function loadCategoryAttributes() {
        const formData = new FormData();

        formData.append('action', 'pwqb_get_category_attributes');
        formData.append('nonce', window.pwqbBuilderData.categoryAttributesNonce);
        formData.append('quiz_id', document.querySelector('#post_ID').value);

        builder.querySelectorAll(
            'input[name="tax_input[product_cat][]"]:checked'
        ).forEach((checkbox) => {
            formData.append('categories[]', checkbox.value);
        });

        try {
            const response = await fetch(window.pwqbBuilderData.ajaxUrl, {
                method: 'POST',
                body: formData,
            });

            const result = await response.json();

            if (result.success) {
                window.pwqbBuilderData.attributes = result.data.attributes;
            }
        } catch (error) {
            console.error('Ошибка загрузки атрибутов:', error);
        }
    }

    builder.addEventListener('change', (event) => {
        // Обновление схемы при изменении перехода.
        if (event.target.matches('[data-field="next_question"]')) {
            renderScheme();
        }
        // Переключение фильтра по цене.
        if (event.target.matches('[data-field="price_filter"]')) {
            const answer = event.target.closest('[data-pwqb-answer]');
            const priceFields = answer?.querySelector('[data-pwqb-price-fields]');

            if (priceFields) {
                priceFields.hidden = !event.target.checked;
            }
        }

        // Обновление атрибутов при изменении категорий квиза.
        if (event.target.matches('input[name="tax_input[product_cat][]"]')) {
            loadCategoryAttributes();
        }
    });

    loadCategoryAttributes();

    reindex();
});
