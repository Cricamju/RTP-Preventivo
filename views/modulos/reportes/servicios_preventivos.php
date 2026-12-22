<?php
// views/modulos/reportes/servicios_preventivos.php
$user_modulo = trim($_SESSION['modulo_usuario'] ?? '');
$modulo_asignado = rtpNormalizeModuleId($user_modulo);
$puede_seleccionar_modulo = rtpCanSelectAnyModule();
$rtpTableEnablePin = true;
$rtpPaginationWrapperId = 'rep-pagination-wrapper';
$rtpPaginationControlsId = 'rep-pagination-controls';

require_once __DIR__ . '/../../../helpers/semaforo_helper.php';
global $pdoStaging, $pdo;
if (!isset($pdoStaging) || !isset($pdo)) {
    require_once __DIR__ . '/../../../config/database.php';
}

$reporteServiciosData = [];
$errorSqlServicios = null;

if (isset($pdoStaging)) {
    $sqlServicios = "
        SELECT 
            LPAD(mor.mod_clave::text, 2, '0') AS modulo,
            mor.pv_eco::text AS economico,
            CASE
                WHEN COALESCE(p.pv_tipo_servicio, mcc.tipo_servicio) = 1000 THEN 'METROBUS'
                ELSE 'RTP'
            END AS servicio,
            COALESCE(mor.orden_reparacion_numero::text, mor.orden_reparacion_cve::text) AS no_orden,
            TRIM(CONCAT_WS(' ', 
                m.marca_nombre, 
                NULLIF(mcc.modelo_chasis, 'PENDIENTE'), 
                NULLIF(mcc.modelo_carroceria, 'PENDIENTE'), 
                p.pv_modelo::text
            )) AS modelo,
            TO_CHAR(mor.orden_reparacion_fecha, 'YYYY-MM-DD') AS fecha_creacion,
            COALESCE(k.pv_km_odometro_actual, mbk.mb_km_odometro_actual, mp.mantenimiento_km, 0) AS km_creacion,
            TO_CHAR(COALESCE(mor.orden_reparacion_fecha_entra_taller, mor.orden_reparacion_fecha), 'YYYY-MM-DD') AS fecha_ingreso,
            COALESCE(mp.mantenimiento_km, k.pv_km_odometro_actual, mbk.mb_km_odometro_actual, 0) AS km_ingreso,
            COALESCE(TO_CHAR(mor.orden_reparacion_fecha_sale_taller, 'YYYY-MM-DD'), '') AS fecha_salida,
            CASE 
                WHEN mp.mantenimiento_km IS NULL
                  OR COALESCE(k.pv_km_odometro_actual, mbk.mb_km_odometro_actual) IS NULL
                  OR COALESCE(k.pv_km_odometro_actual, mbk.mb_km_odometro_actual) < mp.mantenimiento_km
                THEN NULL
                ELSE ROUND((COALESCE(k.pv_km_odometro_actual, mbk.mb_km_odometro_actual) - mp.mantenimiento_km)::numeric, 2)
            END AS km_acum
        FROM public.mantenimiento_orden_reparacion mor
        INNER JOIN public.pv p
        ON p.pv_eco = mor.pv_eco
        AND p.pv_estatus = 1
        AND p.pv_cve_tipo_unidad >= 2100
        LEFT JOIN public.pv_marca_chasis_carroceria mcc 
            ON p.pv_cve_marca_chasis_carroceria = mcc.cve_marca_chasis_carroceria
        LEFT JOIN public.marca m 
            ON mcc.cve_marca_chasis = m.marca_cve
        LEFT JOIN public.mantenimiento_pv_km_diario k 
            ON k.pv_km_cve = mor.pv_km_cve AND k.srv = mor.srv
        LEFT JOIN public.mb_pv_km_diario mbk 
            ON mbk.mb_km_cve = mor.pv_km_cve AND mbk.pv_eco = mor.pv_eco
        LEFT JOIN public.mantenimiento_pv mp 
            ON mp.mantenimiento_cve = mor.mantenimiento_cve AND mp.srv = mor.srv
        WHERE mor.srv = mor.mod_clave
          AND mor.orden_reparacion_fecha >= '2026-01-01'
        ORDER BY mor.mod_clave ASC, mor.orden_reparacion_fecha ASC, mor.orden_reparacion_numero ASC
    ";

    try {
        $stmt = $pdoStaging->query($sqlServicios);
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
                error_log('No se pudo cargar cat_unidad_preventivo para servicios preventivos: ' . $eCatalogo->getMessage());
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

            $semaforo = calcularSemaforoMantenimientoPHP(
                $row['km_acum'],
                $row['modelo'],
                is_numeric($row['km_acum']),
                $pdo instanceof PDO ? $pdo : null,
                $ecoId
            );

            $reporteServiciosData[] = [
                'modulo'        => $row['modulo'],
                'economico'     => $row['economico'],
                'servicio'      => $row['servicio'],
                'modelo'        => $row['modelo'],
                'noOrden'       => $row['no_orden'],
                'tipoServicio'  => $semaforo['texto'],
                'color'         => $semaforo['color'],
                'fechaCreacion' => $row['fecha_creacion'],
                'kmCreacion'    => (float) $row['km_creacion'],
                'fechaIngreso'  => $row['fecha_ingreso'],
                'kmIngreso'     => (float) $row['km_ingreso'],
                'fechaSalida'   => $row['fecha_salida'],
            ];
        }
    } catch (\PDOException $e) {
        $errorSqlServicios = $e->getMessage();
        error_log('Error en reporte servicios preventivos: ' . $errorSqlServicios);
    }
}
?>
<?php include __DIR__ . '/../../components/table/styles.php'; ?>
<link rel="stylesheet" href="/static/css/modulos/reportes/reportes.css?v=8.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/servicios_preventivos.css?v=4.0">

