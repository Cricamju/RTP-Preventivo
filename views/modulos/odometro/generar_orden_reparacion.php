<?php
// views/modulos/odometro/generar_orden_reparacion.php
require_once __DIR__ . '/../../../helpers/semaforo_helper.php';
require_once __DIR__ . '/../../../helpers/mantenimiento_catalogo.php';

$economico = $_GET['economico'] ?? 'N/A';
$modulo = $_GET['modulo'] ?? '03';
$modelo_unidad = $_GET['modelo'] ?? '';

// Recoger los datos reales que vienen desde el odómetro
$fecha_odo = $_GET['fecha_odo'] ?? 'N/A';
$km_odo = $_GET['km_odo'] ?? null;
$fecha_mant = $_GET['fecha_mant'] ?? 'N/A';
$km_mant = $_GET['km_mant'] ?? null;
$km_acum = $_GET['km_acum'] ?? null;
$dias = $_GET['dias'] ?? '0';
$esEdicionOrden = isset($contextoEdicionOrden) && is_array($contextoEdicionOrden);
$origenOrden = ($origenOrden ?? 'odometro') === 'ordenes' ? 'ordenes' : 'odometro';
$urlVolverOrden = $origenOrden === 'ordenes' ? '/ordenes-reparacion' : '/odometro';
$textoVolverOrden = $origenOrden === 'ordenes' ? 'Volver a Órdenes' : 'Volver a Odómetros';
$fechaHoyMexico = (new DateTimeImmutable('today', new DateTimeZone('America/Mexico_City')))->format('Y-m-d');
$fechaAltaGuardada = $esEdicionOrden
    ? substr(trim((string) ($contextoEdicionOrden['fecha_alta'] ?? '')), 0, 10)
    : '';
$fechaAltaParseada = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaAltaGuardada);
$fechaAltaGuardadaValida = $fechaAltaParseada !== false
    && $fechaAltaParseada->format('Y-m-d') === $fechaAltaGuardada;
$fechaAltaOrden = $fechaAltaGuardadaValida && $fechaAltaGuardada >= $fechaHoyMexico
    ? $fechaAltaGuardada
    : $fechaHoyMexico;
$fechaAltaVisible = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaAltaOrden)->format('d/m/Y');
$seleccionesPreviasOrden = $esEdicionOrden && is_array($contextoEdicionOrden['selected_ids'] ?? null)
    ? $contextoEdicionOrden['selected_ids']
    : [];
$autorizacionesPreviasOrden = $esEdicionOrden && is_array($contextoEdicionOrden['authorized_letters'] ?? null)
    ? $contextoEdicionOrden['authorized_letters']
    : [];

$km_odo_num = normalizarKilometrajePHP($km_odo);
$km_mant_num = normalizarKilometrajePHP($km_mant);
$km_acum_num = calcularKmAcumuladoMantenimientoPHP($km_odo_num, $km_mant_num);
$kmAcumEstimado = $km_odo_num !== null && $km_mant_num === null && $km_acum_num !== null;
$km_acum = $km_acum_num;
$datosMantenimientoDisponibles = $km_acum_num !== null;
$pdoCatalogo = isset($pdo) && $pdo instanceof PDO ? $pdo : null;
$estadoMantenimiento = calcularSemaforoMantenimientoPHP(
    $km_acum_num,
    $modelo_unidad,
    $datosMantenimientoDisponibles,
    $pdoCatalogo,
    $economico
);
$servicio_sugerido = $estadoMantenimiento['disponible']
    ? $estadoMantenimiento['servicioTexto']
    : 'Datos no disponibles o sin registrar';
$color_semaforo = $estadoMantenimiento['color'];
$pdfManual = obtenerPerfilMantenimientoPHP($modelo_unidad, $pdoCatalogo, $economico)['manual'] ?? null;
$km_odo_display = $km_odo_num !== null ? number_format($km_odo_num, 1, '.', ',') : 'N/A';

$colorHex = '#9ca3af';
$bgHex = 'rgba(156, 163, 175, 0.14)';

