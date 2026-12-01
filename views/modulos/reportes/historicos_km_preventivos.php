<?php
// views/modulos/reportes/historicos_km_preventivos.php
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

$reporteHistorialData = [];
$errorSqlHistoricos = null;

if (isset($pdoStaging)) {
    $sqlHistoricos = "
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
        ),
        manttos_al_corte AS (
            SELECT 
                mp.pv_eco,
                mp.mantenimiento_fecha::date AS fecha_mant,
                mp.mantenimiento_km AS km_mant,
                mp.mantenimiento_cve AS cve_mant
            FROM public.mantenimiento_pv mp
            WHERE mp.mantenimiento_fecha::date <= :fecha_corte
            UNION ALL
            SELECT 
                mbm.pv_eco,
                mbm.mb_fecha::date AS fecha_mant,
                mbm.mb_km AS km_mant,
                mbm.mb_cve AS cve_mant
            FROM public.mb_mantto_pv mbm
            WHERE mbm.mb_fecha::date <= :fecha_corte
        ),
        ultimo_mantto AS (
            SELECT DISTINCT ON (pv_eco)
                pv_eco,
                fecha_mant,
                km_mant
            FROM manttos_al_corte
            ORDER BY pv_eco, fecha_mant DESC, cve_mant DESC
        ),
        conteo_servicios AS (
            SELECT 
                pv_eco,
                COUNT(*) AS total_servicios
            FROM manttos_al_corte
            GROUP BY pv_eco
        ),
        orden_abierta_corte AS (
            SELECT DISTINCT ON (mor.pv_eco)
                mor.pv_eco,
                mor.orden_reparacion_fecha::date AS orden_fecha,
                COALESCE(mor.orden_reparacion_numero::text, mor.orden_reparacion_cve::text) AS orden_folio
            FROM public.mantenimiento_orden_reparacion mor
            WHERE mor.srv = mor.mod_clave
              AND mor.orden_reparacion_fecha::date <= :fecha_corte
              AND (mor.orden_reparacion_fecha_sale_taller IS NULL OR mor.orden_reparacion_fecha_sale_taller::date > :fecha_corte)
              AND mor.orden_reparacion_status = 1
            ORDER BY mor.pv_eco, mor.orden_reparacion_fecha DESC, mor.orden_reparacion_cve DESC
        )
        SELECT 
            LPAD(u.pv_modulo::text, 2, '0') AS modulo,
            u.pv_eco::text AS economico,
            COALESCE(TO_CHAR(odo.fecha_odo, 'YYYY-MM-DD'), '') AS fecha_odo,
            COALESCE(odo.km_odo, 0) AS odometro,
            CASE 
                WHEN odo.km_odo IS NOT NULL AND mant.km_mant IS NOT NULL 
                THEN ROUND((odo.km_odo - mant.km_mant)::numeric, 2)
                ELSE 0
            END AS km_acumulado,
            COALESCE(TO_CHAR(ord.orden_fecha, 'YYYY-MM-DD'), '') AS orden_fecha,
            COALESCE(ord.orden_folio, '') AS orden_folio,
            COALESCE(TO_CHAR(mant.fecha_mant, 'YYYY-MM-DD'), '') AS ultimo_mant_fecha,
            COALESCE(mant.km_mant, 0) AS ultimo_mant_km,
            COALESCE(cs.total_servicios, 0) AS servicios_efectuados
        FROM unidades_activas u
        LEFT JOIN ultimo_odometro odo ON odo.pv_eco = u.pv_eco
        LEFT JOIN ultimo_mantto mant ON mant.pv_eco = u.pv_eco
        LEFT JOIN conteo_servicios cs ON cs.pv_eco = u.pv_eco
        LEFT JOIN orden_abierta_corte ord ON ord.pv_eco = u.pv_eco
        ORDER BY u.pv_modulo ASC, u.pv_eco ASC
    ";

    try {
        $stmt = $pdoStaging->prepare($sqlHistoricos);
        $stmt->execute([':fecha_corte' => $fechaCorte]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $reporteHistorialData[] = [
                'modulo'              => $row['modulo'],
                'fechaFiltro'         => $fechaCorte,
                'economico'           => $row['economico'],
                'fecha'               => $row['fecha_odo'],
                'odometro'            => (float) $row['odometro'],
                'kmAcumulado'         => (float) $row['km_acumulado'],
                'ordenFecha'          => $row['orden_fecha'],
                'ordenFolio'          => $row['orden_folio'],
                'ultimoMantFecha'     => $row['ultimo_mant_fecha'],
                'ultimoMantKm'        => (float) $row['ultimo_mant_km'],
                'serviciosEfectuados' => (int) $row['servicios_efectuados'],
            ];
        }
    } catch (\PDOException $e) {
        $errorSqlHistoricos = $e->getMessage();
        error_log('Error en históricos KM y preventivos: ' . $errorSqlHistoricos);
    }
}
?>
<link rel="stylesheet" href="/static/css/components/table/master-table-layout.css?v=6.0">
<link rel="stylesheet" href="/static/css/components/table/module-empty-state.css?v=4.0">
<link rel="stylesheet" href="/static/css/components/table/data-table.css?v=2.0">
<link rel="stylesheet" href="/static/css/components/table/pagination-fab.css?v=5.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/reportes.css?v=2.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/historicos_km_preventivos.css?v=3.0">

