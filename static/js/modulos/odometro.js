/* static/js/modulos/odometro.js */

const tableBody = document.getElementById('odometro-body');

let data = [];
let moduloCargado = null;
let errorConexionModulo = false;
let moduloRequestId = 0;
let moduleRequestController = null;

let currentPage = 1;
const rowsPerPage = 100; 
const pinnedUnitsStorageKey = `rtp_odometro_pinned_units_v1:${encodeURIComponent(
    document.querySelector('.odometro-card')?.dataset.selectionScope || 'default'
)}`;
let pinnedUnitsModule = null;

function readPinnedUnitsByModule() {
    try {
        const saved = JSON.parse(localStorage.getItem(pinnedUnitsStorageKey) || '{}');
        return saved && typeof saved === 'object' && !Array.isArray(saved) ? saved : {};
    } catch (error) {
        console.warn('No se pudieron recuperar las unidades ancladas del odómetro.', error);
        return {};
    }
}

function persistPinnedUnits() {
    if (!pinnedUnitsModule) return;

    try {
        const saved = readPinnedUnitsByModule();
        saved[pinnedUnitsModule] = [...selectedRowIds].filter(Number.isSafeInteger);
        localStorage.setItem(pinnedUnitsStorageKey, JSON.stringify(saved));
    } catch (error) {
        console.warn('No se pudieron guardar las unidades ancladas del odómetro.', error);
    }
}

function loadPinnedUnitsForModule(module) {
    if (!/^0?[1-7]$/.test(module) || module === pinnedUnitsModule) return;

    const saved = readPinnedUnitsByModule();
    const moduleKey = String(Number(module)).padStart(2, '0');
    const ids = saved[moduleKey] ?? saved[module] ?? [];
    selectedRowIds = new Set(
        Array.isArray(ids)
            ? ids.filter(id => Number.isSafeInteger(id) && id > 0)
            : []
    );
    pinnedUnitsModule = moduleKey;
    selectionHistoryStack = [];
    actualizarEstadoFAB();
}

const odometroTable = createRtpDataTable({
    tableId: 'odometro-table',
    bodyId: 'odometro-body',
    wrapperId: 'table-wrapper-container',
    paginationWrapperId: 'pagination-wrapper-container',
    paginationContainerId: 'pagination-controls',
    rowsPerPage,
    searchInputId: 'search-input',
    columnFilterSelector: '.column-filter',
    getRowId: row => row.id,
    getSearchText: row => Object.values(row).join(' '),
    getColumnValue: (row, column) => column === 'siguienteServicio'
        ? row.estadoMant.texto
        : row[column],
    getSortValue: (row, column) => column === 'siguienteServicio'
        ? row.estadoMant.prioridad
        : row[column],
    onFilterChange: () => filterTable(),
    onSelectionChange: () => {
        persistPinnedUnits();
        filterTable(false);
    }
});

function renderPagination(totalUnselectedCount) {
    odometroTable.renderPagination(totalUnselectedCount, currentPage, (nuevaPagina) => {
        currentPage = nuevaPagina;
        renderTable();
    });
}

function obtenerUnidadesEnReparacion() {
    try {
        return JSON.parse(localStorage.getItem('rtp_unidades_en_reparacion')) || [];
    } catch(e) {
        return [];
    }
}

function marcarUnidadEnReparacion(economico) {
    let enReparacion = obtenerUnidadesEnReparacion();
    if (!enReparacion.includes(economico)) {
        enReparacion.push(economico);
        localStorage.setItem('rtp_unidades_en_reparacion', JSON.stringify(enReparacion));
    }
}

let filteredData = []; 

