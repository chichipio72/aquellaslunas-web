# Eclipse solar 2026-08-12: globo 3D experimental local

Actualización 26/11/2026: el [visor general y la API ALSG](solar-geometries-api.md)
comparten este renderer. Las secciones del piloto describen su acceso histórico;
la iluminación vigente de ambos visores usa el eje precalculado por decisión del
usuario. El endpoint `solar.php` ya no se consulta.

URL: `http://localhost:18080/local-tools/eclipse-solar-2026/`.
Desde la LAN verificada: `http://192.168.1.74:18080/local-tools/eclipse-solar-2026/`.

Vista predeterminada ALSG 1.0: `?source=alsg`. Comparación con los originales
vigentes: `?source=original`. El selector conserva cámara, zoom, instante, capas,
velocidad y seguimiento; pausa la reproducción al cambiar de formato.

El laboratorio no integra menú ni sitemap y conserva entradas en
`local-tools/eclipse-solar-2026/`, excluidas del despliegue
por el patrón existente `(^|/)local-tools(/|$)`. El renderer y la plantilla se
comparten ahora con la [simulación desde fichas](eclipse-simulacion-web.md),
sin modificar motores ni base de datos. PHP exige `APP_ENV=local` tanto
en la página como en el endpoint; en otro entorno responde 404.

## Datos y acceso

`data.php?file=animation|paths|manifest` es una lista cerrada que sólo admite
GET/HEAD. Lee los tres archivos originales de
`storage/experimental-data/solar-eclipse-2026-08-12/`, sin copia pública, sin
recibir rutas y sin listar directorios. Envía gzip original a clientes compatibles
o descomprime en streaming para clientes sin gzip. Respuestas no-store/noindex y
nosniff. El bloqueo HTTP de `storage/` permanece intacto.

Los SHA-256 de ambos gzip fueron comprobados contra las entradas `output\\...`
del manifiesto. El manifiesto original contiene referencias a otros archivos
del generador que no se publican mediante el endpoint.

El filesystem local rechazó ACL POSIX (EINVAL). Se asignó **sólo a los dos
directorios** `experimental-data` y `solar-eclipse-2026-08-12` el grupo Apache
`www-data`, con modo 0710: propietario rwx, grupo sólo paso, otros sin acceso.
Los archivos conservaron sus permisos. No se aplicaron cambios recursivos, de
escritura para Apache ni permisos de listado. En otra instalación debe verificarse
el UID/GID real de Apache antes de reproducir ese ajuste.

## ALSG 1.0 local

Se integra exclusivamente el piloto de
`storage/experimental-data/alsg-1.0-solar-eclipse-2026-08-12/`, siguiendo su
`CONTRACT.md`. El decodificador `solar-geometry.mjs` del experimento es una copia
sin modificaciones de la referencia 1.0.0 (SHA-256
`9df31b5a5f2fc168a626e3a0cc9b0d3367d6356f1ce27545e856ec32fe395fd8`).
No se reimplementa el formato ni se ejecutan los CLI Node/Kotlin en producción.

`data.php?file=alsg` transmite los bytes originales de `geometry.alsg.gz` como
`application/gzip`, sin `Content-Encoding`, con Content-Length y no-transform.
Desactiva la compresión Apache de esa respuesta: el Worker verifica el hash
comprimido y descomprime **una sola vez** con DecompressionStream. El cliente
rechaza una codificación HTTP inesperada o bytes sin cabecera gzip.
`data.php?file=alsg-manifest` sirve sólo el manifiesto del piloto. La API general posterior se documenta en `solar-geometries-api.md`; nunca
admite rutas de archivo elegidas por el cliente.

