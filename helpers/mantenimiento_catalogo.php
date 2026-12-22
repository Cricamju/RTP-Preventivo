<?php

require_once __DIR__ . '/semaforo_helper.php';

function rtpMaintenanceSupplementalParts(): array
{
    static $parts = null;
    if ($parts !== null) {
        return $parts;
    }

    $parts = [];
    $path = __DIR__ . '/../static/data/mantenimiento_preventivo.json';
    if (!is_file($path)) {
        return $parts;
    }

    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('No se pudieron leer los campos complementarios del catálogo.');
    }
    $catalog = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    foreach ($catalog as $modelKey => $model) {
        foreach ($model['grupos'] ?? [] as $group) {
            foreach ($group['items'] ?? [] as $item) {
                if (isset($item['folio'], $item['veces'])) {
                    $parts[$modelKey][$group['letra'] . ':' . (string) $item['folio']] = $item['veces'];
                }
            }
        }
    }

    return $parts;
}

function rtpBuildMaintenanceCatalogFromRows(iterable $rows): array
{
    $catalog = [];
    $supplementalParts = rtpMaintenanceSupplementalParts();

    foreach ($rows as $row) {
        $modelKey = strtolower((string) $row['modelo_catalogo']);
        $catalog[$modelKey] ??= [
            'hoja' => (string) $row['modelo_catalogo'],
            'grupos' => [],
        ];
        $intervalId = (string) $row['intervalo_id'];
        $catalog[$modelKey]['grupos'][$intervalId] ??= [
            'letra' => (string) $row['letra_servicio'],
            'kilometraje' => $row['kilometraje'],
            'items' => [],
        ];

        if ($row['folio'] === null) {
            continue;
        }

        $price = is_numeric($row['precio']) ? (float) $row['precio'] : null;
        $quantity = is_numeric($row['cantidad']) ? (float) $row['cantidad'] : null;
        $catalog[$modelKey]['grupos'][$intervalId]['items'][] = [
            'folio' => $row['folio'],
            'descripcion' => $row['descripcion'],
            'cantidad' => $row['cantidad'],
            'veces' => $supplementalParts[$modelKey][
                $row['letra_servicio'] . ':' . (string) $row['folio']
            ] ?? null,
            'costo_promedio' => $price,
            'costo_total' => $price !== null && $quantity !== null ? $price * $quantity : null,
        ];
    }

    foreach ($catalog as &$model) {
        $model['grupos'] = array_values($model['grupos']);
    }
    unset($model);

    return $catalog;
}

function rtpMaintenanceCatalogData(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $path = __DIR__ . '/../static/data/mantenimiento_preventivo.json';
    $supplementalParts = [];
    if (is_file($path)) {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('No se pudieron leer los campos complementarios del catálogo.');
        }
        $supplementalCatalog = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        foreach ($supplementalCatalog as $modelKey => $model) {
            foreach ($model['grupos'] ?? [] as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    if (isset($item['folio'], $item['veces'])) {
                        $supplementalParts[$modelKey][$group['letra'] . ':' . (string) $item['folio']] = $item['veces'];
                    }
                }
            }
        }
    }

    global $pdo;
    if ($pdo instanceof PDO) {
        $statement = $pdo->query("
            SELECT
                i.modelo_catalogo,
                i.intervalo_id,
                CHR(64 + DENSE_RANK() OVER (
                    PARTITION BY i.modelo_catalogo
                    ORDER BY i.kilometraje, i.orden_bloque
                )::integer) AS letra_servicio,
                i.kilometraje,
                d.folio,
                d.descripcion,
                d.cantidad,
                d.precio
            FROM public.cat_intervalo_preventivo i
            LEFT JOIN public.cat_detalle_folio_preventivo d
                ON d.intervalo_id = i.intervalo_id
               AND d.activo = TRUE
            WHERE i.activo = TRUE
            ORDER BY i.modelo_catalogo, i.kilometraje, i.orden_bloque, d.detalle_id
        ");
        return $catalog = rtpBuildMaintenanceCatalogFromRows($statement);
    }

    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('No se pudo leer el catálogo de mantenimiento.');
    }

    $catalog = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($catalog)) {
        throw new RuntimeException('El catálogo de mantenimiento tiene un formato inválido.');
    }

    return $catalog;
}

function rtpMaintenanceModelKey(string $model): ?string
{
    $name = strtolower(trim($model));
    if ($name === '') {
        return null;
    }

    if (str_contains($name, 'cosmopolitan')) {
        return 'cosmopolitan';
    }
    if (str_contains($name, 'procity')) {
        return 'volvo_procity';
    }
    if (str_contains($name, 'access')) {
        return preg_match('/\b2021\b|\b21\b/', $name) === 1
            ? 'volvo_access_21'
            : 'volvo_access_20';
    }
    if (str_contains($name, 'volvo') && str_contains($name, 'torino')) {
        return 'volvo_torino_20';
    }
    if (str_contains($name, 'linner')) {
        return 'linner';
    }
    if (str_contains($name, 'yutong')) {
        return 'yutong';
    }
    if (str_contains($name, 'mercedes') || preg_match('/\bmb\b/', $name) === 1) {
        return 'mercedes_benz';
    }

    return null;
}

