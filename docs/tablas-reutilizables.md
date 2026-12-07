# Tablas reutilizables

Las tablas nuevas pueden compartir estilos, filtros, ordenamiento, paginación, filas fijadas y estado vacío. El componente proporciona las utilidades; cada módulo conserva el renderizado específico de sus filas. El estilo común ajusta las columnas al contenido, mantiene una altura uniforme de 38 px por fila y fija la barra del módulo y los encabezados de tabla.

## Vista PHP

Antes del HTML, carga los estilos comunes y habilita el control de filas fijadas solo si el módulo lo necesita:

```php
$rtpTableEnablePin = true;
include __DIR__ . '/../../components/table/styles.php';
```

La tabla debe usar las clases `excel-table` y `master-table-wrapper`. Coloca los filtros dentro de la tabla y asigna `data-col` a cada filtro de columna. Después del contenedor de la tabla, incluye la paginación y, cuando se active el pin, el control compartido:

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

Si hay filtros aplicados y no quedan filas, llama a `table.renderEmptyState({ icon, title, message })`; el componente coloca el mensaje centrado en el cuerpo de la tabla y oculta la paginación. La tarjeta inicial del módulo (por ejemplo, cuando aún no se ha seleccionado un módulo) sigue siendo responsabilidad de la vista.

Para activar la selección/pin, habilita `$rtpTableEnablePin`, incluye el parcial `comparison_fab.php` y carga `scripts.php` antes del módulo. En cada fila, agrega `table.createPinCell(row)`, aplica la clase `row-pinned-top` cuando `table.isPinned(row)` y llama `table.updatePinnedRowOffsets()` después del render. El callback `onSelectionChange` permite que los controles compartidos refresquen la tabla sin depender de nombres globales específicos del módulo.