El Worker fija el SHA-256 del manifiesto publicado en SHA256SUMS
(`fa65b5be520e9d5a396606ac39d2e24bb3f8d0ded5b3ffd45b1dd614708fc061`) y la
identidad de catálogo del piloto, invoca decodeDistribution y verifica también
AL-C14N1. La huella esperada es
`6541411298dfddf9b94f10623c69cbbd5d6f1942df8efc5239c4c239ae4aa5b7`.
Los cambios de paquete requieren volver a verificar y actualizar esos anclajes;
no se acepta silenciosamente otra versión, perfil o eclipse.

En localhost/HTTPS se usa Web Crypto. En HTTP LAN, donde falta SubtleCrypto,
`sha256-http.js` proporciona sólo digest SHA-256 dentro del Worker, contrastado
con Web Crypto en 12 longitudes y con los hashes/huellas oficiales. No modifica
el objeto crypto de la ventana ni el módulo de referencia. Los hashes verifican
integridad del piloto, no añaden autenticación TLS a la conexión HTTP.

`geometry-loader.js` reconstruye los mismos animation/paths v1 y asocia sus
marcas a cada geometría mediante WeakMap, sin modificar el árbol decodificado.
Para los rellenos se conservan todos los cierres y huecos. Para los contornos se
omiten **sólo** segmentos marcados 1: una marca 0 sobre ±180° sigue siendo física.
El modo original conserva la heurística histórica de costuras porque sus JSON
no contienen estas marcas explícitas. Las librerías auxiliares del experimento
se revalidan mediante su `.htaccess` local, sin cambiar cabeceras globales.

Permisos mínimos: grupo Apache sólo tiene paso (0710) sobre los tres directorios
hasta dist/solar-eclipse-2026-08-12 y lectura (0640) de geometry.alsg.gz y
manifest.json. Contrato, fuentes originales de referencia, vectores, informes,
Kotlin y SHA256SUMS permanecen privados y bloqueados por storage/. Únicamente
se copia al visualizador el módulo JS necesario. No se cambiaron bytes del paquete.

Resultados y metodología: [Validación local ALSG](eclipse-solar-alsg-validacion.md).

## Serie solar auxiliar histórica (ya no utilizada por los visores)

`solar.php` es otro endpoint local, POST JSON `{instants: [...]}`. Admite hasta
2000 timestamps UTC de este eclipse (12/08/2026), consecutivos de 30 s, y rechaza
cuerpo excesivo, otros métodos, fechas o intervalos. Como la página, responde 404
fuera de `APP_ENV=local`, no-store y nosniff. No lee ni escribe bases de datos.

El cliente anterior enviaba los instantes que acababa de leer del archivo actual. El endpoint
reutiliza el autoloader y el transporte batch propietario de `includes/api-client.php`
y `SolarEclipseShadowGeometry::calculate()`; publica únicamente la dirección solar
terrestre normalizada y los mismos timestamps. Conserva el fallback técnico del
motor. La conversión al marco Three.js es `(x,z,-y)`, la misma del widget espacial.
Los datos originales, hashes, esquema y archivos del generador no se modifican.
No hay efemérides nuevas en JavaScript, consultas por frame ni reloj paralelo.

## Representación 3D vigente

- Three.js local (`assets/js/vendor/three.module.min.js` y su core), sin dependencias
  nuevas. Reutiliza las texturas Blue Marble y topografía NASA/GEBCO en
  `assets/images/earth/`, con atribuciones en `SOURCE.json`. Sigue los patrones de
  esfera, material, cámara y gestos de los globos existentes; no modifica sus
  módulos ni importa sus cálculos astronómicos.
- Esfera `SphereGeometry`, material Standard y bump map de relieve visual. No
  desplaza vértices ni usa la altura del terreno para cambiar las sombras.
- El paquete ya suministra geometrías: el renderer no ejecuta Meeus, efemérides,
  conos, ni búsquedas de contactos. Rasteriza directamente Polygon/MultiPolygon
  sobre máscaras equirectangulares internas de hasta 4096×2048 y las proyecta por
  UV sobre la esfera. Son recursos offscreen, **no una vista 2D visible**. No se
  carga Leaflet ni queda un planisferio secundario.
