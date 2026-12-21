<?php
// helpers/semaforo_helper.php

/**
 * Carga y cachea desde PostgreSQL los perfiles por modelo_catalogo
 * y la asignación pv_eco -> modelo_catalogo.
 */
function cargarCatalogoPreventivoDesdeBD(?PDO $pdo): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    if ($pdo === null) {
        return ['perfiles' => [], 'unidades' => []];
    }

    try {
        // 1. Obtener intervalos con kilometraje ordenado por modelo_catalogo (DENSE_RANK = letra A, B, C...)
        $sqlIntervalos = "
            SELECT
                modelo_catalogo,
                intervalo_id,
                CHR(64 + DENSE_RANK() OVER (
                    PARTITION BY modelo_catalogo
                    ORDER BY kilometraje ASC NULLS LAST, orden_bloque ASC
                )::int) AS letra_servicio,
                kilometraje
            FROM public.cat_intervalo_preventivo
            WHERE activo = TRUE
            ORDER BY modelo_catalogo ASC, kilometraje ASC NULLS LAST, orden_bloque ASC
        ";
        $stmtInt = $pdo->query($sqlIntervalos);
        $perfiles = [];

        while ($row = $stmtInt->fetch(PDO::FETCH_ASSOC)) {
            $modelo = $row['modelo_catalogo'];
            if (!isset($perfiles[$modelo])) {
                $perfiles[$modelo] = [
                    'id'        => $modelo,
                    'alias'     => [strtolower($modelo)],
                    'manual'    => null,
                    'servicios' => [],
                ];
            }

            if ($row['kilometraje'] !== null) {
                $perfiles[$modelo]['servicios'][$row['letra_servicio']] = (int) $row['kilometraje'];
            }
        }

        // 2. Obtener mapa pv_eco -> modelo_catalogo
        $sqlUnidades = "SELECT pv_eco, modelo_catalogo FROM public.cat_unidad_preventivo";
        $stmtUni = $pdo->query($sqlUnidades);
        $unidades = [];

        while ($row = $stmtUni->fetch(PDO::FETCH_ASSOC)) {
            $unidades[(int) $row['pv_eco']] = $row['modelo_catalogo'];
        }

        $cache = [
            'perfiles' => $perfiles,
            'unidades' => $unidades,
        ];
    } catch (Throwable $e) {
        error_log('Error al cargar catálogo preventivo desde BD: ' . $e->getMessage());
        $cache = ['perfiles' => [], 'unidades' => []];
    }

    return $cache;
}

function obtenerCatalogoLegacyPHP(): array
{
    return [
        [
            'id' => 'biarticulado',
            'alias' => ['biarticulado'],
            'manual' => 'biarticulado.pdf',
            'servicios' => ['A' => 5000, 'B' => 10000, 'C' => 20000, 'D' => 30000, 'E' => 60000, 'F' => 90000, 'G' => 120000, 'H' => 180000, 'I' => 240000, 'J' => 480000],
        ],
        [
            'id' => 'articulado',
            'alias' => ['articulado'],
            'manual' => 'articulado.pdf',
            'servicios' => ['A' => 15000, 'B' => 30000, 'C' => 45000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 180000, 'H' => 240000, 'I' => 480000],
        ],
        [
            'id' => 'masa',
            'alias' => ['masa'],
            'manual' => 'MASA.pdf',
            'servicios' => ['A' => 12000, 'B' => 24000, 'C' => 36000, 'D' => 48000, 'E' => 60000, 'F' => 72000, 'G' => 96000, 'H' => 120000, 'I' => 240000, 'J' => 480000],
        ],
    ];
}

function obtenerCatalogoMantenimientoPHP(?PDO $pdo = null): array
{
    $bd = cargarCatalogoPreventivoDesdeBD($pdo);
    $catalogoBD = array_values($bd['perfiles']);

    if (!empty($catalogoBD)) {
        return array_merge($catalogoBD, obtenerCatalogoLegacyPHP());
    }

    return obtenerCatalogoLegacyPHP();
}

