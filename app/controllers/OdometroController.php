<?php
require_once __DIR__ . '/../../helpers/semaforo_helper.php';
require_once __DIR__ . '/../../helpers/mantenimiento_catalogo.php';

class OdometroController {
    private $pdo;
    private $pdoCatalogo;
    private const TIPO_SERVICIO_METROBUS = 1000;

    public function __construct($pdoConnection, $pdoCatalogo = null) {
        $this->pdo = $pdoConnection;
        $this->pdoCatalogo = $pdoCatalogo;
    }

    public function obtenerDatosOdometro() {
        if (ob_get_length()) {
            ob_clean();
        }

        header('Content-Type: application/json; charset=utf-8');

        if (!($this->pdo instanceof PDO)) {
            http_response_code(503);
            echo json_encode([
                "status" => "error",
                "codigo" => "database_unavailable",
                "mensaje" => "No hay conexión con la base de datos"
            ]);
            exit;
        }

        $moduloSeleccionado = $_GET['modulo'] ?? null;

        if (!$moduloSeleccionado) {
            echo json_encode([
                "status" => "success",
                "total" => 0,
                "data" => []
            ]);
            exit;
        }

        $modNum = intval($moduloSeleccionado);

        try {
            $sql = "WITH unidades_modulo AS (
                        SELECT 
                            p.pv_eco,
                            p.pv_modulo,
                            p.pv_modelo,
                            p.pv_fecha_alta,
                            p.pv_tipo_servicio,
                            p.pv_cve_estado_fisico,
                            p.pv_cve_marca_chasis_carroceria
                        FROM public.pv p
                        WHERE p.pv_modulo = :modulo
                        AND p.pv_estatus = 1
                        AND p.pv_cve_tipo_unidad >= 2100
                    ),
                    lecturas_unificadas AS (
                        -- Lecturas diarias RTP Ordinario
                        SELECT 
                            k.pv_eco,
                            k.pv_km_fecha AS fecha_odo,
                            k.pv_km_odometro_actual AS km_odo,
                            k.pv_km_cve AS cve_odo
                        FROM public.mantenimiento_pv_km_diario k
                        WHERE k.mod_clave = :modulo
                          AND k.pv_km_status = 1
                        UNION ALL
                        -- Lecturas diarias Metrobús
                        SELECT 
                            mbk.pv_eco,
                            mbk.mb_km_fecha AS fecha_odo,
                            mbk.mb_km_odometro_actual AS km_odo,
                            mbk.mb_km_cve AS cve_odo
                        FROM public.mb_pv_km_diario mbk
                        WHERE mbk.mod_clave = :modulo
                          AND mbk.mb_km_status = 1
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
                        -- Mantenimientos RTP Ordinario (sin importar módulo previo)
                        SELECT 
                            mp.pv_eco,
                            mp.mantenimiento_fecha AS fecha_mant,
                            mp.mantenimiento_km AS km_mant,
                            mp.mantenimiento_num_servicio AS num_serv,
                            mp.mantenimiento_cve AS cve_mant
                        FROM public.mantenimiento_pv mp
                        INNER JOIN unidades_modulo u ON u.pv_eco = mp.pv_eco
                        UNION ALL
                        -- Mantenimientos Metrobús
                        SELECT 
                            mbm.pv_eco,
                            mbm.mb_fecha AS fecha_mant,
                            mbm.mb_km AS km_mant,
                            mbm.mb_num_servicio AS num_serv,
                            mbm.mb_cve AS cve_mant
                        FROM public.mb_mantto_pv mbm
                        INNER JOIN unidades_modulo u ON u.pv_eco = mbm.pv_eco
                    ),
                    ultimo_mantenimiento AS (
                        SELECT DISTINCT ON (pv_eco)
                            pv_eco,
                            fecha_mant,
                            km_mant,
                            num_serv
                        FROM mantenimientos_unificados
                        ORDER BY pv_eco, fecha_mant DESC, cve_mant DESC
                    ),
                    ordenes_abiertas AS (
                        SELECT DISTINCT mor.pv_eco
                        FROM public.mantenimiento_orden_reparacion mor
                        WHERE mor.mod_clave = :modulo
                          AND mor.orden_reparacion_fecha_sale_taller IS NULL
                          AND mor.orden_reparacion_status IN (1, 2)
                    )
                    SELECT 
                        u.pv_eco AS id,
                        LPAD(u.pv_modulo::text, 2, '0') AS modulo,
                        CASE 
                            WHEN COALESCE(u.pv_tipo_servicio, mcc.tipo_servicio) = :metrobus THEN 'METROBUS'
                            ELSE 'RTP'
                        END AS servicio,
                        u.pv_eco::text AS economico,
                        TRIM(CONCAT_WS(' ', 
                            m.marca_nombre, 
                            NULLIF(mcc.modelo_chasis, 'PENDIENTE'), 
                            NULLIF(mcc.modelo_carroceria, 'PENDIENTE'), 
                            u.pv_modelo::text
                        )) AS modelo,
                        NULL::text AS pvo_mod,
                        NULL::text AS pvo_marca,
                        NULL::smallint AS pvo_modelo,
                        NULL::text AS modelo_catalogo,
                        COALESCE(TO_CHAR(u.pv_fecha_alta, 'YYYY-MM-DD'), '') AS fecha_alta,
                        COALESCE(TO_CHAR(odo.fecha_odo, 'YYYY-MM-DD'), '') AS \"fechaActual\",
                        odo.km_odo AS \"kmActual\",
                        COALESCE(TO_CHAR(mant.fecha_mant, 'YYYY-MM-DD'), '') AS \"fechaMant\",
                        mant.km_mant AS \"kmMant\",
                        CASE 
                            WHEN mant.km_mant IS NULL OR odo.km_odo IS NULL OR odo.km_odo < mant.km_mant THEN NULL
                            ELSE ROUND((odo.km_odo - mant.km_mant)::numeric, 2)
                        END AS \"kmAcum\",
                        COALESCE(CURRENT_DATE - mant.fecha_mant::date, 0) AS dias,
                        COALESCE(mant.num_serv, 0) AS servicios,
                        CASE 
                            WHEN COALESCE(u.pv_tipo_servicio, mcc.tipo_servicio) = :metrobus 
                              OR u.pv_cve_estado_fisico <> 1 
                            THEN 'Detenida' 
                            ELSE 'Operando' 
                        END AS estado
                    FROM unidades_modulo u
                    LEFT JOIN public.pv_marca_chasis_carroceria mcc 
                        ON u.pv_cve_marca_chasis_carroceria = mcc.cve_marca_chasis_carroceria
                    LEFT JOIN public.marca m 
                        ON mcc.cve_marca_chasis = m.marca_cve
                    LEFT JOIN ultimo_odometro odo ON odo.pv_eco = u.pv_eco
                    LEFT JOIN ultimo_mantenimiento mant ON mant.pv_eco = u.pv_eco
                    LEFT JOIN ordenes_abiertas oa ON oa.pv_eco = u.pv_eco
                    WHERE oa.pv_eco IS NULL
                    ORDER BY u.pv_eco ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':modulo'   => $modNum,
                ':metrobus' => self::TIPO_SERVICIO_METROBUS
            ]);

            $autobuses = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $catalogoUnidades = [];
            if ($this->pdoCatalogo instanceof PDO) {
                try {
                    $stmtCat = $this->pdoCatalogo->query("
                        SELECT pv_eco, modelo_catalogo, pvo_mod, pvo_marca, pvo_modelo, pvo_tipo_servicio
                        FROM public.cat_unidad_preventivo
                    ");
                    foreach ($stmtCat->fetchAll(PDO::FETCH_ASSOC) as $rowCat) {
                        $catalogoUnidades[(int) $rowCat['pv_eco']] = $rowCat;
                    }
                } catch (Exception $eCat) {
                    error_log('No se pudo cargar cat_unidad_preventivo: ' . $eCat->getMessage());
                }
            }

            $catalogoDisponiblePorModelo = [];
            foreach ($autobuses as &$autobus) {
                $ecoId = (int) $autobus['id'];
                if (isset($catalogoUnidades[$ecoId])) {
                    $cat = $catalogoUnidades[$ecoId];
                    $modeloNuevo = trim(implode(' ', array_filter([
                        $cat['pvo_marca'] ?? '',
                        $cat['pvo_mod'] ?? ''
                    ])));
                    if ($modeloNuevo !== '') {
                        $autobus['modelo'] = $modeloNuevo;
                    }
                    $autobus['pvo_mod'] = $cat['pvo_mod'];
                    $autobus['pvo_marca'] = $cat['pvo_marca'];
                    $autobus['pvo_modelo'] = $cat['pvo_modelo'];
                    $autobus['modelo_catalogo'] = $cat['modelo_catalogo'];
                }

                $claveModelo = strtolower(trim((string) $autobus['modelo']));
                if (!array_key_exists($claveModelo, $catalogoDisponiblePorModelo)) {
                    $catalogoDisponiblePorModelo[$claveModelo] = rtpMaintenanceCatalogForModel(
                        (string) $autobus['modelo']
                    )['disponible'];
                }
                $autobus['catalogoRefaccionesDisponible'] = $catalogoDisponiblePorModelo[$claveModelo];
                $autobus['kmAcum'] = calcularKmAcumuladoMantenimientoPHP(
                    $autobus['kmActual'],
                    $autobus['kmMant']
                );
                $datosDisponibles = $autobus['kmAcum'] !== null;
                $autobus['kmAcumEstimado'] = $datosDisponibles
                    && normalizarKilometrajePHP($autobus['kmMant']) === null;
                $autobus['mantenimientoDisponible'] = $datosDisponibles;
                $autobus['perfilMantenimiento'] = obtenerPerfilMantenimientoPHP(
                    $autobus['modelo'],
                    $this->pdoCatalogo,
                    $autobus['id']
                );
                $autobus['estadoMant'] = calcularSemaforoMantenimientoPHP(
                    $autobus['kmAcum'],
                    $autobus['modelo'],
                    $datosDisponibles,
                    $this->pdoCatalogo,
                    $autobus['id']
                );
            }
            unset($autobus);

            echo json_encode([
                "status" => "success",
                "total" => count($autobuses),
                "catalogoMantenimiento" => obtenerCatalogoMantenimientoPHP($this->pdoCatalogo),
                "data" => $autobuses
            ]);
            exit;

        } catch (Exception $e) {
            $codigoSql = $e instanceof PDOException
                ? (string) ($e->errorInfo[0] ?? $e->getCode())
                : (string) $e->getCode();
            $conexionNoDisponible = $e instanceof PDOException
                && (
                    str_starts_with($codigoSql, '08')
                    || in_array($codigoSql, ['57P01', '57P02', '57P03'], true)
                );

            http_response_code($conexionNoDisponible ? 503 : 500);
            echo json_encode([
                "status" => "error",
                "codigo" => $conexionNoDisponible ? "database_unavailable" : "query_failed",
                "mensaje" => "Error al consultar odómetros",
                "detalle" => $e->getMessage()
            ]);
            exit;
        }
    }
}