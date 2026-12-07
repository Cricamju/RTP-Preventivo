/* static/js/modulos/reportes/historicos_km_preventivos.js */
let registrosHistKmPrev = [];
let paginaHistKmPrev = 1;
const filasPorPaginaHistKmPrev = 50;
const tablaHistKmPrev = createRtpDataTable({
    tableId: 'tabla-historicos-km-prev',
    bodyId: 'tbody-historicos-km-prev',
    wrapperId: 'rep-table-wrapper',
    paginationWrapperId: 'rep-pagination-wrapper',
    paginationContainerId: 'rep-pagination-controls',
    rowsPerPage: filasPorPaginaHistKmPrev,
    searchInputId: 'rep-search-input',
    defaultSortColumn: 'economico',
    getRowId: row => `${row.modulo}-${row.economico}`,
    onFilterChange: () => filtrarHistoricosKmPrev(false),
    onSelectionChange: () => renderizarHistKmPrev(),
    onSortChange: (column, direction) => {
        registrosHistKmPrev = tablaHistKmPrev.sortRows(registrosHistKmPrev, column, direction);
        paginaHistKmPrev = 1;
        renderizarHistKmPrev();
    }
});

function fechaVisibleHistKm(fecha) {
    if (!fecha) return '—';
    const [anio, mes, dia] = fecha.split('-');
    return `${dia}/${mes}/${anio}`;
}