function mostrarEstadoModulo(icono, titulo, mensaje) {
    const emptyStateDiv = document.getElementById('odometro-empty-state');
    const iconElement = emptyStateDiv?.querySelector('.empty-icon');
    const titleElement = emptyStateDiv?.querySelector('h3');
    const messageElement = emptyStateDiv?.querySelector('p');
    const tableWrapper = document.getElementById('table-wrapper-container');
    const paginationWrapper = document.getElementById('pagination-wrapper-container');

    if (!emptyStateDiv || !iconElement || !titleElement || !messageElement) {
        throw new Error('No se encontró el estado vacío del módulo de odómetros.');
    }

    iconElement.textContent = icono;
    titleElement.textContent = titulo;
    messageElement.textContent = mensaje;
    emptyStateDiv.hidden = false;
    tableBody.replaceChildren();
    if (tableWrapper) tableWrapper.style.display = 'none';
    if (paginationWrapper) paginationWrapper.style.display = 'none';
    if (typeof setTableModuleActive === 'function') setTableModuleActive(false);
}

async function cargarDatosModulo(modulo, resetPage = true) {
    const requestId = ++moduloRequestId;
    moduleRequestController?.abort();
    const controller = new AbortController();
    moduleRequestController = controller;
    errorConexionModulo = false;

    const tableWrapper = document.getElementById('table-wrapper-container');
    const paginationWrapper = document.getElementById('pagination-wrapper-container');
    const emptyStateDiv = document.getElementById('odometro-empty-state');
    if (tableWrapper) tableWrapper.style.display = 'none';
    if (paginationWrapper) paginationWrapper.style.display = 'none';
    if (emptyStateDiv) emptyStateDiv.hidden = true;
    tableBody.replaceChildren();

    let responseProcessed = false;
    try {
        const request = fetch(
            `/api/odometro?modulo=${encodeURIComponent(modulo)}`,
            { signal: controller.signal }
        ).then(async response => {
            const json = await response.json();
            responseProcessed = true;
            return { response, json };
        });
        const { response, json } = window.RtpLoadingOverlay
            ? await window.RtpLoadingOverlay.track(request, 200)
            : await request;

        if (requestId !== moduloRequestId) return;

        if (!response.ok || json.status !== 'success') {
            errorConexionModulo = json.codigo === 'database_unavailable';
            throw new Error(json.mensaje || 'Error al obtener datos de odómetros');
        }

        errorConexionModulo = false;
        const catalogoMantenimiento = json.catalogoMantenimiento || [];
        data = (json.data || []).map(item => {
            const perfilMantenimiento = Object.hasOwn(item, 'perfilMantenimiento')
                ? item.perfilMantenimiento
                : RtpMaintenanceStatus.getProfile(item.modelo, catalogoMantenimiento);
            const estadoMant = RtpMaintenanceStatus.calculate(
                item.kmAcum,
                perfilMantenimiento,
                item.mantenimientoDisponible
            );
            return {
                ...item,
                id: Number(item.id),
                perfilMantenimiento,
                estadoMant: estadoMant,
                siguienteServicio: estadoMant.servicioTexto
            };
        });

        moduloCargado = modulo;
        filterTable(resetPage);
    } catch (error) {
        if (requestId !== moduloRequestId || error.name === 'AbortError') return;
        if (!responseProcessed) errorConexionModulo = true;
        data = [];
        filteredData = [];
        moduloCargado = null;
        renderTable();
        if (typeof showToast === 'function') {
            showToast(`⚠️ Error al consultar Módulo ${modulo}: ${error.message}`, 'error', 5000);
        }
    } finally {
        if (requestId === moduloRequestId) moduleRequestController = null;
    }
}

function ordenarPorDefecto(arr) {
    const statusRank = row => {
        if (!row.estadoMant.disponible) return 2;
        return row.estado === 'Operando' ? 0 : 1;
    };

    return arr.sort((a, b) => {
        const selA = selectedRowIds.has(a.id) ? 1 : 0;
        const selB = selectedRowIds.has(b.id) ? 1 : 0;
        if (selA !== selB) return selB - selA;

        const stateA = statusRank(a);
        const stateB = statusRank(b);
        if (stateA !== stateB) return stateA - stateB;

        const priA = a.estadoMant.prioridad;
        const priB = b.estadoMant.prioridad;
        if (priA !== priB) return priA - priB;

        const lenA = a.estadoMant.numLetras;
        const lenB = b.estadoMant.numLetras;
        if (lenA !== lenB) return lenB - lenA;
        return Number(a.id) - Number(b.id);
    });
}

