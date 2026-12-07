<?php
// views/modulos/odometro/generar_orden_reparacion.php
require_once __DIR__ . '/../../../helpers/semaforo_helper.php';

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

$km_odo_num = normalizarKilometrajePHP($km_odo);
$km_mant_num = normalizarKilometrajePHP($km_mant);
$km_acum_num = $km_odo_num !== null && $km_mant_num !== null && $km_odo_num >= $km_mant_num
    ? round($km_odo_num - $km_mant_num, 2)
    : null;
$km_acum = $km_acum_num;
$datosMantenimientoDisponibles = $km_acum_num !== null;
$perfilMantenimiento = obtenerPerfilMantenimientoPHP($modelo_unidad);
$estadoMantenimiento = calcularSemaforoMantenimientoPHP(
    $km_acum_num,
    $modelo_unidad,
    $datosMantenimientoDisponibles
);
$servicio_sugerido = $estadoMantenimiento['disponible']
    ? $estadoMantenimiento['servicioTexto']
    : 'No disponible';
$color_semaforo = $estadoMantenimiento['color'];
$pdfManual = $perfilMantenimiento['manual'] ?? null;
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
?>
<link rel="stylesheet" href="/static/css/modulos/generar_orden_reparacion.css?v=1.2">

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
            <button onclick="history.back()" id="btn-volver-dinamico">
                <span id="btn-volver-texto">⬅️ Volver</span>
            </button>
        </div>
        
        <div class="inline-title" style="flex: 2; text-align: center;">
            <h2 style="margin: 0; font-size: 1.3rem; color: var(--rtp-green); font-weight: 700;">⚙️ Generación de Orden de Reparación</h2>
        </div>

        <div style="flex: 1;"></div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        const referrer = document.referrer;
        const textoSpan = document.getElementById("btn-volver-texto");
        
        if (referrer.includes("ordenes-reparacion") || referrer.includes("correctivo")) {
            textoSpan.innerText = "⬅️ Volver a Órdenes";
        } else {
            textoSpan.innerText = "⬅️ Volver a Odómetros";
        }
    });
</script>

