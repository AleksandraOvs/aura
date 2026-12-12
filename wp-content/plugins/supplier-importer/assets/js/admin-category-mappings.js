(function () {
    'use strict';

    const config = window.supplierImporter;

    if (!config || !config.ajaxUrl || !config.nonce) {
        return;
    }

    const selectors = {
        list: '[data-category-mappings-list]',
        row: '[data-category-mapping-row]',
        input: '[data-category-target-input]',
        targetId: '[data-category-target-id]',
        tree: '[data-category-tree]',
        status: '[data-category-mappings-status]',
        save: '[data-category-mappings-save]',
    };

    let categoryTreePromise = null;
    let categoryTree = [];

    function request(action, data = {}) {
        const body = new URLSearchParams({
            action,
            nonce: config.nonce,
            ...data,
        });

        return fetch(config.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body,
        }).then(async (response) => {
            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.data?.message || 'Ошибка AJAX-запроса.'
                );
            }

            return result.data;
        });
    }

    function createElement(tag, className, text) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;
    }

    function loadCategoryTree() {
        if (!categoryTreePromise) {
            categoryTreePromise = request(
                'supplier_mapping_get_category_tree'
            ).then((data) => {
                categoryTree = Array.isArray(data.items)
                    ? data.items
                    : [];

                return categoryTree;
            }).catch((error) => {
                categoryTreePromise = null;
                throw error;
            });
        }

        return categoryTreePromise;
    }

    function buildTree(items) {
        const nodes = new Map();

        items.forEach((item) => {
            nodes.set(Number(item.id), {
                ...item,
                id: Number(item.id),
                parent_id: Number(item.parent_id),
                children: [],
            });
        });

        const roots = [];

        nodes.forEach((node) => {
            const parent = nodes.get(node.parent_id);

            if (parent && parent.id !== node.id) {
                parent.children.push(node);
            } else {
                roots.push(node);
            }
        });

        function sortNodes(list) {
            list.sort((a, b) => a.name.localeCompare(b.name, 'ru'));

            list.forEach((node) => {
                sortNodes(node.children);
            });
        }

        sortNodes(roots);

        return roots;
    }


    function renderTreeNodes(nodes, container, query, parentPath = '') {
        nodes.forEach((node) => {
            const currentPath = parentPath
                ? parentPath + ' / ' + node.name
                : node.name;

            const childContainer = createElement(
                'div',
                'supplier-importer__category-tree-children'
            );

            const hasMatchingChild = renderTreeNodes(
                node.children,
                childContainer,
                query,
                currentPath
            );

            const matches = !query
                || currentPath.toLocaleLowerCase('ru').includes(query);

            if (!matches && !hasMatchingChild) {
                return;
            }

            const item = createElement(
                'div',
                'supplier-importer__category-tree-item'
            );

            const hasChildren = childContainer.childElementCount > 0;

            if (hasChildren) {
                const toggle = createElement(
                    'button',
                    'supplier-importer__category-tree-toggle',
                    query ? '⌄' : '›'
                );

                toggle.type = 'button';
                toggle.setAttribute('aria-label', 'Раскрыть категорию');
                toggle.setAttribute('aria-expanded', query ? 'true' : 'false');

                if (!query) {
                    childContainer.hidden = true;
                }

                toggle.addEventListener('click', (event) => {
                    event.stopPropagation();

                    const expanded = !childContainer.hidden;

                    childContainer.hidden = expanded;
                    toggle.textContent = expanded ? '›' : '⌄';
                    toggle.setAttribute(
                        'aria-expanded',
                        expanded ? 'false' : 'true'
                    );
                });

                item.append(toggle);
            } else {
                item.append(
                    createElement(
                        'span',
                        'supplier-importer__category-tree-toggle-placeholder'
                    )
                );
            }

            const button = createElement(
                'button',
                'supplier-importer__category-tree-option',
                node.name
            );

            button.type = 'button';
            button.dataset.categoryId = String(node.id);
            button.title = currentPath;

            if (Number(node.count) > 0) {
                button.append(
                    createElement(
                        'span',
                        'supplier-importer__category-tree-count',
                        String(node.count)
                    )
                );
            }

            button.addEventListener('click', () => {
                const row = button.closest(selectors.row);

                if (!row) {
                    return;
                }

                const input = row.querySelector(selectors.input);
                const targetId = row.querySelector(selectors.targetId);
                const tree = row.querySelector(selectors.tree);

                input.value = currentPath;
                targetId.value = String(node.id);

                row._state = 'mapped';
                row._targetId = node.id;
                row._targetName = currentPath;

                tree.hidden = true;
            });

            item.append(button);

            if (hasChildren) {
                item.append(childContainer);
            }

            container.append(item);
        });

        return container.childElementCount > 0;
    }


    function renderTree(row, query = '') {
        const tree = row.querySelector(selectors.tree);

        if (!tree) {
            return;
        }

        tree.replaceChildren();

        const normalizedQuery = String(query)
            .trim()
            .toLocaleLowerCase('ru');

        const container = createElement(
            'div',
            'supplier-importer__category-tree-list'
        );

        const roots = buildTree(categoryTree);

        const hasResults = renderTreeNodes(
            roots,
            container,
            normalizedQuery
        );

        if (!hasResults) {
            tree.append(
                createElement(
                    'div',
                    'supplier-importer__category-tree-empty',
                    'Категории не найдены'
                )
            );
        } else {
            tree.append(container);
        }

        tree.hidden = false;
    }

    function getState(mapping) {
        if (!mapping) {
            return 'inherit';
        }

        if (mapping.is_inherited) {
            return 'inherit';
        }

        if (mapping.is_excluded) {
            return 'excluded';
        }

        if (Number(mapping.target_id) > 0) {
            return 'mapped';
        }

        return 'cleared';
    }

    function getMapping(mappings, sourceValue) {
        return mappings.legacy?.[sourceValue]
            || mappings.segments?.['']?.[sourceValue]
            || null;
    }

    function showTree(row, query = '') {
        const tree = row.querySelector(selectors.tree);

        if (!tree) {
            return;
        }

        tree.hidden = false;

        if (categoryTree.length) {
            renderTree(row, query);
            return;
        }

        tree.replaceChildren(
            createElement(
                'p',
                'supplier-importer__mapping-loading',
                'Загрузка категорий…'
            )
        );

        loadCategoryTree()
            .then(() => {
                if (!tree.hidden) {
                    renderTree(row, query);
                }
            })
            .catch((error) => {
                tree.replaceChildren(
                    createElement(
                        'p',
                        'supplier-importer__mapping-error',
                        error.message
                    )
                );
            });
    }

    function initRow(row, mapping) {
        const input = row.querySelector(selectors.input);
        const targetId = row.querySelector(selectors.targetId);
        const tree = row.querySelector(selectors.tree);

        if (!input || !targetId || !tree) {
            return;
        }

        row._mapping = mapping;
        row._state = getState(mapping);
        row._targetId = Number(mapping?.target_id || 0);
        row._targetName = mapping?.target_name || '';

        input.value = row._targetName;
        targetId.value = row._targetId
            ? String(row._targetId)
            : '';

        input.placeholder = row._state === 'excluded'
            ? 'Категория исключена'
            : 'Выбрать категорию сайта';

        tree.hidden = true;

        // Значения обновляются при повторной загрузке,
        // но обработчики на строку назначаются только один раз.
        if (row.dataset.categoryMappingInitialized === '1') {
            return;
        }

        row.dataset.categoryMappingInitialized = '1';

        input.addEventListener('focus', () => {
            showTree(row);
        });

        input.addEventListener('input', () => {
            targetId.value = '';
            row._targetId = 0;
            row._targetName = '';

            if (input.value.trim()) {
                row._state = 'mapped';
                input.placeholder = 'Выбрать категорию сайта';
            } else {
                row._state = 'inherit';
            }

            showTree(row, input.value);
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                tree.hidden = true;
                input.blur();
            }
        });
    }

    function loadSupplier(list) {
        const supplier = list.dataset.supplier;

        return request('supplier_mapping_get', { supplier })
            .then((data) => {
                const mappings = data.mappings || {};

                list.querySelectorAll(selectors.row).forEach((row) => {
                    const sourceValue = row.dataset.sourceValue || '';
                    const mapping = getMapping(mappings, sourceValue);

                    initRow(row, mapping);
                });
            });
    }

    function collectMappings(list) {
        return Array.from(
            list.querySelectorAll(selectors.row)
        ).map((row) => {
            return {
                source_value: row.dataset.sourceValue || '',
                source_parent: '',
                state: row._state || 'inherit',
                target_id: row._state === 'mapped'
                    ? Number(row.querySelector(selectors.targetId).value || 0)
                    : 0,
            };
        });
    }

    function saveSupplier(list, button) {
        const supplier = list.dataset.supplier;
        const card = list.parentElement;
        const status = card.querySelector(selectors.status);

        const mappings = collectMappings(list);

        const sources = mappings.map((mapping) => ({
            source_value: mapping.source_value,
            source_parent: '',
        }));

        const invalid = mappings.find((mapping) => (
            mapping.state === 'mapped'
            && !mapping.target_id
        ));

        if (invalid) {
            status.textContent =
                'Выбери категорию из выпадающего дерева.';
            return;
        }

        button.disabled = true;
        status.textContent = 'Сохранение…';

        request('supplier_mapping_save', {
            supplier,
            sources: JSON.stringify(sources),
            mappings: JSON.stringify(mappings),
        })
            .then(() => loadSupplier(list))
            .then(() => {
                status.textContent = 'Сопоставления сохранены.';
            })
            .catch((error) => {
                status.textContent = error.message;
            })
            .finally(() => {
                button.disabled = false;
            });
    }

    function init(list) {
        const card = list.parentElement;
        const button = card.querySelector(selectors.save);
        const status = card.querySelector(selectors.status);

        if (!button || !status) {
            return;
        }

        loadSupplier(list).catch((error) => {
            status.textContent = error.message;
        });

        button.addEventListener('click', () => {
            saveSupplier(list, button);
        });
    }

    document.addEventListener('click', (event) => {
        document.querySelectorAll(selectors.tree).forEach((tree) => {
            const picker = tree.closest(
                '.supplier-importer__category-picker'
            );

            if (picker && !picker.contains(event.target)) {
                tree.hidden = true;
            }
        });
    });

    function start() {
        document.querySelectorAll(selectors.list).forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
