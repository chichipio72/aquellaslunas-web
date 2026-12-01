# ALSG 1.0: integración y validación local, 25/11/2026

ALSG: <http://192.168.1.74:18080/local-tools/eclipse-solar-2026/?source=alsg>.
Original: <http://192.168.1.74:18080/local-tools/eclipse-solar-2026/?source=original>.
El selector pausa y conserva el instante, orientación con precisión completa,
zoom, capas, velocidad y seguimiento para comparar la misma escena.

## Alcance y procedencia

Sólo el visualizador experimental y sus pruebas/documentación. Sin cambios en
motores, Android, bases de datos, sección pública de eclipses o generador. No se
instalaron Node.js ni Java. Continúan los 720 frames de 30 s sin interpolación.

Los originales **vigentes corregidos** coinciden con provenance del ALSG:
animation.json.gz SHA-256 `a24a4e76ac35e8027c291d3bf8427d352c2e994c3e64ace492723d8fdb9d9b3b`;
paths.geojson.gz `87459d5bd1d1c2d51687f96871f328b7ee16988f6265071669ffb98d16fe26ae`.
El backup histórico no se usó. La geometría optimizada no se compara con el
paquete anterior de 16 MB sino con la fuente actual de 33.594.547 bytes brutos.

## Integridad y conformidad

- Script proporcionado `tests/verify-decoding.py --integrity-only`: 37 archivos
  verificados, gzip/CRC y SHA-256 expandido correctos. Se conservó el paquete.
- Referencia JavaScript ejecutada en Chromium: árbol positivo completo y huella
  esperada correctos; 18 vectores inválidos rechazados. CRC gzip alterado rechazado
  incluso actualizando su hash comprimido, tal como exige la prueba suministrada.
- decodeDistribution verificó versión/perfil, tamaños/hashes gzip y raw,
  identidad completa y perfil contra manifiesto. Se verificó también AL-C14N1
  del árbol completo, idéntica a la huella del manifiesto.
- Comparación de todos los frames: UTC, UT1, centros, fases, puntos de envolvente,
  metadatos y muestras de envolvente idénticos. Las tres features LineString
  originales se conservaron exactamente.
- Marcas: prueba positiva de límite físico coincidente con ±180° que debe
  conservarse, y del mismo segmento marcado cartográfico que debe omitirse.
- Adaptador SHA-256 para HTTP LAN: 12 tamaños, incluidos bloques límite y un
  millón de bytes, contrastados con Web Crypto. La carga real en LAN produjo
  los hashes/huella oficiales. El código de referencia no se modificó.
- HTTP probado con Accept-Encoding gzip e identity: gzip literal, sin
  Content-Encoding, hash comprimido correcto. Acceso directo a contrato,
  referencia y vectores en storage: 403. Apache sólo lee los dos archivos dist
  permitidos. No se publicó un endpoint de pruebas ni el resto del paquete.

No se reejecutó Kotlin/JVM: su evidencia corresponde al productor. Las pruebas
del lector JavaScript sí se ejecutaron aquí, en navegador.

## Comparación visual y funcional

Chromium en escritorio 1440×1000 y móvil emulado 390×844. Capturas emparejadas
con idéntica cámara/Sol/frame/capas, cuatro instantes globales (138, 200, 334,
430), cruce del antimeridiano en 200 y acercamientos 24× al núcleo y al borde
penumbral en 334. Se inspeccionaron capturas de ambas versiones.

No se observaron cambios estructurales en umbra, penumbra, huecos, piezas polares
o cortes del antimeridiano. En las capturas comparadas, hasta 0,0204% de píxeles
en escritorio y 0,0497% en móvil cambiaron más de 8/255 en algún canal. La máxima
diferencia media RGB fue 0,0080/255 y 0,0220/255 respectivamente. Hay píxeles de
borde con mayor diferencia puntual por rasterizado/contorno: no son imágenes
idénticas. Estas cifras describen las capturas elegidas, no certifican distancia
geodésica ni todos los posibles encuadres.

Regresión móvil ALSG: zoom, giro táctil, capas, hora UTC, reproducción/pausa,
velocidad, día/noche, seguimiento con centro, sólo penumbra y contactos extremos,
sin huella y regreso manual pasaron sin errores JS/shader/HTTP. La comparación
de escritorio incluyó reproducción con seguimiento y cambio de formato que
conserva la escena. Se preservaron 8% de transparencia del núcleo y su borde fino.

Las tolerancias 500 m penumbra/20 m núcleo y los controles topológicos proceden
del productor, respecto de los originales. No son precisión astronómica absoluta
ni fueron recalculadas con GEOS aquí. Se conservan las limitaciones de la fuente,+incluidos excedentes discretos de núcleo sobre penumbra en algunos horizontes.