<div class="module-sticky-header report-module-header" id="sticky-panel">
    <div class="header-content-inline">
        <div class="inline-title">
            <h2>🛠️ Reporte de Servicios Preventivos</h2>
        </div>

        <div class="module-selector-box">
            <span class="module-label">MÓDULO</span>
            <select id="rep-modulo-select" class="module-select-input" data-module-selector onchange="filtrarServiciosPreventivos()" <?= (!$puede_seleccionar_modulo) ? 'disabled' : '' ?>>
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
            <button type="button" class="btn-export excel" onclick="exportarServiciosExcel()">📊 Excel</button>
            <button type="button" class="btn-export pdf" onclick="exportarServiciosPDF()">🖨️ Imprimir</button>
            <button type="button" class="btn-export report-filter-toggle" data-report-filter-toggle aria-expanded="false" aria-controls="report-filters">🔎 Filtros</button>
        </div>
    </div>
    <div class="report-filter-row" id="report-filters" hidden>
        <label class="report-filter-field">
            <span>Filtrar por</span>
            <select id="rep-criterio">
                <option value="fechaIngreso">Fecha ingreso a taller</option>
                <option value="noOrden">Folio</option>
                <option value="fechaSalida">Fecha salida de taller</option>
            </select>
        </label>
        <label class="report-filter-field">
            <span>Folio / fecha</span>
            <input type="search" id="rep-filtro-valor" placeholder="Opcional">
        </label>
        <label class="report-filter-field">
            <span>Mes</span>
            <select id="rep-mes">
                <option value="01">Enero</option><option value="02">Febrero</option>
                <option value="03">Marzo</option><option value="04">Abril</option>
                <option value="05">Mayo</option><option value="06">Junio</option>
                <option value="07">Julio</option><option value="08">Agosto</option>
                <option value="09">Septiembre</option><option value="10">Octubre</option>
                <option value="11">Noviembre</option><option value="12">Diciembre</option>
            </select>
        </label>
        <label class="report-filter-field">
            <span>Año</span>
            <input type="number" id="rep-anio" min="2020" max="2100">
        </label>
        <label class="report-filter-field report-economic-filter">
            <span>Búsqueda general</span>
            <input type="search" id="rep-search-input" placeholder="Económico, modelo, servicio...">
        </label>
        <div class="report-filter-actions">
            <button type="button" class="report-filter-button primary" onclick="filtrarServiciosPreventivos()">Filtrar</button>
            <button type="button" class="report-filter-button" onclick="limpiarFiltrosServicios()">Cancelar</button>
        </div>
    </div>
