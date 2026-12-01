<?php
// views/modulos/reportes/historicos_dia_dia.php
$user_modulo = trim($_SESSION['modulo_usuario'] ?? '');
$modulo_asignado = rtpNormalizeModuleId($user_modulo);
$puede_seleccionar_modulo = rtpCanSelectAnyModule();

global $pdoStaging;
if (!isset($pdoStaging)) {
    require_once __DIR__ . '/../../../config/database.php';
}

$fechaCorte = $_GET['fecha'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaCorte)) {
    $fechaCorte = date('Y-m-d');
}

$reporteDiaDiaData = [];
$errorSqlDiaDia = null;

if (isset($pdoStaging)) {
    $sqlDiaDia = "
        WITH unidades_activas AS (
            SELECT DISTINCT ON (p.pv_modulo, p.pv_eco)
                p.pv_modulo,
                p.pv_eco
            FROM public.pv p
            WHERE p.pv_estatus = 1
              AND p.pv_cve_tipo_unidad >= 2100
              AND p.pv_modulo BETWEEN 1 AND 7
            ORDER BY p.pv_modulo, p.pv_eco
        ),
        lecturas_al_corte AS (
            SELECT 
                k.pv_eco,
                k.pv_km_fecha::date AS fecha_odo,
                k.pv_km_odometro_actual AS km_odo,
                k.pv_km_cve AS cve_odo
            FROM public.mantenimiento_pv_km_diario k
            WHERE k.pv_km_status = 1
              AND k.pv_km_fecha::date <= :fecha_corte
            UNION ALL
            SELECT 
                mbk.pv_eco,
                mbk.mb_km_fecha::date AS fecha_odo,
                mbk.mb_km_odometro_actual AS km_odo,
                mbk.mb_km_cve AS cve_odo
            FROM public.mb_pv_km_diario mbk
            WHERE mbk.mb_km_status = 1
              AND mbk.mb_km_fecha::date <= :fecha_corte
        ),
        ultimo_odometro AS (
            SELECT DISTINCT ON (pv_eco)
                pv_eco,
                fecha_odo,
                km_odo
            FROM lecturas_al_corte
            ORDER BY pv_eco, fecha_odo DESC, cve_odo DESC
        )
        SELECT 
            LPAD(u.pv_modulo::text, 2, '0') AS modulo,
            u.pv_eco::text AS economico,
            COALESCE(TO_CHAR(odo.fecha_odo, 'YYYY-MM-DD'), '') AS fecha_odo,
            COALESCE(odo.km_odo, 0) AS odometro
        FROM unidades_activas u
        LEFT JOIN ultimo_odometro odo ON odo.pv_eco = u.pv_eco
        ORDER BY u.pv_modulo ASC, u.pv_eco ASC
    ";

    try {
        $stmt = $pdoStaging->prepare($sqlDiaDia);
        $stmt->execute([':fecha_corte' => $fechaCorte]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $reporteDiaDiaData[] = [
                'modulo'    => $row['modulo'],
                'economico' => $row['economico'],
                'fecha'     => $row['fecha_odo'],
                'odometro'  => (float) $row['odometro'],
            ];
        }
    } catch (\PDOException $e) {
        $errorSqlDiaDia = $e->getMessage();
        error_log('Error en históricos KM día a día: ' . $errorSqlDiaDia);
    }
}
?>
<link rel="stylesheet" href="/static/css/components/table/master-table-layout.css?v=6.0">
<link rel="stylesheet" href="/static/css/components/table/module-empty-state.css?v=4.0">
<link rel="stylesheet" href="/static/css/components/table/data-table.css?v=2.0">
<link rel="stylesheet" href="/static/css/components/table/pagination-fab.css?v=5.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/reportes.css?v=2.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/historicos_dia_dia.css?v=3.0">

<div class="module-sticky-header" id="sticky-panel">
    <div class="header-content-inline">
        <div class="inline-title">
            <h2>📅 Históricos KM Día Día</h2>
        </div>

        <div class="module-selector-box">
            <span class="module-label">MÓDULO</span>
            <select id="rep-modulo-select" class="module-select-input" data-module-selector onchange="filtrarHistoricosDiaDia()" <?= (!$puede_seleccionar_modulo) ? 'disabled' : '' ?>>
                <option value="">- Seleccione -</option>
                <?php
                    $modulosOpciones = $puede_seleccionar_modulo
                        ? range(1, 7)
                        : ($modulo_asignado !== null ? [(int) $modulo_asignado] : []);
                    foreach ($modulosOpciones as $numeroModulo):
                    $opcionModulo = str_pad((string) $numeroModulo, 2, '0', STR_PAD_LEFT);
                ?>
                    <option value="<?= $opcionModulo ?>" <?= ($modulo_asignado === $opcionModulo) ? 'selected' : '' ?>>Módulo <?= $opcionModulo ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="inline-controls">
            <button type="button" class="btn-export excel" onclick="exportarDiaDiaExcel()">📊 Excel</button>
            <button type="button" class="btn-export pdf" onclick="exportarDiaDiaPDF()">📄 PDF</button>
        </div>
    </div>
    <div class="report-filter-row">
        <label class="report-filter-field">
            <span>Fecha</span>
            <input type="date" id="rep-date-filter" value="<?= htmlspecialchars($fechaCorte, ENT_QUOTES, 'UTF-8') ?>">
        </label>
        <label class="report-filter-field report-economic-filter">
            <span>Económico</span>
            <input type="search" id="rep-search-input" placeholder="Todos" onkeydown="if(event.key==='Enter') filtrarHistoricosDiaDia()">
        </label>
        <div class="report-filter-actions">
            <button type="button" class="report-filter-button primary" onclick="filtrarHistoricosDiaDia()">Filtrar</button>
            <button type="button" class="report-filter-button" onclick="limpiarFiltrosDiaDia()">Cancelar</button>
        </div>
    </div>
</div>

<div class="management-card master-card">
    <div id="rep-empty-state" class="module-empty-card">
        <div class="empty-icon">📅</div>
        <h3>Históricos KM Día Día</h3>
        <p>Seleccione un módulo para consultar el registro diario de odómetro y operación de las unidades.</p>
    </div>
    <div id="rep-no-records" class="module-empty-card no-records-card" hidden>
        <div class="empty-icon">📭</div>
        <h3>No hay registros</h3>
        <p>No se encontraron datos para la fecha y filtros seleccionados.</p>
    </div>

    <div class="master-table-wrapper" id="rep-table-wrapper" style="display: none;">
        <table class="excel-table reporte-table" id="tabla-historicos-dia-dia">
            <thead>
                <tr>
                    <th>#</th>
                    <th>ECONÓMICO</th>
                    <th>FECHA</th>
                    <th>ODÓMETRO</th>
                </tr>
            </thead>
            <tbody id="tbody-historicos-dia-dia"></tbody>
        </table>
    </div>
</div>

<div class="pagination-wrapper" id="rep-pagination-wrapper">
    <div class="pagination-container" id="rep-pagination-controls"></div>
</div>

<script>
    const repUserModulo = <?= json_encode($user_modulo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const repFechaCorteInicial = <?= json_encode($fechaCorte, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const reporteHistorialOdometro = <?= json_encode($reporteDiaDiaData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    <?php if ($errorSqlDiaDia): ?>
    console.error("SQL Error Históricos Día Día:", <?= json_encode($errorSqlDiaDia) ?>);
    <?php endif; ?>
</script>
<script src="/static/js/components/pagination-fab.js?v=7.0"></script>
<script src="/static/js/modulos/reportes/historicos_dia_dia.js?v=6.0"></script>