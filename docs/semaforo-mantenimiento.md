# Cómo funciona el semáforo de mantenimiento

## Explicación corta

El sistema calcula cuántos kilómetros recorrió la unidad desde su último mantenimiento:

`kilómetros acumulados = lectura actual del odómetro - odómetro registrado en el último mantenimiento`

Después busca el GSP asociado a la familia exacta del modelo. Los intervalos que mandan son los del PDF; el catálogo de refacciones de la base de datos no sustituye esos intervalos. Si el modelo no coincide con un GSP soportado, el estado queda como no disponible.

Piensa en cada hito como una fecha de vencimiento:

- **Verde — Seguro:** todavía falta más de 500 km para el primer servicio.
- **Amarillo — Próximo:** se está a 500 km o menos antes o después de un hito, incluyendo exactamente 500 km.
- **Rojo — Vencido:** ya se pasó un hito por más de 500 km y todavía falta más de 500 km para el siguiente.
- **Gris — Datos no disponibles o sin registrar:** no hay GSP verificable para ese modelo, falta el kilometraje necesario o el odómetro actual es menor que el kilometraje del último mantenimiento.

El cálculo asume que el último mantenimiento registrado es correcto. Cuando se realiza y registra el mantenimiento, el acumulado vuelve a empezar desde ese nuevo odómetro. Si todavía no existe ningún mantenimiento registrado, se usa el odómetro actual como base estimada y la vista lo indica. Si el odómetro actual es menor que el último kilometraje de mantenimiento, el estado queda como no disponible.

## Cómo decide las letras

1. Toma el intervalo más corto del GSP. Ese intervalo marca cada cuánto se repite el ciclo base. Por ejemplo, si A es 12,000 km, los hitos base son 12,000, 24,000, 36,000...
2. Con los kilómetros acumulados `K` y el intervalo base `B`, calcula `hito anterior = floor(K / B) × B` y `hito siguiente = hito anterior + B`.
3. Si todavía no se llegó al primer hito, el estado es verde mientras falten más de 500 km y amarillo cuando falten 500 km o menos. Después del primer hito, queda amarillo si está a 500 km o menos del hito anterior o del siguiente; entre esas ventanas queda rojo porque ya pasó un servicio y aún no llega al próximo. Exactamente 500 km cuenta como amarillo.
4. Para elegir qué letras mostrar, toma el hito que se está evaluando: antes del próximo hito se evalúa el siguiente; si ya pasó el anterior y aún no está cerca del próximo, se evalúa el anterior. Revisa cada intervalo del GSP y muestra su letra si el hito es divisible exactamente por ese intervalo. Para comprobar la divisibilidad, el kilometraje se redondea al entero más cercano.

Por eso pueden aparecer varias letras juntas. Por ejemplo, en el GSP MASA G12R, A es 12,000 km y C es 36,000 km. A los 36,000 km corresponden **A + C**: el hito de 36,000 también es múltiplo del intervalo de A.

## Intervalos GSP y grupos del catálogo

Los valores de esta tabla están en miles de kilómetros. Las letras GSP vienen de los PDF; las letras del catálogo se asignan por el orden de sus grupos separados en el Excel `assets/catalog/COSTO_MERCEDES.xlsx`. Para relacionar ambas listas se comparan los kilómetros exactos, no las letras.

Los PDF legibles indican una tolerancia de ±500 km. En la tabla sus intervalos se expresan en miles de kilómetros para facilitar la comparación.

| Modelo/familia | Archivo GSP | Letras e hitos GSP (miles de km) | Letra e hitos del catálogo de refacciones (miles de km) |
|---|---|---|---|
| Volvo Caio Access 2020 | `Acces2020.pdf` | A 5, B 15, C 20, D 30, E 45, F 60, G 120, H 240, I 480 | A 15, B 30, C 40, D 60, E 120, F 240, G 480 |
| Volvo articulado | `articulado.pdf` | A 15, B 30, C 45, D 60, E 120, F 180, G 240, H 480 | Sin catálogo compatible disponible |
| Volvo biarticulado | `biarticulado.pdf` | A 5, B 10, C 20, D 30, E 60, F 90, G 120, H 180, I 240, J 480 | Sin catálogo compatible disponible |
| Ayco Mercedes Benz Cosmopolitan | `Cosmopolitan.pdf` | A 10, B 20, C 30, D 60, E 90, F 120, G 240, H 480 | A 10, B 20, C 30, D 60, E 90, F 120, G 240, H 480 |
| Dina Linner 12 | `Dina.pdf` | A 15, B 30, C 45, D 60, E 90, F 120, G 240, H 480 | A 15, B 30, C 60, D 90, E 120, F 480 |
| MASA Bus G12R | `MASA.pdf` | A 12, B 24, C 36, D 48, E 60, F 72, G 96, H 120, I 240, J 480 | Sin catálogo compatible disponible |
| Mercedes Benz Torino 2002/2004/2006/2009 | `MB_TORINO.pdf` | A 5, B 10, C 15, D 20, E 30, F 60, G 120, H 180, I 240, J 480 | A 10, B 15, C 20, D 30, E 60, F 120, G 180, H 480 |
| Volvo Torino Marcopolo 2020 | `torino_volvo.pdf` | A 5, B 15, C 20, D 30, E 45, F 60, G 120, H 240, I 480 | A 15, B 30, C 40, D 60, E 120, F 240, G 480 |
| Yutong ZK6990HGQ 2023 | `Yutong.pdf`, `yutong_2.pdf` | A 15, B 30, C 45, D 60, E 90, F 120, G 240, H 480 | A 15, B 30, C 45, D 60, E 90, F 120, G 240, H 480 |
| Volvo Procity | `procity2016.pdf` | A 5, B 15, C 20, D 30, E 45, F 60, G 120, H 240, I 480 | A 15, B 30, C 40, D 60, E 120, F 240, G 480 |

