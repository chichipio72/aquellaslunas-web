# Validación local del catálogo ALSG y del visor general

Fecha: 26/11/2026. Sólo desarrollo Docker; sin despliegue, Android ni modificaciones
astronómicas o de bases de datos. Contrato: [API y arquitectura](solar-geometries-api.md).

## Pruebas de servidor y datos

- `tests/solar-geometry-catalog.php`, ejecutado dentro de `web-astro` como
  `www-data`, con PHP normal y `php -n`: **pasó**. Verificó disponibilidad,
  SHA-256 de los 340 manifiestos y 340 gzip, identidad contra registro existente,
  perfil, huellas declaradas, lookup UUID/event_key, próximo máximo y cobertura.
  Volumen comprimido: **413.766.984 bytes**. Rechazó metadatos corruptos, identidad
  ajena, recurso arbitrario y consulta ambigua; detectó paquete ausente. Fixtures
  aislados en temporal, eliminados al terminar.
- `tests/solar-geometries-headers.py`: **340 cabeceras aprobadas**. Versión/magic,
  identidad, coeficientes del eje finitos, cronología consecutiva de 30 s.
  Todos contienen 720 muestras; los 12 híbridos incluyen fases anular y total;
  los 113 parciales no contienen centro ni núcleo. No calcula nuevas posiciones.
- `tests/solar-geometries-http.py`: **33 comprobaciones HTTP aprobadas**. Catálogo
  JSON de 321.289 bytes; disponibilidad por ambas claves, manifiesto intacto,
  gzip con SHA exacto tanto Accept-Encoding gzip como identity, sin Content-Encoding;
  GET/HEAD y 304 con ETag fuerte/débil/lista/wildcard. Errores 400/404/405,
  cobertura fuera de rango y storage directo bloqueado. El limitador real permaneció habilitado; la suite respeta Retry-After si recibe
  429, sin desactivarlo.
- `tests/experimental-alsg-browser.py`: **pasó** con la referencia existente:
  vector positivo, 18 negativos rechazados, CRC rechazado, 12 casos del adaptador
  SHA-256 HTTP, huella semántica, campos protegidos y líneas originales intactos,
  marcas de límites físicos/cierres artificiales. SHA-256 del módulo de referencia:
  `9df31b5a5f2fc168a626e3a0cc9b0d3367d6356f1ce27545e856ec32fe395fd8`.
- Sintaxis PHP validada dentro del contenedor. No se ejecutó PHP en host.

Los hashes y cabeceras de los 340 se comprobaron; la decodificación semántica
completa en navegador se hizo sobre los casos de la siguiente matriz, no sobre
los 340. Esto no constituye certificación astronómica de los datos del productor.

## Prueba real en Chromium

`tests/solar-geometries-browser.py`, Playwright Python existente, Chromium por
CDP existente; sin instalar Node/Java/dependencias. Escritorio 1440×1000;
formato móvil 390×844 con touch emulado. Render software ANGLE/SwiftShader.

| Eclipse | Tipo | Escritorio | Móvil | Caso relevante |
|---|---|---|---|---|
| 2026-08-12 | Total | Pasó | Pasó | Polar, continuidad con piloto |
| 2027-02-06 | Anular | Pasó | Pasó | Antumbra y penumbra sin centro inicial |
| 2025-03-29 | Parcial | Pasó | Pasó | Sólo penumbra, capas centrales deshabilitadas |
| 2023-04-20 | Híbrido | Pasó | Pasó | Cambio antumbra/umbra en muestras 197/198 |
| 2003-05-31 | Anular | Pasó | — | Franja boreal y proximidad polar |
| 2016-03-09 | Total | Pasó | — | Antimeridiano y fecha inicial del día anterior |
| 2013-11-03 | Híbrido | Pasó | — | Una sola muestra anular, 133; total desde 134 |

En las 11 cargas se verificó identidad y huella completa; sólo se descargaron
los dos recursos del eclipse seleccionado, nunca otros paquetes ni `solar.php`.
Selector de 340 elementos, fecha/hora, desplazamiento temporal, reproducción/
pausa, cambio de dirección de iluminación, seguimiento con penumbra sin centro,
zoom conservado al avanzar, controles parciales y fases híbridas: aprobados.
Sin errores JavaScript ni desbordamiento horizontal. Se inspeccionaron capturas
reales de los globos; los contornos no dibujan cierres artificiales como límites.

La verificación adicional por HTTP LAN usa el fallback SHA dentro del Worker,
comprueba selección predeterminada del próximo mundial (2027-02-06), navegación
por selector, zoom hasta 24× y desactivación del seguimiento al girar manualmente.
No hay vista 2D visible. La comparación histórica con JSON originales se conserva
sólo para el piloto de 2026, bajo la misma iluminación por eje.

## Tiempos observados y límites de medición

Valores de una corrida local, sin throttling de red, con GPU software. Incluyen
verificaciones y copia del árbol decodificado desde el Worker; no son SLA ni
predicen un teléfono físico. La descarga incluye ambas respuestas secuenciales;
se evita que la página compita consigo misma por el lock del limitador existente.

| Caso escritorio | gzip bytes | Inicialización hasta ready |
|---|---:|---:|
| Total 2026 | 1.068.688 | 4,02 s |
| Anular 2027 | 2.042.756 | 5,58 s |
| Parcial 2025 | 592.036 | 2,84 s |
| Híbrido 2023 | 2.216.877 | 6,48 s |
| Polar 2003 | 904.964 | 3,48 s |
| Antimeridiano 2016 | 1.505.744 | 5,60 s |
| Híbrido 2013 | 1.973.865 | 5,45 s |

Descarga escritorio: 1,78–2,20 s; decode/integridad en Worker: 0,28–1,49 s;
huella semántica adicional: 0,11–0,26 s. En formato móvil emulado: ready
2,72–4,50 s. El valor expuesto de heap fue 21,7 MB, cuantizado por Chromium;
**no mide pico ni memoria GPU/total**. No se afirma un ahorro exacto de memoria.
La reproducción avanzó y pausó en muestras discretas sin saltos deliberados;
el seguimiento conservó zoom. No se certificaron FPS ni rendimiento en hardware
móvil real. A 600× la GPU software puede ralentizar el tiempo visual; el algoritmo
mantiene las muestras y no interpola contornos para ocultarlo.

## Limitaciones conservadas

- Penumbra polar no certificada: el renderer respeta los datos, no los corrige.
- Iluminación aproximada por eje precalculado, autorizada por el usuario;
  no equivale al vector solar de una efeméride independiente.
- Convención UT1 rotulada UTC/DUT1=0 y ΔT del productor, sin nuevas correcciones.
- Tierra visual esférica, relieve por textura/bump; no altera las coordenadas
  WGS84 originales ni representa el relieve físico de intersección de la sombra.
- Máscaras globales 4096×2048 según capacidad WebGL y núcleo local 1024²:
  detalles muy finos pueden suavizarse, especialmente cerca de polos o al ampliar.
- Antumbra y umbra se distinguen por etiqueta/fase, no por fotometría realista.
- WebGL y DecompressionStream requeridos; fallback SHA para LAN, sin fallback 2D.
- No pruebas en Android, Safari o Firefox, ni teléfonos físicos ni producción.
  Proxy/cPanel/CDN deben verificarse antes de desplegar según el procedimiento.
