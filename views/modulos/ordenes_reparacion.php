<?php
// views/modulos/ordenes_reparacion.php
require_once __DIR__ . '/../../helpers/semaforo_helper.php';
?>
<link rel="stylesheet" href="/static/css/components/table/module-empty-state.css?v=6.0">
<link rel="stylesheet" href="/static/css/components/table/master-table-layout.css?v=14.0">
<link rel="stylesheet" href="/static/css/components/table/data-table.css?v=14.0">
<link rel="stylesheet" href="/static/css/components/table/pagination-fab.css?v=7.0">
<link rel="stylesheet" href="/static/css/modulos/ordenes_reparacion.css?v=8.6">

<input type="hidden" id="delete-order-csrf-token" value="<?php echo htmlspecialchars((string) ($deleteOrderCsrfToken ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
<div class="module-sticky-header ordenes-module-header" id="sticky-panel">
    <div class="header-content-inline">
        <div class="inline-title">
            <h2>📋 Parque Vehicular - Órdenes de Reparación</h2>
        </div>

        <div class="module-selector-box">
            <span class="module-label">MÓDULO</span>
            <select id="module-filter-select" class="module-select-input" data-module-selector onchange="filtrarOrdenes()" <?php echo (!$puede_seleccionar_modulo) ? 'disabled' : ''; ?>>
                <option value="" <?php echo empty($moduloActivo) ? 'selected' : ''; ?>>- Seleccione -</option>
                <?php if ($puede_seleccionar_modulo): ?>
                    <option value="todos">Todos los módulos</option>
                <?php endif; ?>
                <?php
                    $modulosOpciones = $puede_seleccionar_modulo
                        ? range(1, 7)
                        : ($modulo_asignado !== null ? [(int) $modulo_asignado] : []);
                    foreach ($modulosOpciones as $numeroModulo):
                        $opcionModulo = str_pad((string) $numeroModulo, 2, '0', STR_PAD_LEFT);
                ?>
                    <option value="<?= $opcionModulo ?>" <?= ($moduloActivo === $opcionModulo) ? 'selected' : '' ?>>Módulo <?= $opcionModulo ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="inline-search">
            <input type="text" id="search-input" placeholder="🔍 Buscar por económico, orden..." onkeyup="filtrarOrdenes()">
        </div>
    </div>
</div>