- Las máscaras conservan anillos, huecos y recortes polares/antimeridiano. Cada
  Polygon del MultiPolygon se une por separado. Las costuras artificiales no se
  trazan como límites físicos. ALSG utiliza las marcas del productor, sin inferirlas
  de coordenadas cuantizadas. No se cambia ninguna coordenada del paquete.
- La penumbra y la umbra tienen canales independientes; la umbra tiene un borde
  vectorial fino (LineSegments, ancho de pantalla, depth test) para distinguirla
  sin agrandar su huella. Su relleno se aplica casi negro después de la iluminación
  y del tinte de las trayectorias, con opacidad del 92% (8% de transparencia).
  La penumbra
  conserva su mezcla semitransparente con la textura terrestre. Las intensidades
  son uniformes y elegidas para presentación, no medidas de oscurecimiento.
- Para evitar escalones en la umbra a zoom regional, su mismo polígono se
  rasteriza también en una máscara local 1024×1024 sobre su bounding box con
  margen visual del 2%. El margen sólo reserva píxeles vacíos: no amplía la huella.
  No interpola frames. Si el bounding box abarca 180° o más de longitud, se usa
  la máscara global original para respetar las partes del antimeridiano sin
  desenvolver o modificar coordenadas.
- Línea central amarilla, franja y límites centrales rosados, límite del barrido
  parcial celeste discontinuo. Son otra textura de superficie, conmutables por
  capa. La umbra y su borde tienen prioridad dentro de la huella para conservar
  contraste sobre océanos y sobre el relleno de la franja.
- Las ciudades siguen disponibles como capa opcional (apagada inicialmente para
  no tapar la pequeña umbra). Sus etiquetas se proyectan desde coordenadas 3D y
  se ocultan detrás de la esfera o por colisiones. No se desplazan sus coordenadas.
- Cámara inicial hacia Atlántico norte, Islandia y Europa. Arrastre de ratón o
  un dedo, flechas, zoom de 0,5× a 24× por rueda/botones y regreso a la vista inicial.
  El zoom modifica la proyección de cámara, no su distancia: permanece fuera de
  la esfera a cualquier aumento, permitiendo que el globo exceda el canvas para
  explorar un país o región. Arrastre y flechas reducen su sensibilidad al acercar.
  Son transformaciones de cámara: no cambian frame, fecha, sombras ni fuente.
  El encuadre se adapta al tamaño; la cámara no modifica las coordenadas terrestres
  ni la dirección solar del instante.
- Se mantienen los 720 frames de 30 segundos y todos los controles temporales.
  No se interpolan vértices ni frames. La página pausa al ocultarse y al mover
  la barra. Redibuja al cambiar frame, cámara, tamaño o capas; el seguimiento
  anima sólo la cámara hasta alcanzar su foco, sin interpolar contornos.
- El instante NASA 17:45:53.8 UT sigue seleccionando la muestra más cercana,
  17:46:00, sin crear geometría nueva.

## Día/noche y seguimiento

La dirección solar cambia exactamente con el frame seleccionado: tanto al
reproducir como al usar barra, pasos o máximo. No gira con la cámara. La luz
Three.js y el shader comparten ese vector; una normal geométrica (sin bump)
define el terminador. La noche se aclara en azul y las trayectorias tienen un
mínimo de brillo independiente de la iluminación. Penumbra violeta, núcleo casi
negro y su borde fino siguen siendo capas distintas de la noche.

«Seguir sombra» está inicialmente desactivado. Activarlo mantiene el zoom y toma
el centro suministrado si existe. En su ausencia selecciona un punto cubierto de
la huella, dando prioridad al núcleo si existe y luego a la penumbra. Para elegir
ese **foco visual**, una copia de máscara 64×32 se pondera por área y dirección
3D; se elige un píxel cubierto, no el centro astronómico del eclipse. Esto evita
promediar longitudes a través del antimeridiano. Si el área es demasiado pequeña
para esa copia, un vértice suministrado del borde sirve como referencia visual.

