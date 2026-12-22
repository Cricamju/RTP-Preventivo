<?php
// views/modulos/reportes/historicos_dia_dia.php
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

$reporteDiaDiaData = [];
$errorSqlDiaDia = null;

if (isset($pdoStaging)) {
    $sqlDiaDia = "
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
            COALESCE(odo.km_odo, 0) AS odometro
        FROM unidades_activas u
        LEFT JOIN public.pv_marca_chasis_carroceria mcc
            ON u.pv_cve_marca_chasis_carroceria = mcc.cve_marca_chasis_carroceria
        LEFT JOIN public.marca m
            ON mcc.cve_marca_chasis = m.marca_cve
        LEFT JOIN ultimo_odometro odo ON odo.pv_eco = u.pv_eco
        ORDER BY u.pv_modulo ASC, u.pv_eco ASC
    ";

    try {
        $stmt = $pdoStaging->prepare($sqlDiaDia);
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
                error_log('No se pudo cargar cat_unidad_preventivo para históricos día a día: ' . $eCatalogo->getMessage());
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

            $reporteDiaDiaData[] = [
                'modulo'    => $row['modulo'],
                'economico' => $row['economico'],
                'servicio'  => $row['servicio'],
                'modelo'    => $row['modelo'],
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
<?php include __DIR__ . '/../../components/table/styles.php'; ?>
<link rel="stylesheet" href="/static/css/modulos/reportes/reportes.css?v=8.0">
<link rel="stylesheet" href="/static/css/modulos/reportes/historicos_dia_dia.css?v=4.0">

<div class="module-sticky-header report-module-header" id="sticky-panel">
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
            <input type="search" id="rep-search-input" placeholder="Económico, modelo, servicio..." onkeydown="if(event.key==='Enter') filtrarHistoricosDiaDia()">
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
    <div class="master-table-wrapper" id="rep-table-wrapper" style="display: none;">
        <table class="excel-table reporte-table rtp-standard-table-columns" id="tabla-historicos-dia-dia">
            <thead>
                <tr>
                    <th class="pin-column" title="Fijar fila arriba">📌</th>
                    <th>#</th>
                    <th data-sort-col="servicio">SERVICIO</th>
                    <th data-sort-col="economico">ECONÓMICO</th>
                    <th data-sort-col="modelo">MODELO / UNIDAD</th>
                    <th data-sort-col="fecha">FECHA</th>
                    <th data-sort-col="odometro">ODÓMETRO</th>
                </tr>
                <tr class="header-filter-row">
                    <th>-</th>
                    <th>-</th>
                    <th><input type="search" class="column-filter" placeholder="Servicio..." data-col="servicio"></th>
                    <th><input type="search" class="column-filter" placeholder="Económico..." data-col="economico"></th>
                    <th><input type="search" class="column-filter" placeholder="Modelo..." data-col="modelo"></th>
                    <th><input type="search" class="column-filter" placeholder="Fecha..." data-col="fecha"></th>
                    <th><input type="search" class="column-filter" placeholder="Odómetro..." data-col="odometro"></th>
                </tr>
            </thead>
            <tbody id="tbody-historicos-dia-dia"></tbody>
        </table>
    </div>
    <?php include __DIR__ . '/../../components/table/pagination.php'; ?>
</div>

<?php include __DIR__ . '/../../components/table/comparison_fab.php'; ?>

<script>
    const repUserModulo = <?= json_encode($user_modulo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const repFechaCorteInicial = <?= json_encode($fechaCorte, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const reporteHistorialOdometro = <?= json_encode($reporteDiaDiaData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    <?php if ($errorSqlDiaDia): ?>
    console.error("SQL Error Históricos Día Día:", <?= json_encode($errorSqlDiaDia) ?>);
    <?php endif; ?>
</script>
<?php include __DIR__ . '/../../components/table/scripts.php'; ?>
<script src="/static/js/components/report-filter-toggle.js?v=1.0"></script>
<script src="/static/js/modulos/reportes/historicos_dia_dia.js?v=9.0"></script>