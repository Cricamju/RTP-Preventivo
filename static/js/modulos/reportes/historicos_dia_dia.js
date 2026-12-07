/* static/js/modulos/reportes/historicos_dia_dia.js */
let registrosDiaDia = [];
let paginaDiaDia = 1;
const filasPorPaginaDiaDia = 50;
const tablaDiaDia = createRtpDataTable({
    tableId: 'tabla-historicos-dia-dia',
    bodyId: 'tbody-historicos-dia-dia',
    wrapperId: 'rep-table-wrapper',
    paginationWrapperId: 'rep-pagination-wrapper',
    paginationContainerId: 'rep-pagination-controls',
    rowsPerPage: filasPorPaginaDiaDia,
    searchInputId: 'rep-search-input',
    defaultSortColumn: 'economico',
    getRowId: row => `${row.modulo}-${row.economico}`,
    onFilterChange: () => filtrarHistoricosDiaDia(false),
    onSelectionChange: () => renderizarDiaDia(),
    onSortChange: (column, direction) => {
        registrosDiaDia = tablaDiaDia.sortRows(registrosDiaDia, column, direction);
        paginaDiaDia = 1;
        renderizarDiaDia();
    }
});

function fechaVisibleDiaDia(fecha) {
    if (!fecha) return '—';
    const [anio, mes, dia] = fecha.split('-');
    return `${dia}/${mes}/${anio}`;
}

