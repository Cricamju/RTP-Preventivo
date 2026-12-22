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
                    'alias'     => [strtolower((string) $modelo)],
                    'manual'    => null,
                    'servicios' => [],
                ];
            }

            if ($row['kilometraje'] !== null) {
                $perfiles[$modelo]['servicios'][$row['letra_servicio']] = (int) $row['kilometraje'];
            }
        }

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
    // Los perfiles se comparan en orden; el perfil específico debe preceder a alias más generales.
    return [
        // Volvo: biarticulado va antes de articulado porque ambos nombres comparten "articulado".
        [
            'id' => 'biarticulado',
            'alias' => ['biarticulado'],
            'requiere' => ['volvo'],
            'manual' => 'biarticulado.pdf',
            'servicios' => ['A' => 5000, 'B' => 10000, 'C' => 20000, 'D' => 30000, 'E' => 60000, 'F' => 90000, 'G' => 120000, 'H' => 180000, 'I' => 240000, 'J' => 480000],
        ],
        [
            'id' => 'articulado',
            'alias' => ['articulado'],
            'requiere' => ['volvo'],
            'manual' => 'articulado.pdf',
            'servicios' => ['A' => 15000, 'B' => 30000, 'C' => 45000, 'D' => 60000, 'E' => 120000, 'F' => 180000, 'G' => 240000, 'H' => 480000],
        ],
        // Yutong ZK6990HGQ 2023; no se extiende a los modelos eléctricos.
        [
            'id' => 'yutong',
            'alias' => ['zk6990hgq'],
            'requiere' => ['yutong'],
            'manual' => 'yutong_2.pdf',
            'servicios' => ['A' => 15000, 'B' => 30000, 'C' => 45000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 240000, 'H' => 480000],
        ],
        // Dina Linner 12.
        [
            'id' => 'dina',
            'alias' => ['linner 12', 'linner12'],
            'requiere' => ['dina'],
            'manual' => 'Dina.pdf',
            'servicios' => ['A' => 15000, 'B' => 30000, 'C' => 45000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 240000, 'H' => 480000],
        ],
        // MASA G12R únicamente; otros modelos MASA no heredan estos intervalos.
        [
            'id' => 'masa',
            'alias' => ['g12r'],
            'requiere' => ['masa'],
            'manual' => 'MASA.pdf',
            'servicios' => ['A' => 12000, 'B' => 24000, 'C' => 36000, 'D' => 48000, 'E' => 60000, 'F' => 72000, 'G' => 96000, 'H' => 120000, 'I' => 240000, 'J' => 480000],
        ],
        // Ayco Mercedes-Benz Cosmopolitan.
        [
            'id' => 'cosmopolitan',
            'alias' => ['cosmopolitan'],
            'requiereUno' => ['ayco', 'mercedes'],
            'manual' => 'Cosmopolitan.pdf',
            'servicios' => ['A' => 10000, 'B' => 20000, 'C' => 30000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 240000, 'H' => 480000],
        ],
        // Mercedes-Benz Torino; solo estos años usan MB_TORINO.pdf.
        [
            'id' => 'mercedes_torino',
            'alias' => ['2002', '2004', '2006', '2009'],
            'requiere' => ['torino'],
            'requiereUno' => ['mercedes', 'benz', 'mb'],
            'manual' => 'MB_TORINO.pdf',
            'servicios' => ['A' => 5000, 'B' => 10000, 'C' => 15000, 'D' => 20000, 'E' => 30000, 'F' => 60000, 'G' => 120000, 'H' => 180000, 'I' => 240000, 'J' => 480000],
        ],
        // Volvo Torino Marcopolo 2020; distinto del Mercedes-Benz Torino anterior.
        [
            'id' => 'volvo_torino',
            'alias' => ['2020'],
            'requiere' => ['volvo', 'torino', 'marcopolo'],
            'manual' => 'torino_volvo.pdf',
            'servicios' => ['A' => 5000, 'B' => 15000, 'C' => 20000, 'D' => 30000, 'E' => 45000, 'F' => 60000, 'G' => 120000, 'H' => 240000, 'I' => 480000],
        ],
        // Volvo Procity.
        [
            'id' => 'procity',
            'alias' => ['procity'],
            'requiere' => ['volvo'],
            'manual' => 'procity2016.pdf',
            'servicios' => ['A' => 5000, 'B' => 15000, 'C' => 20000, 'D' => 30000, 'E' => 45000, 'F' => 60000, 'G' => 120000, 'H' => 240000, 'I' => 480000],
        ],
        // Volvo Caio Access 2020.
        [
            'id' => 'access',
            'alias' => ['access 2020', 'acces 2020'],
            'requiereUno' => ['volvo', 'caio'],
            'manual' => 'Acces2020.pdf',
            'servicios' => ['A' => 5000, 'B' => 15000, 'C' => 20000, 'D' => 30000, 'E' => 45000, 'F' => 60000, 'G' => 120000, 'H' => 240000, 'I' => 480000],
        ],
    ];
}

