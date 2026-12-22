# Cómo se relacionan las letras GSP y el catálogo Mercedes

## La idea en una frase

Hay dos listas de servicios y cada una tiene sus propias letras:

- **El GSP** indica qué letras de mantenimiento corresponden al kilometraje acumulado.
- **El catálogo de refacciones** organiza sus artículos en grupos. En la hoja `MERCEDES BENZ`, cada grupo nuevo después de una separación del Excel avanza una letra: A, B, C y así sucesivamente.

Por eso, una A del GSP no significa automáticamente que se seleccione la A del catálogo. El sistema cruza ambas listas por el kilometraje exacto, no por el nombre de la letra.

## Letras y kilómetros de la hoja Mercedes

La hoja `MERCEDES BENZ` del archivo [`COSTO_MERCEDES.xlsx`](../assets/catalog/COSTO_MERCEDES.xlsx) contiene estos grupos:

| Grupo del catálogo | Kilometraje | Primera pieza de ejemplo |
|---|---:|---|
| A | 10,000 km | Folio 2014501 |
| B | 15,000 km | Folio 2013901 |
| C | 20,000 km | Folio 2114001 |
| D | 30,000 km | Folio 2110101 |
| E | 60,000 km | Folio 2753401 |
| F | 120,000 km | Folio 2020601 |
| G | 180,000 km | Folio 2610701 |
| H | 480,000 km | Ajuste de motor completo |

Cada salto de grupo se refleja como una nueva letra del catálogo. La letra que se muestra no se obtiene contando las letras del PDF GSP.

## Cruce con el GSP Mercedes Torino

Para los Mercedes Torino cubiertos por el perfil GSP de los modelos 2002, 2004, 2006 y 2009, los intervalos pertinentes son:

| Letra GSP | Intervalo GSP |
|---|---:|
| A | 5,000 km |
| B | 10,000 km |
| C | 15,000 km |
| D | 20,000 km |
| E | 30,000 km |
| F | 60,000 km |
| G | 120,000 km |
| H | 180,000 km |
| I | 240,000 km |
| J | 480,000 km |

Al comparar los kilómetros exactos, el resultado es:

| Grupo del catálogo | Su kilometraje | Letra GSP equivalente |
|---|---:|---|
| A | 10,000 km | B |
| B | 15,000 km | C |
| C | 20,000 km | D |
| D | 30,000 km | E |
| E | 60,000 km | F |
| F | 120,000 km | G |
| G | 180,000 km | H |
| H | 480,000 km | J |

El GSP A de 5,000 km y el GSP I de 240,000 km no tienen un grupo del catálogo con el mismo kilometraje. No se asigna un grupo cercano en su lugar.

## Ejemplo 1: por qué un GSP A + B no es catálogo A + B

Supongamos que el kilometraje acumulado es **9,500 km**. El mantenimiento está a 500 km del hito de 10,000 km, así que entra en la tolerancia de ±500 km.

En el hito de 10,000 km:

1. El GSP A corresponde cada 5,000 km: `10,000 ÷ 5,000 = 2`. Sí toca A.
2. El GSP B corresponde cada 10,000 km: `10,000 ÷ 10,000 = 1`. Sí toca B.
3. El GSP, por lo tanto, indica **A + B**.
4. El catálogo A corresponde a 10,000 km. Ese intervalo coincide con el **GSP B**, no con el GSP A.
5. Resultado: **el grupo A del catálogo queda programado**. No se programa un grupo aparte para el GSP A de 5,000 km porque el Excel no tiene un grupo de refacciones de 5,000 km.

En otras palabras, **GSP A + B** puede dar como grupo correspondiente **catálogo A**. No hay contradicción: las letras pertenecen a listas distintas.

## Ejemplo 2: por qué el GSP A + C habilita catálogo B

Supongamos un kilometraje acumulado de **14,500 km**. Está a 500 km del hito de 15,000 km.

En 15,000 km:

1. `15,000 ÷ 5,000 = 3`: toca GSP A.
2. `15,000 ÷ 15,000 = 1`: toca GSP C.
3. El GSP indica **A + C**.
4. El grupo B del catálogo está en 15,000 km y coincide con GSP C.
5. Resultado: **catálogo B** es el grupo programado. El grupo A del catálogo está en 10,000 km, que coincide con GSP B, no con las letras A o C de este hito.

## Qué significa “Programado” en la pantalla

Una letra del catálogo que aparece como **Programado** está habilitada porque su kilometraje coincide exactamente con una letra GSP que toca. Las letras programadas se muestran primero; las demás piezas requieren autorización administrativa.

