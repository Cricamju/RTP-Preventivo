# Tablas reutilizables

Las tablas nuevas pueden compartir estilos, filtros, ordenamiento, paginación, filas fijadas y estado vacío. El componente proporciona las utilidades; cada módulo conserva el renderizado específico de sus filas. Las tablas con la clase `rtp-standard-table-columns` reservan 42 px para pin, 42 px para número y 88 px para servicio. El resto de columnas usa el ancho intrínseco de su contenido, sin porcentajes fijos. En pantallas táctiles mantienen el desplazamiento horizontal y fijan las columnas de pin y Económico, con fondos opacos para evitar que el contenido desplazado se transparente debajo. En Órdenes, donde no hay columna Pin, se fija Económico al borde izquierdo. La numeración no queda anclada y se recalcula a partir del conjunto filtrado. El estilo común mantiene una altura uniforme de 38 px por fila en escritorio y fija la barra del módulo y los encabezados.

## Vista PHP

Antes del HTML, carga los estilos comunes y habilita el control de filas fijadas solo si el módulo lo necesita:

```php
$rtpTableEnablePin = true;
include __DIR__ . '/../../components/table/styles.php';
```

La tabla debe usar las clases `excel-table` y `master-table-wrapper`. Coloca los filtros dentro de la tabla y asigna `data-col` a cada filtro de columna. Dentro de la tarjeta, después del contenedor desplazable de la tabla, incluye la paginación y, cuando se active el pin, el control compartido:

```php
include __DIR__ . '/../../components/table/pagination.php';
include __DIR__ . '/../../components/table/comparison_fab.php';
```

Al final de la vista, carga los scripts comunes antes del JavaScript del módulo:

```php
include __DIR__ . '/../../components/table/scripts.php';
```

Los IDs de paginación se pueden personalizar con `$rtpPaginationWrapperId` y `$rtpPaginationControlsId`; configura la factoría con esos mismos IDs.

## JavaScript del módulo

Inicializa `createRtpDataTable()` después de que exista el HTML. Los filtros de búsqueda y columna se leen y conectan automáticamente; `onFilterChange` ejecuta el render del módulo. Este ejemplo incluye la configuración de pin:

```js
const table = createRtpDataTable({
    tableId: 'mi-tabla',
    bodyId: 'mi-tabla-body',
    wrapperId: 'mi-tabla-wrapper',
    paginationWrapperId: 'pagination-wrapper-container',
    paginationContainerId: 'pagination-controls',
    rowsPerPage: 50,
    searchInputId: 'mi-busqueda',
    defaultSortColumn: 'economico',
    getRowId: row => row.id,
    onFilterChange: () => renderTable(),
    onSortChange: (column, direction) => {
        filteredRows = table.sortRows(filteredRows, column, direction);
        renderTable();
    },
    onSelectionChange: () => renderTable()
});
```

El módulo obtiene los filtros con `table.readFilters()` y filtra sus datos con `table.filterRows(rows, { query, columnFilters, predicate })`. Los campos `.column-filter` con `data-col` se conectan automáticamente; `columnFilterSelector` permite reemplazar ese selector y `false` lo desactiva. `filterInputSelector` conecta otros campos de búsqueda externos a la tabla. `table.createServiceCell(servicio)` crea la celda con el logo RTP o Metrobús. Para ordenar, marca los encabezados con `data-sort-col` y configura `onSortChange`; `defaultSortColumn` establece el orden inicial. Para paginar, usa `table.getPage(filteredRows, selectedRowIds, currentPage)` (o `new Set()` si no habilita pin), renderiza `page.rows` con su propio marcado y llama `table.renderPagination(page.unpinnedRows.length, page.currentPage, onPageChange)`. Las filas fijadas se mantienen arriba y no cuentan dentro del límite de filas por página.

## Estado de mantenimiento

