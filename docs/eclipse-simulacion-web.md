# Integración de la simulación 3D en las fichas de eclipses

Actualización local del 27/11/2026, sin publicar: [visibilidad lunar 3D y accesos
unificados por icono](eclipse-lunar-visibilidad-3d.md). Sustituye el criterio
histórico de texto visible y exclusión de lunares descrito más abajo.

Publicada en producción el 26/11/2026. [Informe, espacio y reversión](despliegue-eclipses-3d-2026-11-26.md).
Las menciones a trabajo local/no publicado que siguen describen la etapa previa.

Implementación local del 26/11/2026; **no publicada**. API, contrato ALSG, motores,
Android, datos precalculados y bases de datos sin modificaciones.

## Recorrido y carga

El componente compartido `includes/eclipse-detail-component.php` agrega
**Simulación 3D** en las acciones del detalle solar si el repositorio ALSG confirma
un paquete legible y con los tamaños declarados. El mapa estático NASA, widget
local, datos generales, contactos, calendario y visibilidad local se conservan.
La misma acción aparece directamente en las tarjetas solares de Eclipses,
Eventos y portada, con globo SVG del catálogo común y texto visible «Simulación
3D». No requiere abrir el diálogo y no depende de la visibilidad local. El
acceso de la ficha se conserva. Los eclipses lunares o sin geometrías no muestran la acción. La indisponibilidad
del catálogo no rompe las fichas: se omite el enlace.

`eclipse-simulacion.php?id=UUID` abre la página dedicada con encabezado, navegación
y pie comunes de la web. No incluye selector de eclipses, próximo mundial ni
mediciones técnicas visibles. Conserva las advertencias de datos experimentales.
No se registra como herramienta independiente ni se añade al menú o sitemap.

La lista y el diálogo sólo consultan metadatos/disponibilidad en PHP: no abren
el gzip, cargan Three.js ni consultan la API de geometrías. Sólo la página
dedicada descarga manifiesto y paquete del eclipse seleccionado. Usa los mismos
`SolarGeometryCatalog`, descriptor público y endpoints existentes. No hay datos
copiados ni una segunda API web; no se modificaron las respuestas de la API.

La web puede recibir eventos sin identidad estable desde las fuentes PHP/API/DB
actuales. El adaptador de presentación prioriza event_key, UUID y source_id;
si faltan, correlaciona el único evento solar con fecha **global UTC** y tipo
(si está reconocido) del manifiesto general. Copia ese UUID existente; no lo
construye desde una fecha ni usa la fecha/visibilidad local. Identidades explícitas
no reconocidas no activan el fallback. No se cambiaron los contratos de eventos
ni cálculos para resolver esta asociación.

**Volver a la ficha del eclipse** conserva la consulta original validada de
`eclipses.php` y agrega `#solar-eclipse-UUID`. El JS de fichas reabre el diálogo
correspondiente, también con pageshow/BFCache. Si se entra directamente o desde
Inicio/Eventos, construye una consulta acotada al día del eclipse ±1 día, tipo solar
y visibilidad mundial, y abre esa ficha en Eclipses. Se reutiliza el validador
central de retornos y se restringe adicionalmente a `eclipses.php`; no se aceptan
URLs externas ni rutas arbitrarias.

## Componentes y archivos

- `eclipse-simulacion.php`: entrada dedicada, validación de selección, errores
  integrados en tarjeta, contexto central de ubicación/tiempo y estructura del sitio.
- `includes/solar-eclipse-simulation.php`: asociación de fichas/disponibilidad,
  acción y regreso seguro; un catálogo por petición PHP.
- `includes/solar-eclipse-simulation-view.php`: plantilla única extraída del piloto;
  modo público sin selector, modo laboratorio con selector/comparación.
- `assets/js/solar-eclipse/`: renderer, adaptador, Worker, orientación del eje,
  SHA HTTP y decodificador de referencia trasladados desde el experimento.
  El módulo de referencia conserva exactamente SHA-256
  `9df31b5a5f2fc168a626e3a0cc9b0d3367d6356f1ce27545e856ec32fe395fd8`.
  Texturas resueltas respecto del módulo; descriptor API relativo al sitio,
  compatible con el prefijo `/astro/` sin URLs internas.
- `assets/css/solar-eclipse-simulation.css`: estilos existentes compartidos.
  Encabezado/pie y espacio de navegación inferior proceden del sistema del sitio.
- `includes/eclipse-detail-component.php`, `assets/js/eclipses.js`: enlace y
  apertura al regresar; no alteran los datos astronómicos ni el mapa NASA.
- `local-tools/eclipse-solar-2026/view.php`: wrapper de la plantilla compartida.
  Entradas JS históricas conservadas como pequeños reexports de compatibilidad.
  Los entrypoints experimentales mantienen su guard APP_ENV=local.
- Pruebas nuevas: `tests/solar-eclipse-simulation-links.php` y
  `tests/solar-eclipse-public-browser.py`; se reutiliza la prueba de fichas existente.
- Documentación y regla permanente actualizadas en `AGENTS.md` y documentos ALSG.

Las importaciones transitivas JS/mjs se revalidan mediante `.htaccess` acotado al
directorio del renderer. CSS y entrada JS usan `versionedAssetUrl()`. No depende
de recargar con Ctrl+F5 ni cambia cabeceras de la API.

## URLs locales

Base verificada: `http://192.168.1.74:18080/`.