“Programado” no marca automáticamente todas las casillas de las piezas. El usuario puede elegir las piezas necesarias, o usar **Marcar asignados** para seleccionar todas las disponibles de los grupos programados. **Desmarcar todas** limpia la selección.

## Cómo interpretar un grupo sin asignación automática

Si un GSP muestra una letra y no aparece un grupo correspondiente, revisa estos puntos:

1. **¿Coincide el modelo con el GSP esperado?** No se deben reutilizar intervalos de otro modelo solo porque comparten marca.
2. **¿Existe ese kilometraje en el catálogo?** En esta hoja no hay grupo a 5,000 ni a 240,000 km.
3. **¿Se está comparando kilometraje y no letra?** El sistema no empareja GSP A con catálogo A por el nombre.
4. **¿El catálogo está disponible para esa unidad?** Sin catálogo cargado no se pueden habilitar grupos por kilometraje.
5. **¿El hito está dentro de la tolerancia?** El semáforo usa ±500 km para determinar si el hito próximo o anterior es el que corresponde.

Si hace falta una letra no programada, la pantalla solicita autorización administrativa. Esa autorización permite seleccionar ese grupo para la orden; no cambia el GSP ni la correspondencia por kilometraje.

## Resumen para explicarlo rápidamente

> El GSP calcula las letras por el kilometraje acumulado. El Excel calcula sus propias letras al separar los grupos de refacciones. Para unirlos, se comparan los kilómetros. En el Torino Mercedes, el GSP A + B a los 10,000 km corresponde al grupo A del catálogo, porque ese grupo está a 10,000 km y coincide con el GSP B. Las letras no tienen que llamarse igual.

La lógica de intervalos GSP está en `helpers/semaforo_helper.php`; el cruce de intervalos y las letras del catálogo se construye en `helpers/mantenimiento_catalogo.php`.

## Caso concreto: económico 1333, Mercedes-Benz Torino 2006

En la captura de Generación de Orden se ve:

| Dato | Valor |
|---|---|
| Económico | 1333 |
| Modelo | Mercedes-Benz Torino 2006 |
| Lectura del odómetro | 692,225.2 km |
| Mantenimiento previo | No registrado; la vista indica que el acumulado se estima con el odómetro actual |
| Servicio sugerido (GSP) | **A + B + C + E**, en rojo |
| Refacciones asignadas (catálogo) | **A + B + D** |

### 1. De dónde sale el acumulado decimal

Normalmente el acumulado se calcula así:

`kilómetros acumulados = odómetro actual - odómetro del último mantenimiento`

En este caso no hay mantenimiento previo registrado. Por eso se toma el odómetro completo como estimación:

`K = 692,225.2 - 0 = 692,225.2 km`

El `.2` es parte de la lectura real y se conserva para medir la distancia a los hitos. El sistema no convierte ese decimal en otra letra: primero elige un hito de mantenimiento entero y calcula las letras sobre ese hito.

### 2. Por qué el semáforo elige el hito de 690,000 km

El perfil identificado es el de Mercedes-Benz Torino, respaldado por [`MB_TORINO.pdf`](../assets/pdfs_gsp/MB_TORINO.pdf). Su intervalo más corto es el GSP A, cada 5,000 km; ese intervalo sirve como base para ubicar los hitos consecutivos:

| Operación | Resultado |
|---|---:|
| Hito anterior: `floor(692,225.2 ÷ 5,000) × 5,000` | 690,000 km |
| Hito siguiente: `690,000 + 5,000` | 695,000 km |
| Distancia desde el hito anterior: `692,225.2 - 690,000` | 2,225.2 km |
| Distancia al hito siguiente: `695,000 - 692,225.2` | 2,774.8 km |

La tolerancia es ±500 km. La unidad ya pasó el hito anterior por 2,225.2 km y todavía está a 2,774.8 km del siguiente: ambas distancias superan 500 km. Por eso el estado es **rojo / vencido** y el código evalúa el hito anterior, **690,000 km**. Si estuviera a 500 km o menos de cualquiera de esos hitos, el color sería amarillo.

### 3. Cómo salen las letras GSP A + B + C + E

Para obtener las letras, el código toma el hito elegido, 690,000 km, y revisa cada intervalo del perfil. Una letra se incluye cuando la división da un número entero, es decir, cuando el residuo es cero.