La orientación se aproxima al objetivo mediante rotación esférica amortiguada,
sin cambiar la fecha ni el zoom. Sólo la cámara se interpola; los polígonos y la
luz mantienen pasos de 30 s. Con movimiento reducido la cámara alcanza el foco
sin animación. Sin huella se conserva la última orientación y se informa el
estado. Desactivar seguimiento conserva la orientación alcanzada; arrastrar,
usar flechas o restablecer vista lo desactiva para devolver control manual.
Rueda y botones de zoom lo mantienen activo. Al ocultar la pestaña se pausa el
eclipse y la animación visual; no se adelantan frames en segundo plano.

El foco de penumbra es aproximado y puede variar con la geometría polar todavía
no certificada. El seguimiento no puede mostrar simultáneamente toda una huella
continental a zoom regional: prioriza mantener su foco visible sin alejar el
zoom elegido. No corrige ni recorta los contornos contra el terminador.

## Limitaciones explícitas

La penumbra polar sigue sin certificar y se representa tal cual. El barrido parcial
como unión discreta y los límites centrales acotados al intervalo del eje conservan
las limitaciones del paquete. UT1 se rotula UTC con DUT1=0 y ΔT NASA 71.4 s,
horizonte geométrico sin refracción, según la metadata original.

La superficie es una esfera visual, no una herramienta de medición sobre elipsoide.
La iluminación diurna usa la dirección geocéntrica solar del motor existente. La
noche tiene un piso de brillo azulado para leer superficie y trayectorias; ese
brillo no es fotometría real. La frontera se evalúa con la normal geométrica,
con transición visual de aproximadamente ±0,5°, sin modelar refracción atmosférica. El bump map no constituye terreno 3D físico. Sólo
se ve un hemisferio a la vez; hay que rotar para explorar el resto del recorrido.

Rasterizar polígonos y líneas para la textura implica aliasing y pérdida de detalle
en bordes finos, especialmente cerca del limbo. No se agranda artificialmente la
umbra, por lo que puede verse pequeña a escala global. La resolución de máscara
se limita a la capacidad WebGL (hasta 4096 px de ancho); no se atribuye a esa
resolución una precisión astronómica. Bajo carga, el avance por muestras puede
ir más lento que la velocidad seleccionada.

WebGL es necesario; si falta o se pierde, la página informa el error. No se mantiene
un fallback 2D ni se mezcla este visualizador con el widget espacial de eclipses.

## Auditoría de bordes de penumbra

Se inspeccionaron las muestras 138 (16:08:00), 280 (17:19:00), 334 (17:46:00)
y 400 (18:19:00), todas UTC del 12/08/2026, dibujando directamente sus coordenadas
en un canvas separado, sin esfera, texturas ni shaders 3D. Capturas de diagnóstico
local en `/tmp/eclipse-penumbra-audit/raw-penumbra-*.png` (no se publican ni forman
parte de los datos).

Los quiebres inspeccionados ya aparecen en ese trazado directo. En la muestra
334 el anillo contiene la esquina [14.4565347, 32.5347935], entre
[14.4692064, 32.5683829] y [14.3236456, 32.5710739], y otra cerca de
[124.8622406, 73.0171552]. No son vértices o cierres añadidos por Three.js.
El paquete declara `geometric shadow-axis center, normal dot axis >= 0; no refraction`
para el horizonte y contiene cierres explícitos por ±180° y latitud 90°. Estos
últimos son costuras del formato y se siguen omitiendo de los trazos físicos.

No se encontró un error gráfico adicional de cierre en esos casos. Se conservó
íntegra la penumbra: no se suavizaron esquinas ni se cambiaron cierres, recortes o
topología. Esta comprobación localiza los quiebres observados en los polígonos
de entrada, **no certifica su validez astronómica** ni prueba que cualquier borde
recto de cualquier muestra tenga la misma causa. La geometría polar del paquete
continúa pendiente de certificación. El pixelado de texturas a zoom alto sí es
una limitación gráfica separada, especialmente en la base terrestre global 4K.

