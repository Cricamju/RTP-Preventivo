# Cómo se relacionan las letras GSP y el catálogo Mercedes

## La idea en una frase

Hay dos listas de servicios y cada una tiene sus propias letras:

- **El GSP** indica qué letras de mantenimiento corresponden al kilometraje acumulado.
- **El catálogo de refacciones** organiza sus artículos en grupos. En la hoja `MERCEDES BENZ`, cada grupo nuevo después de una separación del Excel avanza una letra: A, B, C y así sucesivamente.

Por eso, una A del GSP no significa automáticamente que se seleccione la A del catálogo. El sistema cruza ambas listas por el kilometraje exacto, no por el nombre de la letra.

## Letras y kilómetros de la hoja Mercedes

La hoja `MERCEDES BENZ` del archivo `COSTO_MERCEDES.xlsx` contiene estos grupos:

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