function renderTable() {
    const selectedModule = document.getElementById('module-filter-select').value;
    const emptyStateDiv = document.getElementById('odometro-empty-state');
    const tableWrapper = document.getElementById('table-wrapper-container');
    const paginationWrapper = document.getElementById('pagination-wrapper-container');

    if (!selectedModule) {
        errorConexionModulo = false;
        mostrarEstadoModulo(
            '📌',
            'Seleccione un módulo',
            'Seleccione un módulo en la barra superior para consultar el parque vehicular.'
        );
        actualizarEstadoFAB();
        return;
    }

    if (errorConexionModulo) {
        mostrarEstadoModulo(
            '⚠️',
            'No hay conexión con la base de datos',
            'No fue posible consultar las unidades. Verifique la conexión e intente de nuevo.'
        );
        actualizarEstadoFAB();
        return;
    }

    if (emptyStateDiv) emptyStateDiv.hidden = true;
    if (!filteredData.length) {
        if (typeof setTableModuleActive === 'function') {
            setTableModuleActive(true);
            document.body.classList.remove('show-footer');
        }
        odometroTable.renderEmptyState({
            icon: '🔎',
            title: 'No hay resultados',
            message: 'Corrija o limpie los filtros para volver a ver unidades.'
        });
        actualizarEstadoFAB();
        return;
    }

    if (tableWrapper) tableWrapper.style.display = 'block';
    if (paginationWrapper) paginationWrapper.style.display = 'flex';
    if (typeof setTableModuleActive === 'function') setTableModuleActive(true);

    tableBody.innerHTML = '';

    const pageData = odometroTable.getPage(filteredData, selectedRowIds, currentPage);
    currentPage = pageData.currentPage;
    const { pinnedRows, unpinnedRows, startIndex, rows: rowsToRender } = pageData;

    let unpinnedRowIndex = 0;
    rowsToRender.forEach((row) => {
        const isSelected = selectedRowIds.has(row.id);
        const isExpanded = expandedRowIds.has(row.id);
        const colorClass = row.estadoMant.color; 
        
        const tr = document.createElement('tr');
        tr.className = `row-semaforo-${colorClass}${isSelected ? ' row-pinned-top' : ''}`;
        tr.setAttribute('data-id', row.id);

        const numeroConteo = isSelected ? '📌' : (startIndex + unpinnedRowIndex++ + 1);

        // Detectar servicio RTP o Metrobús desde BD o modelo
        const modeloStr = (row.modelo || '').toLowerCase();
        const esMetrobus = (row.servicio === 'METROBUS') || modeloStr.includes('metrobús') || modeloStr.includes('metrobus');
        const logoSrc = esMetrobus ? '/static/img/servicio/metrobus.png' : '/static/img/servicio/rtp.png';
        const logoAlt = esMetrobus ? 'Metrobús' : 'RTP';

        let logoCell = `<td style="text-align: center; vertical-align: middle;"><img src="${logoSrc}" alt="${logoAlt}" style="width: 28px; height: 28px; object-fit: contain;" title="${logoAlt}"></td>`;
        const unitStatusText = row.estado === 'Detenida' ? 'Detenida' : 'Operando';
        const unitStatusClass = row.estado === 'Detenida' ? 'is-stopped' : 'is-operating';
        const unitStatusCell = `<td class="odometro-unit-status-cell"><span class="odometro-unit-status-dot ${unitStatusClass}" role="img" aria-label="${unitStatusText}" title="${unitStatusText}"></span></td>`;
        let detailsCell = `<td style="text-align: center; vertical-align: middle;"><button type="button" class="btn-show-more" onclick="event.stopPropagation(); toggleRowExpansion(${row.id})" title="${isExpanded ? 'Ocultar detalles' : 'Mostrar más información'}" aria-label="${isExpanded ? 'Ocultar detalles' : 'Mostrar más información'}" aria-expanded="${isExpanded}">${isExpanded ? '⌃' : '⌄'}</button></td>`;
        const pdfGsp = row.perfilMantenimiento?.manual;
        const gspCell = pdfGsp
            ? `<a href="/assets/pdfs_gsp/${encodeURIComponent(pdfGsp)}" target="_blank" rel="noopener noreferrer" class="btn-action-doc" title="Abrir Guía de Servicio Preventivo en PDF" style="padding: 4px 10px; font-size: 0.8rem;">📊 GSP</a>`
            : '<span style="color: #9ca3af; font-size: 0.75rem;" title="No hay una GSP registrada para este modelo">GSP no disponible</span>';
        const metaKmTitle = [
            row.estadoMant.metaKm === null
                ? 'Mantenimiento no disponible'
                : `Próx. Meta: ${row.estadoMant.metaKm} Km`,
            row.kmAcumEstimado
                ? 'No hay mantenimiento previo registrado; se usa el odómetro actual como base.'
                : ''
        ].filter(Boolean).join(' ');

        let actionOrdenCell = `<td style="text-align: center;"><a href="/orden-reparacion?economico=${encodeURIComponent(row.economico)}&modulo=${encodeURIComponent(row.modulo)}&origen=odometro" onclick="event.stopPropagation(); marcanUnidadYRefrescar('${row.economico}')" class="btn-action-doc" title="Generar Orden de Reparación">📄 Orden</a></td>`;

        tr.style.cursor = 'pointer';
        
        tr.onclick = (e) => {
            const td = e.target.closest('td');
            if (!td) return;
            const cellIndex = td.cellIndex;

            if (cellIndex === 0) {
                toggleRowSelection(row.id, e);
                return;
            }

            if (cellIndex >= 11) return;
            if (e.target.closest('a') || e.target.closest('button')) return;
            if (e.target.tagName === 'INPUT') return;
            if (e.target.tagName === 'SELECT' && !e.target.disabled) return;
            
            toggleRowExpansion(row.id);
        };

        tr.innerHTML = `
            <td style="text-align: center; vertical-align: middle; cursor: pointer;" onclick="toggleRowSelection(${row.id}, event)">
                <input type="checkbox" class="comparison-checkbox" ${isSelected ? 'checked' : ''} style="cursor: pointer; pointer-events: none;" title="Anclar unidad arriba">
            </td>
            <td style="text-align: center; font-weight: bold; font-size: 0.8rem; color: var(--text-muted);">${numeroConteo}</td>
            ${unitStatusCell}
            ${logoCell}
            <td class="odometro-centered-cell"><input type="text" class="excel-input" value="${row.economico}" readonly></td>
            <td class="odometro-model-cell"></td>
            
            <td class="odometro-centered-cell"><input type="date" class="excel-input" value="${row.fechaMant}" readonly></td>
            <td class="odometro-centered-cell"><input type="number" step="0.1" class="excel-input" value="${row.kmMant ?? ''}" readonly></td>
            
            <td class="odometro-centered-cell"><input type="number" step="0.1" class="excel-input" value="${row.kmActual ?? ''}" readonly></td>
            <td class="odometro-centered-cell"><input type="number" step="0.1" class="excel-input" value="${row.kmAcum ?? ''}" readonly title="${metaKmTitle}"></td>
            
            <td></td>

            ${actionOrdenCell}
            ${detailsCell}
        `;
        const modelCell = tr.querySelector('.odometro-model-cell');
        modelCell.textContent = row.modelo || '';
        modelCell.title = row.modelo || '';
        modelCell.addEventListener('click', event => event.stopPropagation());
        const statusCell = RtpMaintenanceStatus.createCell(row.estadoMant);
        const statusBadge = statusCell.querySelector('.semaforo-badge-cell');
        if (statusBadge) {
            statusBadge.classList.add('odometro-status-badge');
            statusBadge.title = row.estadoMant.texto;
            if (!row.estadoMant.disponible) statusBadge.textContent = '● Sin datos';
        }
        tr.children[10].replaceWith(statusCell);
        tableBody.appendChild(tr);

        if (isExpanded) {
            const extraTr = document.createElement('tr');
            extraTr.className = `row-subtable-extra row-semaforo-${colorClass}${isSelected ? ' row-pinned-extra' : ''}`;
            
            extraTr.innerHTML = `
                <td colspan="13" class="subcell-extra" style="padding: 8px 15px;">
                    <div style="display: flex; justify-content: space-around; align-items: center; width: 100%; font-size: 0.85rem; text-align: center;">
                        <div>
                            <span class="subcell-label">Alta</span>
                            <span class="subcell-val">${row.fecha_alta || 'N/A'}</span>
                        </div>
                        <div>
                            <span class="subcell-label">Fecha Odómetro</span>
                            <span class="subcell-val">${row.fechaActual || 'N/A'}</span>
                        </div>
                        <div>
                            <span class="subcell-label">Días Transcurridos</span>
                            <span class="subcell-val">${row.dias || '0'} d</span>
                        </div>
                        <div>
                            <span class="subcell-label">Servicios Efectuados</span>
                            <span class="subcell-val">${row.servicios || 'Ninguno'}</span>
                        </div>
                        <div>
                            <span class="subcell-label" style="margin-bottom: 2px;">Catálogo de piezas</span>
                            <span class="semaforo-badge-cell ${row.catalogoRefaccionesDisponible ? 'verde' : 'gris'}">${row.catalogoRefaccionesDisponible ? 'Disponible' : 'No disponible'}</span>
                        </div>
                        <div>
                            ${gspCell}
                        </div>
                    </div>
                </td>
            `;
            tableBody.appendChild(extraTr);
        }
    });
    
    updatePinnedRowOffsets();
    renderPagination(unpinnedRows.length);
    const firstDataRow = tableBody.querySelector('tr:not(.row-subtable-extra):not(.table-end-filler)');
    updateTableEndFiller(
        document.getElementById('table-wrapper-container'),
        document.getElementById('odometro-table'),
        firstDataRow?.cells.length
    );
    actualizarEstadoFAB();
}

