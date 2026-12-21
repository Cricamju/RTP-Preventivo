# Cómo funciona el semáforo de mantenimiento

## Explicación corta

El sistema calcula cuántos kilómetros recorrió la unidad desde su último mantenimiento:

`kilómetros acumulados = lectura actual del odómetro - odómetro registrado en el último mantenimiento`

Después busca el GSP asociado a la familia del modelo. El GSP dice a qué kilometraje corresponde cada letra (A, B, C...). El sistema compara los kilómetros acumulados con esos hitos y muestra el servicio que toca junto con un color.

Piensa en cada hito como una fecha de vencimiento:

- **Verde — Seguro:** todavía falta más de 500 km para el primer servicio.
- **Amarillo — Próximo:** se está a 500 km o menos antes o después de un hito, incluyendo exactamente 500 km.
- **Rojo — Vencido:** ya se pasó un hito por más de 500 km y todavía falta más de 500 km para el siguiente.
- **Gris — Datos no disponibles o sin registrar:** no hay GSP verificable para ese modelo, falta el kilometraje necesario o el odómetro actual es menor que el kilometraje del último mantenimiento.

El cálculo asume que el último mantenimiento registrado es correcto. Cuando se realiza y registra el mantenimiento, el acumulado vuelve a empezar desde ese nuevo odómetro.

## Cómo decide las letras

1. Toma del GSP el intervalo más corto. Por ejemplo, si A es cada 12,000 km, el siguiente hito de servicio se repite cada 12,000 km.
2. Encuentra el hito anterior y el siguiente según los kilómetros acumulados.
3. Decide si corresponde verde, amarillo o rojo según la distancia a esos hitos.
4. Para nombrar el servicio, revisa todas las letras del GSP: incluye una letra si su kilometraje divide exactamente el hito (no queda residuo).

Por eso pueden aparecer varias letras juntas. Por ejemplo, en el GSP MASA G12R, A es 12,000 km y C es 36,000 km. A los 36,000 km corresponden **A + C**: el hito de 36,000 también es múltiplo del intervalo de A.

## Intervalos leídos de los GSP

Todos los intervalos siguientes están en kilómetros y los PDF legibles indican una tolerancia de ±500 km.

| Modelo/familia del GSP | Archivo | Letras e hitos (miles de km) |
|---|---|---|
| Volvo Caio Access 2020 | `Acces2020.pdf` | A 5, B 15, C 20, D 30, E 45, F 60, G 120, H 240, I 480 |
| Volvo articulado | `articulado.pdf` | A 15, B 30, C 45, D 60, E 120, F 180, G 240, H 480 |
| Volvo biarticulado | `biarticulado.pdf` | A 5, B 10, C 20, D 30, E 60, F 90, G 120, H 180, I 240, J 480 |
| Ayco Mercedes Benz Cosmopolitan | `Cosmopolitan.pdf` | A 10, B 20, C 30, D 60, E 90, F 120, G 240, H 480 |
| Dina Linner 12 | `Dina.pdf` | A 15, B 30, C 45, D 60, E 90, F 120, G 240, H 480 |
| MASA Bus G12R | `MASA.pdf` | A 12, B 24, C 36, D 48, E 60, F 72, G 96, H 120, I 240, J 480 |
| Mercedes Benz Torino 2002/2004/2006/2009 | `MB_TORINO.pdf` | A 5, B 10, C 15, D 20, E 30, F 60, G 120, H 180, I 240, J 480 |
| Volvo Torino Marcopolo 2020 | `torino_volvo.pdf` | A 5, B 15, C 20, D 30, E 45, F 60, G 120, H 240, I 480 |
| Yutong ZK6990HGQ 2023 | `Yutong.pdf`, `yutong_2.pdf` | A 15, B 30, C 45, D 60, E 90, F 120, G 240, H 480 |
| Procity 2016 | `procity2016.pdf` | No se pudo confirmar: el PDF tiene errores de lectura y sus páginas se renderizan en blanco. No se asignan letras ni color de vencimiento. |