## Medidas de carga y memoria

Tres cargas frías por formato y tamaño, caché HTTP desactivada, misma URL LAN
HTTP y mismo Chromium existente. Medianas; sin estrangulamiento artificial de CPU
o red. El modo ALSG usa el adaptador SHA del Worker para HTTP, no Web Crypto.
Tiempo total desde navegación hasta `ready`, incluyendo módulos, texturas, serie
solar y geometrías. La memoria es **heap JS principal retenido después de GC**,
medido con CDP Runtime.getHeapUsage; no es RAM total, pico del Worker ni VRAM.

| Métrica | ALSG escritorio | Original escritorio | ALSG móvil | Original móvil |
|---|---:|---:|---:|---:|
| Bytes de cuerpos por red, geometrías + manifiesto ALSG | 1.073.867 | 13.908.313 | 1.073.867 | 13.908.313 |
| Descarga de geometrías, ms | 1.841 | 2.285 | 1.703 | 2.042 |
| Decodificación + integridad ALSG / parse JSON, ms | 582 | 1.875 | 578 | 894 |
| Huella semántica adicional ALSG, ms | 377 | — | 415 | — |
| Geometrías listas, ms, incluido inicio/clone Worker | 3.145 | 4.109 | 3.339 | 2.935 |
| Navegación → ready, ms | 4.566 | 5.607 | 4.442 | 4.106 |
| Heap JS principal retenido, MB decimales | 19,04 | 64,42 | 19,10 | 64,45 |

La transferencia disminuyó **92,28%** y el heap retenido aproximadamente **70,4%**.
ALSG no mejoró el arranque en todos los casos: en móvil el coste de verificación,
huella e inicio del Worker superó al parse JSON de esta medición. Las fases de
decodificación no son equivalentes: ALSG incluye controles criptográficos y de
contrato que la ruta histórica JSON no ejecuta. Web Crypto nativo y el adaptador
HTTP tienen costes distintos; no se extrapolan estos tiempos a otros dispositivos.

## Reproducción y límites de las mediciones

Un ensayo de 64 actualizaciones por formato/tamaño, velocidad solicitada 600×
(20 muestras/s), seguimiento activado, mismo punto inicial, resolución y calidad.
No se omitieron muestras para mejorar el resultado.

| Medida | ALSG escritorio | Original escritorio | ALSG móvil | Original móvil |
|---|---:|---:|---:|---:|
| Actualizaciones de muestra por segundo efectivas | 1,70 | 1,52 | 2,44 | 2,37 |
| Intervalo de actualización p95, ms | 649 | 725 | 453 | 471 |
| Intervalo requestAnimationFrame p95, ms | 400 | 433 | 283 | 283 |

El navegador utiliza **ANGLE/SwiftShader Vulkan por software**, no una GPU móvil.
La reproducción resultó lenta en ambos formatos y no alcanzó 20 muestras/s.
ALSG reduce datos/coordenadas, pero no el coste de actualizar texturas y dibujar
el globo con seguimiento. Las cifras de muestra y RAF no equivalen a fotogramas
presentados por un teléfono. No se midieron RAM total, pico completo del Worker,
VRAM ni un móvil físico. El navegador/servidor son infraestructura local compartida:
tres cargas y un ensayo de reproducción son evidencia descriptiva, no un benchmark
de producción ni garantía de fluidez. No se cambió la calidad del renderer.

## Reproducir las comprobaciones

Con Playwright y Chromium ya existentes, sin instalar Node ni Java:

```sh
python3 storage/experimental-data/alsg-1.0-solar-eclipse-2026-08-12/tests/verify-decoding.py --integrity-only
PYTHONPATH=/tmp/comparator-python python3 tests/experimental-alsg-browser.py
PYTHONPATH=/tmp/comparator-python BROWSER_CDP=http://127.0.0.1:19223 ECLIPSE_TEST_WIDTHS=390 ECLIPSE_SOURCE=alsg python3 tests/experimental-solar-eclipse-browser.py
PYTHONPATH=/tmp/comparator-python BENCH_WIDTH=1440 python3 tests/experimental-alsg-comparison.py
PYTHONPATH=/tmp/comparator-python BENCH_WIDTH=390 python3 tests/experimental-alsg-comparison.py
```

Vectores privados se inyectan sólo mediante interceptación Playwright; no se sirven
desde Apache. Artefactos en `/tmp/alsg-conformance-results.json` y
`/tmp/alsg-comparison/`: reportes JSON con todas las cargas y capturas PNG pareadas.
Las ejecuciones de comparación tardan varios minutos con render por software.