function rtpMaintenanceCatalogForModel(string $model, ?string $economico = null): array
{
    $key = rtpMaintenanceModelKey($model);
    $data = null;
    global $pdo;

    if ($key !== null && $pdo instanceof PDO && $economico !== null && ctype_digit($economico)) {
        $statement = $pdo->prepare("
            SELECT
                modelo_catalogo,
                intervalo_id,
                letra_servicio,
                kilometraje,
                folio,
                descripcion,
                cantidad,
                precio
            FROM public.vw_catalogo_preventivo
            WHERE pv_eco = :economico
            ORDER BY intervalo_id, folio
        ");
        $statement->execute([':economico' => (int) $economico]);
        $unitRows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($unitRows) {
            $unitCatalog = rtpBuildMaintenanceCatalogFromRows($unitRows);
            $unitModelKey = strtolower((string) $unitRows[0]['modelo_catalogo']);
            if ($unitModelKey === $key) {
                $data = $unitCatalog[$unitModelKey] ?? null;
            }
        }
    }

    if ($data === null && $key !== null) {
        $data = rtpMaintenanceCatalogData()[$key] ?? null;
    }

    return [
        'clave' => $data !== null ? $key : null,
        'hoja' => $data['hoja'] ?? null,
        'grupos' => $data['grupos'] ?? [],
        'disponible' => $data !== null,
    ];
}

function rtpMaintenanceLettersForModel(string $model, ?string $economico = null): array
{
    $profile = obtenerPerfilMantenimientoPHP($model);
    $profileLetters = $profile !== null ? array_keys($profile['servicios'] ?? []) : [];
    $catalog = rtpMaintenanceCatalogForModel($model, $economico);
    $catalogLetters = array_column($catalog['grupos'], 'letra');
    $letters = array_values(array_unique(array_merge($profileLetters, $catalogLetters)));
    sort($letters, SORT_STRING);

    return $letters;
}

function rtpMaintenanceCatalogLetterGspMap(array $groups, array $gspIntervals): array
{
    $map = [];
    foreach ($groups as $group) {
        $catalogLetter = (string) ($group['letra'] ?? '');
        $catalogKilometers = $group['kilometraje'] ?? null;
        if ($catalogLetter === '' || $catalogKilometers === null) {
            continue;
        }

        $normalizedKilometers = preg_replace('/[^\d,.+-]/u', '', (string) $catalogKilometers);
        $catalogInterval = normalizarKilometrajePHP($normalizedKilometers ?? '');
        if ($catalogInterval === null) {
            continue;
        }

        foreach ($gspIntervals as $gspLetter => $gspInterval) {
            if (is_numeric($gspInterval) && (float) $gspInterval === $catalogInterval) {
                $map[$catalogLetter][] = (string) $gspLetter;
            }
        }
    }

    foreach ($map as &$letters) {
        $letters = array_values(array_unique($letters));
    }
    unset($letters);

    return $map;
}

function rtpMaintenanceScheduledCatalogLetters(array $catalogLetterGspMap, array $scheduledGspLetters): array
{
    $scheduled = [];
    foreach ($catalogLetterGspMap as $catalogLetter => $gspLetters) {
        if (array_intersect($gspLetters, $scheduledGspLetters)) {
            $scheduled[] = (string) $catalogLetter;
        }
    }

    return $scheduled;
}

function rtpResolveMaintenanceSelections(
    string $model,
    array $selectionIds,
    ?string $economico = null
): array
{
    if (count($selectionIds) > 500) {
        throw new InvalidArgumentException('La selección contiene demasiados artículos.');
    }
    foreach ($selectionIds as $selectionId) {
        if (!is_string($selectionId)) {
            throw new InvalidArgumentException('La selección de mantenimiento contiene un artículo inválido.');
        }
    }

    $catalog = rtpMaintenanceCatalogForModel($model, $economico);
    $groups = [];
    foreach ($catalog['grupos'] as $group) {
        $groups[$group['letra']] = $group;
    }

    $resolved = [];
    foreach (array_unique($selectionIds) as $selectionId) {
        if (!is_string($selectionId)
            || preg_match('/^([A-Z]):([0-9]{1,3})$/', $selectionId, $matches) !== 1) {
            throw new InvalidArgumentException('La selección de mantenimiento contiene un artículo inválido.');
        }

        $letter = $matches[1];
        $itemIndex = (int) $matches[2];
        $group = $groups[$letter] ?? null;
        if ($group === null || !isset($group['items'][$itemIndex])) {
            throw new InvalidArgumentException('El artículo seleccionado no pertenece al modelo de la unidad.');
        }

        $item = $group['items'][$itemIndex];
        $resolved[] = [
            'selection_id' => $selectionId,
            'letra' => $letter,
            'kilometraje' => $group['kilometraje'],
            'folio' => $item['folio'],
            'descripcion' => $item['descripcion'],
            'cantidad' => $item['cantidad'],
            'veces' => $item['veces'],
            'costo_promedio' => $item['costo_promedio'],
            'costo_total' => $item['costo_total'],
        ];
    }

    return $resolved;
}