Los dos GSP de Yutong muestran los mismos intervalos; el perfil del sistema enlaza la versión `yutong_2.pdf`.

En las familias articulado, biarticulado y MASA G12R no hay una hoja compatible en el catálogo actual, así que no se debe inventar una correspondencia ni habilitar refacciones automáticamente. Algunos intervalos del catálogo tampoco existen en el GSP de esa familia; esos grupos no coinciden con ninguna letra GSP y requieren autorización si se necesitan.

## Ejemplos: del kilometraje al GSP y al catálogo

En cada ejemplo faltan 300 km para el hito indicado, así que el color es amarillo. La operación primero obtiene las letras GSP que vencen en ese hito. Después, busca los grupos del catálogo cuyo kilometraje sea exactamente igual al intervalo de una de esas letras GSP. “Sin catálogo” significa que no hay una hoja compatible para hacer ese cruce.

| Modelo/familia | Ejemplo de K | Hito elegido y distancia | Operación para obtener las letras | Resultado GSP y catálogo |
|---|---:|---|---|---|
| Volvo Caio Access 2020 | 14,700 | 15,000; faltan 300 km | GSP: 15,000 ÷ 5,000 = 3 → A; ÷ 15,000 = 1 → B.<br>Catálogo: A está a 15,000 km, igual que GSP B. | GSP **A + B**, amarillo.<br>Catálogo programado **A** |
| Volvo articulado | 44,700 | 45,000; faltan 300 km | GSP: 45,000 ÷ 15,000 = 3 → A; ÷ 45,000 = 1 → C.<br>Catálogo: no hay hoja compatible para cruzar. | GSP **A + C**, amarillo.<br>Sin catálogo |
| Volvo biarticulado | 29,700 | 30,000; faltan 300 km | GSP: 30,000 ÷ 5,000 = 6 → A; ÷ 10,000 = 3 → B; ÷ 30,000 = 1 → D.<br>Catálogo: no hay hoja compatible para cruzar. | GSP **A + B + D**, amarillo.<br>Sin catálogo |
| Ayco Mercedes Benz Cosmopolitan | 29,700 | 30,000; faltan 300 km | GSP: 30,000 ÷ 10,000 = 3 → A; ÷ 30,000 = 1 → C.<br>Catálogo: A (10,000 km) = GSP A; C (30,000 km) = GSP C. | GSP **A + C**, amarillo.<br>Catálogo programado **A + C** |
| Dina Linner 12 | 59,700 | 60,000; faltan 300 km | GSP: 60,000 ÷ 15,000 = 4 → A; ÷ 30,000 = 2 → B; ÷ 60,000 = 1 → D.<br>Catálogo: A (15,000 km) = GSP A; B (30,000 km) = GSP B; C (60,000 km) = GSP D. | GSP **A + B + D**, amarillo.<br>Catálogo programado **A + B + C** |
| MASA Bus G12R | 35,700 | 36,000; faltan 300 km | GSP: 36,000 ÷ 12,000 = 3 → A; ÷ 36,000 = 1 → C.<br>Catálogo: no hay hoja compatible para cruzar. | GSP **A + C**, amarillo.<br>Sin catálogo |
| Mercedes Benz Torino 2002/2004/2006/2009 | 14,700 | 15,000; faltan 300 km | GSP: 15,000 ÷ 5,000 = 3 → A; ÷ 15,000 = 1 → C.<br>Catálogo: B está a 15,000 km, igual que GSP C. | GSP **A + C**, amarillo.<br>Catálogo programado **B** |
| Volvo Torino Marcopolo 2020 | 14,700 | 15,000; faltan 300 km | GSP: 15,000 ÷ 5,000 = 3 → A; ÷ 15,000 = 1 → B.<br>Catálogo: A está a 15,000 km, igual que GSP B. | GSP **A + B**, amarillo.<br>Catálogo programado **A** |
| Yutong ZK6990HGQ 2023 | 59,700 | 60,000; faltan 300 km | GSP: 60,000 ÷ 15,000 = 4 → A; ÷ 30,000 = 2 → B; ÷ 60,000 = 1 → D.<br>Catálogo: A (15,000 km) = GSP A; B (30,000 km) = GSP B; D (60,000 km) = GSP D. | GSP **A + B + D**, amarillo.<br>Catálogo programado **A + B + D** |
| Volvo Procity | 14,700 | 15,000; faltan 300 km | GSP: 15,000 ÷ 5,000 = 3 → A; ÷ 15,000 = 1 → B.<br>Catálogo: A está a 15,000 km, igual que GSP B. | GSP **A + B**, amarillo.<br>Catálogo programado **A** |