<!-- TARJETA Y TABLA PRINCIPAL -->
<div class="management-card module-state-container master-card">
    <div id="ordenes-loading-state" class="module-empty-card" role="status" aria-live="polite">
        <span class="empty-icon">⏳</span>
        <h3>Preparando órdenes</h3>
        <p>Aplicando el módulo y los filtros seleccionados.</p>
    </div>
    <div id="ordenes-empty-state" class="module-empty-card" hidden>
        <span class="empty-icon">📋</span>
        <h3>Órdenes de reparación</h3>
        <p>Seleccione un módulo en la barra superior para consultar las órdenes de reparación.</p>
    </div>
    <div id="ordenes-no-records" class="module-empty-card no-records-card" hidden>
        <span class="empty-icon">📭</span>
        <h3>No hay registros</h3>
        <p>No hay órdenes de reparación para el módulo y los filtros seleccionados.</p>
    </div>
    <div class="table-wrapper master-table-wrapper" id="table-wrapper-container" style="display: none;">
        <table class="users-table excel-table" id="tabla-ordenes">
            <colgroup>
                <col data-width="3" style="width: 3%;">
                <col data-width="5" style="width: 5%;">
                <col id="col-modulo" data-width="5" style="width: 5%;">
                <col data-width="7" style="width: 7%;">
                <col data-width="6" style="width: 6%;">
                <col data-width="7" style="width: 7%;">
                <col data-width="6" style="width: 6%;">
                <col data-width="7" style="width: 7%;">
                <col data-width="7" style="width: 7%;">
                <col data-width="4" style="width: 4%;">
                <col data-width="6" style="width: 6%;">
                <col data-width="6" style="width: 6%;">
                <col data-width="7" style="width: 7%;">
                <col class="order-action-column" data-width="7" style="width: 7%;">
                <col class="order-action-column" data-width="5" style="width: 5%;">
                <col class="order-action-column" data-width="5" style="width: 5%;">
                <col class="order-action-column" data-width="7" style="width: 7%;">
            </colgroup>
            <thead>
                <tr class="header-row-1">
                    <th rowspan="2">#</th>
                    <th rowspan="2">Servicio</th>
                    <th rowspan="2" id="th-col-modulo">Módulo</th>
                    <th rowspan="2">Económico</th>
                    <th colspan="2" style="text-align: center; border-bottom: 1px solid rgba(255,255,255,0.2);">ODÓMETRO</th>
                    <th colspan="2" style="text-align: center; border-bottom: 1px solid rgba(255,255,255,0.2);">ÚLTIMO MANTENIMIENTO</th>
                    <th rowspan="2" class="order-km-accumulated-heading">Km<br>Acumulado</th>
                    <th rowspan="2">Días</th>
                    <th colspan="3" style="text-align: center; border-bottom: 1px solid rgba(255,255,255,0.2);">ORDEN DE REPARACIÓN</th>
                    <th rowspan="2">Imprimir</th>
                    <th rowspan="2">Editar</th>
                    <th rowspan="2">Eliminar</th>
                    <th rowspan="2" class="order-maintenance-toggle-heading">Entrada / Salida<br>Mantenimiento</th>
                </tr>
                <tr class="header-row-2">
                    <th>Fecha</th>
                    <th>Km</th>
                    <th>Fecha</th>
                    <th>Km</th>
                    <th>No. Orden</th>
                    <th>Fecha Alta</th>
                    <th>Tipo</th>
                </tr>
                <tr class="header-filter-row">
                    <th></th>
                    <th><input type="text" class="column-filter" placeholder="Servicio..." data-column-index="1" aria-label="Filtrar por servicio"></th>
                    <th id="th-filter-modulo"><input type="text" class="column-filter" placeholder="Módulo..." data-column-index="2" aria-label="Filtrar por módulo"></th>
                    <th><input type="text" class="column-filter" placeholder="Económico..." data-column-index="3" aria-label="Filtrar por económico"></th>
                    <th><input type="text" class="column-filter" placeholder="Fecha..." data-column-index="4" aria-label="Filtrar por fecha de odómetro"></th>
                    <th><input type="text" class="column-filter" placeholder="Km..." data-column-index="5" aria-label="Filtrar por kilómetros de odómetro"></th>
                    <th><input type="text" class="column-filter" placeholder="Fecha..." data-column-index="6" aria-label="Filtrar por fecha del último mantenimiento"></th>
                    <th><input type="text" class="column-filter" placeholder="Km..." data-column-index="7" aria-label="Filtrar por kilómetros del último mantenimiento"></th>
                    <th><input type="text" class="column-filter" placeholder="Acumulado..." data-column-index="8" aria-label="Filtrar por kilometraje acumulado"></th>
                    <th><input type="text" class="column-filter" placeholder="Días..." data-column-index="9" aria-label="Filtrar por días"></th>
                    <th><input type="text" class="column-filter" placeholder="Orden..." data-column-index="10" aria-label="Filtrar por número de orden"></th>
                    <th><input type="text" class="column-filter" placeholder="Fecha..." data-column-index="11" aria-label="Filtrar por fecha de alta"></th>
                    <th><input type="text" class="column-filter" placeholder="Tipo..." data-column-index="12" aria-label="Filtrar por tipo de servicio"></th>
                    <th></th>
                    <th></th>
                    <th></th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="body-ordenes">
                <?php if (!empty($ordenes)): ?>
                    <?php foreach ($ordenes as $index => $ord): 
                        $perfilMantenimiento = obtenerPerfilMantenimientoPHP(
                            $ord['modelo'],
                            isset($pdo) && $pdo instanceof PDO ? $pdo : null,
                            $ord['economico']
                        );
                        $pdfFile = $perfilMantenimiento['manual'] ?? null;
                        $colorClass = $ord['color'] ?? 'verde';
                        $tipoServicioEtiqueta = $ord['tipo_servicio'] === 'Datos no disponibles o sin registrar'
                            ? 'Sin datos'
                            : $ord['tipo_servicio'];
                        $servicioEsMetrobus = ($ord['servicio'] ?? 'RTP') === 'METROBUS';
                        $servicioEtiqueta = $servicioEsMetrobus ? 'Metrobús' : 'RTP';
                        $servicioLogo = $servicioEsMetrobus
                            ? '/static/img/servicio/metrobus.png'
                            : '/static/img/servicio/rtp.png';
                        $editUrl = '/orden-reparacion?' . http_build_query([
                            'economico' => $ord['economico'],
                            'modulo' => $ord['modulo'],
                            'editar' => '1',
                            'origen' => 'ordenes',
                        ]);
                    ?>
                        <tr class="row-semaforo-<?php echo $colorClass; ?>" data-modulo="<?php echo htmlspecialchars($ord['modulo']); ?>">
                            <td style="text-align: center; font-weight: bold; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                            <td class="service-logo-cell" style="text-align: center;">
                                <img src="<?php echo $servicioLogo; ?>" alt="<?php echo $servicioEtiqueta; ?>" title="<?php echo $servicioEtiqueta; ?>" width="28" height="28">
                            </td>
                            <td style="text-align: center; font-weight: bold; color: var(--rtp-green);" class="td-modulo">Mód. <?php echo htmlspecialchars($ord['modulo']); ?></td>
                            <td class="order-economico-cell" style="text-align: center; font-weight: bold;"><?php echo htmlspecialchars($ord['economico']); ?></td>
                            <td class="order-date-cell" style="text-align: center;"><?php echo htmlspecialchars($ord['fecha_odo']); ?></td>
                            <td class="order-numeric-cell" style="text-align: center;"><?php echo htmlspecialchars($ord['km_odo']); ?></td>
                            <td class="order-date-cell" style="text-align: center;"><?php echo htmlspecialchars($ord['fecha_mant']); ?></td>
                            <td class="order-numeric-cell" style="text-align: center;"><?php echo htmlspecialchars($ord['km_mant']); ?></td>
                            <td class="order-numeric-cell" style="text-align: center;"><?php echo htmlspecialchars($ord['km_acum']); ?></td>
                            <td class="order-numeric-cell" style="text-align: center; font-weight: bold;"><?php echo htmlspecialchars($ord['dias']); ?></td>
                            <td class="order-numeric-cell" style="text-align: center;"><span style="color: #ef4444; font-weight: bold;"><?php echo htmlspecialchars($ord['no_orden']); ?></span></td>
                            <td class="order-date-cell" style="text-align: center;"><?php echo htmlspecialchars($ord['fecha_alta']); ?></td>
                            <td class="order-maintenance-type-cell" style="text-align: center;">
                                <span class="semaforo-badge-cell order-maintenance-type-badge <?php echo $colorClass; ?>">
                                    <?php echo htmlspecialchars($tipoServicioEtiqueta); ?>
                                </span>
                            </td>
                            <td class="order-action-cell order-print-actions">
                                <div class="order-actions-stack">
                                    <button onclick="generarOrdenPDF('<?php echo $ord['economico']; ?>', '<?php echo $ord['modulo']; ?>', '<?php echo addslashes($ord['modelo']); ?>', '<?php echo $ord['km_odo']; ?>', '<?php echo addslashes($ord['tipo_servicio']); ?>', '<?php echo $ord['no_orden']; ?>', '<?php echo $ord['fecha_odo']; ?>')" class="btn-action-icon" title="Generar Orden de Mantenimiento en PDF" aria-label="Generar Orden de Mantenimiento en PDF">📄</button>
                                    <?php if ($pdfFile !== null): ?>
                                    <a href="/assets/pdfs_gsp/<?php echo rawurlencode($pdfFile); ?>" target="_blank" rel="noopener noreferrer" class="btn-action-icon" title="Abrir Manual G.S.P. (<?php echo htmlspecialchars($ord['modelo']); ?>)" aria-label="Abrir Manual G.S.P.">🖨️</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="order-action-cell">
                                <a href="<?php echo htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn-action-icon" title="Editar Orden" aria-label="Editar Orden">✏️</a>
                            </td>
                            <td class="order-action-cell">
                                <button onclick="eliminarOrden('<?php echo $ord['economico']; ?>')" class="btn-action-icon delete" title="Cancelar y devolver al Odómetro">🗑️</button>
                            </td>
                            <td class="order-action-cell"><button onclick="toggleEstadoMant('<?php echo $ord['economico']; ?>')" class="btn-action-icon" title="Entrada / Salida Mantenimiento" aria-label="Entrada / Salida Mantenimiento">🔄</button></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="pagination-wrapper module-pagination-hidden" id="ordenes-pagination-wrapper">
        <div class="pagination-container" id="ordenes-pagination-controls"></div>
    </div>