function fechaActualDiaDia() {
    if (typeof fechaReporteISO === 'function') {
        return fechaReporteISO(new Date());
    }
    const hoy = new Date();
    return `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;
}

function renderizarDiaDia() {
    const tbody = document.getElementById('tbody-historicos-dia-dia');
    if (!tbody) return;

    tbody.innerHTML = '';
    if (!registrosDiaDia.length) {
        tablaDiaDia.renderEmptyState({
            icon: '🔎',
            title: 'No hay resultados',
            message: 'Ajuste los filtros para volver a ver registros.'
        });
        return;
    }

    const pagina = tablaDiaDia.getPage(registrosDiaDia, selectedRowIds, paginaDiaDia);
    paginaDiaDia = pagina.currentPage;
    let indiceSinFijar = 0;

    pagina.rows.forEach(row => {
        const fijada = tablaDiaDia.isPinned(row);
        const tr = document.createElement('tr');
        if (fijada) tr.classList.add('row-pinned-top');
        tr.innerHTML = `
            <td>${fijada ? '📌' : (pagina.startIndex + indiceSinFijar++ + 1)}</td>
            <td><strong>${row.economico}</strong></td>
            <td>${fechaVisibleDiaDia(row.fecha)}</td>
            <td>${Number(row.odometro).toLocaleString('es-MX', { maximumFractionDigits: 2 })}</td>
        `;
        tr.children[0].after(tablaDiaDia.createServiceCell(row.servicio));
        const modeloCell = document.createElement('td');
        modeloCell.textContent = row.modelo || '—';
        tr.children[2].after(modeloCell);
        tr.prepend(tablaDiaDia.createPinCell(row));
        tbody.appendChild(tr);
    });

    tablaDiaDia.updatePinnedRowOffsets();
    tablaDiaDia.renderPagination(pagina.unpinnedRows.length, pagina.currentPage, page => {
        paginaDiaDia = page;
        renderizarDiaDia();
    });
    updateTableEndFiller(
        document.getElementById('rep-table-wrapper'),
        document.getElementById('tabla-historicos-dia-dia')
    );
}

function filtrarHistoricosDiaDia(revisarFecha = true) {
    const modulo = document.getElementById('rep-modulo-select')?.value || '';
    const fecha = document.getElementById('rep-date-filter').value;
    const emptyState = document.getElementById('rep-empty-state');
    const wrapper = document.getElementById('rep-table-wrapper');

    if (fecha && typeof repFechaCorteInicial !== 'undefined' && fecha !== repFechaCorteInicial) {
        if (!revisarFecha) return;
        const params = new URLSearchParams(window.location.search);
        params.set('fecha', fecha);
        if (modulo) params.set('modulo', modulo);
        window.location.search = params.toString();
        return;
    }

    if (!modulo) {
        registrosDiaDia = [];
        paginaDiaDia = 1;
        if (emptyState) emptyState.hidden = false;
        if (wrapper) wrapper.style.display = 'none';
        if (typeof setTableModuleActive === 'function') setTableModuleActive(false);
        document.getElementById('tbody-historicos-dia-dia').replaceChildren();
        tablaDiaDia.renderPagination(0, 1, () => {});
        return;
    }

    if (emptyState) emptyState.hidden = true;

    const fuente = typeof reporteHistorialOdometro !== 'undefined'
        ? reporteHistorialOdometro
        : [];
    const filtros = tablaDiaDia.readFilters();
    registrosDiaDia = tablaDiaDia.filterRows(fuente, {
        query: filtros.query,
        columnFilters: filtros.columnFilters,
        predicate: row => row.modulo === modulo
    });

    paginaDiaDia = 1;
    if (wrapper) wrapper.style.display = 'block';
    if (typeof setTableModuleActive === 'function') setTableModuleActive(true);
    renderizarDiaDia();
}

function limpiarFiltrosDiaDia() {
    document.getElementById('rep-date-filter').value = fechaActualDiaDia();
    document.getElementById('rep-search-input').value = '';
    document.querySelectorAll('#tabla-historicos-dia-dia .column-filter').forEach(input => {
        input.value = '';
    });
    filtrarHistoricosDiaDia();
}

function exportarDiaDiaExcel() {
    if (!registrosDiaDia.length) {
        if (typeof showToast === 'function') showToast('⚠️ No hay datos para exportar.', 'warning', 3000);
        return;
    }

    const filas = registrosDiaDia.map((row, index) => ({
        '#': index + 1,
        'Servicio': row.servicio,
        'Económico': row.economico,
        'Modelo / Unidad': row.modelo,
        'Fecha': row.fecha,
        'Odómetro': row.odometro
    }));
    const ws = XLSX.utils.json_to_sheet(filas);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Histórico diario');
    XLSX.writeFile(wb, `Historico_Odometro_Diario_Mod_${document.getElementById('rep-modulo-select').value}.xlsx`);
}

function exportarDiaDiaPDF() {
    if (!registrosDiaDia.length || !window.jspdf) {
        if (!registrosDiaDia.length && typeof showToast === 'function') {
            showToast('⚠️ No hay datos para imprimir.', 'warning', 3000);
        }
        return;
    }

    const modulo = document.getElementById('rep-modulo-select').value;
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('landscape');
    doc.text(`Parque Vehicular - Histórico de Kilometraje Diario - Módulo ${modulo}`, 14, 14);
    doc.autoTable({
        startY: 20,
        head: [['#', 'Servicio', 'Económico', 'Modelo / Unidad', 'Fecha', 'Odómetro [Km]']],
        body: registrosDiaDia.map((row, index) => [
            index + 1, row.servicio, row.economico, row.modelo, row.fecha, row.odometro
        ])
    });
    window.open(URL.createObjectURL(doc.output('blob')), '_blank');
}

document.addEventListener('DOMContentLoaded', () => {
    const modulo = document.getElementById('rep-modulo-select');
    const params = new URLSearchParams(window.location.search);
    const modParam = params.get('modulo');
    const fechaParam = params.get('fecha');

    document.getElementById('rep-date-filter').value = fechaParam || (typeof repFechaCorteInicial !== 'undefined' ? repFechaCorteInicial : fechaActualDiaDia());

    if (modulo) {
        if (modParam) {
            modulo.value = modParam.padStart(2, '0');
        } else if (repUserModulo && repUserModulo !== 'central') {
            modulo.value = repUserModulo.padStart(2, '0');
        }
    }
    filtrarHistoricosDiaDia();
});