| Tipo | Simulación dedicada |
|---|---|
| Total, 2026-08-12 | `/eclipse-simulacion.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5` |
| Anular, 2027-02-06 | `/eclipse-simulacion.php?id=8bdccaff-65d7-54ad-a169-0e0187e3b046` |
| Parcial, 2025-03-29 | `/eclipse-simulacion.php?id=e26319e1-74b9-5252-a8b5-b86a36f70ade` |
| Híbrido, 2023-04-20 | `/eclipse-simulacion.php?id=d9d7cc94-7318-5fe5-a56a-dab9ffe698ab` |

Para probar desde ficha, por ejemplo:

`/eclipses.php?filters_submitted=1&start_date=2026-08-11&end_date=2026-08-13&type_filter=solar&visibility_filter=all`

Abrir el eclipse y pulsar Simulación 3D. Otros tipos: cambiar el intervalo para
incluir las fechas de la tabla (máximo cinco años por consulta, política vigente).

Laboratorio conservado:
`/local-tools/solar-eclipses/`,
`/local-tools/eclipse-solar-2026/?source=alsg` y `?source=original`.

## Validación y límites

Pruebas ejecutadas en Docker y navegador local:

- `tests/solar-eclipse-simulation-links.php` con `php -n` y usuario `www-data`:
  asociación de los **340** eventos por UUID/event_key/source_id y contrato web
  sin IDs; fecha convertida desde UTC+14; rechazo de lunar, ID desconocido y
  retornos externos/arbitrarios. **Aprobado**.
- `tests/eclipse-detail-component.php`: ficha compartida, contactos, widget,
  calendario y comportamiento previo. **Aprobado**.
- Sintaxis PHP de entrada/helper/plantilla/ficha y `git diff --check`: **aprobado**.
- Chromium real mediante Playwright/CDP existente: **ocho recorridos aprobados**,
  total/anular/parcial/híbrido en escritorio 1440×1000 y móvil emulado 390×844.
  Se verificaron acción desde la ficha, selección correcta, ausencia de selector
  público, encabezado/pie comunes, mapa NASA y visibilidad local intactos,
  manifiesto+gzip descargados sólo al entrar (dos recursos, sólo del seleccionado),
  iluminación por eje, seguimiento sólo penumbra, zoom conservado al cambiar
  muestra, reproducción/pausa y regreso con filtros al mismo diálogo. En híbrido,
  muestras 197/198 rotuladas antumbra/umbra; parcial con capas centrales inactivas.
  Sin errores JavaScript ni desbordamiento horizontal.
- La ayuda inicial de ubicación existente interceptó un clic de la primera
  prueba móvil; se cerró mediante su botón y los cuatro recorridos se repitieron
  con éxito. No se cambió ese componente ni se usaron clics forzados para omitirlo.
- Laboratorio general con selector y piloto original JSON: **carga aprobada**
  después de compartir renderer/plantilla. Entradas históricas conservadas.
- `tests/experimental-alsg-browser.py` tras el traslado: vector positivo, 18
  negativos, CRC, 12 casos SHA HTTP, huella completa y marcas de bordes físicos:
  **aprobado**. Metadatos protegidos y líneas originales idénticos.
- HTTP de la página dedicada: sin ID, array o ID mal formado → 400; UUID ajeno →
  404, con tarjeta de error y sin cargar renderer. **Aprobado**.

La prueba de coeficientes/geométricas del catálogo y su API previa se describe
por separado en [validación ALSG](solar-geometries-validacion.md); no se repite
una certificación astronómica al integrar la interfaz.
Las limitaciones astronómicas son las mismas: penumbra polar no certificada,
iluminación aproximada mediante el eje precalculado, UT1 rotulado UTC y ΔT del
productor. Contornos discretos cada 30 s, sin interpolación; no hay vista 2D.
La esfera y las máscaras tienen resolución gráfica finita. Requiere WebGL y
DecompressionStream. Móvil se valida con emulación, no en un teléfono físico.
Producción y `/astro/` no se probaron en un hosting real.

## Publicación futura

No se ejecutó el script de despliegue. Los módulos compartidos quedaron fuera de
`local-tools/` para que un despliegue futuro aprobado no dependa de archivos que
el script excluye. Deben desplegarse entrada pública, helper, plantilla, módulos,
CSS y los cambios de fichas juntos. El laboratorio sigue excluido. Los datos y
API requieren el procedimiento separado de [ALSG](solar-geometries-api.md).
No habilitar el botón antes de disponer de ese catálogo privado legible en el
hosting. Revisar permisos, gzip/ETag, caché y los recorridos públicos en staging
antes de publicar. Esta entrega no constituye aprobación de despliegue.


### Acceso directo desde tarjetas (local, sin publicar)

Cambios acotados a `renderSolarSimulationLink()` (variante de tarjeta), las zonas
existentes de acciones en `eclipses.php`, `eventos.php` e `index.php`, un glifo
`globe` en `astronomyNavigationIcon()` y estilos de botón en `styles.css`.
El texto siempre permanece visible; altura mínima de toque 44 px, foco visible
y ajuste de las filas flex existentes. No se modificó el simulador ni sus recursos,
los motores o la API. No se añadieron scripts ni dependencias.

Validación: lint PHP, asociaciones del catálogo con PHP sin extensiones opcionales,
ficha compartida y navegación real en Chromium (escritorio 1440 px y móvil emulado
390 px). Los cuatro tipos muestran el enlace sin desplegar detalles; las tarjetas
de Eventos también lo incluyen. La apertura directa selecciona el eclipse correcto,
y el regreso conserva el acceso del detalle. La red no solicita paquetes ALSG,
Three.js ni texturas terrestres mientras se permanece en las tarjetas. Móvil sin
desbordamiento y con área de toque mínima. La portada usa la misma variante y
reglas de disponibilidad; no cambia cuáles eventos muestra su selección vigente.