## Verificación

Prueba de navegador con la infraestructura ya instalada:

```sh
PYTHONPATH=/tmp/comparator-python BROWSER_CDP=http://127.0.0.1:19223 python3 tests/experimental-solar-eclipse-browser.py
```

También permite `CHROMIUM_EXECUTABLE` para un Chromium local. Sólo lee HTTP local
y escribe capturas en `/tmp/eclipse-experiment-browser/`. No accede a bases de
datos. El CDP es infraestructura de QA, no dependencia de la página.

La prueba actual comprueba un canvas WebGL único, ausencia de Leaflet, rotación
por ratón y tacto, zoom y restablecimiento, controles temporales y movimiento de
sombras con cámara fija. También comprueba cambios de tamaño conservando frame,
capas, errores de datos y acceso HTTP. Las pruebas previas del planisferio 2D
son históricas y no describen la vista actual. No se probó teléfono físico ni
producción.

Resultado local 2026-11-25: Chromium 1440×1000, 390×844 y 320×568 pasó sin errores
JavaScript, shader ni HTTP. Se inspeccionaron las capturas finales de escritorio
y móvil; la sombra se mueve entre muestras con cámara fija, y la rotación con
ratón/tacto, zoom/restablecimiento y cambios de ancho conservan el frame. Pasaron
también 650.455 segmentos del barrido de bordes sin mutar geometrías, hashes HTTP
contra manifest, allowlist, métodos y bloqueo de storage. Sin WebGL se informó
el error con reproducción deshabilitada y sin fallback 2D. Sintaxis PHP normal
y `php -n -l` pasó dentro de Docker. URL LAN respondió 200. No hay nuevas reglas
permanentes de arquitectura productiva ni cambios en los motores.

Ajustes posteriores del mismo experimento: zoom regional 24× y regreso hasta
0,5× comprobados en 1440/390/320 px; cámara fuera de la esfera y frame preservado.
Las capturas regionales confirmaron relleno oscuro y contorno fino, y permitieron
corregir el pixelado de la umbra con la máscara local. El ajuste final de opacidad
92% se comprobó de nuevo en 390 px, junto con controles, capas y movimiento.
No hubo errores JS, shader o HTTP. Los datos conservaron sus hashes; la penumbra
no se modificó. Capturas regionales en `/tmp/eclipse-experiment-browser/regional-*.png`.

Iluminación y seguimiento, verificados localmente el 25/11/2026: Chromium
1440×1000, 390×844 y 320×568 pasó sin errores JavaScript, shader o HTTP. Se
inspeccionaron vistas diurna/nocturna y de seguimiento. Se comprobó actualización
solar en reproducción y selección manual, independencia respecto de la cámara,
seguimiento con centro, sólo penumbra, ausencia de huella, zoom 24× y toma de
control manual. En móvil se verificaron además los extremos de penumbra de este
paquete (15:34:30 y 19:57:30 UTC), incluido el fallback para huellas pequeñas.

Tres referencias independientes de dirección solar aparente Skyfield/DE421 en
ITRS, obtenidas offline del contenedor API existente, se compararon con el endpoint
a las 15:00, 18:00 y 20:00 UTC: diferencias de 0,002368°, 0,002310° y 0,002272°.
Son verificaciones puntuales, no certificación de precisión de todo el motor ni
de la penumbra. La regresión conserva esas tres referencias con tolerancia 0,01°.

Pasaron las validaciones de entrada de `solar.php`, lint PHP normal y `-n` en
Docker, y 404 con `APP_ENV=production`. Los hashes de los archivos originales
siguen coincidiendo con manifest. Pruebas sólo en desarrollo local y móvil
emulado; no se probó teléfono físico ni producción.