if ($color_semaforo === 'verde') {
    $colorHex = '#10b981';
    $bgHex = 'rgba(16, 185, 129, 0.12)';
} elseif ($color_semaforo === 'amarillo') {
    $colorHex = '#f59e0b';
    $bgHex = 'rgba(245, 158, 11, 0.12)';
} elseif ($color_semaforo === 'rojo') {
    $colorHex = '#ef4444';
    $bgHex = 'rgba(239, 68, 68, 0.12)';
}

$catalogoMantenimiento = rtpMaintenanceCatalogForModel((string) $modelo_unidad, (string) $economico);
$gruposMantenimiento = $catalogoMantenimiento['grupos'];
$letrasProgramadas = $estadoMantenimiento['disponible'] && $estadoMantenimiento['metaKm'] !== null
    ? obtenerCombinacionServiciosPHP(
        $estadoMantenimiento['metaKm'],
        $modelo_unidad,
        $pdoCatalogo,
        $economico
    )['letras']
    : [];
$perfilGsp = obtenerPerfilMantenimientoPHP($modelo_unidad, $pdoCatalogo, $economico);
$catalogLetterGspMap = rtpMaintenanceCatalogLetterGspMap(
    $gruposMantenimiento,
    $perfilGsp['servicios'] ?? []
);
$letrasCatalogoProgramadas = rtpMaintenanceScheduledCatalogLetters(
    $catalogLetterGspMap,
    $letrasProgramadas
);
if (!$catalogoMantenimiento['disponible']) {
    $refaccionesAsignadasTexto = 'Sin catálogo';
    $refaccionesAsignadasDetalle = 'No disponible para este modelo';
} elseif (!$estadoMantenimiento['disponible']) {
    $refaccionesAsignadasTexto = 'Sin datos';
    $refaccionesAsignadasDetalle = 'GSP o kilometraje no disponible';
} elseif ($letrasCatalogoProgramadas) {
    $refaccionesAsignadasTexto = implode(' + ', $letrasCatalogoProgramadas);
    $refaccionesAsignadasDetalle = 'Grupos del catálogo';
} elseif ($letrasProgramadas) {
    $refaccionesAsignadasTexto = 'Sin coincidencia';
    $refaccionesAsignadasDetalle = 'No hay grupo con ese kilometraje';
} else {
    $refaccionesAsignadasTexto = 'Sin asignación';
    $refaccionesAsignadasDetalle = 'No hay servicio programado';
}
$letrasMantenimiento = $catalogoMantenimiento['disponible']
    ? rtpMaintenanceLettersForModel((string) $modelo_unidad, (string) $economico)
    : [];
usort($letrasMantenimiento, static function ($left, $right) use ($letrasCatalogoProgramadas) {
    $leftScheduled = in_array($left, $letrasCatalogoProgramadas, true);
    $rightScheduled = in_array($right, $letrasCatalogoProgramadas, true);
    if ($leftScheduled !== $rightScheduled) {
        return $leftScheduled ? -1 : 1;
    }

    return strcmp($left, $right);
});

$gruposPorLetra = [];
foreach ($gruposMantenimiento as $grupoMantenimiento) {
    $gruposPorLetra[$grupoMantenimiento['letra']] = $grupoMantenimiento;
}

