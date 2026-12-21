<?php
// helpers/semaforo_helper.php

function obtenerCatalogoMantenimientoPHP(): array
{
    return [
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
        [
            'id' => 'yutong',
            'alias' => ['zk6990hgq'],
            'requiere' => ['yutong'],
            'manual' => 'yutong_2.pdf',
            'servicios' => ['A' => 15000, 'B' => 30000, 'C' => 45000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 240000, 'H' => 480000],
        ],
        [
            'id' => 'dina',
            'alias' => ['linner 12', 'linner12'],
            'requiere' => ['dina'],
            'manual' => 'Dina.pdf',
            'servicios' => ['A' => 15000, 'B' => 30000, 'C' => 45000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 240000, 'H' => 480000],
        ],
        [
            'id' => 'masa',
            'alias' => ['g12r'],
            'requiere' => ['masa'],
            'manual' => 'MASA.pdf',
            'servicios' => ['A' => 12000, 'B' => 24000, 'C' => 36000, 'D' => 48000, 'E' => 60000, 'F' => 72000, 'G' => 96000, 'H' => 120000, 'I' => 240000, 'J' => 480000],
        ],
        [
            'id' => 'cosmopolitan',
            'alias' => ['cosmopolitan'],
            'requiereUno' => ['ayco', 'mercedes'],
            'manual' => 'Cosmopolitan.pdf',
            'servicios' => ['A' => 10000, 'B' => 20000, 'C' => 30000, 'D' => 60000, 'E' => 90000, 'F' => 120000, 'G' => 240000, 'H' => 480000],
        ],
        [
            'id' => 'mercedes_torino',
            'alias' => ['2002', '2004', '2006', '2009'],
            'requiere' => ['torino'],
            'requiereUno' => ['mercedes', 'benz', 'mb'],
            'manual' => 'MB_TORINO.pdf',
            'servicios' => ['A' => 5000, 'B' => 10000, 'C' => 15000, 'D' => 20000, 'E' => 30000, 'F' => 60000, 'G' => 120000, 'H' => 180000, 'I' => 240000, 'J' => 480000],
        ],
        [
            'id' => 'volvo_torino',
            'alias' => ['2020'],
            'requiere' => ['volvo', 'torino', 'marcopolo'],
            'manual' => 'torino_volvo.pdf',
            'servicios' => ['A' => 5000, 'B' => 15000, 'C' => 20000, 'D' => 30000, 'E' => 45000, 'F' => 60000, 'G' => 120000, 'H' => 240000, 'I' => 480000],
        ],
        [
            'id' => 'procity',
            'alias' => ['procity'],
            'manual' => null,
            'servicios' => [],
        ],
        [
            'id' => 'access',
            'alias' => ['access 2020', 'acces 2020'],
            'requiere' => ['volvo', 'caio'],
            'manual' => 'Acces2020.pdf',
            'servicios' => ['A' => 5000, 'B' => 15000, 'C' => 20000, 'D' => 30000, 'E' => 45000, 'F' => 60000, 'G' => 120000, 'H' => 240000, 'I' => 480000],
        ],
    ];
}

function obtenerPerfilMantenimientoPHP($modelo): ?array
{
    $nombre = strtolower(trim((string) $modelo));
    if ($nombre === '') {
        return null;
    }

    foreach (obtenerCatalogoMantenimientoPHP() as $perfil) {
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

        if ($coincide) {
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

function obtenerCombinacionServiciosPHP($kmAcum, $modelo): array
{
    $perfil = obtenerPerfilMantenimientoPHP($modelo);
    $kilometraje = normalizarKilometrajePHP($kmAcum);
    if ($perfil === null || empty($perfil['servicios']) || $kilometraje === null) {
        return ['letras' => [], 'proximoKm' => null, 'servicioTexto' => 'Datos no disponibles o sin registrar'];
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

function calcularSemaforoMantenimientoPHP($kmAcum, $modelo, bool $datosDisponibles = true): array
{
    $perfil = obtenerPerfilMantenimientoPHP($modelo);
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

    $km = $kilometraje;
    $intervaloBase = min($perfil['servicios']);
    $tolerancia = 500;
    $ultimoHito = (int) floor($km / $intervaloBase) * $intervaloBase;
    $siguienteHito = $ultimoHito + $intervaloBase;

    if ($ultimoHito === 0) {
        $metaKm = $siguienteHito;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo);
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
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo);
        $color = 'amarillo';
        $estado = 'Próximo';
        $prioridad = 2;
    } else {
        $metaKm = $ultimoHito;
        $servInfo = obtenerCombinacionServiciosPHP($metaKm, $modelo);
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