La lógica de servidor y los perfiles por modelo están en `helpers/semaforo_helper.php`. Para JavaScript, `scripts.php` carga `static/js/components/maintenance-status.js`, que expone `RtpMaintenanceStatus.getProfile(model, catalog)`, `RtpMaintenanceStatus.calculate(kmAcumulado, perfil, datosDisponibles)` y `RtpMaintenanceStatus.createCell(estado)`. La celda compartida aplica el badge de color y muestra «Datos no disponibles o sin registrar» cuando faltan datos o no hay un perfil GSP verificable. Los perfiles los entrega `/api/odometro`; otros módulos deben usar el mismo catálogo, no volver a definir intervalos.

Los GSP legibles especifican una tolerancia de ±500 km. El semáforo usa verde antes de entrar a esa ventana, amarillo dentro de 500 km antes o después del hito, y rojo cuando se excede por más de 500 km el último hito. Los intervalos están contrastados con los encabezados «TIPO DE SERVICIO» de los PDF con texto extraíble. Los perfiles de Dina, MASA, Yutong, Access, Torino y Procity requieren rasgos específicos del modelo indicado en el GSP; no se asigna un intervalo solo porque la marca coincida. El perfil Volvo Procity se incorporó al actualizarse `procity2016.pdf`.

La explicación completa del cálculo, la correspondencia con cada GSP y ejemplos por modelo está en `docs/semaforo-mantenimiento.md`.

Si hay filtros aplicados y no quedan filas, llama a `table.renderEmptyState({ icon, title, message })`; el componente coloca el mensaje centrado en el cuerpo de la tabla y oculta la paginación. La tarjeta inicial del módulo (por ejemplo, cuando aún no se ha seleccionado un módulo) sigue siendo responsabilidad de la vista.

En Odómetro, la tarjeta de estado distingue entre «Seleccione un módulo», una consulta sin resultados y una conexión operativa no disponible. El API marca explícitamente los errores de conexión para que la vista no los confunda con una búsqueda sin coincidencias.

Para activar la selección/pin, habilita `$rtpTableEnablePin`, incluye el parcial `comparison_fab.php` y carga `scripts.php` antes del módulo. En cada fila, agrega `table.createPinCell(row)`, aplica la clase `row-pinned-top` cuando `table.isPinned(row)` y llama `table.updatePinnedRowOffsets()` después del render. El callback `onSelectionChange` permite que los controles compartidos refresquen la tabla sin depender de nombres globales específicos del módulo.

## Catálogo de refacciones en órdenes

La vista de generación usa `static/data/mantenimiento_preventivo.json`, convertido de las pestañas de modelos del archivo de costos. Cada bloque separado por filas vacías se asigna a una letra en orden; los valores vacíos o errores de fórmula se presentan como información no disponible. Los modelos sin pestaña no usan datos sustitutos.

La letra del bloque del catálogo no se considera equivalente a la letra GSP solo por compartir nombre: se compara su kilometraje de intervalo exacto con los intervalos del perfil GSP. Así, si el catálogo A es 10,000 km y el GSP B es 10,000 km, el grupo A del catálogo corresponde al intervalo GSP B. Si no existe un intervalo exacto, ese grupo no se marca como programado y no se asigna automáticamente; se requiere autorización administrativa para elegirlo. Los intervalos que coinciden con varias letras GSP en un mismo hito siguen la combinación que determina el semáforo.

La selección se valida contra ese catálogo y la correspondencia de intervalos en el servidor. Las letras no programadas requieren la contraseña de cualquier cuenta administrativa activa y la autorización queda limitada a esa orden y sesión. Al guardar, se inserta la orden oficial con estado activo en `public.mantenimiento_orden_reparacion` y se registra su instantánea en `public.mantenimiento_orden_reparacion_historial`, dentro de una misma transacción. El historial queda vinculado por la llave `(srv, orden_reparacion_cve)`; si falla cualquiera de las escrituras, se revierten ambas. La tabla de historial, su llave foránea y sus índices se preparan en el primer guardado.
