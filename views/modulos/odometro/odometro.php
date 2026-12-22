<?php
// views/modulos/odometro.php
$user_modulo = isset($_SESSION['modulo_usuario']) ? trim($_SESSION['modulo_usuario']) : ''; 
$modulo_asignado = rtpNormalizeModuleId($user_modulo);
$puede_seleccionar_modulo = rtpCanSelectAnyModule();
$modulo_solicitado = rtpNormalizeModuleId($_GET['modulo'] ?? '');
$modulo_inicial = $puede_seleccionar_modulo
    ? ($modulo_solicitado ?? $modulo_asignado)
    : $modulo_asignado;
$rtpTableEnablePin = true;
?>
<?php include __DIR__ . '/../../components/table/styles.php'; ?>


<!-- PANEL STICKY -->
<div class="odometro-sticky-header module-sticky-header" id="sticky-panel">
    <div class="header-content-inline">
        <div class="inline-title">
            <h2>📊 Control de Odómetros</h2>
        </div>

        <div class="module-selector-box">
            <span class="module-label">MÓDULO</span>
            <select id="module-filter-select" class="module-select-input" data-module-selector onchange="filterTable()" <?php echo (!$puede_seleccionar_modulo) ? 'disabled' : ''; ?>>
                <option value="">- Seleccione -</option>
                <?php
                    $modulosOpciones = $puede_seleccionar_modulo
                        ? range(1, 7)
                        : ($modulo_asignado !== null ? [(int) $modulo_asignado] : []);
                    foreach ($modulosOpciones as $numeroModulo):
                    $opcionModulo = str_pad((string) $numeroModulo, 2, '0', STR_PAD_LEFT);
                ?>
                    <option value="<?= $opcionModulo ?>" <?= ($modulo_inicial === $opcionModulo) ? 'selected' : '' ?>>Módulo <?= $opcionModulo ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="inline-search">
            <input type="text" id="search-input" placeholder="🔍 Búsqueda general (económico, modelo...)">
        </div>

        <div class="inline-controls">
            <button class="btn-export excel" onclick="exportToExcel()">📊 Excel</button>
            <button class="btn-export pdf" onclick="exportToPDF()">📄 Imprimir</button>
            <button class="btn-export reportes" onclick="abrirReportes()">📈 Reportes</button>
        </div>
    </div>
</div>

<!-- TARJETA Y TABLA -->
<div class="management-card odometro-card master-card" data-selection-scope="<?php echo htmlspecialchars((string) ($_SESSION['username'] ?? 'default'), ENT_QUOTES, 'UTF-8'); ?>">
    <div id="odometro-empty-state" class="module-empty-card" <?php echo $modulo_inicial !== null ? 'hidden' : ''; ?>>
        <div class="empty-icon">📌</div>
        <h3>Seleccione un módulo</h3>
        <p>Por favor, seleccione un Módulo en la barra superior para consultar el parque vehicular.</p>
    </div>
    <div class="table-wrapper master-table-wrapper" id="table-wrapper-container" style="display: none;">
        <!-- views/modulos/odometro.php -->
<table class="users-table excel-table rtp-standard-table-columns" id="odometro-table">
    <colgroup>
        <col style="width: 3%;"> <!-- Anclar -->
        <col style="width: 3%;"> <!-- # -->
        <col style="width: 6%;"> <!-- Estado de unidad -->
        <col style="width: 5%;"> <!-- Logo RTP / MB -->
        <col style="width: 7%;"> <!-- Económico -->
        <col style="width: 19%;"> <!-- Modelo / Unidad -->
        <col style="width: 7%;"> <!-- Últ. Mant. Fecha -->
        <col style="width: 8%;"> <!-- Últ. Mant. Km -->
        <col style="width: 8%;"> <!-- Odómetro (Km) -->
        <col style="width: 7%;"> <!-- Km Acumulado -->
        <col style="width: 11%;"> <!-- Estado Mantenimiento -->
        <col style="width: 11%;"> <!-- Generar Documentos -->
        <col style="width: 5%;"> <!-- Detalles -->
    </colgroup>
    <thead>
        <!-- FILA 1: CABECERAS AGRUPADAS -->
        <tr>
            <th rowspan="2" title="Anclar esta unidad en la parte superior">📌</th>
            <th rowspan="2">#</th>
            <th rowspan="2" data-sort-col="estado" class="odometro-unit-status-header"><span>Estado de<br>unidad</span></th>
            <th rowspan="2" data-sort-col="servicio">Servicio</th>
            <th rowspan="2" data-sort-col="economico">Económico</th>
            <th rowspan="2" data-sort-col="modelo">Modelo / Unidad</th>
            <th colspan="2" class="group-header">ÚLTIMO MANTENIMIENTO</th>
            <th rowspan="2" data-sort-col="kmActual">Odómetro (Km)</th>
            <th rowspan="2" data-sort-col="kmAcum">Km Acum.</th>
            <th rowspan="2" data-sort-col="siguienteServicio">Estado Mantenimiento</th>
            <th rowspan="2" class="documents-header" title="Generar documentos">Generar<br>Documentos</th>
            <th rowspan="2">Detalles</th>
        </tr>
        <!-- FILA 2: SUB-COLUMNAS -->
        <tr>
            <th data-sort-col="fechaMant">Fecha</th>
            <th data-sort-col="kmMant">Kilometraje [Km]</th>
        </tr>
        <!-- FILA 3: FILTROS POR COLUMNA -->
        <tr class="header-filter-row">
            <th>-</th>
            <th>-</th>
            <th><input type="text" class="column-filter" placeholder="Estado..." data-col="estado"></th>
            <th>-</th>
            <th><input type="text" class="column-filter" placeholder="Filtrar..." data-col="economico"></th>
            <th><input type="text" class="column-filter" placeholder="Modelo..." data-col="modelo"></th>
            <th><input type="text" class="column-filter" placeholder="F. mant..." data-col="fechaMant"></th>
            <th><input type="text" class="column-filter" placeholder="Km mant..." data-col="kmMant"></th>
            <th><input type="text" class="column-filter" placeholder="Km odo..." data-col="kmActual"></th>
            <th><input type="text" class="column-filter" placeholder="Acum..." data-col="kmAcum"></th>
            <th><input type="text" class="column-filter" placeholder="Estado mant..." data-col="siguienteServicio"></th>
            <th>-</th>
            <th>-</th>
        </tr>
    </thead>
    <tbody id="odometro-body"></tbody>
</table>
    </div>
    <?php include __DIR__ . '/../../components/table/pagination.php'; ?>
</div>
<?php include __DIR__ . '/../../components/table/comparison_fab.php'; ?>

<?php include __DIR__ . '/../../components/table/scripts.php'; ?>
<script src="/static/js/modulos/odometro.js?v=67.0"></script>