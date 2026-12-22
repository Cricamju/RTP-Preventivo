<?php
// views/modulos/reportes/historicos_km_preventivos.php
$user_modulo = trim($_SESSION['modulo_usuario'] ?? '');
$modulo_asignado = rtpNormalizeModuleId($user_modulo);
$puede_seleccionar_modulo = rtpCanSelectAnyModule();
$rtpTableEnablePin = true;
$rtpPaginationWrapperId = 'rep-pagination-wrapper';
$rtpPaginationControlsId = 'rep-pagination-controls';

global $pdoStaging, $pdo;
if (!isset($pdoStaging) || !isset($pdo)) {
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
                p.pv_eco,
                p.pv_modelo,
                p.pv_tipo_servicio,
                p.pv_cve_marca_chasis_carroceria
            FROM public.pv p
            WHERE p.pv_estatus = 1
              AND p.pv_cve_tipo_unidad >= 2100
              AND p.pv_modulo BETWEEN 1 AND 7
              AND p.activo = TRUE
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
            CASE
                WHEN COALESCE(u.pv_tipo_servicio, mcc.tipo_servicio) = 1000 THEN 'METROBUS'
                ELSE 'RTP'
            END AS servicio,
            TRIM(CONCAT_WS(' ',
                m.marca_nombre,
                NULLIF(mcc.modelo_chasis, 'PENDIENTE'),
                NULLIF(mcc.modelo_carroceria, 'PENDIENTE'),
                u.pv_modelo::text
            )) AS modelo,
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
        LEFT JOIN public.pv_marca_chasis_carroceria mcc
            ON u.pv_cve_marca_chasis_carroceria = mcc.cve_marca_chasis_carroceria
        LEFT JOIN public.marca m
            ON mcc.cve_marca_chasis = m.marca_cve
        LEFT JOIN ultimo_odometro odo ON odo.pv_eco = u.pv_eco
        LEFT JOIN ultimo_mantto mant ON mant.pv_eco = u.pv_eco
        LEFT JOIN conteo_servicios cs ON cs.pv_eco = u.pv_eco
        LEFT JOIN orden_abierta_corte ord ON ord.pv_eco = u.pv_eco
        ORDER BY u.pv_modulo ASC, u.pv_eco ASC
    ";

    try {
        $stmt = $pdoStaging->prepare($sqlHistoricos);
        $stmt->execute([':fecha_corte' => $fechaCorte]);
        $catalogoUnidades = [];
        if ($pdo instanceof PDO) {
            try {
                $stmtCatalogo = $pdo->query("
                    SELECT pv_eco, pvo_marca, pvo_mod, pvo_modelo, modelo_catalogo
                    FROM public.cat_unidad_preventivo
                ");
                foreach ($stmtCatalogo->fetchAll(PDO::FETCH_ASSOC) as $unidadCatalogo) {
                    $catalogoUnidades[(int) $unidadCatalogo['pv_eco']] = $unidadCatalogo;
                }
            } catch (\PDOException $eCatalogo) {
                error_log('No se pudo cargar cat_unidad_preventivo para históricos KM: ' . $eCatalogo->getMessage());
            }
        }

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ecoId = (int) $row['economico'];
            if (isset($catalogoUnidades[$ecoId])) {
                $unidadCatalogo = $catalogoUnidades[$ecoId];
                $modeloNuevo = trim(implode(' ', array_filter([
                    $unidadCatalogo['pvo_marca'] ?? '',
                    $unidadCatalogo['pvo_mod'] ?? ''
                ])));
                if ($modeloNuevo !== '') {
                    $row['modelo'] = $modeloNuevo;
                }
            }

            $reporteHistorialData[] = [
                'modulo'              => $row['modulo'],
                'fechaFiltro'         => $fechaCorte,
                'economico'           => $row['economico'],
                'servicio'            => $row['servicio'],
                'modelo'              => $row['modelo'],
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
<?php include __DIR__ . '/../../components/table/styles.php'; ?>
<link rel="stylesheet" href="/static/css/modulos/reportes/reportes.css?v=8.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/historicos_km_preventivos.css?v=4.0">

<div class="module-sticky-header report-module-header" id="sticky-panel">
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
            <button type="button" class="btn-export report-filter-toggle" data-report-filter-toggle aria-expanded="false" aria-controls="report-filters">🔎 Filtros</button>
        </div>
    </div>
    <div class="report-filter-row" id="report-filters" hidden>
        <label class="report-filter-field">
            <span>Fecha</span>
            <input type="date" id="rep-date-filter" value="<?= htmlspecialchars($fechaCorte, ENT_QUOTES, 'UTF-8') ?>">
        </label>
        <label class="report-filter-field report-economic-filter">
            <span>Búsqueda general</span>
            <input type="search" id="rep-search-input" placeholder="Económico, modelo, servicio..." onkeydown="if(event.key==='Enter') filtrarHistoricosKmPrev()">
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
    <div class="master-table-wrapper" id="rep-table-wrapper" style="display: none;">
        <table class="excel-table reporte-table rtp-standard-table-columns" id="tabla-historicos-km-prev">
            <thead>
                <tr>
                    <th rowspan="2" class="pin-column" title="Fijar fila arriba">📌</th>
                    <th rowspan="2">#</th>
                    <th rowspan="2" data-sort-col="servicio">SERVICIO</th>
                    <th rowspan="2" data-sort-col="economico">ECONÓMICO</th>
                    <th rowspan="2" data-sort-col="modelo">MODELO / UNIDAD</th>
                    <th colspan="2" class="group-header">ODÓMETRO</th>
                    <th rowspan="2" data-sort-col="kmAcumulado">KILOMETRAJE ACUMULADO [Km]</th>
                    <th colspan="2" class="group-header">ORDEN DE MANTENIMIENTO</th>
                    <th colspan="2" class="group-header">ÚLTIMO MANTENIMIENTO</th>
                    <th rowspan="2" data-sort-col="serviciosEfectuados">SERVICIOS EFECTUADOS</th>
                </tr>
                <tr>
                    <th data-sort-col="fecha">Fecha</th>
                    <th data-sort-col="odometro">Kilometraje [Km]</th>
                    <th data-sort-col="ordenFecha">Fecha</th>
                    <th data-sort-col="ordenFolio">Folio</th>
                    <th data-sort-col="ultimoMantFecha">Fecha</th>
                    <th data-sort-col="ultimoMantKm">Kilometraje [Km]</th>
                </tr>
                <tr class="header-filter-row">
                    <th>-</th>
                    <th>-</th>
                    <th><input type="search" class="column-filter" placeholder="Servicio..." data-col="servicio"></th>
                    <th><input type="search" class="column-filter" placeholder="Económico..." data-col="economico"></th>
                    <th><input type="search" class="column-filter" placeholder="Modelo..." data-col="modelo"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="fecha"></th>
                    <th><input type="search" class="column-filter" placeholder="Km..." data-col="odometro"></th>
                    <th><input type="search" class="column-filter" placeholder="Acumulado..." data-col="kmAcumulado"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="ordenFecha"></th>
                    <th><input type="search" class="column-filter" placeholder="Folio..." data-col="ordenFolio"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="ultimoMantFecha"></th>
                    <th><input type="search" class="column-filter" placeholder="Km..." data-col="ultimoMantKm"></th>
                    <th><input type="search" class="column-filter" placeholder="Servicios..." data-col="serviciosEfectuados"></th>
                </tr>
            </thead>
            <tbody id="tbody-historicos-km-prev"></tbody>
        </table>
    </div>
    <?php include __DIR__ . '/../../components/table/pagination.php'; ?>
</div>

<?php include __DIR__ . '/../../components/table/comparison_fab.php'; ?>

<script>
    const repUserModulo = <?= json_encode($user_modulo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const repFechaCorteInicial = <?= json_encode($fechaCorte, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const reporteHistorialOdometro = <?= json_encode($reporteHistorialData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    <?php if ($errorSqlHistoricos): ?>
    console.error("SQL Error Históricos KM:", <?= json_encode($errorSqlHistoricos) ?>);
    <?php endif; ?>
</script>
<?php include __DIR__ . '/../../components/table/scripts.php'; ?>
<script src="/static/js/components/report-filter-toggle.js?v=1.0"></script>
<script src="/static/js/modulos/reportes/historicos_km_preventivos.js?v=9.0"></script>