function updatePinnedRowOffsets() {
    const header = document.querySelector('#odometro-table thead');
    let stickyTop = header ? header.getBoundingClientRect().height : 0;

    tableBody.querySelectorAll('.row-pinned-top, .row-pinned-extra').forEach(row => {
        row.style.setProperty('--pinned-top', `${stickyTop}px`);
        stickyTop += row.getBoundingClientRect().height;
    });
}

function marcanUnidadYRefrescar(economico) {
    marcarUnidadEnReparacion(economico);
}

function filterTable(resetPage = true) {
    const selectedModule = document.getElementById('module-filter-select').value;
    loadPinnedUnitsForModule(selectedModule);
    const { query: globalQuery, columnFilters } = odometroTable.readFilters();
    const unidadesEnReparacion = obtenerUnidadesEnReparacion();

    if (window.RTP_MODULE_CONTEXT?.canSelectAnyModule && /^0?[1-7]$/.test(selectedModule)) {
        localStorage.setItem('rtp_selected_modulo', selectedModule);
    }

    if (!selectedModule) {
        moduloRequestId += 1;
        moduleRequestController?.abort();
        moduleRequestController = null;
        data = [];
        moduloCargado = null;
        filteredData = [];
        renderTable();
        return;
    }

    // Si cambió el módulo seleccionado, cargar desde PostgreSQL antes de filtrar
    if (selectedModule !== moduloCargado) {
        cargarDatosModulo(selectedModule, resetPage);
        return;
    }

    filteredData = odometroTable.filterRows(data, {
        query: globalQuery,
        columnFilters,
        predicate: row => !unidadesEnReparacion.includes(row.economico)
            && row.modulo === selectedModule
    });

    if (!odometroTable.hasActiveSort()) ordenarPorDefecto(filteredData);
    if (resetPage) currentPage = 1;
    renderTable();
}