function obtenerCatalogoMantenimientoPHP(?PDO $pdo = null): array
{
    // The preventive-parts catalog is separate; only PDF-backed profiles define GSP intervals.
    return obtenerCatalogoLegacyPHP();
}

function obtenerPerfilLegacyPorModeloPHP($modelo): ?array
{
    $nombre = strtolower(trim((string) $modelo));
    if ($nombre === '') {
        return null;
    }

    // Selección: coincide un alias, se exigen todos los términos de "requiere",
    // al menos uno de "requiereUno" cuando exista, y ninguno de "excluye".
    foreach (obtenerCatalogoLegacyPHP() as $perfil) {
        $coincide = false;
        foreach ($perfil['alias'] ?? [] as $alias) {
            if ($alias !== '' && strpos($nombre, $alias) !== false) {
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

        if ($coincide) {
            return $perfil;
        }
    }

    return null;
}

function obtenerPerfilMantenimientoPHP($modelo, ?PDO $pdo = null, $pvEco = null): ?array
{
    return obtenerPerfilLegacyPorModeloPHP($modelo);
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

function calcularKmAcumuladoMantenimientoPHP($kmActual, $kmUltimoMantenimiento): ?float
{
    $kmActual = normalizarKilometrajePHP($kmActual);
    $kmUltimoMantenimiento = normalizarKilometrajePHP($kmUltimoMantenimiento);

    if ($kmActual === null || $kmActual < 0) {
        return null;
    }

    if ($kmUltimoMantenimiento === null) {
        // Sin historial previo, el odómetro actual se usa como acumulado estimado.
        return round($kmActual, 2);
    }

    if ($kmUltimoMantenimiento < 0 || $kmActual < $kmUltimoMantenimiento) {
        return null;
    }

    return round($kmActual - $kmUltimoMantenimiento, 2);
}

function obtenerCombinacionServiciosPHP($kmAcum, $modelo, ?PDO $pdo = null, $pvEco = null): array
{
    $perfil = obtenerPerfilMantenimientoPHP($modelo, $pdo, $pvEco);
    $kilometraje = normalizarKilometrajePHP($kmAcum);
    if ($perfil === null || empty($perfil['servicios']) || $kilometraje === null) {
        return ['letras' => [], 'proximoKm' => null, 'servicioTexto' => 'Datos no disponibles o sin registrar'];
    }

    // Las letras se calculan sobre el hito entero elegido, no sobre la lectura decimal del odómetro.
    $km = max(0, (int) round($kilometraje));
    $letras = [];
    foreach ($perfil['servicios'] as $letra => $intervalo) {
        if ($intervalo > 0 && $km > 0 && $km % $intervalo === 0) {
            $letras[] = $letra;
        }
    }

    $texto = !empty($letras) ? implode(' + ', $letras) : 'Preventivo';

    return [
        'letras' => $letras,
        'proximoKm' => $km,
        'servicioTexto' => $texto,
    ];
}

function calcularSemaforoMantenimientoPHP($kmAcum, $modelo, bool $datosDisponibles = true, ?PDO $pdo = null, $pvEco = null): array
{
    $perfil = obtenerPerfilMantenimientoPHP($modelo, $pdo, $pvEco);
    $kilometraje = normalizarKilometrajePHP($kmAcum);
    if ($perfil === null || empty($perfil['servicios']) || !$datosDisponibles || $kilometraje === null || $kilometraje < 0) {
        return [
            'disponible' => false,
            'color' => 'gris',
            'texto' => 'Datos no disponibles o sin registrar',
            'servicioTexto' => 'Datos no disponibles o sin registrar',
            'metaKm' => null,
            'numLetras' => 0,
            'prioridad' => 99,
        ];
    }

    // Conserva los decimales para medir la distancia real a los hitos y aplicar la tolerancia.
    $km = $kilometraje;
    $intervaloBase = min($perfil['servicios']);
    $tolerancia = 500;
    $ultimoHito = (int) floor($km / $intervaloBase) * $intervaloBase;
    $siguienteHito = $ultimoHito + $intervaloBase;

    // Se evalúa el siguiente hito si está a 500 km o menos; si no, se revisa el último.
    if ($ultimoHito === 0) {
        $metaKm = $siguienteHito;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo, $pdo, $pvEco);
        if ($metaKm - $km <= $tolerancia) {
            $color = 'amarillo';
            $estado = 'Próximo';
            $prioridad = 2;
        } else {
            $color = 'verde';
            $estado = 'Seguro';
            $prioridad = 3;
        }
    } elseif ($siguienteHito - $km <= $tolerancia) {
        $metaKm = $siguienteHito;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo, $pdo, $pvEco);
        $color = 'amarillo';
        $estado = 'Próximo';
        $prioridad = 2;
    } else {
        $metaKm = $ultimoHito;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo, $pdo, $pvEco);
        if ($km - $metaKm <= $tolerancia) {
            $color = 'amarillo';
            $estado = 'Próximo';
            $prioridad = 2;
        } else {
            $color = 'rojo';
            $estado = 'Vencido';
            $prioridad = 1;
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