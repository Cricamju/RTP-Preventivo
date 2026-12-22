<?php
// helpers/ordenes_reparacion_store.php
require_once __DIR__ . '/semaforo_helper.php';
require_once __DIR__ . '/mantenimiento_catalogo.php';

function rtpListRepairOrders(): array
{
    global $pdoStaging;
    global $pdo;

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
                    p.pv_tipo_servicio,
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
                CASE
                    WHEN COALESCE(oa.pv_tipo_servicio, mcc.tipo_servicio) = 1000 THEN 'METROBUS'
                    ELSE 'RTP'
                END AS servicio,
                TRIM(CONCAT_WS(' ', 
                    m.marca_nombre, 
                    NULLIF(mcc.modelo_chasis, 'PENDIENTE'), 
                    NULLIF(mcc.modelo_carroceria, 'PENDIENTE'), 
                    oa.pv_modelo::text
                )) AS modelo,
                COALESCE(TO_CHAR(oa.orden_reparacion_fecha, 'DD/MM/YYYY'), '') AS fecha_alta,
                COALESCE(oa.orden_reparacion_numero::text, oa.orden_reparacion_cve::text) AS no_orden,
                COALESCE(TO_CHAR(odo.fecha_odo, 'DD/MM/YYYY'), TO_CHAR(mant.fecha_mant, 'DD/MM/YYYY'), 'N/A') AS fecha_odo,
                odo.km_odo AS km_odo_raw,
                COALESCE(TO_CHAR(mant.fecha_mant, 'DD/MM/YYYY'), 'N/A') AS fecha_mant,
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

        $catalogoUnidades = [];
        if ($pdo instanceof PDO) {
            try {
                $stmtCatalogo = $pdo->query("
                    SELECT pv_eco, pvo_mod, pvo_marca
                    FROM public.cat_unidad_preventivo
                ");
                foreach ($stmtCatalogo->fetchAll(PDO::FETCH_ASSOC) as $unidadCatalogo) {
                    $catalogoUnidades[(int) $unidadCatalogo['pv_eco']] = $unidadCatalogo;
                }
            } catch (\PDOException $eCatalogo) {
                error_log('No se pudo cargar cat_unidad_preventivo para las órdenes: ' . $eCatalogo->getMessage());
            }
        }

        $resultado = [];
        foreach ($filas as $row) {
            $ecoId = (int) $row['economico'];
            if (isset($catalogoUnidades[$ecoId])) {
                $unidadCatalogo = $catalogoUnidades[$ecoId];
                $modeloCatalogo = trim(implode(' ', array_filter([
                    $unidadCatalogo['pvo_marca'] ?? '',
                    $unidadCatalogo['pvo_mod'] ?? ''
                ])));
                if ($modeloCatalogo !== '') {
                    $row['modelo'] = $modeloCatalogo;
                }
            }

            $kmAcumNum = calcularKmAcumuladoMantenimientoPHP(
                $row['km_odo_raw'],
                $row['km_mant_raw']
            );
            $datosDisponibles = $kmAcumNum !== null;
            $semaforo = calcularSemaforoMantenimientoPHP(
                $kmAcumNum,
                $row['modelo'],
                $datosDisponibles,
                $pdo instanceof PDO ? $pdo : null,
                $row['economico']
            );

            $resultado[] = [
                'economico'     => $row['economico'],
                'modulo'        => $row['modulo'],
                'servicio'      => $row['servicio'],
                'modelo'        => $row['modelo'],
                'tipo_servicio' => $semaforo['texto'],
                'color'         => $semaforo['color'],
                'fecha_alta'    => $row['fecha_alta'],
                'no_orden'      => $row['no_orden'],
                'fecha_odo'     => $row['fecha_odo'],
                'km_odo'        => $datosDisponibles ? number_format((float) $row['km_odo_raw'], 1, '.', ',') : 'N/A',
                'fecha_mant'    => $row['fecha_mant'],
                'km_mant'       => is_numeric($row['km_mant_raw'])
                    ? number_format((float) $row['km_mant_raw'], 1, '.', ',')
                    : 'N/A',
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

function rtpSaveRepairOrder(array $order): array
{
    global $pdoStaging;

    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para guardar la orden.');
    }
    if (!$pdoStaging->inTransaction()) {
        throw new LogicException('La orden debe guardarse dentro de una transacción.');
    }

    $economico = (string) ($order['economico'] ?? '');
    $modulo = (int) ($order['modulo'] ?? 0);
    if (!ctype_digit($economico) || $modulo < 1 || $modulo > 7) {
        throw new InvalidArgumentException('Los datos de la unidad no son válidos para crear la orden.');
    }

    $srv = $modulo;
    $pdoStaging->exec('LOCK TABLE public.mantenimiento_orden_reparacion IN SHARE ROW EXCLUSIVE MODE');

    $openOrder = $pdoStaging->prepare("
        SELECT 1
        FROM public.mantenimiento_orden_reparacion
        WHERE srv = :srv
          AND mod_clave = :modulo
          AND pv_eco = :economico
          AND orden_reparacion_fecha_sale_taller IS NULL
          AND orden_reparacion_status IN (1, 2)
        LIMIT 1
    ");
    $openOrder->execute([
        ':srv' => $srv,
        ':modulo' => $modulo,
        ':economico' => (int) $economico,
    ]);
    if ($openOrder->fetchColumn() !== false) {
        throw new DomainException('La unidad ya tiene una orden de reparación abierta.');
    }

    $nextCve = $pdoStaging->prepare("
        SELECT COALESCE(MAX(orden_reparacion_cve), 0) + 1
        FROM public.mantenimiento_orden_reparacion
        WHERE srv = :srv
    ");
    $nextCve->execute([':srv' => $srv]);
    $orderCve = (int) $nextCve->fetchColumn();

    $nextNumber = $pdoStaging->prepare("
        SELECT COALESCE(MAX(orden_reparacion_numero), 0) + 1
        FROM public.mantenimiento_orden_reparacion
        WHERE srv = :srv AND mod_clave = :modulo
    ");
    $nextNumber->execute([':srv' => $srv, ':modulo' => $modulo]);
    $orderNumber = (int) $nextNumber->fetchColumn();

    $stmt = $pdoStaging->prepare("
        INSERT INTO public.mantenimiento_orden_reparacion (
            orden_reparacion_cve,
            mod_clave,
            pv_km_cve,
            mantenimiento_cve,
            pv_eco,
            orden_reparacion_numero,
            orden_reparacion_fecha,
            orden_reparacion_status,
            srv
        ) VALUES (
            :orden_cve,
            :modulo,
            :km_cve,
            :mantenimiento_cve,
            :economico,
            :numero_orden,
            :fecha_orden,
            1,
            :srv
        )
    ");
    $stmt->execute([
        ':orden_cve' => $orderCve,
        ':modulo' => $modulo,
        ':km_cve' => is_numeric($order['pv_km_cve'] ?? null) ? (int) $order['pv_km_cve'] : null,
        ':mantenimiento_cve' => is_numeric($order['mantenimiento_cve'] ?? null)
            ? (int) $order['mantenimiento_cve']
            : null,
        ':economico' => (int) $economico,
        ':numero_orden' => $orderNumber,
        ':fecha_orden' => (string) $order['fecha_alta'],
        ':srv' => $srv,
    ]);

    return [
        'srv' => $srv,
        'orden_reparacion_cve' => $orderCve,
        'numero_orden' => $orderNumber,
    ];
}

function rtpDeleteRepairOrder(string $economico, string $modulo): void
{
    global $pdoStaging;

    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para eliminar la orden.');
    }
    if (!ctype_digit($economico) || !ctype_digit($modulo) || (int) $modulo < 1 || (int) $modulo > 7) {
        throw new InvalidArgumentException('Los datos de la orden no son válidos para eliminarla.');
    }

    $statement = $pdoStaging->prepare("
        UPDATE public.mantenimiento_orden_reparacion
        SET orden_reparacion_status = 0
        WHERE srv = :srv
          AND mod_clave = :modulo
          AND pv_eco = :economico
          AND orden_reparacion_fecha_sale_taller IS NULL
          AND orden_reparacion_status IN (1, 2)
        RETURNING orden_reparacion_cve
    ");
    $statement->execute([
        ':srv' => (int) $modulo,
        ':modulo' => (int) $modulo,
        ':economico' => (int) $economico,
    ]);

    if ($statement->fetchColumn() === false) {
        throw new DomainException('La orden ya no está abierta o no existe para esta unidad.');
    }
}

function rtpGetRepairOrderUnitContext(string $economico, string $modulo, bool $allowOpenOrder = false): ?array
{
    global $pdoStaging, $pdo;

    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para consultar la unidad.');
    }

    $sql = "
        WITH unidad AS (
            SELECT
                p.pv_eco,
                p.pv_modulo,
                p.pv_modelo,
                p.pv_fecha_alta,
                p.pv_cve_marca_chasis_carroceria
            FROM public.pv p
            WHERE p.pv_eco::text = :economico
              AND p.pv_modulo = :module_unit
              AND p.pv_estatus = 1
              AND p.pv_cve_tipo_unidad >= 2100
        ),
        lecturas_unificadas AS (
            SELECT
                k.pv_eco,
                k.pv_km_fecha AS fecha_odo,
                k.pv_km_odometro_actual AS km_odo,
                k.pv_km_cve AS cve_odo
            FROM public.mantenimiento_pv_km_diario k
            INNER JOIN unidad u ON u.pv_eco = k.pv_eco
            WHERE k.mod_clave = :module_rtp
              AND k.pv_km_status = 1
            UNION ALL
            SELECT
                mbk.pv_eco,
                mbk.mb_km_fecha AS fecha_odo,
                mbk.mb_km_odometro_actual AS km_odo,
                mbk.mb_km_cve AS cve_odo
            FROM public.mb_pv_km_diario mbk
            INNER JOIN unidad u ON u.pv_eco = mbk.pv_eco
            WHERE mbk.mod_clave = :module_mb
              AND mbk.mb_km_status = 1
        ),
        ultimo_odometro AS (
            SELECT DISTINCT ON (pv_eco) pv_eco, fecha_odo, km_odo, cve_odo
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
            INNER JOIN unidad u ON u.pv_eco = mp.pv_eco
            UNION ALL
            SELECT
                mbm.pv_eco,
                mbm.mb_fecha AS fecha_mant,
                mbm.mb_km AS km_mant,
                mbm.mb_cve AS cve_mant
            FROM public.mb_mantto_pv mbm
            INNER JOIN unidad u ON u.pv_eco = mbm.pv_eco
        ),
        ultimo_mantenimiento AS (
            SELECT DISTINCT ON (pv_eco) pv_eco, fecha_mant, km_mant, cve_mant
            FROM mantenimientos_unificados
            ORDER BY pv_eco, fecha_mant DESC, cve_mant DESC
        ),
        ordenes_abiertas AS (
            SELECT DISTINCT mor.pv_eco
            FROM public.mantenimiento_orden_reparacion mor
            WHERE mor.mod_clave = :module_open
              AND mor.orden_reparacion_fecha_sale_taller IS NULL
              AND mor.orden_reparacion_status IN (1, 2)
        )
        SELECT
            u.pv_eco::text AS economico,
            LPAD(u.pv_modulo::text, 2, '0') AS modulo,
            TRIM(CONCAT_WS(
                ' ',
                m.marca_nombre,
                NULLIF(mcc.modelo_chasis, 'PENDIENTE'),
                NULLIF(mcc.modelo_carroceria, 'PENDIENTE'),
                u.pv_modelo::text
            )) AS modelo,
            COALESCE(
                TO_CHAR(odo.fecha_odo, 'DD/MM/YYYY'),
                TO_CHAR(mant.fecha_mant, 'DD/MM/YYYY'),
                'N/A'
            ) AS fecha_odo,
            odo.km_odo,
            odo.cve_odo AS pv_km_cve,
            COALESCE(TO_CHAR(mant.fecha_mant, 'DD/MM/YYYY'), 'N/A') AS fecha_mant,
            mant.km_mant,
            mant.cve_mant AS mantenimiento_cve,
            CASE
                WHEN mant.km_mant IS NULL OR odo.km_odo IS NULL OR odo.km_odo < mant.km_mant THEN NULL
                ELSE ROUND((odo.km_odo - mant.km_mant)::numeric, 2)
            END AS km_acum,
            COALESCE(CURRENT_DATE - mant.fecha_mant::date, 0) AS dias
        FROM unidad u
        LEFT JOIN public.pv_marca_chasis_carroceria mcc
            ON u.pv_cve_marca_chasis_carroceria = mcc.cve_marca_chasis_carroceria
        LEFT JOIN public.marca m ON mcc.cve_marca_chasis = m.marca_cve
        LEFT JOIN ultimo_odometro odo ON odo.pv_eco = u.pv_eco
        LEFT JOIN ultimo_mantenimiento mant ON mant.pv_eco = u.pv_eco
        LEFT JOIN ordenes_abiertas oa ON oa.pv_eco = u.pv_eco
        WHERE " . ($allowOpenOrder ? 'oa.pv_eco IS NOT NULL' : 'oa.pv_eco IS NULL') . "
        LIMIT 1
    ";

    $stmt = $pdoStaging->prepare($sql);
    $stmt->execute([
        ':economico' => $economico,
        ':module_unit' => (int) $modulo,
        ':module_rtp' => (int) $modulo,
        ':module_mb' => (int) $modulo,
        ':module_open' => (int) $modulo,
    ]);
    $context = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($context && $pdo instanceof PDO) {
        try {
            $stmtCatalogo = $pdo->prepare("
                SELECT pvo_marca, pvo_mod
                FROM public.cat_unidad_preventivo
                WHERE pv_eco = :pv_eco
            ");
            $stmtCatalogo->execute([':pv_eco' => (int) $context['economico']]);
            $unidadCatalogo = $stmtCatalogo->fetch(PDO::FETCH_ASSOC);
            if ($unidadCatalogo) {
                $modeloCatalogo = trim(implode(' ', array_filter([
                    $unidadCatalogo['pvo_marca'] ?? '',
                    $unidadCatalogo['pvo_mod'] ?? ''
                ])));
                if ($modeloCatalogo !== '') {
                    $context['modelo'] = $modeloCatalogo;
                }
            }
        } catch (\PDOException $eCatalogo) {
            error_log('No se pudo cargar cat_unidad_preventivo al consultar el contexto de la orden: ' . $eCatalogo->getMessage());
        }
    }

    return $context ?: null;
}

function rtpGetOpenRepairOrderEditContext(string $economico, string $modulo): ?array
{
    global $pdoStaging;

    $context = rtpGetRepairOrderUnitContext($economico, $modulo, true);
    if ($context === null) {
        return null;
    }
    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para consultar la orden.');
    }

    $orderStatement = $pdoStaging->prepare("
        SELECT
            srv,
            orden_reparacion_cve,
            orden_reparacion_numero,
            TO_CHAR(orden_reparacion_fecha, 'YYYY-MM-DD') AS orden_reparacion_fecha
        FROM public.mantenimiento_orden_reparacion
        WHERE mod_clave = :modulo
          AND pv_eco = :economico
          AND orden_reparacion_fecha_sale_taller IS NULL
          AND orden_reparacion_status IN (1, 2)
        ORDER BY orden_reparacion_fecha DESC, orden_reparacion_cve DESC
        LIMIT 1
    ");
    $orderStatement->execute([
        ':modulo' => (int) $modulo,
        ':economico' => (int) $economico,
    ]);
    $identity = $orderStatement->fetch(PDO::FETCH_ASSOC);
    if (!$identity) {
        return null;
    }

    $context['fecha_alta'] = (string) $identity['orden_reparacion_fecha'];
    $context['order_identity'] = [
        'srv' => (int) $identity['srv'],
        'orden_reparacion_cve' => (int) $identity['orden_reparacion_cve'],
        'numero_orden' => (string) $identity['orden_reparacion_numero'],
    ];
    $context['selected_ids'] = [];
    $context['authorized_letters'] = [];

    rtpEnsureMaintenanceHistoryTable();
    $historyStatement = $pdoStaging->prepare("
        SELECT piezas, autorizado_por
        FROM public.mantenimiento_orden_reparacion_historial
        WHERE srv = :srv AND orden_reparacion_cve = :orden_reparacion_cve
        ORDER BY creado_en DESC, historial_cve DESC
        LIMIT 1
    ");
    $historyStatement->execute([
        ':srv' => (int) $identity['srv'],
        ':orden_reparacion_cve' => (int) $identity['orden_reparacion_cve'],
    ]);
    $history = $historyStatement->fetch(PDO::FETCH_ASSOC);
    if (!$history) {
        return $context;
    }

    $parts = json_decode((string) $history['piezas'], true, 512, JSON_THROW_ON_ERROR);
    $authorizedLetters = json_decode((string) $history['autorizado_por'], true, 512, JSON_THROW_ON_ERROR);
    $catalog = rtpMaintenanceCatalogForModel(
        (string) $context['modelo'],
        (string) $context['economico']
    );
    $groups = [];
    foreach ($catalog['grupos'] as $group) {
        $groups[$group['letra']] = $group['items'];
    }

    foreach (is_array($parts) ? $parts : [] as $part) {
        if (!is_array($part) || !isset($part['letra'])) {
            continue;
        }

        $letter = (string) $part['letra'];
        $items = $groups[$letter] ?? [];
        if (isset($part['selection_id']) && is_string($part['selection_id'])) {
            if (preg_match('/^([A-Z]):([0-9]{1,3})$/', $part['selection_id'], $matches) === 1
                && $matches[1] === $letter
                && isset($items[(int) $matches[2]])) {
                $context['selected_ids'][] = $part['selection_id'];
                continue;
            }
        }

        foreach ($items as $itemIndex => $item) {
            if ((string) ($item['folio'] ?? '') === (string) ($part['folio'] ?? '')
                && (string) ($item['descripcion'] ?? '') === (string) ($part['descripcion'] ?? '')) {
                $context['selected_ids'][] = $letter . ':' . $itemIndex;
                break;
            }
        }
    }

    $context['selected_ids'] = array_values(array_unique($context['selected_ids']));
    $context['authorized_letters'] = is_array($authorizedLetters) ? $authorizedLetters : [];

    return $context;
}

function rtpUpdateRepairOrder(array $order, array $orderIdentity): void
{
    global $pdoStaging;

    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para actualizar la orden.');
    }
    if (!$pdoStaging->inTransaction()) {
        throw new LogicException('La orden debe actualizarse dentro de una transacción.');
    }

    $economico = (string) ($order['economico'] ?? '');
    $modulo = (int) ($order['modulo'] ?? 0);
    $srv = (int) ($orderIdentity['srv'] ?? 0);
    $orderCve = (int) ($orderIdentity['orden_reparacion_cve'] ?? 0);
    if (!ctype_digit($economico) || $modulo < 1 || $modulo > 7 || $orderCve < 1 || $srv < 1) {
        throw new InvalidArgumentException('Los datos de la orden no son válidos para actualizarla.');
    }

    $lock = $pdoStaging->prepare("
        SELECT 1
        FROM public.mantenimiento_orden_reparacion
        WHERE srv = :srv
          AND orden_reparacion_cve = :orden_reparacion_cve
          AND mod_clave = :modulo
          AND pv_eco = :economico
          AND orden_reparacion_fecha_sale_taller IS NULL
          AND orden_reparacion_status IN (1, 2)
        FOR UPDATE
    ");
    $lock->execute([
        ':srv' => $srv,
        ':orden_reparacion_cve' => $orderCve,
        ':modulo' => $modulo,
        ':economico' => (int) $economico,
    ]);
    if ($lock->fetchColumn() === false) {
        throw new DomainException('La orden ya no está disponible para edición.');
    }

    $update = $pdoStaging->prepare("
        UPDATE public.mantenimiento_orden_reparacion
        SET orden_reparacion_fecha = :fecha_orden,
            pv_km_cve = :km_cve,
            mantenimiento_cve = :mantenimiento_cve
        WHERE srv = :srv
          AND orden_reparacion_cve = :orden_reparacion_cve
          AND mod_clave = :modulo
          AND pv_eco = :economico
          AND orden_reparacion_fecha_sale_taller IS NULL
          AND orden_reparacion_status IN (1, 2)
    ");
    $update->execute([
        ':fecha_orden' => (string) $order['fecha_alta'],
        ':km_cve' => is_numeric($order['pv_km_cve'] ?? null) ? (int) $order['pv_km_cve'] : null,
        ':mantenimiento_cve' => is_numeric($order['mantenimiento_cve'] ?? null)
            ? (int) $order['mantenimiento_cve']
            : null,
        ':srv' => $srv,
        ':orden_reparacion_cve' => $orderCve,
        ':modulo' => $modulo,
        ':economico' => (int) $economico,
    ]);
}

function rtpVerifyAdminPassword(string $password): ?string
{
    global $pdo;

    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base de usuarios.');
    }

    $stmt = $pdo->query("
        SELECT username, password_hash
        FROM usuarios
        WHERE activo = TRUE
          AND LOWER(TRIM(rol)) IN ('admin', 'administrador')
    ");

    while ($admin = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if (password_verify($password, (string) $admin['password_hash'])) {
            return (string) $admin['username'];
        }
    }

    return null;
}

function rtpSaveMaintenanceSelectionHistory(
    array $order,
    array $selectedParts,
    array $scheduledLetters,
    array $authorizedBy,
    array $orderIdentity
): void {
    global $pdoStaging;

    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para guardar el historial.');
    }

    rtpEnsureMaintenanceHistoryTable();

    $selectedLetters = array_values(array_unique(array_column($selectedParts, 'letra')));
    $stmt = $pdoStaging->prepare("
        INSERT INTO public.mantenimiento_orden_reparacion_historial (
            srv, orden_reparacion_cve, economico, modulo, modelo, fecha_alta, tipo_servicio,
            km_odometro, km_acumulado, letras_programadas, letras_seleccionadas,
            piezas, registrado_por, autorizado_por
        ) VALUES (
            :srv, :orden_reparacion_cve, :economico, :modulo, :modelo, :fecha_alta, :tipo_servicio,
            :km_odometro, :km_acumulado, CAST(:letras_programadas AS JSONB),
            CAST(:letras_seleccionadas AS JSONB), CAST(:piezas AS JSONB),
            :registrado_por, CAST(:autorizado_por AS JSONB)
        )
    ");
    $stmt->execute([
        ':srv' => (int) $orderIdentity['srv'],
        ':orden_reparacion_cve' => (int) $orderIdentity['orden_reparacion_cve'],
        ':economico' => (string) $order['economico'],
        ':modulo' => (string) $order['modulo'],
        ':modelo' => (string) $order['modelo'],
        ':fecha_alta' => (string) $order['fecha_alta'],
        ':tipo_servicio' => (string) $order['tipo_servicio'],
        ':km_odometro' => $order['km_odo'] !== null ? (float) $order['km_odo'] : null,
        ':km_acumulado' => $order['km_acum'] !== null ? (float) $order['km_acum'] : null,
        ':letras_programadas' => json_encode($scheduledLetters, JSON_THROW_ON_ERROR),
        ':letras_seleccionadas' => json_encode($selectedLetters, JSON_THROW_ON_ERROR),
        ':piezas' => json_encode($selectedParts, JSON_THROW_ON_ERROR),
        ':registrado_por' => (string) $order['registrado_por'],
        ':autorizado_por' => json_encode($authorizedBy, JSON_THROW_ON_ERROR),
    ]);
}

function rtpEnsureMaintenanceHistoryTable(): void
{
    global $pdoStaging;
    static $tableReady = false;

    if (!($pdoStaging instanceof PDO)) {
        throw new RuntimeException('No hay conexión con la base operativa para preparar el historial.');
    }
    if ($tableReady) {
        return;
    }

    $pdoStaging->exec("
        CREATE TABLE IF NOT EXISTS public.mantenimiento_orden_reparacion_historial (
            historial_cve BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            srv SMALLINT,
            orden_reparacion_cve INTEGER,
            economico TEXT NOT NULL,
            modulo VARCHAR(2) NOT NULL,
            modelo TEXT NOT NULL,
            fecha_alta DATE NOT NULL,
            tipo_servicio TEXT NOT NULL,
            km_odometro NUMERIC(14, 2),
            km_acumulado NUMERIC(14, 2),
            letras_programadas JSONB NOT NULL,
            letras_seleccionadas JSONB NOT NULL,
            piezas JSONB NOT NULL,
            registrado_por TEXT NOT NULL,
            autorizado_por JSONB NOT NULL,
            creado_en TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_mor_historial_orden
                FOREIGN KEY (srv, orden_reparacion_cve)
                REFERENCES public.mantenimiento_orden_reparacion (srv, orden_reparacion_cve)
        )
    ");
    $pdoStaging->exec("
        ALTER TABLE public.mantenimiento_orden_reparacion_historial
        ADD COLUMN IF NOT EXISTS srv SMALLINT,
        ADD COLUMN IF NOT EXISTS orden_reparacion_cve INTEGER
    ");
    $pdoStaging->exec("
        DO $$
        BEGIN
            IF NOT EXISTS (
                SELECT 1
                FROM pg_constraint
                WHERE conname = 'fk_mor_historial_orden'
                  AND conrelid = 'public.mantenimiento_orden_reparacion_historial'::regclass
            ) THEN
                ALTER TABLE public.mantenimiento_orden_reparacion_historial
                ADD CONSTRAINT fk_mor_historial_orden
                FOREIGN KEY (srv, orden_reparacion_cve)
                REFERENCES public.mantenimiento_orden_reparacion (srv, orden_reparacion_cve)
                NOT VALID;
            END IF;
        END;
        $$
    ");
    $pdoStaging->exec("
        CREATE INDEX IF NOT EXISTS idx_mantenimiento_orden_historial_economico_fecha
        ON public.mantenimiento_orden_reparacion_historial (economico, creado_en DESC)
    ");
    $pdoStaging->exec("
        CREATE INDEX IF NOT EXISTS idx_mantenimiento_orden_historial_orden
        ON public.mantenimiento_orden_reparacion_historial (srv, orden_reparacion_cve)
    ");

    $tableReady = true;
}