$formTokenMantenimiento = bin2hex(random_bytes(16));
$csrfTokenMantenimiento = $_SESSION['maintenance_csrf_token'] ?? null;
if (!is_string($csrfTokenMantenimiento) || $csrfTokenMantenimiento === '') {
    $csrfTokenMantenimiento = bin2hex(random_bytes(32));
    $_SESSION['maintenance_csrf_token'] = $csrfTokenMantenimiento;
}
if (!isset($_SESSION['maintenance_order_forms']) || !is_array($_SESSION['maintenance_order_forms'])) {
    $_SESSION['maintenance_order_forms'] = [];
}
foreach ($_SESSION['maintenance_order_forms'] as $token => $context) {
    if (!is_array($context) || ($context['expires_at'] ?? 0) < time()) {
        unset($_SESSION['maintenance_order_forms'][$token]);
    }
}
$_SESSION['maintenance_order_forms'][$formTokenMantenimiento] = [
    'economico' => (string) $economico,
    'modulo' => (string) $modulo,
    'modelo' => (string) $modelo_unidad,
    'fecha_odo' => (string) $fecha_odo,
    'km_odo' => $km_odo_num,
    'fecha_mant' => (string) $fecha_mant,
    'km_mant' => $km_mant_num,
    'km_acum' => $km_acum_num,
    'dias' => (string) $dias,
    'letters' => $letrasMantenimiento,
    'scheduled_letters' => $letrasProgramadas,
    'scheduled_catalog_letters' => $letrasCatalogoProgramadas,
    'catalog_letters' => array_column($gruposMantenimiento, 'letra'),
    'authorized_letters' => $autorizacionesPreviasOrden,
    'is_edit' => $esEdicionOrden,
    'order_identity' => $esEdicionOrden ? $contextoEdicionOrden['order_identity'] : null,
    'expires_at' => time() + 1800,
];

$formatCatalogNumber = static function ($value, int $decimals = 0): string {
    if ($value === null || $value === '') {
        return 'Información no disponible';
    }

    return is_numeric($value)
        ? number_format((float) $value, $decimals, '.', ',')
        : (string) $value;
};
?>
<link rel="stylesheet" href="/static/css/modulos/generar_orden_reparacion.css?v=2.3">

<style>
    #btn-volver-dinamico {
        cursor: pointer;
        border: 1.5px solid #10b981;
        background: rgba(0, 147, 69, 0.35);
        color: #ffffff;
        padding: 8px 16px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.9rem;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.4);
        transition: all 0.2s ease;
        text-decoration: none;
    }
    #btn-volver-dinamico:hover {
        background: rgba(0, 147, 69, 0.6);
        transform: translateY(-1px);
    }

    body.light-theme #btn-volver-dinamico {
        color: #000000 !important;
        background: rgba(0, 147, 69, 0.15) !important;
        border-color: #009345 !important;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
    }
    body.light-theme #btn-volver-dinamico:hover {
        background: rgba(0, 147, 69, 0.25) !important;
        color: #000000 !important;
    }
</style>

<!-- TOPBAR REACOMODADO -->
<div class="correctivo-sticky-header">
    <div class="header-content-inline" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
        
        <div class="inline-controls" style="flex: 1; text-align: left;">
            <a
                href="<?php echo htmlspecialchars($urlVolverOrden); ?>"
                id="btn-volver-dinamico"
                <?php if (!$esEdicionOrden && $origenOrden === 'odometro'): ?>
                    data-clear-pending-unit="<?php echo htmlspecialchars((string) $economico); ?>"
                <?php endif; ?>
            >
                <span>⬅️ <?php echo htmlspecialchars($textoVolverOrden); ?></span>
            </a>
        </div>
        
        <div class="inline-title" style="flex: 2; text-align: center;">
            <h2 style="margin: 0; font-size: 1.3rem; color: var(--rtp-green); font-weight: 700;">⚙️ Generación de Orden de Reparación</h2>
        </div>

        <div style="flex: 1;"></div>
    </div>
</div>