</div>

<script>
    let paginaOrdenes = 1;
    const filasPorPaginaOrdenes = 50;

    // 🟢 Filtrado estricto por Módulo corregido
    function filtrarOrdenes(resetPage = true) {
        const selectModulo = document.getElementById('module-filter-select');
        const inputBusqueda = document.getElementById('search-input');
        const loadingState = document.getElementById('ordenes-loading-state');
        const emptyState = document.getElementById('ordenes-empty-state');
        const noRecordsState = document.getElementById('ordenes-no-records');
        const tableWrapper = document.getElementById('table-wrapper-container');
        
        const moduloSeleccionado = selectModulo ? selectModulo.value.trim() : '';
        const textoBusqueda = inputBusqueda ? inputBusqueda.value.toLowerCase().trim() : '';
        if (loadingState) loadingState.hidden = true;

        if (!moduloSeleccionado) {
            paginaOrdenes = 1;
            if (emptyState) emptyState.hidden = false;
            if (noRecordsState) noRecordsState.hidden = true;
            if (tableWrapper) tableWrapper.style.display = 'none';
            renderPaginationFAB('ordenes-pagination-controls', 0, filasPorPaginaOrdenes, 1, () => {});
            if (typeof setTableModuleActive === 'function') setTableModuleActive(false);
            return;
        }

        if (resetPage) paginaOrdenes = 1;
        if (emptyState) emptyState.hidden = true;

        const esTodos = moduloSeleccionado === 'todos';
        
        const colModulo = document.getElementById('col-modulo');
        const thModulo = document.getElementById('th-col-modulo');
        const thFiltroModulo = document.getElementById('th-filter-modulo');
        const celdasModulo = document.querySelectorAll('.td-modulo');
        
        if (colModulo) colModulo.style.display = esTodos ? '' : 'none';
        if (thModulo) thModulo.style.display = esTodos ? '' : 'none';
        if (thFiltroModulo) thFiltroModulo.style.display = esTodos ? '' : 'none';
        celdasModulo.forEach(td => {
            td.style.display = esTodos ? '' : 'none';
        });

        const columnas = Array.from(document.querySelectorAll('#tabla-ordenes colgroup col'));
        const anchoTotal = columnas.reduce((total, columna, indice) => (
            esTodos || indice !== 2 ? total + Number(columna.dataset.width || 0) : total
        ), 0);
        columnas.forEach((columna, indice) => {
            const anchoBase = Number(columna.dataset.width || 0);
            columna.style.width = !esTodos && indice === 2
                ? '0%'
                : `${(anchoBase / anchoTotal) * 100}%`;
        });

        const filtrosColumnas = Array.from(document.querySelectorAll('#tabla-ordenes .column-filter'))
            .map(input => ({
                indice: Number(input.dataset.columnIndex),
                valor: input.value.toLowerCase().trim()
            }))
            .filter(filtro => filtro.valor && (esTodos || filtro.indice !== 2));

        const filas = Array.from(document.querySelectorAll('#tabla-ordenes tbody tr'))
            .filter(fila => !fila.classList.contains('table-end-filler'));
        const filasCoincidentes = [];
        
        filas.forEach(fila => {
            const moduloFila = fila.getAttribute('data-modulo') ? fila.getAttribute('data-modulo').trim() : '';
            const textoFila = fila.innerText.toLowerCase();
            
            const moduloCoincide = esTodos || parseInt(moduloFila, 10) === parseInt(moduloSeleccionado, 10);
            const textoCoincide = !textoBusqueda || textoFila.includes(textoBusqueda);
            const columnasCoinciden = filtrosColumnas.every(filtro => {
                const celda = fila.cells[filtro.indice];
                const valorCelda = filtro.indice === 1
                    ? celda?.querySelector('img')?.alt || ''
                    : celda?.textContent || '';
                return valorCelda.toLowerCase().includes(filtro.valor);
            });
            
            if (moduloCoincide && textoCoincide && columnasCoinciden) {
                filasCoincidentes.push(fila);
            } else {
                fila.style.display = 'none'; 
            }
        });

        const totalPaginas = Math.max(1, Math.ceil(filasCoincidentes.length / filasPorPaginaOrdenes));
        if (paginaOrdenes > totalPaginas) paginaOrdenes = totalPaginas;
        const inicio = (paginaOrdenes - 1) * filasPorPaginaOrdenes;
        const filasVisibles = filasCoincidentes.slice(inicio, inicio + filasPorPaginaOrdenes);
        filasCoincidentes.forEach((fila, indice) => {
            if (fila.cells[0]) fila.cells[0].textContent = String(indice + 1);
            fila.style.display = filasVisibles.includes(fila) ? '' : 'none';
        });

        const hayRegistros = filasCoincidentes.length > 0;
        if (noRecordsState) noRecordsState.hidden = hayRegistros;
        if (tableWrapper) tableWrapper.style.display = hayRegistros ? '' : 'none';
        if (typeof setTableModuleActive === 'function') setTableModuleActive(hayRegistros);
        renderPaginationFAB(
            'ordenes-pagination-controls',
            filasCoincidentes.length,
            filasPorPaginaOrdenes,
            paginaOrdenes,
            pagina => {
                paginaOrdenes = pagina;
                filtrarOrdenes(false);
            }
        );
        if (hayRegistros && typeof updateTableEndFiller === 'function') {
            const columnasVisibles = Array.from(document.querySelectorAll('#tabla-ordenes colgroup col'))
                .filter(columna => getComputedStyle(columna).display !== 'none').length;
            updateTableEndFiller(tableWrapper, document.getElementById('tabla-ordenes'), columnasVisibles);
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#tabla-ordenes .column-filter').forEach(input => {
            input.addEventListener('input', () => filtrarOrdenes());
        });
        filtrarOrdenes();
    });

    // 🟢 Confirmación con Toast Bloqueante en lugar de confirm() nativo
    function eliminarOrden(economico) {
        showToast(
            `⚠️ ¿Estás seguro de cancelar la orden del económico <b>${economico}</b>?<br>La unidad regresará al odómetro; la orden se conservará en el historial.`,
            'error',
            0,
            [
                {
                    text: '❌ Tache',
                    class: 'btn-secondary',
                    callback: (close) => close()
                },
                {
                    text: '✅ Palomita',
                    class: 'btn-primary',
                    callback: (close) => {
                        close();
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = '/eliminar-orden';

                        [
                            ['eco', economico],
                            ['csrf_token', document.getElementById('delete-order-csrf-token')?.value || '']
                        ].forEach(([name, value]) => {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = name;
                            input.value = value;
                            form.appendChild(input);
                        });

                        document.body.appendChild(form);
                        form.submit();
                    }
                }
            ],
            true // Bloqueante modal
        );
    }
</script>

<script src="/static/js/components/pagination-fab.js?v=11.0"></script>
<script src="/static/js/modulos/ordenes_reparacion.js?v=2.0"></script>