**“Catálogo programado” no significa que las casillas de sus piezas ya estén marcadas.** Significa que el grupo coincide con el GSP y se habilita para seleccionarlo sin autorización. El botón **Marcar asignados** selecciona las piezas disponibles de esos grupos; las letras no programadas requieren autorización administrativa.

### Ejemplo de colores con MASA G12R

Su primer hito es 12,000 km:

- **11,499 km:** faltan 501 km; verde.
- **11,500 km:** faltan exactamente 500 km; amarillo y se anuncia A.
- **12,500 km:** van exactamente 500 km después del hito; amarillo y sigue indicando A.
- **12,501 km:** se excedió el hito por 501 km; rojo hasta acercarse a 24,000 km.
- **23,500 km:** faltan 500 km para 24,000; amarillo y el servicio previsto es A + B.

## Comparación histórica con los modelos activos de la base

En un corte anterior se consultaron los modelos distintos de `public.pv` en `staging_rtp`, usando `pv_estatus = 1` y `pv_cve_tipo_unidad >= 2100`, igual que el filtro de unidades activas del módulo. Ese corte encontró 26 nombres distintos y solo **MERCEDES BENZ 1423/51 TORINO 2002** coincidía entonces con un perfil GSP. La lista es histórica, no un inventario actual; el GSP de Procity se incorporó después. Los modelos sin coincidencia exacta con un perfil verificable quedan en gris, sin inventarles un intervalo:

- Modelo vacío (1 registro de modelo distinto)
- DINA MOYADA 2026
- FAMSA B1121 BOXER CORTO 2012
- FAMSA B1321 BOXER MEDIANO 2014
- INTERNATIONAL 3000RE AYCO 2015
- INTERNATIONAL 3000RE AYCO 2021
- INTERNATIONAL 30030RE ME 195 HP AYCO 2006
- INTERNATIONAL 30030RE ME 215 HP AYCO 2006
- INTERNATIONAL 30030RE NE 215E AYCO 2016
- INTERNATIONAL 4400 SFC LUGARTH 2004
- INTERNATIONAL 4700 SFC RECO 2016
- INTERNATIONAL 9200 1040 2022
- MASA S-502M SOMEX 2020
- MASA U18 ARTICULADOS 2016
- MASA U18 FENIX A 2017
- MASA U18 FENIX D 2020
- MASA U18 FENIX D 2021
- MERCEDES BENZ OMC 1623/51 AL TORINO 2020
- SCANIA K94 MEGA 2009
- SCANIA L94 DOPPIO 2014
- SCANIA L94 DOPPIO 2020
- TRAILER'S MONTERREY B1321 GÉMINIS 2009
- TRAILER'S MONTERREY B1321 PROTOTIPO R100 2023
- YUTONG ELECTRICO 2025
- YUTONG ELECTRICO 2026

Que una marca aparezca en un GSP no basta para reutilizar sus intervalos. Por ejemplo, el GSP disponible de MASA es para G12R, no para U18 Fénix; el GSP de Yutong es para ZK6990HGQ, no para Yutong eléctrico; y el GSP Mercedes Torino es para los años 2002, 2004, 2006 y 2009, no para el Torino 2020. Hasta obtener los GSP correctos, esos modelos deben decir **«Datos no disponibles o sin registrar»**, aunque exista un catálogo de refacciones para otra familia.

## Qué se contrastó y qué falta

- Los intervalos de los perfiles con tablas legibles coinciden con el encabezado «TIPO DE SERVICIO» de su GSP.
- El código suma los kilometrajes de las letras que vencen en un mismo hito; no se limita a mostrar una letra cada vez.
- `procity2016.pdf` ya es legible y el perfil Volvo Procity usa los hitos de su encabezado «TIPO DE SERVICIO».
- Los intervalos de semáforo se toman del perfil GSP reconocido, no de `cat_intervalo_preventivo`, que alimenta el catálogo de refacciones.
- Si no hay mantenimiento previo, el cálculo usa el odómetro actual como base estimada. El estado muestra una nota para que no se confunda con un acumulado confirmado desde el último mantenimiento.
- Si la lectura del odómetro, la del mantenimiento o la familia del modelo están mal capturadas, el semáforo también puede resultar incorrecto; por eso un caso gris debe revisarse, no interpretarse como “seguro”.

La lógica está implementada en `helpers/semaforo_helper.php` y su presentación equivalente en `static/js/components/maintenance-status.js`.

El kilometraje del odómetro es acumulado (o estimado con el odómetro actual cuando no hay mantenimiento previo); no se compara directamente con el número escrito en cada fila de refacciones. La tabla deja visible el proceso completo: hito → letras GSP → coincidencia exacta de intervalo → grupo del catálogo. Los grupos sin coincidencia exacta requieren autorización administrativa y no se sustituyen por un kilometraje cercano.