| Letra GSP | Intervalo del perfil | Operación en el hito de 690,000 km | ¿Se incluye? |
|---|---:|---:|---|
| A | 5,000 km | `690,000 ÷ 5,000 = 138` | Sí |
| B | 10,000 km | `690,000 ÷ 10,000 = 69` | Sí |
| C | 15,000 km | `690,000 ÷ 15,000 = 46` | Sí |
| D | 20,000 km | `690,000 ÷ 20,000 = 34.5` | No; no es entero |
| E | 30,000 km | `690,000 ÷ 30,000 = 23` | Sí |
| F | 60,000 km | `690,000 ÷ 60,000 = 11.5` | No; no es entero |
| G | 120,000 km | `690,000 ÷ 120,000 = 5.75` | No; no es entero |
| H | 180,000 km | `690,000 ÷ 180,000 ≈ 3.8333` | No; no es entero |
| I | 240,000 km | `690,000 ÷ 240,000 = 2.875` | No; no es entero |
| J | 480,000 km | `690,000 ÷ 480,000 = 1.4375` | No; no es entero |

Las divisiones exactas corresponden a **GSP A + B + C + E**, que es el texto del servicio sugerido. El odómetro no se divide para elegir directamente las letras: el `692,225.2` sirve para elegir el hito y, después, las letras se calculan con los `690,000` km de ese hito.

### 4. Por qué las refacciones asignadas son A + B + D

Las letras del catálogo Mercedes son distintas de las letras GSP. Se cruzan por kilometraje exacto:

| Grupo del catálogo | Kilometraje del grupo | Letra GSP equivalente | ¿Esa letra está en A + B + C + E? |
|---|---:|---|---|
| A | 10,000 km | GSP B | Sí |
| B | 15,000 km | GSP C | Sí |
| C | 20,000 km | GSP D | No |
| D | 30,000 km | GSP E | Sí |
| E | 60,000 km | GSP F | No |
| F | 120,000 km | GSP G | No |
| G | 180,000 km | GSP H | No |
| H | 480,000 km | GSP J | No |

Entonces:

1. El **catálogo A**, a 10,000 km, coincide con **GSP B**.
2. El **catálogo B**, a 15,000 km, coincide con **GSP C**.
3. El **catálogo C**, a 20,000 km, coincide con GSP D, que no toca en este hito.
4. El **catálogo D**, a 30,000 km, coincide con **GSP E**.
5. Se conservan los grupos A, B y D del catálogo: **refacciones asignadas A + B + D**.

El GSP A (5,000 km) no tiene grupo Mercedes a ese mismo kilometraje, y tampoco hay grupo de catálogo a 240,000 km para el GSP I. No se asigna un grupo por cercanía. “Asignadas” indica qué grupos coinciden y quedan disponibles; no significa que todas sus casillas ya estén marcadas.

### 5. Dónde encontrar esta operación en el código

En [`helpers/semaforo_helper.php`](../helpers/semaforo_helper.php):

- [`obtenerCatalogoLegacyPHP()`](../helpers/semaforo_helper.php#L73) contiene los perfiles y kilometrajes de cada GSP. El perfil `mercedes_torino` lista A=5,000, B=10,000, C=15,000, D=20,000, E=30,000 y los intervalos mayores.
- [`obtenerPerfilLegacyPorModeloPHP()`](../helpers/semaforo_helper.php#L166) decide qué perfil corresponde al nombre de modelo. Para este Torino coinciden el año `2006`, el término `torino` y la marca Mercedes-Benz.
- [`calcularKmAcumuladoMantenimientoPHP()`](../helpers/semaforo_helper.php#L243) resta el último mantenimiento; si no existe, usa la lectura del odómetro como acumulado estimado y la conserva con dos decimales.
- [`calcularSemaforoMantenimientoPHP()`](../helpers/semaforo_helper.php#L290) calcula el hito anterior y siguiente, aplica la tolerancia de 500 km y decide qué hito evaluar.
- [`obtenerCombinacionServiciosPHP()`](../helpers/semaforo_helper.php#L264) recorre todas las letras del perfil y agrega las que dividen exactamente el hito elegido.

El cruce con las refacciones está en [`helpers/mantenimiento_catalogo.php`](../helpers/mantenimiento_catalogo.php): [`rtpMaintenanceCatalogLetterGspMap()`](../helpers/mantenimiento_catalogo.php#L234) empareja solo kilometrajes iguales y [`rtpMaintenanceScheduledCatalogLetters()`](../helpers/mantenimiento_catalogo.php#L265) conserva los grupos del catálogo correspondientes a las letras GSP obtenidas.

La vista [`views/modulos/odometro/generar_orden_reparacion.php`](../views/modulos/odometro/generar_orden_reparacion.php) obtiene el acumulado, llama al semáforo y muestra por separado el servicio GSP y las letras del catálogo. La selección de las piezas sigue siendo manual o mediante **Marcar asignados**; guardar la orden envía las casillas seleccionadas.