function fechaActualHistKm() {
    if (typeof fechaReporteISO === 'function') {
        return fechaReporteISO(new Date());
    }
    const hoy = new Date();
    return `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;
}

function renderizarHistKmPrev() {
    const tbody = document.getElementById('tbody-historicos-km-prev');
    if (!tbody) return;

    tbody.innerHTML = '';
    if (!registrosHistKmPrev.length) {
        tablaHistKmPrev.renderEmptyState({
            icon: '🔎',
            title: 'No hay resultados',
            message: 'Ajuste los filtros para volver a ver registros.'
        });
        return;
    }

    const pagina = tablaHistKmPrev.getPage(registrosHistKmPrev, selectedRowIds, paginaHistKmPrev);
    paginaHistKmPrev = pagina.currentPage;
    let indiceSinFijar = 0;

    pagina.rows.forEach(row => {
        const fijada = tablaHistKmPrev.isPinned(row);
        const tr = document.createElement('tr');
        if (fijada) tr.classList.add('row-pinned-top');
        tr.innerHTML = `
            <td>${fijada ? '📌' : (pagina.startIndex + indiceSinFijar++ + 1)}</td>
            <td><strong>${row.economico}</strong></td>
            <td>${fechaVisibleHistKm(row.fecha)}</td>
            <td>${Number(row.odometro).toLocaleString('es-MX', { maximumFractionDigits: 2 })}</td>
            <td>${Number(row.kmAcumulado).toLocaleString('es-MX', { maximumFractionDigits: 2 })}</td>
            <td>${fechaVisibleHistKm(row.ordenFecha)}</td>
            <td>${row.ordenFolio || '—'}</td>
            <td>${fechaVisibleHistKm(row.ultimoMantFecha)}</td>
            <td>${Number(row.ultimoMantKm || 0).toLocaleString('es-MX', { maximumFractionDigits: 2 })}</td>
            <td>${row.serviciosEfectuados}</td>
        `;
        tr.children[0].after(tablaHistKmPrev.createServiceCell(row.servicio));
        const modeloCell = document.createElement('td');
        modeloCell.textContent = row.modelo || '—';
        tr.children[2].after(modeloCell);
        tr.prepend(tablaHistKmPrev.createPinCell(row));
        tbody.appendChild(tr);
    });

    tablaHistKmPrev.updatePinnedRowOffsets();
    tablaHistKmPrev.renderPagination(pagina.unpinnedRows.length, pagina.currentPage, page => {
        paginaHistKmPrev = page;
        renderizarHistKmPrev();
    });
    updateTableEndFiller(
        document.getElementById('rep-table-wrapper'),
        document.getElementById('tabla-historicos-km-prev')
    );
}

function filtrarHistoricosKmPrev(revisarFecha = true) {
    const modulo = document.getElementById('rep-modulo-select')?.value || '';
    const fecha = document.getElementById('rep-date-filter').value;
    const emptyState = document.getElementById('rep-empty-state');
    const wrapper = document.getElementById('rep-table-wrapper');

    // Si el usuario eligió una fecha distinta a la consultada en PHP, recargar con la nueva fecha de corte
    if (fecha && typeof repFechaCorteInicial !== 'undefined' && fecha !== repFechaCorteInicial) {
        if (!revisarFecha) return;
        const params = new URLSearchParams(window.location.search);
        params.set('fecha', fecha);
        if (modulo) params.set('modulo', modulo);
        window.location.search = params.toString();
        return;
    }

    if (!modulo) {
        registrosHistKmPrev = [];
        paginaHistKmPrev = 1;
        if (emptyState) emptyState.hidden = false;
        if (wrapper) wrapper.style.display = 'none';
        if (typeof setTableModuleActive === 'function') setTableModuleActive(false);
        document.getElementById('tbody-historicos-km-prev').replaceChildren();
        tablaHistKmPrev.renderPagination(0, 1, () => {});
        return;
    }

    if (emptyState) emptyState.hidden = true;

    const fuente = typeof reporteHistorialOdometro !== 'undefined'
        ? reporteHistorialOdometro
        : [];
    const filtros = tablaHistKmPrev.readFilters();
    registrosHistKmPrev = tablaHistKmPrev.filterRows(fuente, {
        query: filtros.query,
        columnFilters: filtros.columnFilters,
        predicate: row => row.modulo === modulo
    });

    paginaHistKmPrev = 1;
    if (wrapper) wrapper.style.display = 'block';
    if (typeof setTableModuleActive === 'function') setTableModuleActive(true);
    renderizarHistKmPrev();
}

function limpiarFiltrosHistKmPrev() {
    const hoy = fechaActualHistKm();
    document.getElementById('rep-date-filter').value = hoy;
    document.getElementById('rep-search-input').value = '';
    document.querySelectorAll('#tabla-historicos-km-prev .column-filter').forEach(input => {
        input.value = '';
    });
    filtrarHistoricosKmPrev();
}

function exportarHistKmPrevExcel() {
    if (!registrosHistKmPrev.length) {
        if (typeof showToast === 'function') showToast('⚠️ No hay datos para exportar.', 'warning', 3000);
        return;
    }

    const filas = registrosHistKmPrev.map((row, index) => ({
        '#': index + 1,
        'Servicio': row.servicio,
        'Económico': row.economico,
        'Modelo / Unidad': row.modelo,
        'Fecha odómetro': row.fecha,
        'Kilometraje [Km]': row.odometro,
        'Kilometraje acumulado [Km]': row.kmAcumulado,
        'Fecha orden mantenimiento': row.ordenFecha,
        'Folio': row.ordenFolio,
        'Fecha último mantenimiento': row.ultimoMantFecha,
        'Kilometraje último mantenimiento [Km]': row.ultimoMantKm,
        'Servicios efectuados': row.serviciosEfectuados
    }));
    const ws = XLSX.utils.json_to_sheet(filas);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Histórico KM y Preventivos');
    XLSX.writeFile(wb, `Historico_KM_Preventivos_Mod_${document.getElementById('rep-modulo-select').value}.xlsx`);
}

function exportarHistKmPrevPDF() {
    if (!registrosHistKmPrev.length || !window.jspdf) {
        if (!registrosHistKmPrev.length && typeof showToast === 'function') {
            showToast('⚠️ No hay datos para imprimir.', 'warning', 3000);
        }
        return;
    }

    const modulo = document.getElementById('rep-modulo-select').value;
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('landscape');
    doc.text(`Parque Vehicular - Histórico de Kilometraje y Servicios Preventivos - Módulo ${modulo}`, 14, 14);
    doc.autoTable({
        startY: 20,
        head: [['#', 'Servicio', 'Económico', 'Modelo / Unidad', 'Fecha odómetro', 'Odómetro [Km]', 'Km acumulado', 'Fecha orden', 'Folio', 'Fecha mant.', 'Km mant.', 'Servicios']],
        body: registrosHistKmPrev.map((row, index) => [
            index + 1, row.servicio, row.economico, row.modelo, row.fecha, row.odometro, row.kmAcumulado,
            row.ordenFecha, row.ordenFolio || '—', row.ultimoMantFecha, row.ultimoMantKm, row.serviciosEfectuados
        ]),
        styles: { fontSize: 7 },
        horizontalPageBreak: true,
        horizontalPageBreakRepeat: [0, 1]
    });
    window.open(URL.createObjectURL(doc.output('blob')), '_blank');
}

document.addEventListener('DOMContentLoaded', () => {
    const modulo = document.getElementById('rep-modulo-select');
    const params = new URLSearchParams(window.location.search);
    const modParam = params.get('modulo');
    const fechaParam = params.get('fecha');

    document.getElementById('rep-date-filter').value = fechaParam || (typeof repFechaCorteInicial !== 'undefined' ? repFechaCorteInicial : fechaActualHistKm());

    if (modulo) {
        if (modParam) {
            modulo.value = modParam.padStart(2, '0');
        } else if (repUserModulo && repUserModulo !== 'central') {
            modulo.value = repUserModulo.padStart(2, '0');
        }
    }
    filtrarHistoricosKmPrev();
});