document.addEventListener('DOMContentLoaded', () => {
    const selectModule = document.getElementById('module-filter-select');
    const params = new URLSearchParams(window.location.search);
    const returnedEconomico = params.get('orden_eliminada');

    if (returnedEconomico) {
        const enReparacion = obtenerUnidadesEnReparacion()
            .filter(economico => String(economico) !== returnedEconomico);
        localStorage.setItem('rtp_unidades_en_reparacion', JSON.stringify(enReparacion));

        const filtroEconomico = document.querySelector('#odometro-table .column-filter[data-col="economico"]');
        if (filtroEconomico) filtroEconomico.value = returnedEconomico;

        window.history.replaceState(null, '', window.location.pathname);
    }

    if (selectModule && selectModule.value) filterTable();
});

function exportToExcel() {
    const selectedModule = document.getElementById('module-filter-select').value;
    if (!selectedModule) { showToast("⚠️ ❌ Seleccione un Módulo.", "error", 3000); return; }
    showToast(`📊 📥 Exportando Excel del Módulo ${selectedModule}...`, "info", 4000);

    const exportData = filteredData.map((row, index) => ({
        "No.": index + 1, "Estado de unidad": row.estado, "Servicio": row.servicio || 'RTP', "Económico": row.economico, "Modelo": row.modelo, "Últ. Mant. Fecha": row.fechaMant, "Últ. Mant. Km": row.kmMant || '0', "Km Odómetro": row.kmActual, "Km Acumulado": row.kmAcum, "Estado Mant.": row.siguienteServicio
    }));
    const ws = XLSX.utils.json_to_sheet(exportData);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "Odómetro");
    XLSX.writeFile(wb, `Reporte_Odometro_Modulo_${selectedModule}.xlsx`);
}

