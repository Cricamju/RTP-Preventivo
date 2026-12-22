<?php
// index.php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/module_access.php';
require_once __DIR__ . '/helpers/ordenes_reparacion_store.php';
require_once __DIR__ . '/app/controllers/OdometroController.php';
$odometroController = new OdometroController($pdoStaging, $pdo);

// Limpieza de caché estricta
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

// Obtener la ruta solicitada limpiando parámetros
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Enrutador básico
switch ($requestUri) {
    case '/':
    case '/index.php':
        if (isset($_SESSION['rol'])) {
            header("Location: /dashboard/" . strtolower($_SESSION['rol']));
            exit;
        }

        $error_message = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form_username = $_POST['username'] ?? '';
            $form_password = $_POST['password'] ?? '';

            $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE username = ?");
            $stmt->execute([$form_username]);
            $user = $stmt->fetch();

            if ($user) {
                $now = new DateTime();
                $bloqueadoHasta = $user['bloqueado_hasta'] ? new DateTime($user['bloqueado_hasta']) : null;

                if ($bloqueadoHasta && $bloqueadoHasta > $now) {
                    $error_message = 'Error en usuario o contraseña';
                } else {
                    if (password_verify($form_password, $user['password_hash']) && $user['activo']) {
                        $updateStmt = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?");
                        $updateStmt->execute([$user['id']]);

                        $_SESSION['rol'] = $user['rol'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['modulo_usuario'] = $user['modulo'] ?? '';

                        $_SESSION['flash_messages'] = [
                            ['message' => '👋 ¡Bienvenido al sistema, ' . htmlspecialchars($user['username']) . '!', 'type' => 'success'],
                            ['message' => '💡 Tip: Explora el menú flotante inferior derecho para cambiar temas y letras de accesibilidad.', 'type' => 'info']
                        ];

                        header("Location: /dashboard/" . strtolower($user['rol']));
                        exit;
                    } else {
                        $intentos = $user['intentos_fallidos'] + 1;
                        $bloqueoQuery = null;
                        if ($intentos >= 5) {
                            $dt = new DateTime();
                            $dt->modify('+5 minutes');
                            $bloqueoQuery = $dt->format('Y-m-d H:i:s');
                        }

                        $failStmt = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = ?, bloqueado_hasta = ? WHERE id = ?");
                        $failStmt->execute([$intentos, $bloqueoQuery, $user['id']]);

                        $error_message = 'Error en usuario o contraseña';
                    }
                }
            } else {
                $error_message = 'Error en usuario o contraseña';
            }
        }

        include __DIR__ . '/views/login/login.php';
        break;

    case '/dashboard/admin':
    case '/dashboard/editor':
    case '/dashboard/consulta':
        if (!isset($_SESSION['rol'])) {
            header("Location: /");
            exit;
        }
        
        $role = strtolower($_SESSION['rol']);
        $requestedRole = str_replace('/dashboard/', '', $requestUri);
        
        if ($role !== $requestedRole && $role !== 'admin') {
            header("Location: /dashboard/" . $role);
            exit;
        }

        $page_title = "Panel de Control";
        $content_view = __DIR__ . "/views/dashboards/dashboard_{$role}.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/odometro':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Control de Odómetros";
        $content_view = __DIR__ . "/views/modulos/odometro/odometro.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/gsp':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Módulo GSP (Preventivo)";
        $content_view = __DIR__ . "/views/modulos/gsp.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/ordenes-reparacion':
    case '/correctivo':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        if (!isset($_SESSION['delete_order_csrf_token'])
            || !is_string($_SESSION['delete_order_csrf_token'])
            || $_SESSION['delete_order_csrf_token'] === '') {
            $_SESSION['delete_order_csrf_token'] = bin2hex(random_bytes(32));
        }
        $deleteOrderCsrfToken = $_SESSION['delete_order_csrf_token'];
        $puede_seleccionar_modulo = rtpCanSelectAnyModule();
        $modulo_asignado = rtpNormalizeModuleId($_SESSION['modulo_usuario'] ?? '');
        $moduloActivo = $puede_seleccionar_modulo
            ? (rtpNormalizeModuleId($_SESSION['filtro_modulo_ordenes'] ?? '') ?? '')
            : ($modulo_asignado ?? '');

        // El repositorio entrega filas normalizadas; la vista no depende del origen de datos.
        /** @var list<array{economico: string, modulo: string, modelo: string, tipo_servicio: string, color: string, fecha_alta: string, no_orden: string, fecha_odo: string, km_odo: string, fecha_mant: string, km_mant: string, km_acum: string, dias: string}> $ordenes */
        $ordenes = rtpListRepairOrders();
        if (!$puede_seleccionar_modulo) {
            $ordenes = array_values(array_filter($ordenes, static function ($orden) use ($modulo_asignado) {
                return $modulo_asignado !== null
                    && rtpNormalizeModuleId($orden['modulo'] ?? '') === $modulo_asignado;
            }));
        }

        $page_title = "Órdenes de Reparación";
        $content_view = __DIR__ . "/views/modulos/ordenes_reparacion.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/plantilla-orden':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Plantilla de Orden Oficial";
        $content_view = __DIR__ . "/views/modulos/plantilla_orden_reparacion.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/reportes':
    case '/reportes/servicios-preventivos':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Reporte de Servicios Preventivos";
        $content_view = __DIR__ . "/views/modulos/reportes/servicios_preventivos.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/reportes/historicos-km-preventivos':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Históricos KM y Preventivos";
        $content_view = __DIR__ . "/views/modulos/reportes/historicos_km_preventivos.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/reportes/historicos-dia-dia':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Históricos KM Día Día";
        $content_view = __DIR__ . "/views/modulos/reportes/historicos_dia_dia.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/gestion-usuarios':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Gestión de Usuarios";
        $content_view = __DIR__ . "/views/modulos/gestion_usuarios.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/ayuda':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $page_title = "Ayuda del Sistema";
        $content_view = __DIR__ . "/views/modulos/ayuda.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/soporte-login':
        include __DIR__ . '/views/login/login-support.php';
        break;

    case '/logout':
        $logoutFlash = [
            ['message' => '🚪 Sesión cerrada correctamente en el sistema. ¡Hasta pronto!', 'type' => 'info']
        ];
        session_destroy();
        session_start();
        $_SESSION['flash_messages'] = $logoutFlash;
        header("Location: /");
        exit;
        
    case '/orden-reparacion':
        if (!isset($_SESSION['rol'])) { header("Location: /"); exit; }
        $moduloSolicitado = rtpNormalizeModuleId($_GET['modulo'] ?? '');
        $economicoSolicitado = $_GET['economico'] ?? '';
        $esEdicionOrden = ($_GET['editar'] ?? '') === '1';
        $origenOrden = ($_GET['origen'] ?? '') === 'ordenes' ? 'ordenes' : 'odometro';
        if ($moduloSolicitado === null
            || !is_string($economicoSolicitado)
            || trim($economicoSolicitado) === ''
            || !rtpUserCanAccessModule($moduloSolicitado)) {
            http_response_code(403);
            $error_codigo = 403;
            $error_mensaje = 'Acceso denegado';
            $error_descripcion = 'No tienes permiso para consultar órdenes de otro módulo.';
            $content_view = __DIR__ . '/views/error/error_private.php';
            include __DIR__ . '/views/base.php';
            break;
        }

        if ($esEdicionOrden) {
            $_SESSION['filtro_modulo_ordenes'] = $moduloSolicitado;
        }

        try {
            if ($esEdicionOrden) {
                $contextoEdicionOrden = rtpGetOpenRepairOrderEditContext(
                    trim($economicoSolicitado),
                    $moduloSolicitado
                );
                $contextoUnidadOrden = $contextoEdicionOrden;
            } else {
                $contextoEdicionOrden = null;
                $contextoUnidadOrden = rtpGetRepairOrderUnitContext(
                    trim($economicoSolicitado),
                    $moduloSolicitado
                );
            }
        } catch (PDOException $e) {
            error_log('Error al consultar el contexto de una orden: ' . $e->getMessage());
            http_response_code(503);
            $error_codigo = 503;
            $error_mensaje = 'Servicio temporalmente no disponible';
            $error_descripcion = 'No se pudieron consultar los datos actuales de la unidad u orden. Intenta de nuevo más tarde.';
            $content_view = __DIR__ . '/views/error/error_private.php';
            include __DIR__ . '/views/base.php';
            break;
        } catch (RuntimeException $e) {
            error_log('Error al consultar el contexto de una orden: ' . $e->getMessage());
            http_response_code(503);
            $error_codigo = 503;
            $error_mensaje = 'Servicio temporalmente no disponible';
            $error_descripcion = 'No se pudieron consultar los datos actuales de la unidad u orden. Intenta de nuevo más tarde.';
            $content_view = __DIR__ . '/views/error/error_private.php';
            include __DIR__ . '/views/base.php';
            break;
        }

        if ($contextoUnidadOrden === null) {
            http_response_code(404);
            $error_codigo = 404;
            $error_mensaje = $esEdicionOrden ? 'Orden no disponible' : 'Unidad no disponible';
            $error_descripcion = $esEdicionOrden
                ? 'La orden ya no está abierta o no pertenece a esta unidad y módulo.'
                : 'La unidad no está activa en ese módulo o ya tiene una orden de reparación abierta.';
            $content_view = __DIR__ . '/views/error/error_private.php';
            include __DIR__ . '/views/base.php';
            break;
        }

        if ($pdo instanceof PDO) {
            try {
                $stmtCatalogoUnidad = $pdo->prepare("
                    SELECT pvo_mod, pvo_marca
                    FROM public.cat_unidad_preventivo
                    WHERE pv_eco = :pv_eco
                ");
                $stmtCatalogoUnidad->execute([':pv_eco' => (int) $economicoSolicitado]);
                $catalogoUnidad = $stmtCatalogoUnidad->fetch(PDO::FETCH_ASSOC);
                if ($catalogoUnidad) {
                    $modeloCatalogo = trim(implode(' ', array_filter([
                        $catalogoUnidad['pvo_marca'] ?? '',
                        $catalogoUnidad['pvo_mod'] ?? ''
                    ])));
                    if ($modeloCatalogo !== '') {
                        $contextoUnidadOrden['modelo'] = $modeloCatalogo;
                    }
                }
            } catch (PDOException $eCatalogo) {
                error_log('No se pudo cargar cat_unidad_preventivo para la orden: ' . $eCatalogo->getMessage());
            }
        }

        foreach ([
            'economico',
            'modulo',
            'modelo',
            'fecha_odo',
            'km_odo',
            'fecha_mant',
            'km_mant',
            'km_acum',
            'dias',
        ] as $contextKey) {
            $_GET[$contextKey] = $contextoUnidadOrden[$contextKey] ?? '';
        }
        if ($esEdicionOrden) {
            $_GET['fecha_alta'] = $contextoUnidadOrden['fecha_alta'];
        }

        $page_title = "Detalle y Orden de Reparación";
        $content_view = __DIR__ . "/views/modulos/odometro/generar_orden_reparacion.php";
        include __DIR__ . '/views/base.php';
        break;

    case '/autorizar-mantenimiento':
        header('Content-Type: application/json; charset=utf-8');
        if (!isset($_SESSION['rol'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'mensaje' => 'Inicia sesión para continuar.']);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['status' => 'error', 'mensaje' => 'Método no permitido.']);
            exit;
        }

        $csrfToken = $_POST['csrf_token'] ?? '';
        $formToken = $_POST['form_token'] ?? '';
        $letter = $_POST['letra'] ?? '';
        if (!is_string($letter)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'mensaje' => 'La letra solicitada no es válida.']);
            exit;
        }
        $letter = strtoupper($letter);
        if (!is_string($csrfToken)
            || !isset($_SESSION['maintenance_csrf_token'])
            || !hash_equals($_SESSION['maintenance_csrf_token'], $csrfToken)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'mensaje' => 'La sesión del formulario expiró. Recarga la página.']);
            exit;
        }

        $formContext = is_string($formToken)
            ? ($_SESSION['maintenance_order_forms'][$formToken] ?? null)
            : null;
        if (!is_array($formContext) || ($formContext['expires_at'] ?? 0) < time()) {
            http_response_code(410);
            echo json_encode(['status' => 'error', 'mensaje' => 'El formulario expiró. Recarga la página.']);
            exit;
        }
        $authorizedModule = rtpNormalizeModuleId($formContext['modulo'] ?? '');
        if ($authorizedModule === null || !rtpUserCanAccessModule($authorizedModule)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'mensaje' => 'No tienes permiso para autorizar este módulo.']);
            exit;
        }
        if (!in_array($letter, $formContext['letters'] ?? [], true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'mensaje' => 'La letra solicitada no está disponible para esta unidad.']);
            exit;
        }
        if (in_array($letter, $formContext['scheduled_catalog_letters'] ?? [], true)) {
            echo json_encode(['status' => 'success', 'mensaje' => 'El mantenimiento ya está programado.']);
            exit;
        }
        if (!in_array($letter, $formContext['catalog_letters'] ?? [], true)) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'mensaje' => 'Información no disponible para esta letra.']);
            exit;
        }

        $blockedUntil = (int) ($_SESSION['maintenance_admin_blocked_until'] ?? 0);
        if ($blockedUntil > time()) {
            http_response_code(429);
            echo json_encode(['status' => 'error', 'mensaje' => 'Demasiados intentos. Intenta de nuevo más tarde.']);
            exit;
        }

        $password = $_POST['admin_password'] ?? '';
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'mensaje' => 'Escribe la contraseña de una cuenta administrativa activa.']);
            exit;
        }

        try {
            $adminUsername = rtpVerifyAdminPassword($password);
        } catch (PDOException $e) {
            error_log('Error al verificar autorización administrativa: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['status' => 'error', 'mensaje' => 'No se pudo verificar la autorización. Intenta más tarde.']);
            exit;
        } catch (RuntimeException $e) {
            error_log('Error al verificar autorización administrativa: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['status' => 'error', 'mensaje' => 'No se pudo verificar la autorización. Intenta más tarde.']);
            exit;
        }

        if ($adminUsername === null) {
            $attempts = (int) ($_SESSION['maintenance_admin_attempts'] ?? 0) + 1;
            $_SESSION['maintenance_admin_attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['maintenance_admin_blocked_until'] = time() + 300;
                $_SESSION['maintenance_admin_attempts'] = 0;
            }
            http_response_code(403);
            echo json_encode(['status' => 'error', 'mensaje' => 'La contraseña no corresponde a una cuenta administrativa activa.']);
            exit;
        }

        $_SESSION['maintenance_admin_attempts'] = 0;
        $formContext['authorized_letters'][$letter] = $adminUsername;
        $_SESSION['maintenance_order_forms'][$formToken] = $formContext;
        echo json_encode(['status' => 'success', 'mensaje' => 'Letra autorizada para esta orden.']);
        exit;

    case '/guardar-orden':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Método no permitido.');
        }

        $csrfToken = $_POST['csrf_token'] ?? '';
        $formToken = $_POST['form_token'] ?? '';
        if (!is_string($csrfToken)
            || !isset($_SESSION['maintenance_csrf_token'])
            || !hash_equals($_SESSION['maintenance_csrf_token'], $csrfToken)) {
            http_response_code(403);
            exit('La sesión del formulario expiró. Recarga la página.');
        }

        $formContext = is_string($formToken)
            ? ($_SESSION['maintenance_order_forms'][$formToken] ?? null)
            : null;
        if (!is_array($formContext) || ($formContext['expires_at'] ?? 0) < time()) {
            http_response_code(410);
            exit('El formulario expiró. Recarga la página.');
        }

        $modulo = rtpNormalizeModuleId($formContext['modulo'] ?? '');
        if ($modulo === null || !rtpUserCanAccessModule($modulo)) {
            http_response_code(403);
            exit('No tienes permiso para guardar órdenes en ese módulo.');
        }

        $esEdicionOrden = ($formContext['is_edit'] ?? false) === true;
        try {
            $contextoActualUnidad = rtpGetRepairOrderUnitContext(
                (string) $formContext['economico'],
                $modulo,
                $esEdicionOrden
            );
        } catch (PDOException $e) {
            error_log('Error al revalidar la unidad antes de guardar una orden: ' . $e->getMessage());
            http_response_code(503);
            exit('No se pudieron validar los datos actuales de la unidad. Intenta de nuevo más tarde.');
        } catch (RuntimeException $e) {
            error_log('Error al revalidar la unidad antes de guardar una orden: ' . $e->getMessage());
            http_response_code(503);
            exit('No se pudieron validar los datos actuales de la unidad. Intenta de nuevo más tarde.');
        }
        if ($contextoActualUnidad === null
            || $contextoActualUnidad['modelo'] !== $formContext['modelo']) {
            http_response_code(409);
            exit('Los datos de la unidad cambiaron o ya no está disponible. Vuelve a abrir la orden.');
        }

        $fechaAlta = $_POST['fecha_alta'] ?? '';
        $fechaAltaObj = is_string($fechaAlta)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $fechaAlta)
            : false;
        $fechaHoyMexico = (new DateTimeImmutable('today', new DateTimeZone('America/Mexico_City')))->format('Y-m-d');
        if ($fechaAltaObj === false
            || $fechaAltaObj->format('Y-m-d') !== $fechaAlta
            || $fechaAlta < $fechaHoyMexico) {
            http_response_code(400);
            exit('La fecha de alta debe ser hoy o una fecha posterior válida.');
        }

        $selectionIds = $_POST['mantenimiento_selecciones'] ?? [];
        if (!is_array($selectionIds)) {
            http_response_code(400);
            exit('La selección de mantenimiento es inválida.');
        }

        try {
            $selectedParts = rtpResolveMaintenanceSelections(
                (string) $formContext['modelo'],
                $selectionIds,
                (string) $formContext['economico']
            );
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            exit($e->getMessage());
        }

        $kmOdo = normalizarKilometrajePHP($contextoActualUnidad['km_odo']);
        $kmMant = normalizarKilometrajePHP($contextoActualUnidad['km_mant']);
        $kmAcum = calcularKmAcumuladoMantenimientoPHP($kmOdo, $kmMant);
        $datosMantenimientoDisponibles = $kmAcum !== null;
        $semaforoInfo = calcularSemaforoMantenimientoPHP(
            $kmAcum,
            (string) $contextoActualUnidad['modelo'],
            $datosMantenimientoDisponibles,
            $pdo,
            $formContext['economico']
        );
        $letrasProgramadasActuales = $semaforoInfo['disponible'] && $semaforoInfo['metaKm'] !== null
            ? obtenerCombinacionServiciosPHP(
                $semaforoInfo['metaKm'],
                (string) $contextoActualUnidad['modelo'],
                $pdo,
                $formContext['economico']
            )['letras']
            : [];
        $catalogoActual = rtpMaintenanceCatalogForModel(
            (string) $contextoActualUnidad['modelo'],
            (string) $formContext['economico']
        );
        $perfilGspActual = obtenerPerfilMantenimientoPHP(
            (string) $contextoActualUnidad['modelo'],
            $pdo,
            $formContext['economico']
        );
        $mapaCatalogoGspActual = rtpMaintenanceCatalogLetterGspMap(
            $catalogoActual['grupos'],
            $perfilGspActual['servicios'] ?? []
        );
        $letrasCatalogoProgramadasActuales = rtpMaintenanceScheduledCatalogLetters(
            $mapaCatalogoGspActual,
            $letrasProgramadasActuales
        );
        $authorizedBy = [];
        foreach ($selectedParts as $part) {
            $letter = $part['letra'];
            if (in_array($letter, $letrasCatalogoProgramadasActuales, true)) {
                continue;
            }
            $authorizedUsername = $formContext['authorized_letters'][$letter] ?? null;
            if (!is_string($authorizedUsername) || $authorizedUsername === '') {
                http_response_code(403);
                exit('Se requiere autorización administrativa para las letras no programadas.');
            }
            $authorizedBy[$letter] = $authorizedUsername;
        }

        $modelo = (string) $contextoActualUnidad['modelo'];
        $nuevaOrden = [
            'economico' => (string) $contextoActualUnidad['economico'],
            'modulo' => $modulo,
            'modelo' => $modelo,
            'tipo_servicio' => $semaforoInfo['servicioTexto'],
            'color' => $semaforoInfo['color'],
            'fecha_alta' => $fechaAlta,
            'fecha_odo' => (string) $contextoActualUnidad['fecha_odo'],
            'km_odo' => $kmOdo,
            'pv_km_cve' => $contextoActualUnidad['pv_km_cve'],
            'fecha_mant' => (string) $contextoActualUnidad['fecha_mant'],
            'km_mant' => $kmMant,
            'mantenimiento_cve' => $contextoActualUnidad['mantenimiento_cve'],
            'km_acum' => $kmAcum,
            'dias' => (string) $contextoActualUnidad['dias'],
            'registrado_por' => (string) ($_SESSION['username'] ?? ''),
        ];

        $_SESSION['filtro_modulo_ordenes'] = $modulo;
        try {
            rtpEnsureMaintenanceHistoryTable();
            $pdoStaging->beginTransaction();
            if ($esEdicionOrden) {
                $ordenIdentity = $formContext['order_identity'] ?? null;
                if (!is_array($ordenIdentity)) {
                    throw new InvalidArgumentException('No se encontró la identidad de la orden que se desea editar.');
                }
                rtpUpdateRepairOrder($nuevaOrden, $ordenIdentity);
                $ordenGuardada = $ordenIdentity;
            } else {
                $ordenGuardada = rtpSaveRepairOrder($nuevaOrden);
            }
            rtpSaveMaintenanceSelectionHistory(
                $nuevaOrden,
                $selectedParts,
                $letrasProgramadasActuales,
                $authorizedBy,
                $ordenGuardada
            );
            $pdoStaging->commit();
        } catch (DomainException $e) {
            if ($pdoStaging instanceof PDO && $pdoStaging->inTransaction()) {
                $pdoStaging->rollBack();
            }
            http_response_code(409);
            exit($esEdicionOrden
                ? 'La orden ya no está disponible para edición. Actualiza el listado e inténtalo de nuevo.'
                : 'La unidad ya tiene una orden de reparación abierta. Actualiza el listado e inténtalo de nuevo.');
        } catch (PDOException $e) {
            if ($pdoStaging instanceof PDO && $pdoStaging->inTransaction()) {
                $pdoStaging->rollBack();
            }
            error_log('Error al guardar la orden de reparación y su historial: ' . $e->getMessage());
            http_response_code(500);
            exit('No se pudo guardar la orden ni su historial. Intenta de nuevo o contacta al administrador.');
        } catch (RuntimeException $e) {
            if ($pdoStaging instanceof PDO && $pdoStaging->inTransaction()) {
                $pdoStaging->rollBack();
            }
            error_log('Error al guardar la orden de reparación y su historial: ' . $e->getMessage());
            http_response_code(503);
            exit('No se pudo guardar la orden ni su historial. Intenta de nuevo o contacta al administrador.');
        } catch (InvalidArgumentException $e) {
            if ($pdoStaging instanceof PDO && $pdoStaging->inTransaction()) {
                $pdoStaging->rollBack();
            }
            http_response_code(400);
            exit($e->getMessage());
        }

        unset($_SESSION['maintenance_order_forms'][$formToken]);
        $_SESSION['flash_message'] = $esEdicionOrden
            ? '✅ La orden de reparación y su historial se actualizaron correctamente.'
            : '✅ La orden de reparación y su historial se guardaron correctamente.';
        $_SESSION['flash_type'] = 'success';
        header('Location: /ordenes-reparacion');
        exit;

    case '/eliminar-orden':
        if (!isset($_SESSION['rol'])) {
            header('Location: /');
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            exit('Método no permitido.');
        }

        $csrfToken = $_POST['csrf_token'] ?? '';
        if (!is_string($csrfToken)
            || !isset($_SESSION['delete_order_csrf_token'])
            || !is_string($_SESSION['delete_order_csrf_token'])
            || !hash_equals($_SESSION['delete_order_csrf_token'], $csrfToken)) {
            http_response_code(403);
            exit('La sesión expiró. Recarga la página e intenta de nuevo.');
        }

        $ecoAEliminar = $_POST['eco'] ?? '';
        if (!is_string($ecoAEliminar) || !ctype_digit($ecoAEliminar)) {
            http_response_code(400);
            exit('El económico de la orden no es válido.');
        }

        $moduloOrdenPermitida = null;
        foreach (rtpListRepairOrders() as $orden) {
            if ((string) $orden['economico'] === $ecoAEliminar
                && rtpUserCanAccessModule($orden['modulo'] ?? '')) {
                $moduloOrdenPermitida = rtpNormalizeModuleId($orden['modulo']);
                break;
            }
        }
        if ($moduloOrdenPermitida === null) {
            http_response_code(403);
            exit('No tienes permiso para eliminar esta orden.');
        }

        $_SESSION['filtro_modulo_ordenes'] = $moduloOrdenPermitida;
        try {
            rtpDeleteRepairOrder($ecoAEliminar, $moduloOrdenPermitida);
            $_SESSION['flash_message'] = '✅ Orden cancelada. La unidad regresó al Control de Odómetros.';
            $_SESSION['flash_type'] = 'success';
            $odometroUrl = '/odometro?' . http_build_query([
                'modulo' => $moduloOrdenPermitida,
                'orden_eliminada' => $ecoAEliminar,
            ]);
            header('Location: ' . $odometroUrl);
            exit;
        } catch (DomainException $e) {
            $_SESSION['flash_message'] = '⚠️ ' . $e->getMessage();
            $_SESSION['flash_type'] = 'error';
        } catch (PDOException $e) {
            error_log('Error al cancelar una orden de reparación: ' . $e->getMessage());
            $_SESSION['flash_message'] = '⚠️ No fue posible cancelar la orden. Intenta de nuevo.';
            $_SESSION['flash_type'] = 'error';
        } catch (RuntimeException $e) {
            error_log('Error al cancelar una orden de reparación: ' . $e->getMessage());
            $_SESSION['flash_message'] = '⚠️ No fue posible cancelar la orden. Intenta de nuevo.';
            $_SESSION['flash_type'] = 'error';
        }
        header('Location: /ordenes-reparacion');
        exit;

        case '/api/odometro':
        if (!isset($_SESSION['rol'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'mensaje' => 'Sesión no iniciada']);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $odometroController->obtenerDatosOdometro();
        }
        break;

    default:
        http_response_code(404);
        $error_codigo = 404;
        $error_mensaje = 'Vista no encontrada 🔍';
        $error_descripcion = 'El módulo o enlace solicitado no existe en este servidor.';
        
        $content_view = __DIR__ . "/views/error/error_private.php";
        if (isset($_SESSION['rol'])) {
            include __DIR__ . '/views/base.php';
        } else {
            include __DIR__ . '/views/error/error_public.php';
        }
        break;
}