<?php
// helpers/ordenes_reparacion_store.php
require_once __DIR__ . '/semaforo_helper.php';

function rtpListRepairOrders(): array
{
    global $pdoStaging;

    if (!isset($pdoStaging)) {
        return [];
    }

    $sql = "WITH ordenes_activas AS (
                SELECT DISTINCT ON (mor.pv_eco)
                    mor.orden_reparacion_cve,
                    mor.mod_clave,
                    mor.pv_eco,
                    mor.mantenimiento_cve,
                    mor.orden_reparacion_numero,
                    mor.orden_reparacion_fecha,
                    mor.tipo_servicio_cve,
                    p.pv_modelo,
                    p.pv_cve_marca_chasis_carroceria
                FROM public.mantenimiento_orden_reparacion mor
                INNER JOIN public.pv p ON p.pv_eco = mor.pv_eco
                WHERE mor.orden_reparacion_fecha_sale_taller IS NULL
                  AND mor.orden_reparacion_status IN (1, 2)
                  AND p.pv_estatus = 1
                  AND p.pv_cve_tipo_unidad >= 2100
                ORDER BY mor.pv_eco, mor.orden_reparacion_fecha DESC, mor.orden_reparacion_cve DESC
            ),
            lecturas_unificadas AS (
                SELECT 
                    k.pv_eco,
                    k.pv_km_fecha AS fecha_odo,
                    k.pv_km_odometro_actual AS km_odo,
                    k.pv_km_cve AS cve_odo
                FROM public.mantenimiento_pv_km_diario k
                WHERE k.pv_km_status = 1
                  AND k.pv_eco IN (SELECT pv_eco FROM ordenes_activas)
                UNION ALL
                SELECT 
                    mbk.pv_eco,
                    mbk.mb_km_fecha AS fecha_odo,
                    mbk.mb_km_odometro_actual AS km_odo,
                    mbk.mb_km_cve AS cve_odo
                FROM public.mb_pv_km_diario mbk
                WHERE mbk.mb_km_status = 1
                  AND mbk.pv_eco IN (SELECT pv_eco FROM ordenes_activas)
            ),
            ultimo_odometro AS (
                SELECT DISTINCT ON (pv_eco)
                    pv_eco,
                    fecha_odo,
                    km_odo
                FROM lecturas_unificadas
                ORDER BY pv_eco, fecha_odo DESC, cve_odo DESC
            ),
            mantenimientos_unificados AS (
                SELECT 
                    mp.pv_eco,
                    mp.mantenimiento_fecha AS fecha_mant,
                    mp.mantenimiento_km AS km_mant,
                    mp.mantenimiento_cve AS cve_mant
                FROM public.mantenimiento_pv mp
                WHERE mp.pv_eco IN (SELECT pv_eco FROM ordenes_activas)
                UNION ALL
                SELECT 
                    mbm.pv_eco,
                    mbm.mb_fecha AS fecha_mant,
                    mbm.mb_km AS km_mant,
                    mbm.mb_cve AS cve_mant
                FROM public.mb_mantto_pv mbm
                WHERE mbm.pv_eco IN (SELECT pv_eco FROM ordenes_activas)
            ),
            ultimo_mantenimiento AS (
                SELECT DISTINCT ON (pv_eco)
                    pv_eco,
                    fecha_mant,
                    km_mant
                FROM mantenimientos_unificados
                ORDER BY pv_eco, fecha_mant DESC, cve_mant DESC
            )
            SELECT 
                oa.pv_eco::text AS economico,
                LPAD(oa.mod_clave::text, 2, '0') AS modulo,
                TRIM(CONCAT_WS(' ', 
                    m.marca_nombre, 
                    NULLIF(mcc.modelo_chasis, 'PENDIENTE'), 
                    NULLIF(mcc.modelo_carroceria, 'PENDIENTE'), 
                    oa.pv_modelo::text
                )) AS modelo,
                COALESCE(TO_CHAR(oa.orden_reparacion_fecha, 'YYYY-MM-DD'), '') AS fecha_alta,
                COALESCE(oa.orden_reparacion_numero::text, oa.orden_reparacion_cve::text) AS no_orden,
                COALESCE(TO_CHAR(odo.fecha_odo, 'DD-MM-YYYY'), TO_CHAR(mant.fecha_mant, 'DD-MM-YYYY'), 'N/A') AS fecha_odo,
                odo.km_odo AS km_odo_raw,
                COALESCE(TO_CHAR(mant.fecha_mant, 'DD-MM-YYYY'), 'N/A') AS fecha_mant,
                mant.km_mant AS km_mant_raw,
                CASE 
                    WHEN mant.km_mant IS NULL OR odo.km_odo IS NULL OR odo.km_odo < mant.km_mant THEN NULL
                    ELSE ROUND((odo.km_odo - mant.km_mant)::numeric, 2)
                END AS km_acum_raw,
                COALESCE(CURRENT_DATE - mant.fecha_mant::date, 0) AS dias
            FROM ordenes_activas oa
            LEFT JOIN public.pv_marca_chasis_carroceria mcc 
                ON oa.pv_cve_marca_chasis_carroceria = mcc.cve_marca_chasis_carroceria
            LEFT JOIN public.marca m 
                ON mcc.cve_marca_chasis = m.marca_cve
            LEFT JOIN ultimo_odometro odo ON odo.pv_eco = oa.pv_eco
            LEFT JOIN ultimo_mantenimiento mant ON mant.pv_eco = oa.pv_eco
            ORDER BY oa.mod_clave ASC, oa.orden_reparacion_fecha DESC, oa.pv_eco ASC";

    try {
        $stmt = $pdoStaging->query($sql);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $resultado = [];
        foreach ($filas as $row) {
            $datosDisponibles = is_numeric($row['km_odo_raw'])
                && is_numeric($row['km_mant_raw'])
                && (float) $row['km_odo_raw'] >= (float) $row['km_mant_raw'];
            $kmAcumNum = $row['km_acum_raw'];
            $semaforo = calcularSemaforoMantenimientoPHP($kmAcumNum, $row['modelo'], $datosDisponibles);

            $resultado[] = [
                'economico'     => $row['economico'],
                'modulo'        => $row['modulo'],
                'modelo'        => $row['modelo'],
                'tipo_servicio' => $semaforo['texto'],
                'color'         => $semaforo['color'],
                'fecha_alta'    => $row['fecha_alta'],
                'no_orden'      => $row['no_orden'],
                'fecha_odo'     => $row['fecha_odo'],
                'km_odo'        => $datosDisponibles ? number_format((float) $row['km_odo_raw'], 1, '.', ',') : 'N/A',
                'fecha_mant'    => $row['fecha_mant'],
                'km_mant'       => $datosDisponibles ? number_format((float) $row['km_mant_raw'], 1, '.', ',') : 'N/A',
                'km_acum'       => $datosDisponibles ? number_format((float) $kmAcumNum, 1, '.', ',') : 'N/A',
                'dias'          => (string) $row['dias'],
            ];
        }

        return $resultado;
    } catch (\PDOException $e) {
        error_log("Error consultando órdenes en staging_rtp: " . $e->getMessage());
        return [];
    }
}

function rtpSaveRepairOrder(array $order): void {}

function rtpDeleteRepairOrder(string $economico, string $modulo): void {}