function obtenerPerfilMantenimientoPHP($modelo, ?PDO $pdo = null, $pvEco = null): ?array
{
    $bd = cargarCatalogoPreventivoDesdeBD($pdo);

    // 1. Búsqueda exacta por No. Económico (pv_eco) en catálogo de PostgreSQL
    if ($pvEco !== null && is_numeric($pvEco)) {
        $ecoInt = (int) $pvEco;
        if (isset($bd['unidades'][$ecoInt])) {
            $claveModelo = $bd['unidades'][$ecoInt];
            if (isset($bd['perfiles'][$claveModelo]) && !empty($bd['perfiles'][$claveModelo]['servicios'])) {
                return $bd['perfiles'][$claveModelo];
            }
        }
    }

    // 2. Respaldo por texto del modelo para unidades fuera de los 8 perfiles del Excel
    $nombre = strtolower(trim((string) $modelo));
    if ($nombre === '') {
        return null;
    }

    foreach (obtenerCatalogoMantenimientoPHP($pdo) as $perfil) {
        $coincide = false;
        foreach ($perfil['alias'] as $alias) {
            if (strpos($nombre, $alias) !== false) {
                $coincide = true;
                break;
            }
        }

        if (!$coincide) {
            continue;
        }

        foreach ($perfil['requiere'] ?? [] as $requisito) {
            if (strpos($nombre, $requisito) === false) {
                $coincide = false;
                break;
            }
        }

        if ($coincide && !empty($perfil['requiereUno'])) {
            $coincide = false;
            foreach ($perfil['requiereUno'] as $requisito) {
                if (strpos($nombre, $requisito) !== false) {
                    $coincide = true;
                    break;
                }
            }
        }

        foreach ($perfil['excluye'] ?? [] as $exclusion) {
            if (strpos($nombre, $exclusion) !== false) {
                $coincide = false;
                break;
            }
        }

        if ($coincide && !empty($perfil['servicios'])) {
            return $perfil;
        }
    }

    return null;
}

function normalizarKilometrajePHP($kilometraje): ?float
{
    if (is_numeric($kilometraje)) {
        return (float) $kilometraje;
    }

    if (!is_string($kilometraje)) {
        return null;
    }

    $valor = trim($kilometraje);
    if (!preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $valor)) {
        return null;
    }

    return (float) str_replace(',', '', $valor);
}

function obtenerCombinacionServiciosPHP($kmAcum, $modelo, ?PDO $pdo = null, $pvEco = null): array
{
    $perfil = obtenerPerfilMantenimientoPHP($modelo, $pdo, $pvEco);
    $kilometraje = normalizarKilometrajePHP($kmAcum);
    if ($perfil === null || $kilometraje === null) {
        return ['letras' => [], 'proximoKm' => null, 'servicioTexto' => 'No disponible'];
    }

    $km = max(0, (int) round($kilometraje));
    $letras = [];
    foreach ($perfil['servicios'] as $letra => $intervalo) {
        if ($km > 0 && $km % $intervalo === 0) {
            $letras[] = $letra;
        }
    }

    return [
        'letras' => $letras,
        'proximoKm' => $km,
        'servicioTexto' => implode(' + ', $letras),
    ];
}

function calcularSemaforoMantenimientoPHP($kmAcum, $modelo, bool $datosDisponibles = true, ?PDO $pdo = null, $pvEco = null): array
{
    $perfil = obtenerPerfilMantenimientoPHP($modelo, $pdo, $pvEco);
    $kilometraje = normalizarKilometrajePHP($kmAcum);
    if ($perfil === null || !$datosDisponibles || $kilometraje === null || $kilometraje < 0 || empty($perfil['servicios'])) {
        return [
            'disponible' => false,
            'color' => 'gris',
            'texto' => 'No disponible',
            'servicioTexto' => 'No disponible',
            'metaKm' => null,
            'numLetras' => 0,
            'prioridad' => 99,
        ];
    }

    $km = $kilometraje;
    $intervaloBase = min($perfil['servicios']);
    $ultimoHito = (int) floor($km / $intervaloBase) * $intervaloBase;
    $tolerancia = 500;

    if ($ultimoHito > 0) {
        $metaKm = $ultimoHito;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo, $pdo, $pvEco);
        $distanciaDesdeHito = $km - $metaKm;

        if ($distanciaDesdeHito <= $tolerancia) {
            $color = 'amarillo';
            $estado = 'Próximo';
            $prioridad = 2;
        } else {
            $color = 'rojo';
            $estado = 'Vencido';
            $prioridad = 1;
        }
    } else {
        $metaKm = $intervaloBase;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo, $pdo, $pvEco);
        if ($metaKm - $km <= 1000) {
            $color = 'amarillo';
            $estado = 'Próximo';
            $prioridad = 2;
        } else {
            $color = 'verde';
            $estado = 'Seguro';
            $prioridad = 3;
        }
    }

    $servicioTexto = $servInfo['servicioTexto'];
    return [
        'disponible' => true,
        'color' => $color,
        'texto' => "$estado ($servicioTexto)",
        'servicioTexto' => $servicioTexto,
        'metaKm' => $metaKm,
        'numLetras' => count($servInfo['letras']),
        'prioridad' => $prioridad,
    ];
}