Los dos GSP de Yutong muestran los mismos intervalos; el perfil del sistema enlaza la versión `yutong_2.pdf`.

## Ejemplo sencillo de cada GSP

En cada ejemplo faltan 300 km para el hito indicado, así que el color es amarillo. Las letras son las que corresponden al hito, no solamente a la letra cuyo número aparece primero.

| Modelo/familia | Km acumulados | Hito que se revisa | Letras que resultan | Resultado |
|---|---:|---:|---|---|
| Volvo Caio Access 2020 | 14,700 | 15,000 | A + B | Amarillo: A está cada 5,000 y B cada 15,000 |
| Volvo articulado | 44,700 | 45,000 | A + C | Amarillo; B es cada 30,000 y no cae en 45,000 |
| Volvo biarticulado | 29,700 | 30,000 | A + B + D | Amarillo; C es cada 20,000 y no cae en 30,000 |
| Cosmopolitan | 29,700 | 30,000 | A + C | Amarillo; B es cada 20,000 y no cae en 30,000 |
| Dina Linner 12 | 59,700 | 60,000 | A + B + D | Amarillo; E es cada 90,000 |
| MASA Bus G12R | 35,700 | 36,000 | A + C | Amarillo |
| Mercedes Benz Torino | 14,700 | 15,000 | A + C | Amarillo |
| Volvo Torino Marcopolo 2020 | 14,700 | 15,000 | A + B | Amarillo |
| Yutong ZK6990HGQ 2023 | 59,700 | 60,000 | A + B + D | Amarillo |
| Procity 2016 | Cualquier kilometraje | Sin hito verificable | Sin letras | Gris: datos no disponibles o sin registrar |

### Ejemplo de colores con MASA G12R

Su primer hito es 12,000 km:

- **11,499 km:** faltan 501 km; verde.
- **11,500 km:** faltan exactamente 500 km; amarillo y se anuncia A.
- **12,500 km:** van exactamente 500 km después del hito; amarillo y sigue indicando A.
- **12,501 km:** se excedió el hito por 501 km; rojo hasta acercarse a 24,000 km.
- **23,500 km:** faltan 500 km para 24,000; amarillo y el servicio previsto es A + B.

## Comparación con los modelos activos de la base

Se consultaron los modelos distintos de `public.pv` en `staging_rtp`, usando `pv_estatus = 1` y `pv_cve_tipo_unidad >= 2100`, igual que el filtro de unidades activas del módulo. La consulta encontró 26 nombres distintos: solo **MERCEDES BENZ 1423/51 TORINO 2002** coincide con un perfil GSP específico verificable. Los otros 25 quedan en gris, sin inventarles un intervalo:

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

Que una marca aparezca en un GSP no basta para reutilizar sus intervalos. Por ejemplo, el GSP disponible de MASA es para G12R, no para U18 Fénix; el GSP de Yutong es para ZK6990HGQ, no para Yutong eléctrico; y el GSP Mercedes Torino es para los años 2002, 2004, 2006 y 2009, no para el Torino 2020. Hasta obtener los GSP correctos, esos modelos deben decir **«Datos no disponibles o sin registrar»**.

## Qué se contrastó y qué falta

- Los intervalos de los nueve perfiles con tablas legibles coinciden con el encabezado «TIPO DE SERVICIO» de su GSP.
- El código suma los kilometrajes de las letras que vencen en un mismo hito; no se limita a mostrar una letra cada vez.
- `procity2016.pdf` existe, pero el archivo no se pudo leer correctamente y la página renderizada queda en blanco. Hace falta una copia legible para calcular su perfil.
- El sistema calcula por kilometraje acumulado desde el último mantenimiento registrado. Si esa fecha/lectura o la familia del modelo están mal capturadas, el semáforo también puede resultar incorrecto; por eso un caso gris debe revisarse, no interpretarse como “seguro”.

La lógica está implementada en `helpers/semaforo_helper.php` y su presentación equivalente en `static/js/components/maintenance-status.js`.