<div class="management-card correctivo-card">
    <div class="document-container correctivo-document-container" style="text-align: center;">

        <div class="doc-section correctivo-unit-info" style="margin-bottom: 25px;">
            <div class="section-title correctivo-unit-title">
                📊 DATOS DE LA UNIDAD SELECCIONADA (ECONÓMICO: <?php echo htmlspecialchars($economico); ?>)
            </div>
            <div class="table-responsive">
                <table class="doc-table" style="width: 100%; border-collapse: collapse; text-align: center; font-size: 0.85rem;">
                    <colgroup>
                        <col style="width: 7%;">
                        <col style="width: 7%;">
                        <col style="width: 25%;">
                        <col style="width: 12%;">
                        <col style="width: 13%;">
                        <col style="width: 22%;">
                        <col style="width: 14%;">
                    </colgroup>
                    <thead>
                        <tr style="background: rgba(0,0,0,0.2); border-bottom: 1px solid rgba(255,255,255,0.1);">
                            <th style="padding: 8px; text-align: center;">ECONÓMICO</th>
                            <th style="padding: 8px; text-align: center;">MÓDULO</th>
                            <th style="padding: 8px; text-align: center;">MODELO / UNIDAD</th>
                            <th style="padding: 8px; text-align: center;">FECHA ODÓMETRO</th>
                            <th style="padding: 8px; text-align: center;">KILOMETRAJE [Km]</th>
                            <th style="padding: 8px; text-align: center;">SERVICIO SUGERIDO</th>
                            <th style="padding: 8px; text-align: center;">REFACCIONES ASIGNADAS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td data-label="Económico" style="padding: 8px; text-align: center;"><strong><?php echo htmlspecialchars($economico); ?></strong></td>
                            <td data-label="Módulo" style="padding: 8px; text-align: center;"><strong><?php echo htmlspecialchars($modulo); ?></strong></td>
                            <td data-label="Modelo / unidad" style="padding: 8px; text-align: center;"><?php echo htmlspecialchars($modelo_unidad); ?></td>
                            <td data-label="Fecha odómetro" style="padding: 8px; text-align: center;"><?php echo htmlspecialchars($fecha_odo ?: 'N/A'); ?></td>
                            <td data-label="Kilometraje [Km]" style="padding: 8px; text-align: center;"><?php echo htmlspecialchars($km_odo_display); ?></td>
                            <td data-label="Servicio sugerido" style="padding: 8px;">
                                <div class="service-summary-card" style="--service-color: <?php echo $colorHex; ?>; --service-bg: <?php echo $bgHex; ?>;">
                                    <strong>
                                    <?php echo htmlspecialchars($servicio_sugerido); ?>
                                    </strong>
                                    <?php if ($estadoMantenimiento['disponible']): ?>
                                        <?php if ($pdfManual !== null): ?>
                                            <small>Manual asignado: <?php echo htmlspecialchars((string) $pdfManual); ?></small>
                                        <?php else: ?>
                                            <small>Servicio preventivo calculado para esta unidad.</small>
                                        <?php endif; ?>
                                        <?php if ($kmAcumEstimado): ?>
                                            <small>Estimado con el odómetro actual: no hay mantenimiento previo registrado.</small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <small>Servicio no disponible con los datos actuales del modelo u odómetro.</small>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td data-label="Refacciones asignadas" style="padding: 8px;">
                                <div class="parts-summary-card<?php echo $letrasCatalogoProgramadas ? '' : ' is-empty'; ?>">
                                    <strong><?php echo htmlspecialchars($refaccionesAsignadasTexto); ?></strong>
                                    <small><?php echo htmlspecialchars($refaccionesAsignadasDetalle); ?></small>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="doc-section form-section correctivo-form-section" style="background: rgba(0,0,0,0.15); padding: 20px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.1); text-align: left;">

            <form action="/guardar-orden" method="POST" class="order-form" id="form-guardar-orden">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfTokenMantenimiento); ?>">
                <input type="hidden" name="form_token" value="<?php echo htmlspecialchars($formTokenMantenimiento); ?>">
                <!-- Datos esenciales -->
                <input type="hidden" name="economico" value="<?php echo htmlspecialchars($economico); ?>">
                <input type="hidden" name="modulo" value="<?php echo htmlspecialchars($modulo); ?>">
                <input type="hidden" name="tipo_servicio" value="<?php echo htmlspecialchars($estadoMantenimiento['disponible'] ? $servicio_sugerido : ''); ?>">
                <input type="hidden" name="modelo" value="<?php echo htmlspecialchars($modelo_unidad); ?>">
                <input type="hidden" name="color" value="<?php echo htmlspecialchars($color_semaforo); ?>">
                
                <!-- Campos dinámicos -->
                <input type="hidden" name="fecha_odo" value="<?php echo htmlspecialchars((string) $fecha_odo); ?>">
                <input type="hidden" name="km_odo" value="<?php echo htmlspecialchars((string) ($km_odo ?? '')); ?>">
                <input type="hidden" name="fecha_mant" value="<?php echo htmlspecialchars($fecha_mant); ?>">
                <input type="hidden" name="km_mant" value="<?php echo htmlspecialchars((string) ($km_mant ?? '')); ?>">
                <input type="hidden" name="km_acum" value="<?php echo htmlspecialchars((string) ($km_acum ?? '')); ?>">
                <input type="hidden" name="dias" value="<?php echo htmlspecialchars($dias); ?>">
                
                <section class="maintenance-selection<?php echo (!$catalogoMantenimiento['disponible'] || !$letrasMantenimiento) ? ' is-empty' : ''; ?>" aria-labelledby="maintenance-title">
                    <div class="maintenance-section-heading">
                        <div>
                            <h3 id="maintenance-title">Mantenimiento preventivo y refacciones</h3>
                            <?php if ($catalogoMantenimiento['disponible']): ?>
                                <p>
                                    Catálogo: <?php echo htmlspecialchars((string) $catalogoMantenimiento['hoja']); ?>.
                                    Los grupos siguen el orden de separación del Excel.
                                </p>
                            <?php endif; ?>
                        </div>
                        <div class="maintenance-bulk-actions">
                            <button type="button" class="maintenance-bulk-button secondary" data-maintenance-collapse-all>
                                Cerrar menús
                            </button>
                            <button type="button" class="maintenance-bulk-button secondary" data-maintenance-clear>
                                Desmarcar todas
                            </button>
                            <button type="button" class="maintenance-bulk-button" data-maintenance-select-assigned>
                                Marcar asignados
                            </button>
                        </div>
                    </div>

                    <?php if (!$catalogoMantenimiento['disponible']): ?>
                        <div class="maintenance-empty-state" role="status">
                            <span class="maintenance-empty-icon" aria-hidden="true">🔍</span>
                            <p>Información no disponible para el modelo <?php echo htmlspecialchars($modelo_unidad ?: 'seleccionado'); ?>.</p>
                        </div>
                    <?php elseif (!$letrasMantenimiento): ?>
                        <div class="maintenance-empty-state" role="status">
                            <span class="maintenance-empty-icon" aria-hidden="true">🔍</span>
                            <p>No hay letras de mantenimiento disponibles para este modelo.</p>
                        </div>
                    <?php else: ?>
                        <p class="maintenance-selection-help">
                            Las refacciones se relacionan con el GSP por kilometraje exacto; se muestran primero las que corresponden al semáforo. Las demás requieren autorización administrativa.
                        </p>
                        <div class="maintenance-accordion-list" data-maintenance-accordion>
                            <?php foreach ($letrasMantenimiento as $letraMantenimiento):
                                $grupo = $gruposPorLetra[$letraMantenimiento] ?? null;
                                $tieneItems = $grupo !== null && !empty($grupo['items']);
                                $letrasGspEquivalentes = $catalogLetterGspMap[$letraMantenimiento] ?? [];
                                $letraProgramada = in_array($letraMantenimiento, $letrasCatalogoProgramadas, true);
                                $autorizadaPreviamente = isset($autorizacionesPreviasOrden[$letraMantenimiento]);
                                $panelId = 'maintenance-letter-' . strtolower($letraMantenimiento);
                            ?>
                                <section
                                    class="maintenance-letter<?php echo $letraProgramada ? ' is-scheduled' : ($autorizadaPreviamente ? '' : ' is-locked'); ?><?php echo $tieneItems ? '' : ' is-unavailable'; ?>"
                                    data-maintenance-letter="<?php echo htmlspecialchars($letraMantenimiento); ?>"
                                    data-maintenance-assigned="<?php echo $letraProgramada ? 'true' : 'false'; ?>"
                                >
                                    <h4 class="maintenance-letter-heading">
                                        <button
                                            type="button"
                                            class="maintenance-letter-toggle"
                                            aria-expanded="false"
                                            aria-controls="<?php echo htmlspecialchars($panelId); ?>"
                                        >
                                            <span class="maintenance-letter-service">
                                                Servicio <?php echo htmlspecialchars($letraMantenimiento); ?>
                                            </span>
                                            <span class="maintenance-letter-gsp">
                                                <?php echo $letrasGspEquivalentes
                                                    ? 'GSP ' . htmlspecialchars(implode(' + ', $letrasGspEquivalentes))
                                                    : 'Sin GSP equivalente'; ?>
                                            </span>
                                            <span class="maintenance-letter-meta">
                                                <?php if ($letraProgramada): ?>
                                                    Estado: Programado
                                                <?php elseif ($autorizadaPreviamente): ?>
                                                    Estado: Autorización previa
                                                <?php elseif ($tieneItems): ?>
                                                    Estado: Requiere autorización
                                                <?php else: ?>
                                                    Estado: Sin datos
                                                <?php endif; ?>
                                            </span>
                                            <span class="maintenance-selected-count" aria-live="polite">Seleccionadas: 0</span>
                                            <span class="maintenance-letter-chevron" aria-hidden="true">⌄</span>
                                        </button>
                                    </h4>
                                    <div class="maintenance-letter-content" id="<?php echo htmlspecialchars($panelId); ?>" hidden>
                                        <?php if (!$letraProgramada && !$autorizadaPreviamente && $tieneItems): ?>
                                            <div class="maintenance-locked-notice">
                                                <span data-maintenance-lock-status>Desbloquea esta letra con una cuenta administrativa activa.</span>
                                                <button type="button" class="maintenance-unlock-button" data-maintenance-unlock>
                                                    Autorizar letra
                                                </button>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!$tieneItems): ?>
                                            <p class="maintenance-unavailable">
                                                Información no disponible para la letra <?php echo htmlspecialchars($letraMantenimiento); ?>.
                                            </p>
                                        <?php else: ?>
                                            <div class="maintenance-table-scroll">
                                                <table class="maintenance-parts-table">
                                                    <thead>
                                                        <tr>
                                                            <th scope="col">Usar</th>
                                                            <th scope="col">Kilometraje</th>
                                                            <th scope="col">Folio</th>
                                                            <th scope="col" class="maintenance-description-heading">Descripción</th>
                                                            <th scope="col">Cant.</th>
                                                            <th scope="col">Veces</th>
                                                            <th scope="col">Costo prom.</th>
                                                            <th scope="col">Costo total</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($grupo['items'] as $itemIndex => $item): ?>
                                                            <tr>
                                                                <td data-label="Usar">
                                                                    <input
                                                                        type="checkbox"
                                                                        class="maintenance-item-checkbox"
                                                                        name="mantenimiento_selecciones[]"
                                                                        value="<?php echo htmlspecialchars($letraMantenimiento . ':' . $itemIndex); ?>"
                                                                        data-maintenance-item
                                                                        <?php echo ($letraProgramada || $autorizadaPreviamente) ? '' : 'disabled'; ?>
                                                                        <?php echo in_array($letraMantenimiento . ':' . $itemIndex, $seleccionesPreviasOrden, true) ? 'checked' : ''; ?>
                                                                        aria-label="Seleccionar refacción de servicio <?php echo htmlspecialchars($letraMantenimiento); ?>"
                                                                    >
                                                                </td>
                                                                <td data-label="Kilometraje"><?php echo htmlspecialchars((string) $grupo['kilometraje']); ?></td>
                                                                <td data-label="Folio"><?php echo htmlspecialchars($formatCatalogNumber($item['folio'])); ?></td>
                                                                <td data-label="Descripción" class="maintenance-part-description">
                                                                    <?php echo htmlspecialchars($formatCatalogNumber($item['descripcion'])); ?>
                                                                </td>
                                                                <td data-label="Cant."><?php echo htmlspecialchars($formatCatalogNumber($item['cantidad'])); ?></td>
                                                                <td data-label="Veces"><?php echo htmlspecialchars($formatCatalogNumber($item['veces'], 2)); ?></td>
                                                                <td data-label="Costo prom.">
                                                                    <?php echo $item['costo_promedio'] === null ? 'Información no disponible' : '$ ' . htmlspecialchars($formatCatalogNumber($item['costo_promedio'], 2)); ?>
                                                                </td>
                                                                <td data-label="Costo total">
                                                                    <?php echo $item['costo_total'] === null ? 'Información no disponible' : '$ ' . htmlspecialchars($formatCatalogNumber($item['costo_total'], 2)); ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <dialog class="maintenance-admin-dialog" data-maintenance-admin-dialog aria-labelledby="maintenance-admin-title">
                    <div class="maintenance-admin-dialog-card" data-maintenance-admin-form>
                        <h3 id="maintenance-admin-title">Autorizar mantenimiento</h3>
                        <p data-maintenance-admin-description>Escribe la contraseña de una cuenta administrativa activa.</p>
                        <label for="maintenance-admin-password">Contraseña administrativa</label>
                        <input
                            type="password"
                            id="maintenance-admin-password"
                            autocomplete="current-password"
                        >
                        <p class="maintenance-admin-error" data-maintenance-admin-error role="alert" hidden></p>
                        <div class="maintenance-admin-actions">
                            <button type="button" class="maintenance-bulk-button secondary" data-maintenance-admin-cancel>Cancelar</button>
                            <button type="button" class="maintenance-bulk-button" data-maintenance-admin-submit>Validar</button>
                        </div>
                    </div>
                </dialog>

                <div class="order-form-footer">
                    <div class="service-date-field order-date-field">
                        <label for="fecha-alta-display">
                            FECHA DE ALTA
                            <span>(hoy o posterior · DD/MM/AAAA)</span>
                        </label>
                        <input
                            type="hidden"
                            id="fecha-alta"
                            name="fecha_alta"
                            value="<?php echo htmlspecialchars($fechaAltaOrden); ?>"
                        >
                        <div class="order-date-control">
                            <input
                                type="text"
                                id="fecha-alta-display"
                                class="custom-date-input"
                                inputmode="numeric"
                                autocomplete="off"
                                maxlength="10"
                                pattern="[0-9]{2}/[0-9]{2}/[0-9]{4}"
                                aria-describedby="fecha-alta-hint"
                                value="<?php echo htmlspecialchars($fechaAltaVisible); ?>"
                                required
                            >
                            <input
                                type="date"
                                id="fecha-alta-picker"
                                class="order-date-picker"
                                min="<?php echo htmlspecialchars($fechaHoyMexico); ?>"
                                value="<?php echo htmlspecialchars($fechaAltaOrden); ?>"
                                aria-label="Abrir calendario para la fecha de alta"
                                title="Seleccionar fecha"
                            >
                        </div>
                        <small class="order-date-hint" id="fecha-alta-hint">Escribe o selecciona una fecha en formato día/mes/año.</small>
                    </div>
                    <div class="form-actions">
                        <a
                            href="<?php echo htmlspecialchars($urlVolverOrden); ?>"
                            class="btn-action-cancel"
                            <?php if (!$esEdicionOrden && $origenOrden === 'odometro'): ?>
                                data-clear-pending-unit="<?php echo htmlspecialchars((string) $economico); ?>"
                            <?php endif; ?>
                        >Cancelar</a>
                        <div class="order-submit-actions">
                            <?php if ($pdfManual !== null): ?>
                                <a
                                    href="/assets/pdfs_gsp/<?php echo rawurlencode($pdfManual); ?>"
                                    class="btn-gsp-print"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Abrir e imprimir el GSP asociado a esta unidad"
                                >🖨️ Imprimir GSP</a>
                            <?php else: ?>
                                <button type="button" class="btn-gsp-print" disabled title="No hay un GSP registrado para este modelo">
                                    GSP no disponible
                                </button>
                            <?php endif; ?>
                            <button type="submit" class="btn-action-save">
                                <?php echo $esEdicionOrden ? '💾 Actualizar Orden' : '💾 Salvar Orden'; ?>
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

    </div>
</div>

<!-- Script independiente exclusivo para esta vista -->
<script src="/static/js/modulos/generar_orden_reparacion.js?v=1.8"></script>