<div class="module-sticky-header" id="sticky-panel">
    <div class="header-content-inline">
        <div class="inline-title">
            <h2>📈 Históricos KM y Preventivos</h2>
        </div>

        <div class="module-selector-box">
            <span class="module-label">MÓDULO</span>
            <select id="rep-modulo-select" class="module-select-input" data-module-selector onchange="filtrarHistoricosKmPrev()" <?= (!$puede_seleccionar_modulo) ? 'disabled' : '' ?>>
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
            <button type="button" class="btn-export excel" onclick="exportarHistKmPrevExcel()">📊 Excel</button>
            <button type="button" class="btn-export pdf" onclick="exportarHistKmPrevPDF()">📄 PDF</button>
        </div>
    </div>
    <div class="report-filter-row">
        <label class="report-filter-field">
            <span>Fecha</span>
            <input type="date" id="rep-date-filter" value="<?= htmlspecialchars($fechaCorte, ENT_QUOTES, 'UTF-8') ?>">
        </label>
        <label class="report-filter-field report-economic-filter">
            <span>Económico</span>
            <input type="search" id="rep-search-input" placeholder="Todos" onkeydown="if(event.key==='Enter') filtrarHistoricosKmPrev()">
        </label>
        <div class="report-filter-actions">
            <button type="button" class="report-filter-button primary" onclick="filtrarHistoricosKmPrev()">Filtrar</button>
            <button type="button" class="report-filter-button" onclick="limpiarFiltrosHistKmPrev()">Cancelar</button>
        </div>
    </div>
</div>

<div class="management-card master-card">
    <div id="rep-empty-state" class="module-empty-card">
        <div class="empty-icon">📈</div>
        <h3>Históricos KM y Preventivos</h3>
        <p>Seleccione un módulo para revisar el acumulado de kilometraje y el historial de servicios preventivos por unidad.</p>
    </div>
    <div id="rep-no-records" class="module-empty-card no-records-card" hidden>
        <div class="empty-icon">📭</div>
        <h3>No hay registros</h3>
        <p>No se encontraron históricos para la fecha y filtros seleccionados.</p>
    </div>

    <div class="master-table-wrapper" id="rep-table-wrapper" style="display: none;">
        <table class="excel-table reporte-table" id="tabla-historicos-km-prev">
            <thead>
                <tr>
                    <th rowspan="2">#</th>
                    <th rowspan="2">ECONÓMICO</th>
                    <th colspan="2" class="group-header">ODÓMETRO</th>
                    <th rowspan="2">KILOMETRAJE ACUMULADO [Km]</th>
                    <th colspan="2" class="group-header">ORDEN DE MANTENIMIENTO</th>
                    <th colspan="2" class="group-header">ÚLTIMO MANTENIMIENTO</th>
                    <th rowspan="2">SERVICIOS EFECTUADOS</th>
                </tr>
                <tr>
                    <th>Fecha</th>
                    <th>Kilometraje [Km]</th>
                    <th>Fecha</th>
                    <th>Folio</th>
                    <th>Fecha</th>
                    <th>Kilometraje [Km]</th>
                </tr>
            </thead>
            <tbody id="tbody-historicos-km-prev"></tbody>
        </table>
    </div>
</div>

<div class="pagination-wrapper" id="rep-pagination-wrapper">
    <div class="pagination-container" id="rep-pagination-controls"></div>
</div>

<script>
    const repUserModulo = <?= json_encode($user_modulo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const repFechaCorteInicial = <?= json_encode($fechaCorte, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const reporteHistorialOdometro = <?= json_encode($reporteHistorialData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    <?php if ($errorSqlHistoricos): ?>
    console.error("SQL Error Históricos KM:", <?= json_encode($errorSqlHistoricos) ?>);
    <?php endif; ?>
</script>
<script src="/static/js/components/pagination-fab.js?v=7.0"></script>
<script src="/static/js/modulos/reportes/historicos_km_preventivos.js?v=6.0"></script>