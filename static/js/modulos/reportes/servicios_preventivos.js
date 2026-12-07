let registrosServicios = [];
let paginaServicios = 1;
const filasPorPaginaServicios = 50;
const tablaServicios = createRtpDataTable({
    tableId: 'tabla-servicios-preventivos',
    bodyId: 'tbody-servicios-preventivos',
    wrapperId: 'rep-table-wrapper',
    paginationWrapperId: 'rep-pagination-wrapper',
    paginationContainerId: 'rep-pagination-controls',
    rowsPerPage: filasPorPaginaServicios,
    searchInputId: 'rep-search-input',
    filterInputSelector: '#rep-filtro-valor',
    defaultSortColumn: 'fechaIngreso',
    getRowId: row => row.tableId,
    onFilterChange: () => filtrarServiciosPreventivos(),
    onSelectionChange: () => renderizarServiciosPreventivos(),
    onSortChange: (column, direction) => {
        registrosServicios = tablaServicios.sortRows(registrosServicios, column, direction);
        paginaServicios = 1;
        renderizarServiciosPreventivos();
    }
});

function normalizarRep(txt) {
    return (txt || '').toString().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

function fechaVisibleReporte(fecha) {
    if (!fecha) return '—';
    const [anio, mes, dia] = fecha.split('-');
    return `${dia}/${mes}/${anio}`;
}

function renderizarServiciosPreventivos() {
    const tbody = document.getElementById('tbody-servicios-preventivos');
    if (!tbody) return;

    tbody.innerHTML = '';
    if (!registrosServicios.length) {
        tablaServicios.renderEmptyState({
            icon: '🔎',
            title: 'No hay resultados',
            message: 'Ajuste los filtros para volver a ver servicios.'
        });
        return;
    }

    const pagina = tablaServicios.getPage(registrosServicios, selectedRowIds, paginaServicios);
    paginaServicios = pagina.currentPage;
    let indiceSinFijar = 0;

    pagina.rows.forEach(row => {
        const fijada = tablaServicios.isPinned(row);
        const tr = document.createElement('tr');
        if (fijada) tr.classList.add('row-pinned-top');
        tr.innerHTML = `
            <td>${fijada ? '📌' : (pagina.startIndex + indiceSinFijar++ + 1)}</td>
            <td><strong>${row.economico}</strong></td>
            <td>${row.noOrden}</td>
            <td>${row.tipoServicio}</td>
            <td>${fechaVisibleReporte(row.fechaCreacion)}</td>
            <td>${Number(row.kmCreacion).toLocaleString('es-MX', { maximumFractionDigits: 1 })}</td>
            <td>${fechaVisibleReporte(row.fechaIngreso)}</td>
            <td>${Number(row.kmIngreso).toLocaleString('es-MX', { maximumFractionDigits: 1 })}</td>
            <td>${fechaVisibleReporte(row.fechaSalida)}</td>
        `;
        tr.children[0].after(tablaServicios.createServiceCell(row.servicio));
        const modeloCell = document.createElement('td');
        modeloCell.textContent = row.modelo || '—';
        tr.children[2].after(modeloCell);
        tr.prepend(tablaServicios.createPinCell(row));
        tbody.appendChild(tr);
    });

    tablaServicios.updatePinnedRowOffsets();
    tablaServicios.renderPagination(pagina.unpinnedRows.length, pagina.currentPage, page => {
        paginaServicios = page;
        renderizarServiciosPreventivos();
    });
    updateTableEndFiller(
        document.getElementById('rep-table-wrapper'),
        document.getElementById('tabla-servicios-preventivos')
    );
}

function filtrarServiciosPreventivos() {
    const modulo = document.getElementById('rep-modulo-select')?.value || '';
    const criterio = document.getElementById('rep-criterio').value;
    const mes = document.getElementById('rep-mes').value;
    const anio = document.getElementById('rep-anio').value;
    const valorFiltro = normalizarRep(document.getElementById('rep-filtro-valor').value.trim());
    const emptyState = document.getElementById('rep-empty-state');
    const wrapper = document.getElementById('rep-table-wrapper');

    if (!modulo) {
        registrosServicios = [];
        paginaServicios = 1;
        if (emptyState) emptyState.hidden = false;
        if (wrapper) wrapper.style.display = 'none';
        if (typeof setTableModuleActive === 'function') setTableModuleActive(false);
        document.getElementById('tbody-servicios-preventivos').replaceChildren();
        tablaServicios.renderPagination(0, 1, () => {});
        return;
    }

    if (emptyState) emptyState.hidden = true;

    const fuente = typeof reporteServiciosPreventivos !== 'undefined'
        ? reporteServiciosPreventivos
        : [];
    const filtros = tablaServicios.readFilters();
    registrosServicios = tablaServicios.filterRows(
        fuente.map((row, index) => ({ ...row, tableId: index })),
        {
            query: filtros.query,
            columnFilters: filtros.columnFilters,
            predicate: row => {
                if (row.modulo !== modulo) return false;

                if (criterio === 'noOrden') {
                    return (row.fechaCreacion || '').startsWith(`${anio}-${mes}-`)
                        && (!valorFiltro || normalizarRep(row.noOrden).includes(valorFiltro));
                }

                const fecha = row[criterio] || '';
                return fecha.startsWith(`${anio}-${mes}-`)
                    && (!valorFiltro || normalizarRep(fechaVisibleReporte(fecha)).includes(valorFiltro));
            }
        }
    );

    paginaServicios = 1;
    if (wrapper) wrapper.style.display = 'block';
    if (typeof setTableModuleActive === 'function') setTableModuleActive(true);
    renderizarServiciosPreventivos();
}

function limpiarFiltrosServicios() {
    const hoy = new Date();
    document.getElementById('rep-criterio').value = 'fechaIngreso';
    document.getElementById('rep-mes').value = String(hoy.getMonth() + 1).padStart(2, '0');
    document.getElementById('rep-anio').value = String(hoy.getFullYear());
    document.getElementById('rep-filtro-valor').value = '';
    document.getElementById('rep-search-input').value = '';
    document.querySelectorAll('#tabla-servicios-preventivos .column-filter').forEach(input => {
        input.value = '';
    });
    filtrarServiciosPreventivos();
}

function exportarServiciosExcel() {
    if (!registrosServicios.length) {
        if (typeof showToast === 'function') showToast('⚠️ No hay datos para exportar.', 'warning', 3000);
        return;
    }

    const filas = registrosServicios.map(row => ({
        'Servicio': row.servicio,
        'Económico': row.economico,
        'Modelo / Unidad': row.modelo,
        'No. Orden Reparación': row.noOrden,
        'Tipo Servicio': row.tipoServicio,
        'Fecha de creación': row.fechaCreacion,
        'Kilometraje [Km]': row.kmCreacion,
        'Fecha ingreso a taller': row.fechaIngreso,
        'Kilometraje ingreso [Km]': row.kmIngreso,
        'Fecha sale de taller': row.fechaSalida
    }));
    const ws = XLSX.utils.json_to_sheet(filas);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Servicios Preventivos');
    XLSX.writeFile(wb, `Reporte_Servicios_Preventivos_Mod_${document.getElementById('rep-modulo-select').value}.xlsx`);
}

function exportarServiciosPDF() {
    if (!registrosServicios.length || !window.jspdf) {
        if (!registrosServicios.length && typeof showToast === 'function') {
            showToast('⚠️ No hay datos para imprimir.', 'warning', 3000);
        }
        return;
    }

    const modulo = document.getElementById('rep-modulo-select').value;
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('landscape');
    doc.text(`Reporte de Servicios Preventivos - Módulo ${modulo}`, 14, 14);
    doc.autoTable({
        startY: 20,
        head: [['Servicio', 'Económico', 'Modelo / Unidad', 'No. Orden Reparación', 'Tipo Servicio', 'Fecha creación', 'Km', 'Fecha ingreso', 'Km ingreso', 'Fecha salida']],
        body: registrosServicios.map(row => [
            row.servicio, row.economico, row.modelo, row.noOrden, row.tipoServicio, row.fechaCreacion,
            row.kmCreacion, row.fechaIngreso, row.kmIngreso, row.fechaSalida
        ]),
        styles: { fontSize: 7 },
        horizontalPageBreak: true,
        horizontalPageBreakRepeat: [0]
    });
    window.open(URL.createObjectURL(doc.output('blob')), '_blank');
}

document.addEventListener('DOMContentLoaded', () => {
    const modulo = document.getElementById('rep-modulo-select');
    const hoy = new Date();
    document.getElementById('rep-mes').value = String(hoy.getMonth() + 1).padStart(2, '0');
    document.getElementById('rep-anio').value = String(hoy.getFullYear());
    if (modulo && repUserModulo && repUserModulo !== 'central') {
        modulo.value = repUserModulo.padStart(2, '0');
    }
    filtrarServiciosPreventivos();
});