<div class="management-card correctivo-card">
    <div class="document-container" style="text-align: center;">
        
        <div class="doc-header" style="display: flex; align-items: center; gap: 20px; border-bottom: 2px solid var(--rtp-green); padding-bottom: 15px; margin-bottom: 20px; text-align: left;">
            <div class="doc-logo">
                <img src="/static/img/logos/logo-rtp.png" alt="RTP" style="width: 80px;">
            </div>
            <div class="doc-title-box" style="flex: 1;">
                <h2 style="margin: 0; font-size: 1.2rem; color: var(--rtp-green);">RED DE TRANSPORTE DE PASAJEROS (RTP)</h2>
                <h3 style="margin: 5px 0; font-size: 0.95rem; color: var(--text-muted);">SISTEMA DE MANTENIMIENTO PREVENTIVO Y CORRECTIVO</h3>
                <span class="badge-modulo" style="background: rgba(0,147,69,0.15); color: var(--rtp-green); padding: 3px 10px; border-radius: 6px; font-weight: 700; font-size: 0.8rem;">MÓDULO: <?php echo htmlspecialchars($modulo); ?></span>
            </div>
            <div>
                <?php if ($pdfManual !== null): ?>
                <a href="/assets/pdfs_gsp/<?php echo $pdfManual; ?>" target="_blank" class="btn-primary" style="background: #dc2626; color: white; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 0.85rem; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;">
                    🖨️ Imprimir G.S.P.
                </a>
                <?php else: ?>
                <span style="color: #9ca3af;">GSP no disponible</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="doc-section" style="margin-bottom: 25px;">
            <div class="section-title" style="font-size: 0.9rem; font-weight: 700; margin-bottom: 10px; color: var(--text-light); text-align: center;">
                📊 DATOS DE LA UNIDAD SELECCIONADA (ECONÓMICO: <?php echo htmlspecialchars($economico); ?>)
            </div>
            <div class="table-responsive">
                <table class="doc-table" style="width: 100%; border-collapse: collapse; text-align: center; font-size: 0.85rem;">
                    <thead>
                        <tr style="background: rgba(0,0,0,0.2); border-bottom: 1px solid rgba(255,255,255,0.1);">
                            <th style="padding: 8px; text-align: center;">ECONÓMICO</th>
                            <th style="padding: 8px; text-align: center;">MODELO / UNIDAD</th>
                            <th style="padding: 8px; text-align: center;">FECHA ODÓMETRO</th>
                            <th style="padding: 8px; text-align: center;">KILOMETRAJE [Km]</th>
                            <th style="padding: 8px; text-align: center;">SERVICIO SUGERIDO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td data-label="Económico" style="padding: 8px; text-align: center;"><strong><?php echo htmlspecialchars($economico); ?></strong></td>
                            <td data-label="Modelo / unidad" style="padding: 8px; text-align: center;"><?php echo htmlspecialchars($modelo_unidad); ?></td>
                            <td data-label="Fecha odómetro" style="padding: 8px; text-align: center;"><?php echo htmlspecialchars($fecha_odo ?: 'N/A'); ?></td>
                            <td data-label="Kilometraje [Km]" style="padding: 8px; text-align: center;"><?php echo htmlspecialchars($km_odo_display); ?></td>
                            <td data-label="Servicio sugerido" style="padding: 8px; text-align: center;">
                                <span style="background: <?php echo $bgHex; ?>; color: <?php echo $colorHex; ?>; border: 1.5px solid <?php echo $colorHex; ?>; padding: 4px 10px; border-radius: 6px; font-weight: bold;">
                                    <?php echo htmlspecialchars($servicio_sugerido); ?>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="doc-section form-section" style="background: rgba(0,0,0,0.15); padding: 20px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.1); text-align: left;">
            
            <div class="section-title green-bg" style="font-weight: 700; margin-bottom: 20px; padding: 10px 15px; background: var(--rtp-green); color: white; border-radius: 8px; text-align: center; font-size: 0.95rem;">
                📝 DATOS DE LA ORDEN DE REPARACIÓN
            </div>
                        
            <form action="/guardar-orden" method="POST" class="order-form" id="form-guardar-orden">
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
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem; text-align: center;">TIPO DE SERVICIO:</label>
                    <div style="max-width: 500px; margin: 0 auto; padding: 15px; background: <?php echo $bgHex; ?>; border: 1.5px solid <?php echo $colorHex; ?>; border-radius: 10px; text-align: center;">
                        <div style="font-size: 1.2rem; font-weight: bold; color: <?php echo $colorHex; ?>;">
                            <?php echo htmlspecialchars($servicio_sugerido); ?>
                        </div>
                        <?php if ($estadoMantenimiento['disponible']): ?>
                            <div style="font-size: 0.9rem; font-weight: 600; color: var(--text-light); margin-top: 4px;">
                                (Preventivo Normativo Oficial)
                            </div>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 6px;">
                                Operaciones estipuladas en el manual asignado (<?php echo htmlspecialchars($pdfManual); ?>).
                            </div>
                        <?php else: ?>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 6px;">
                                Falta identificar un modelo con GSP o contar con odómetro y último mantenimiento registrados.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 25px; text-align: center;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">FECHA DE ALTA (MÍNIMO HOY):</label>
                    <input type="date" name="fecha_alta" class="custom-date-input" required min="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d'); ?>" style="width: 100%; max-width: 300px; padding: 8px 12px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.2); background: rgba(0,0,0,0.3); color: var(--text-light); text-align: center;">
                </div>

                <div class="form-actions" style="display: flex; justify-content: flex-end; gap: 15px; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 20px;">
                    <button type="button" onclick="history.back()" class="btn-action-cancel" style="padding: 9px 18px; background: #6b7280; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 0.9rem;">Cancelar</button>
                    <button type="submit" class="btn-action-save" style="padding: 9px 18px; background: var(--rtp-green); color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 0.9rem;">💾 Salvar Orden</button>
                </div>
            </form>
        </div>

    </div>
</div>

<!-- Script independiente exclusivo para esta vista -->
<script src="/static/js/modulos/generar_orden_reparacion.js?v=1.0"></script>