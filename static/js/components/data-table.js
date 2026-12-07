function createRtpDataTable(config) {
    const table = document.getElementById(config.tableId);
    const body = document.getElementById(config.bodyId);
    const wrapper = document.getElementById(config.wrapperId);
    const paginationWrapper = config.paginationWrapperId
        ? document.getElementById(config.paginationWrapperId)
        : null;
    const columnFilterSelector = config.columnFilterSelector === false
        ? null
        : (config.columnFilterSelector || '.column-filter');

    if (!table || !body || !wrapper) {
        throw new Error(`No se pudo inicializar la tabla "${config.tableId}".`);
    }

    const pageSize = config.rowsPerPage || 50;
    const getId = config.getRowId || (row => row.id);
    const getSearchText = config.getSearchText || (row => Object.values(row).join(' '));
    const getColumnValue = config.getColumnValue || ((row, column) => row[column]);
    const getSortValue = config.getSortValue || getColumnValue;
    const sortCollator = new Intl.Collator('es-MX', { numeric: true, sensitivity: 'base' });
    let sortColumn = config.defaultSortColumn || null;
    let sortDirection = config.defaultSortDirection === 'desc' ? -1 : 1;
    let resizeObserver = null;
    let resizeListenerAttached = false;

    function normalizeText(value) {
        return (value ?? '').toString().toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');
    }

    function sortRows(rows, column = sortColumn, direction = sortDirection) {
        if (!column) return rows.slice();

        return rows.slice().sort((left, right) => {
            const leftValue = getSortValue(left, column);
            const rightValue = getSortValue(right, column);
            const leftEmpty = leftValue === null || leftValue === undefined || leftValue === '';
            const rightEmpty = rightValue === null || rightValue === undefined || rightValue === '';
            if (leftEmpty || rightEmpty) {
                if (leftEmpty && rightEmpty) return 0;
                return leftEmpty ? 1 : -1;
            }

            const leftNumber = typeof leftValue === 'number'
                ? leftValue
                : Number(String(leftValue).replace(/,/g, ''));
            const rightNumber = typeof rightValue === 'number'
                ? rightValue
                : Number(String(rightValue).replace(/,/g, ''));
            const comparison = Number.isFinite(leftNumber) && Number.isFinite(rightNumber)
                ? leftNumber - rightNumber
                : sortCollator.compare(String(leftValue), String(rightValue));
            return comparison * direction;
        });
    }

    function updateSortIndicators() {
        table.querySelectorAll('thead th[data-sort-col]').forEach(header => {
            if (header.dataset.sortCol === sortColumn) {
                header.dataset.sortDirection = sortDirection === 1 ? 'asc' : 'desc';
                header.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
            } else {
                delete header.dataset.sortDirection;
                header.removeAttribute('aria-sort');
            }
        });
    }

    function bindSortableHeaders() {
        table.querySelectorAll('thead th[data-sort-col]').forEach(header => {
            header.tabIndex = 0;
            header.addEventListener('click', () => sortByHeader(header));
            header.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                sortByHeader(header);
            });
        });
        updateSortIndicators();
    }

    function filterRows(rows, { query = '', columnFilters = {}, predicate = null } = {}) {
        const normalizedQuery = normalizeText(query);
        const filters = Object.entries(columnFilters)
            .map(([column, value]) => [column, normalizeText(value)])
            .filter(([, value]) => value);

        const filteredRows = rows.filter(row => {
            if (predicate && !predicate(row)) return false;
            if (!normalizeText(getSearchText(row)).includes(normalizedQuery)) return false;
            return filters.every(([column, value]) =>
                normalizeText(getColumnValue(row, column)).includes(value)
            );
        });
        return sortColumn ? sortRows(filteredRows) : filteredRows;
    }

    function readFilters() {
        const searchInput = config.searchInputId
            ? document.getElementById(config.searchInputId)
            : null;
        const columnFilters = {};

        if (columnFilterSelector) {
            table.querySelectorAll(columnFilterSelector).forEach(input => {
                const column = input.dataset.col;
                const value = input.value.trim();
                if (column && value) columnFilters[column] = value;
            });
        }

        return {
            query: searchInput?.value || '',
            columnFilters
        };
    }

    function getPage(rows, pinnedIds = new Set(), requestedPage = 1) {
        const pinnedRows = rows.filter(row => pinnedIds.has(getId(row)));
        const unpinnedRows = rows.filter(row => !pinnedIds.has(getId(row)));
        const totalPages = Math.max(1, Math.ceil(unpinnedRows.length / pageSize));
        const currentPage = Math.min(Math.max(1, requestedPage), totalPages);
        const startIndex = (currentPage - 1) * pageSize;

        return {
            pinnedRows,
            unpinnedRows,
            rows: [...pinnedRows, ...unpinnedRows.slice(startIndex, startIndex + pageSize)],
            currentPage,
            totalPages,
            startIndex
        };
    }

    function isPinned(row) {
        return typeof selectedRowIds !== 'undefined' && selectedRowIds.has(getId(row));
    }

    function createPinCell(row) {
        if (typeof selectedRowIds === 'undefined' || typeof toggleRowSelection !== 'function') {
            throw new Error('No se cargó el componente para fijar filas.');
        }

        const cell = document.createElement('td');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'comparison-checkbox';
        checkbox.checked = isPinned(row);
        checkbox.title = 'Fijar fila arriba';
        checkbox.setAttribute('aria-label', 'Fijar fila arriba');
        checkbox.addEventListener('change', event => toggleRowSelection(getId(row), event));
        cell.className = 'pin-column';
        cell.appendChild(checkbox);
        return cell;
    }

    function createServiceCell(service) {
        const isMetrobus = String(service || '').trim().toUpperCase() === 'METROBUS';
        const label = isMetrobus ? 'Metrobús' : 'RTP';
        const cell = document.createElement('td');
        const image = document.createElement('img');

        cell.className = 'service-logo-cell';
        image.src = isMetrobus
            ? '/static/img/servicio/metrobus.png'
            : '/static/img/servicio/rtp.png';
        image.alt = label;
        image.title = label;
        image.width = 28;
        image.height = 28;
        cell.appendChild(image);
        return cell;
    }

    function updatePinnedRowOffsets() {
        let stickyTop = table.tHead?.getBoundingClientRect().height || 0;
        body.querySelectorAll('.row-pinned-top').forEach(row => {
            row.style.setProperty('--pinned-top', `${stickyTop}px`);
            stickyTop += row.getBoundingClientRect().height;
        });
    }

    function sortByHeader(header) {
        const column = header.dataset.sortCol;
        if (!column) return;

        if (column === sortColumn) {
            sortDirection *= -1;
        } else {
            sortColumn = column;
            sortDirection = 1;
        }

        updateSortIndicators();
        if (typeof config.onSortChange === 'function') {
            config.onSortChange(sortColumn, sortDirection);
        } else {
            config.onFilterChange?.();
        }
    }

    function renderPagination(totalItems, currentPage, onPageChange) {
        if (typeof renderPaginationFAB !== 'function') {
            throw new Error('No se cargó el componente de paginación de tablas.');
        }
        const container = config.paginationContainerId
            ? document.getElementById(config.paginationContainerId)
            : null;
        if (!container?.closest('.pagination-wrapper')) {
            throw new Error(`No se encontró el contenedor de paginación "${config.paginationContainerId}".`);
        }
        container.closest('.pagination-wrapper').style.display = 'flex';
        renderPaginationFAB(config.paginationContainerId, totalItems, pageSize, currentPage, onPageChange);
    }

    function updateEmptyStateHeight() {
        const cell = body.querySelector('.table-empty-state-cell');
        if (!cell) return;

        const headerHeight = table.tHead?.getBoundingClientRect().height || 0;
        const availableHeight = wrapper.clientHeight - headerHeight;
        cell.style.height = `${Math.max(180, availableHeight)}px`;
    }

    function renderEmptyState({ icon = '🔎', title = 'Sin resultados', message = '' } = {}) {
        const header = table.tHead?.rows[0];
        const columnCount = Array.from(table.querySelectorAll('colgroup col'))
            .filter(column => getComputedStyle(column).display !== 'none').length
            || Array.from(header?.cells || []).reduce((count, cell) => count + cell.colSpan, 0)
            || 1;
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        const content = document.createElement('div');
        const iconElement = document.createElement('span');
        const titleElement = document.createElement('strong');
        const messageElement = document.createElement('span');

        row.className = 'table-empty-state-row';
        cell.className = 'table-empty-state-cell';
        cell.colSpan = columnCount;
        content.className = 'table-empty-state-content';
        iconElement.className = 'table-empty-state-icon';
        iconElement.setAttribute('aria-hidden', 'true');
        iconElement.textContent = icon;
        titleElement.textContent = title;
        messageElement.textContent = message;

        content.append(iconElement, titleElement, messageElement);
        cell.appendChild(content);
        row.appendChild(cell);
        body.replaceChildren(row);
        wrapper.style.display = 'block';
        if (paginationWrapper) {
            paginationWrapper.style.display = 'none';
            paginationWrapper.classList.add('module-pagination-hidden');
        }

        requestAnimationFrame(updateEmptyStateHeight);
        if (typeof ResizeObserver === 'function') {
            if (!resizeObserver) resizeObserver = new ResizeObserver(updateEmptyStateHeight);
            resizeObserver.observe(wrapper);
        } else if (!resizeListenerAttached) {
            window.addEventListener('resize', updateEmptyStateHeight);
            resizeListenerAttached = true;
        }
    }

    const filterInputs = new Set();
    if (config.searchInputId) {
        const searchInput = document.getElementById(config.searchInputId);
        if (!searchInput) {
            throw new Error(`No se encontró el campo de búsqueda "${config.searchInputId}".`);
        }
        filterInputs.add(searchInput);
    }
    if (columnFilterSelector) {
        table.querySelectorAll(columnFilterSelector).forEach(input => filterInputs.add(input));
    }
    if (config.filterInputSelector) {
        document.querySelectorAll(config.filterInputSelector).forEach(input => filterInputs.add(input));
    }
    filterInputs.forEach(input => input.addEventListener('input', () => config.onFilterChange?.()));

    bindSortableHeaders();

    if (typeof config.onSelectionChange === 'function') {
        if (typeof setComparisonTableRenderCallback !== 'function') {
            throw new Error('No se cargó el componente de filas fijadas de la tabla.');
        }
        setComparisonTableRenderCallback(config.onSelectionChange);
    }

    return {
        filterRows,
        getPage,
        hasActiveSort: () => Boolean(sortColumn),
        createPinCell,
        createServiceCell,
        isPinned,
        normalizeText,
        readFilters,
        renderEmptyState,
        renderPagination,
        sortRows,
        updatePinnedRowOffsets
    };
}