</div>

<div class="management-card master-card">
    <div id="rep-empty-state" class="module-empty-card">
        <div class="empty-icon">🛠️</div>
        <h3>Servicios Preventivos</h3>
        <p>Seleccione un módulo para consultar y exportar el detalle de servicios preventivos programados y ejecutados.</p>
    </div>
    <div class="master-table-wrapper" id="rep-table-wrapper" style="display: none;">
        <table class="excel-table reporte-table rtp-standard-table-columns" id="tabla-servicios-preventivos">
            <thead>
                <tr>
                    <th rowspan="2" class="pin-column" title="Fijar fila arriba">📌</th>
                    <th rowspan="2">#</th>
                    <th rowspan="2" data-sort-col="servicio">SERVICIO</th>
                    <th rowspan="2" data-sort-col="economico">ECONÓMICO</th>
                    <th rowspan="2" data-sort-col="modelo">MODELO / UNIDAD</th>
                    <th colspan="4" class="group-header">FOLIO</th>
                    <th colspan="2" class="group-header">INGRESO A TALLER</th>
                    <th rowspan="2" data-sort-col="fechaSalida">FECHA SALE DE TALLER</th>
                </tr>
                <tr>
                    <th data-sort-col="noOrden">No. Orden Reparación</th>
                    <th data-sort-col="tipoServicio">Tipo Servicio</th>
                    <th data-sort-col="fechaCreacion">Fecha de creación</th>
                    <th data-sort-col="kmCreacion">Kilometraje [Km]</th>
                    <th data-sort-col="fechaIngreso">Fecha</th>
                    <th data-sort-col="kmIngreso">Kilometraje [Km]</th>
                </tr>
                <tr class="header-filter-row">
                    <th>-</th>
                    <th>-</th>
                    <th><input type="search" class="column-filter" placeholder="Servicio..." data-col="servicio"></th>
                    <th><input type="search" class="column-filter" placeholder="Económico..." data-col="economico"></th>
                    <th><input type="search" class="column-filter" placeholder="Modelo..." data-col="modelo"></th>
                    <th><input type="search" class="column-filter" placeholder="No. orden..." data-col="noOrden"></th>
                    <th><input type="search" class="column-filter" placeholder="Servicio..." data-col="tipoServicio"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="fechaCreacion"></th>
                    <th><input type="search" class="column-filter" placeholder="Km..." data-col="kmCreacion"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="fechaIngreso"></th>
                    <th><input type="search" class="column-filter" placeholder="Km..." data-col="kmIngreso"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="fechaSalida"></th>
                </tr>
            </thead>
            <tbody id="tbody-servicios-preventivos"></tbody>
        </table>
    </div>
    <?php include __DIR__ . '/../../components/table/pagination.php'; ?>
</div>

<?php include __DIR__ . '/../../components/table/comparison_fab.php'; ?>

<script>
    const repUserModulo = <?= json_encode($user_modulo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const reporteServiciosPreventivos = <?= json_encode($reporteServiciosData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    <?php if ($errorSqlServicios): ?>
    console.error("SQL Error Servicios Preventivos:", <?= json_encode($errorSqlServicios) ?>);
    <?php endif; ?>
</script>
<?php include __DIR__ . '/../../components/table/scripts.php'; ?>
<script src="/static/js/components/report-filter-toggle.js?v=1.0"></script>
<script src="/static/js/modulos/reportes/servicios_preventivos.js?v=9.0"></script>