function exportToPDF() {
    const selectedModule = document.getElementById('module-filter-select').value;
    if (!selectedModule) { showToast("⚠️ ❌ Seleccione un Módulo.", "error", 3000); return; }
    showToast(`📄 🖨️ Generando PDF del Módulo ${selectedModule}...`, "info", 4000);

    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('landscape'); 
    const logo = new Image();
    logo.src = '/static/img/logos/logo-rtp.png';
    
    logo.onload = function() { generarPDF(logo); };
    logo.onerror = function() { generarPDF(null); };

    function generarPDF(logoImg) {
        const pageWidth = doc.internal.pageSize.getWidth();
        if (logoImg) doc.addImage(logoImg, 'PNG', 14, 10, 35, 20);
        
        doc.setFontSize(14); doc.setFont("helvetica", "bold"); doc.setTextColor(0, 147, 69);
        doc.text("RED DE TRANSPORTE DE PASAJEROS (RTP)", pageWidth / 2, 16, { align: "center" });
        doc.setFontSize(12); doc.setTextColor(50, 50, 50);
        doc.text("MÓDULO: " + selectedModule, pageWidth / 2, 24, { align: "center" });

        const bodyData = filteredData.map((row, index) => [
            (index + 1).toString(), row.estado, row.servicio || 'RTP', row.economico, row.modelo, row.fechaMant, row.kmMant || '0', row.kmActual, row.kmAcum, row.siguienteServicio
        ]);

        doc.autoTable({
            startY: 35,
            head: [['#', 'Estado de unidad', 'Servicio', 'Económico', 'Modelo / Unidad', 'Últ. Mant. Fecha', 'Últ. Mant. Km', 'Km Odómetro', 'Km Acum.', 'Estado Mantenimiento']],
            body: bodyData,
            theme: 'grid',
            headStyles: { fillColor: [0, 147, 69], textColor: [255, 255, 255], halign: 'center' },
            bodyStyles: { fontSize: 8, halign: 'center' },
            alternateRowStyles: { fillColor: [245, 245, 245] }
        });

        const blob = doc.output('blob');
        window.open(URL.createObjectURL(blob), '_blank');
    }
}

function abrirReportes() {
    const selectedModule = document.getElementById('module-filter-select').value;
    if (!selectedModule) {
        showToast("⚠️ ❌ Seleccione un Módulo primero para ver sus reportes.", "error", 3000);
        return;
    }
    showToast(`📈 📊 Abriendo módulo de reportes para el Módulo ${selectedModule}...`, "info", 3000);
}