# Mapa estelar web

Rama: `codex/mapa-estelar-web`. Referencia normativa: paquete Android del 08/11/2026 en `docs/referencia-android/mapa-estelar/transferencia-mapa-estelar-web/`.

## Etapas y criterios

1. Preparación e integridad: lectura de reglas, especificación completa, arquitectura y contratos existentes; verificar hashes y separar cambios locales. **Validado**: verificador original OK, 118 archivos, 8406 identidades/8387 puntos/88 constelaciones/695 segmentos/710 anclas. Los cambios previos permanecen sin incorporar a commits del mapa.
2. Datos y matemática: conversión offline reproducible SQLite → JSON sin alterar coordenadas, V ni proxies; proveedor Astronomy Engine 2.1.19 MIT; funciones puras de marcos, proyección, filtros, tiempo IANA y fondo. Criterio: casos numéricos §5 y hashes.
3. Escena y render: Worker cancelable por revisión, Canvas circular/perspectiva, cuerpos topocéntricos, fase lunar, referencias, figuras y textura registrada. Criterio: horizonte, posiciones, UV, geometría lunar y capas independientes.
4. Interacción: nueve controles temporales, hold, selector DST, cámaras, búsqueda, fichas, filtros, opciones e inmersión. Criterio: recorridos reales de navegador y pruebas de estado.
5. Integración: contexto central de lugar/reloj, catálogo común de navegación, conjunciones y créditos. Sin escrituras a WEB_DB ni producción. Criterio: rutas locales, retorno y restauración.
6. Validación y cierre: pruebas automatizadas matemáticas/datos/PHP/navegador en escritorio y móvil, sin capturas; commits locales selectivos; registrar diferencias y límites reales.

## Decisiones

- Adaptación local sin Sites hosting, publicación ni cambios de infraestructura.
- Canvas 2D y Worker clásicos, sin framework. El Worker calcula localmente: no llama FastAPI ni servicios externos. Es una superficie nueva y aislada; no modifica los proveedores astronómicos existentes.
- Usar la distribución JavaScript del mismo Astronomy Engine **2.1.19**, guardada localmente con MIT; evita sustituir por los modelos Meeus/planetarios aproximados PHP existentes. Sin dependencias de red durante el cálculo.
- JSON generado offline desde SQLite readonly: no requiere sqlite/mbstring en hosting. Mantener copia fuente y avisos en el paquete; salida identifica hash y procedencia.
- Sólo magnitud manual en localStorage; estado temporal/cámaras/opciones en sessionStorage. Lugar provisto por PHP y zona resuelta centralmente. Reloj vivo consume siteTimeContext y se suspende al ocultar la página.
- Sin observador confirmado no se inventa cielo; se ofrece configurar el lugar global.
- Android no dispone de proveedor geográfico SQM activo: conservar manual/default 6,5, sin inventar estimaciones.

## Estado y validación

Etapas 1–6 completadas en alcance local y Chromium, con las limitaciones explícitas de la sección de cierre. No se certifica igualdad de píxeles ni una matriz de dispositivos físicos. No se hicieron capturas, despliegues ni escrituras efectivas a bases compartidas.

### Avance de implementación y primera validación

- Etapas 2–4 implementadas; pruebas en curso. Archivos: `mapa-estelar.php`, `includes/star-map.php`, `includes/star-map-links.php`, `assets/js/star-map-{core,time,worker}.js`, `assets/js/star-map.js`, `assets/css/star-map.css`, recursos en `assets/data/star-map/` y proveedor MIT local.
- `tools/build-star-map-catalog.py`: SQLite readonly, hash de entrada y conteos; salida determinista 2.950.685 bytes, SHA256 `55d35fa3166131d979f733d4942f5715464502192f641fcb0729b4a691c14400`.
- Primera ejecución de `tests/star-map-browser.py`: **6642 aserciones matemáticas/catálogo/tiempo OK**, incluidos los diez recuentos exactos de horizonte de Android. Recorridos de hold, consulta, excepción Próxima, capas y textura pasaron hasta detectar una renormalización de acimut en restauración (~6e-14°); corregida para conservar el valor válido literal.
- PHP lint de página y configuración en `web-astro`: OK.
- Navegador real Chromium 124 local vía CDP y Playwright temporal, sin capturas. No se utilizaron ni alteraron los contenedores de navegador antiguos; se creó uno exclusivo temporal de QA.

### Adaptaciones explícitas

- La web no tiene el modo global Android Simple vista/Con instrumentos. Se expone esa elección dentro de Visualización del mapa y se conserva en su estado de sesión, sin crear una preferencia global paralela ni alterar otras herramientas.
- El fondo usa la malla Android de 40 columnas y 24–64 filas, rayos inversos, color sRGB y alpha de textura cuantizada por vértice, triángulos y corrección de costura U. Se rasteriza en el Worker con OffscreenCanvas y muestreo bilineal periódico, hasta 1024 píxeles en el lado largo, luego se compone en Canvas 2D. La primera variante por rayo/píxel a 640 px fue reemplazada durante la validación: la malla conserva mejor el contrato de Android y reduce cálculos. No cambia las posiciones de objetos. La resolución de presentación requiere evaluación en dispositivos físicos.
- Tiempo JavaScript representa milisegundos; conserva segundos y milisegundos al avanzar, pero no nanosegundos Android ni microsegundos inferiores al milisegundo. El selector fija segundos a cero. La resolución IANA usa tzdb del navegador, sin cambiar la zona que resuelve PHP.
- Fullscreen API progresiva con fallback CSS; no solicita sensores, no fuerza orientación del sistema ni añade controles de cambio de vista en inmersión.
- Persistencia de pantalla en sessionStorage y magnitud en localStorage. El mapa funciona sin consultas de datos después de cargar sus recursos (textura diferida); no se añadió caché offline/PWA global. La primera navegación requiere recursos HTTP: la instalación offline Android no tiene equivalencia automática en web.
- Se conservaron las particularidades de selección Android documentadas: toque no filtra alpha diurna, cambio temporal limpia estrella, toque sobre excepción retira su condición de localizada. Las reservas de etiquetas incluyen también ficha de constelación para evitar un solapamiento conocido, mejora web explícita.
- Integración común de navegación añadida al catálogo, con migración **manual**, aditiva e idempotente `20261109_star_map_menu`. **No ejecutada contra WEB_DB compartida.** Sin fila persistida, el menú público existente no muestra aún su tarjeta; la ruta directa funciona. La migración pasó en SQLite en memoria, nunca sobre la conexión real.

### Regresiones existentes

- `tests/site-navigation.php`: OK, fixture sólo en memoria, sin escrituras.
- `tests/photography-links.php`: OK; Planificador/Fotografía conservan sus contratos.
- `tests/site-menu.php` no pudo ejecutarse: el test heredado intenta `CREATE TABLE` en WEB_DB y la conexión de sólo lectura lo rechazó inmediatamente (SQLSTATE 25006/1792), antes de modificar datos. **No se habilitó escritura ni se reintentó.** No usar ese test en este entorno compartido. La migración nueva se valida únicamente en SQLite en memoria.


## Cierre local — 9 de noviembre de 2026

### Cobertura implementada

| Etapa | Estado y evidencia |
| --- | --- |
| Preparación/datos | Integridad original OK; SQLite readonly → JSON reproducible; 8406 identidades, 8387 puntos y 88 figuras. Licencias, procedencia y hash de proveedor conservados. |
| Motor | GAST y catálogo literal, nueve cuerpos topocéntricos geométricos, distancias/diámetros y fotometría, fracción lunar topocéntrica y limbo orientado por la tangente de cada proyección. |
| Render | Circular equidistante y perspectiva, clipping de horizonte/frustum, siete capas independientes, arcos de figuras, colisiones de nombres latinos, RGB/B−V y tamaños originales, selección y anillos. Fondo negro/realista y textura registrada diferida. |
| Interacción | Mouse, rueda, doble toque circular, arrastre, pellizco real en ambas vistas, teclas, resets y transición entre cámaras. Fichas, localización y encuadre (incluido bajo horizonte), pin de magnitud y Próxima. |
| Tiempo/estado | Nueve controles, repetición/aceleración, Ahora corto/largo, selector y rechazo DST, calendario IANA y dominio 1900–2100. Tiempo fijo/vivo de 30 s; sin timer cuando está fijo u oculto. Restauración de sesión y magnitud persistente. |
| Integración | Encabezado/lugar/reloj/SEO/recursos versionados comunes; ruta y metadatos en catálogo del menú; links de conjunciones independientes del resolvedor fotográfico, máximo canónico y token consumido una vez; atribuciones también en JSON editorial de Fuentes y créditos. |
| Calidad | Carga/error/reintento de catálogo, figuras y textura; cielo conservado ante fallo de capas; cálculos, búsqueda y fondos fuera del hilo UI; descartes por revisión y cachés de proyección/atenuación por escena. |

### Pruebas ejecutadas

- `python3 .../verificar_paquete.py`: OK, 118 archivos y hashes originales intactos.
- `python3 tools/build-star-map-catalog.py`: salida determinista y conteos correctos. No consulta servicios ni bases remotas.
- `tests/star-map-browser.py`: **7181 aserciones científicas/datos/tiempo OK**. Cardinales, inversas, frustum, arcos, área lunar, diez conteos de horizonte exactos, controles Sirius/Canopus/Betelgeuse/Polaris, nueve cuerpos en cinco lugares y tres épocas contra el proveedor fijado, eclíptica, DST/huecos/Apia/meses/límites, alias, magnitud, SQM, fondo, UV y 57 referencias fotográficas (28 reservadas).
- Mismo test: controles/hold, buscador, selección bajo horizonte, Próxima, filtros, modo 7/9 cuerpos, capas, textura diferida, restauración, teclado e inmersión. Layout real de Chromium en **1280×900, 800×600, 390×844, 328×568 y 844×390**, sin desbordamiento horizontal y con nueve botones alineados y Ahora centrado.
- `tests/star-map-states-browser.py`: OK. Entrada canónica con segundos/token/retorno, selector, encuadre Orion sin estrellas filtradas, desplazamiento/zoom, selección por toque real de cuerpo, interacción sin red tras cargar, pellizco circular centrado sin deriva y direccional sin giro accidental, errores forzados/reintentos independientes de catálogo, figuras y textura.
- `tests/star-map.php`: contratos públicos, entradas inválidas/retorno seguro, créditos editoriales y migración aislada. Ejecutado en `web-astro` normal y con `php -n`, sin depender de mbstring. **21 aserciones**, todas OK en ambas modalidades.
- Validación estática: `node --check` de los cuatro scripts propios y el proveedor (Node temporal de Playwright), `php -l` en Docker para PHP nuevo y archivos integrados, y `git diff --check`.
- Regresiones de navegación y enlaces fotográficos: OK. El test heredado de menú queda excluido por su intento de escribir en la base compartida; ver detalle anterior.
- Ninguna captura de pantalla. Verificación de navegador mediante DOM, estado, eventos reales y geometría; no inspección humana por imágenes ni comparación pixel a pixel con Android.
- Rendimiento indicativo en Chromium 124 headless **sin GPU**, escritorio 1280×900 y arrastre con Realista + textura: variante inicial por píxel p50 33,3 ms; con malla y cachés p50 **16,7 ms**, p95 **50,0 ms**, máximo **83,3 ms** entre rAF. No es benchmark de un teléfono, garantía de 60 FPS ni tiempo aislado del Worker. Herramienta de medición temporal en `/tmp/star-map-perf.py`.

### Límites y pendientes reales

1. **Alta visible en menú**: ejecutar posteriormente la migración manual `20261109_star_map_menu` sobre una base autorizada e independiente o en una futura entrega autorizada. No se ejecutó contra WEB_DB compartida; la ruta directa y los enlaces contextuales ya funcionan. La configuración administrativa conserva toda su autoridad sobre orden/visibilidad.
2. **Dispositivos/navegadores**: falta validación física táctil y visual en Android/iOS, Safari/Firefox y tecnologías de asistencia. Implementado y probado en Chromium 124; requiere Worker, Canvas 2D, Intl/IANA, dialog y OffscreenCanvas para el fondo. No hay certificación multiplataforma universal.
3. **Offline de arranque**: no hay instalación autónoma/offline fría equivalente a Android. Los cálculos y controles funcionan sin red una vez cargados sus recursos; la textura requiere su primera carga. No se alteró el SW dedicado a Push.
4. **Precisión temporal**: milisegundos JS, no nanosegundos. La base IANA del navegador puede tener revisiones distintas de la del hosting. La zona geográfica sigue resolviéndose exclusivamente en PHP.
5. **Equivalencia astronómica**: el proveedor es la misma versión y pasan los casos numéricos entregados. Las comparaciones de cuerpos con el mismo proveedor validan el adaptador, no son una efeméride independiente de JPL ni una ejecución nueva del binario Kotlin. No hay un juego externo de vectores Android completo en el paquete.
6. Permanecen los límites originales: catálogo de épocas mixtas, magnitudes estáticas, proxies sin flujo combinado, fondo ilustrativo y textura de registro aproximado. SQM geográfico, sensores, objetos adicionales y animación automática no estaban implementados en Android y no se agregaron.

### Cómo probar o continuar

- Abrir `http://127.0.0.1:18080/mapa-estelar.php` (o el host local equivalente), confirmar/elegir ubicación desde el encabezado. No se representa un lugar inventado si aún no fue confirmado.
- Opciones → Referencias / Localizar / Visualización. Mantener Ahora para ingresar fecha y hora. Pantalla completa sólo desde direccional; Salir/Atrás conserva estado.
- Los tests de navegador necesitan Playwright y un Chromium local accesible por CDP; variables `BASE_URL` y `CHROMIUM_CDP`. No requieren capturas. Entorno temporal utilizado: `/tmp/star-map-qa/`. El contenedor exclusivo de QA se detiene al finalizar.
- Para PHP: `docker exec web-astro php /var/www/html/tests/star-map.php` y `docker exec web-astro php -n /var/www/html/tests/star-map.php`.
- Los commits del mapa son selectivos: no incorporan modificaciones previas ni el paquete de referencia original, que permanece intacto en el workspace. No se publicó, desplegó, cambió `.env` ni alteró Android.

### Regla permanente

Se agregó a AGENTS.md el contrato de aislamiento del mapa (proveedor fijo, lugar/reloj central, giro literal compartido, datos offline y licencias), persistencia y restricción de migración en pruebas. También se documentó que el test heredado `tests/site-menu.php` no es seguro para WEB_DB compartida.


## Alta persistida del menú — instrucción explícita posterior del usuario

Ante «Directamente generá la fila en la configuración», se ejecutó únicamente
`runStarMapMenuMigration()` en una transacción, después de verificar host lógico,
`@@hostname`, `DATABASE()` y zona de sesión. Se insertó exactamente una fila:
`star_map`, grupo `explore`, orden `80`, visible público y administración.
No se ejecutó el registro general de migraciones ni se alteraron filas existentes,
`.env` o el modo global de sólo lectura; la escritura se habilitó sólo en esa sesión
CLI y se devolvió a sólo lectura al terminar. Una conexión nueva confirmó la fila
persistida y el default de sólo lectura activo. HTTP local confirmó la tarjeta en
Explorar. La preview local iniciada en el turno anterior se retiró completamente:
el acceso usa las tablas y el cargador comunes. Queda resuelto el pendiente de alta
del menú mencionado en el cierre original; no se desplegaron archivos.


## Mejora web de preferencias, eventos y suelo — 9 de noviembre de 2026

Adaptación del pedido Android: se reutiliza localStorage, no DataStore ni cambios
en Android. Implementado únicamente en la web, sin cambios de DB ni despliegue.

- Nuevos usuarios: figuras + nombres (máscara 96), fondo realista, Vía Láctea
  activada e intensidad 0,65 en vez de 0,55. Se refuerza su contraste visual con
  el control existente, sin alterar la textura ni el modelo atmosférico.
- `al.star-map.visual.v1` guarda capas, fondo, Vía Láctea/intensidad, instrumentos
  y suelo. Se conserva la clave de magnitud. El estado de pantalla usa versión 2
  bajo su clave anterior, con fecha/cámara/selección/token/pestaña, sin preferencias.
  Se migran las opciones válidas del estado legado de sesión antes de separarlas;
  false, cero y ajustes previos no se reemplazan por los defaults nuevos. La web
  anterior no guardaba esas opciones entre sesiones, por lo que sólo pueden
  recuperarse los valores que aún estén disponibles en el navegador.
- Conjunciones: misma fecha canónica y retorno; encuadre puntual Luna + planeta
  o estrella si el catálogo ofrece el objeto (sin añadir cúmulos nuevos).
  Eclipses solares: encuadre Sol + Luna; lunares: Luna. Se usa el máximo canónico
  entregado por el evento, no se sustituye por una oportunidad fotográfica ni se
  redefine como un contacto local. Enlaces con el icono común de estrellas en
  las acciones existentes y en tarjetas/detalle de Eclipses. Los diagramas
  especializados se conservan y la ficha contextual aclara el tamaño ilustrativo.
- «Mostrar suelo» está activado inicialmente. Desactivarlo habilita cámara
  direccional −90°..90°, selección/dibujo y referencias del hemisferio inferior;
  la línea del horizonte se sigue dibujando. La circular conserva recorte superior.
- La ficha de un objeto buscado bajo el horizonte ofrece «Ocultar suelo y mostrar
  objeto»: pasa a direccional y centra sus coordenadas reales sin mover el tiempo.
  El override dura en esa selección/página y en inmersión, pero termina al cerrar
  o sustituir la selección, cambiar el tiempo, recargar o pulsar Mostrar suelo.
  No se escribe como preferencia permanente. El botón superior permite recuperar
  el suelo; la casilla de Visualización permite una elección manual persistente.
- Se conservó el reloj que ya existía. No se añadieron modos acelerados, controles
  nuevos de tiempo real ni trayectorias planetarias.

### Validación acotada

- Sintaxis JavaScript (los tres scripts modificados): `node --check` OK.
- PHP en Docker: sintaxis de página/configuración/enlaces OK; `tests/star-map.php`
  normal y con `php -n`: **34 aserciones OK**, incluidos los dos tipos de eclipse,
  segundos canónicos, retorno seguro, tokens y SVG accesible.
- `tests/star-map-improvements-browser.py`: **12 aserciones puras** de defaults,
  migración/validación y geometría bajo horizonte; casos de persistencia en una
  página nueva, conservación de estado legado, separación de cámara y preferencias;
  conjunciones y ambos eclipses con retorno y token que no se reaplica: OK.
- El recorrido breve de suelo verificó dibujo real de Polaris bajo horizonte en
  Canvas, instante inalterado, preferencias intactas, restauración, elección manual,
  cámara negativa, circular e inmersión y ancho móvil 390 px: OK, sin errores JS.
  Se corrigió un error de sintaxis sólo en la instrumentación del test y se repitió
  únicamente ese caso con `--case ground`. Además, `--case event-below` confirmó
  que el encuadre contextual respeta suelo desactivado y centra la Luna real bajo
  el horizonte. No se repitieron los recorridos ya aprobados.
- Sin capturas ni recorridos exploratorios. Chromium headless local en el contenedor
  temporal `star-map-browser-review` permanece ejecutándose para continuación de QA;
  la página funcional está en `http://127.0.0.1:18080/mapa-estelar.php`. No se abrió
  ni modificó un emulador Android. Sigue pendiente una revisión visual humana en
  dispositivos físicos y otros motores de navegador.

Archivos del cambio: `assets/js/star-map-core.js`, `star-map.js`,
`star-map-worker.js`, `assets/css/star-map.css`, `mapa-estelar.php`,
`includes/star-map.php`, `includes/star-map-links.php`, `eclipses.php`,
`includes/eclipse-detail-component.php`, `tests/star-map.php`,
`tests/star-map-improvements-browser.py`, los helpers de lectura de estado de los
dos tests de navegador anteriores (adaptados sin repetir sus recorridos extensos),
esta documentación y la regla permanente
35 de `AGENTS.md`. No se incorporan modificaciones ajenas preexistentes.


## Sincronización de estrellas y fondo durante gestos — 9 de noviembre de 2026

La textura anterior se rasterizaba en el Worker y llegaba después de que Canvas
ya hubiera movido las estrellas. Aunque compartían la misma geometría, se
componían imágenes correspondientes a cámaras distintas durante el movimiento.

- Nuevo renderer progresivo nativo `assets/js/star-map-background.js`: WebGL
  rasteriza el fondo y la textura en el mismo requestAnimationFrame que compone
  las referencias, estrellas y cuerpos. La cámara no espera un viaje al Worker.
  Se reutilizan la malla de 40 columnas/24–64 filas, la matriz registrada, la
  cuantización de alpha y el modelo de colores originales, mediante helpers
  existentes. La malla se evalúa en JS y la interpolación/rasterización en GPU;
  efemérides y búsqueda siguen en el Worker. No hay nueva biblioteca ni cambios
  de coordenadas astronómicas, filtro, textura, preferencias o navegación.
- La textura sigue siendo diferida y validada por SHA-256. Mientras se carga,
  puede dibujarse el gradiente sin textura, pero siempre con la cámara del frame.
  Se conserva Reintentar ante errores. El backing store sigue el DPR permitido
  por el navegador/GPU y cachea el fondo cuando sus entradas no cambiaron.
- Si no hay WebGL/highp o se pierde el contexto, se usa el raster CPU existente
  con presentación atómica: conserva el frame completo anterior hasta contar
  con el fondo de la cámara pedida. Nunca dibuja estrellas nuevas sobre un fondo
  de otra cámara. Esta ruta puede responder más lentamente en equipos sin GPU.
- La cola CPU permite sólo un cálculo de fondo activo y una petición reciente
  pendiente, descartando bitmaps obsoletos; no acumula un cálculo por evento táctil.
- Script incorporado con versionado de assets en `mapa-estelar.php`. No se cambió
  el Worker científico, las fuentes ni las licencias.

Validación directamente relacionada, sin capturas:

- `node --check` de renderer y orquestador, `php -l` en Docker y `git diff --check`: OK.
- `tests/star-map-sync-browser.py`: arrastre y zoom en circular y direccional.
  WebGL: 32 poses observadas, 82.712 dibujos de puntos y **cero mezclas de cámara**;
  ningún request de raster de fondo al Worker durante esos gestos.
- Fallback forzado sin WebGL y mensajes de fondo demorados 140 ms: cero mezclas
  de cámara y como máximo un trabajo de raster en vuelo. Se comprobó la coherencia,
  no se afirma rendimiento de GPU para esa alternativa.
- Comparación GPU/CPU en memoria del mismo panorama registrado y modelo: 429
  componentes muestreados, señal máxima 24/255 (no sólo negro), diferencia máxima
  y media 0 en ese caso. Se reforzó esa comprobación y sólo se repitió el backend
  WebGL. No demuestra identidad por píxel en todos los drivers o dispositivos:
  la interpolación gráfica puede tener diferencias de redondeo/subpíxel.
- Chromium local de revisión se mantiene ejecutándose. No se hicieron capturas,
  despliegues, pruebas generales repetidas ni escrituras en DB.

Archivos: nuevo renderer, `assets/js/star-map.js`, `mapa-estelar.php`, test enfocado,
esta documentación y contrato permanente en AGENTS.md.


## Ampliación: fondo NASA, reproducción y trayectorias (2026-11-09)

Etapas completadas en implementación y verificación funcional local, sin despliegue ni cambios a catálogos o bases originales:

1. Preparar offline el EXR NASA 4096×2048 sin estrellas brillantes: WebP nativo sin desenfoque y fallback 2K, registro ecuatorial, hashes y atribución. Verificar dimensiones, orientación y carga selectiva.
2. Integrar Manual/Real/Acelerado (60×/600×/3600×), pausa y reanudación con reloj monotónico, suspensión en segundo plano y cálculos en Worker. Verificar que ediciones manuales detengan la reproducción y eventos conserven el instante.
3. Calcular curvas geocéntricas celestes por planeta en intervalos anclados de 1/3/6/12 meses, caché y proyección común al instante observado. Diferenciar retrogradación y pasado/futuro, fechas y selección de curva. Verificar Marte 2024–2025 e invariancia de cámara/intervalos.
4. Comprobación automatizada focalizada y breve revisión funcional desktop/móvil, sin capturas. Actualizar resultados y hacer commit local exclusivo de esta tarea.

La transferencia Android disponible (08/11) no contiene los nuevos modos ni trayectorias. El usuario confirmó que estas funciones todavía deben crearse. Se revisó la navegación IANA existente; las nuevas funciones se desarrollaron a partir del contrato explícito del pedido, con adaptación al Worker y la UI web existentes. No hay una implementación Android equivalente nueva contra la cual comparar.


### Implementación y decisiones

- Fondo: `tools/build-star-map-nasa-background.py` convierte offline el [EXR ecuatorial NASA](https://svs.gsfc.nasa.gov/4851/) a sRGB/WebP calidad 94. Resolución nativa 4096×2048, 3.330.884 bytes; variante 2048×1024, 639.010 bytes. El EXR original de 36,4 MB queda exclusivamente en `/tmp`, no se sirve. Sin desenfoque, denoise ni eliminación adicional de estrellas. NASA omite los componentes brillantes Hipparcos/Tycho: queda luz de estrellas débiles. El recurso anterior y sus avisos ESO se conservan como procedencia, pero no se cargan.
- Registro nuevo `StarMapCore.celestialUV`: RA 0 en el centro, RA creciente a izquierda, norte arriba. GPU y CPU usan los mismos ejes ecuatoriales literales del catálogo. No usar la matriz empírica del antiguo panorama ESO. `milky-way-nasa.json` registra URL, hashes y receta; `milky-way-nasa-NOTICE.txt`, el diálogo y `content-data/fuentes-y-creditos.json` conservan atribuciones NASA/GSFC/SVS y ESA/Gaia/DPAC. Se revisaron las [condiciones NASA](https://www.nasa.gov/nasa-brand-center/images-and-media/); no se atribuye a este recurso la licencia CC BY del anterior panorama.
- Sólo se descarga la variante necesaria, de forma diferida al mostrar Vía Láctea. GPU: 4K si admite texturas 4096 y no informa memoria de dispositivo ≤2 GB; en caso contrario 2K. CPU: siempre 2K. Aproximadamente 24 MiB RGB de textura GPU 4K / 8 MiB RGBA de muestreo CPU 2K, además de canvas y buffers existentes. Integridad SHA-256 antes de usar. OpenEXR/NumPy/Pillow son herramientas offline, sin nuevas dependencias de producción.
- Tiempo: `StarMapTime.Playback` ancla el tiempo acelerado a `performance.now()`, con 60×/600×/3600×; tiempo real consume exclusivamente el reloj central `siteTimeContext`. Máximo una actualización real/segundo o cinco aceleradas/segundo; las solicitudes de escena tienen backpressure. Una CPU ocupada completando su fondo retrasa el siguiente tick, evitando hambre de cuadros. Pausa/manual/página oculta no mantienen timer de reproducción. Al volver del segundo plano se reancla el acelerado al último instante; tiempo real vuelve al reloj actual. Los cambios manuales y la selección de curvas pasan a Manual. «Ahora» conserva su seguimiento real existente. Cámara y zoom nunca se recentran por un tick.
- Persistencia: selección de planetas y período en las preferencias visuales existentes, validando y conservando elecciones anteriores; modo/velocidad, instante y anclas en sessionStorage. La reproducción acelerada se restaura pausada al recargar. Todo enlace contextual válido inicia Manual, sin reaplicar un token consumido ni sobrescribir una edición anterior de fecha.
- Trayectorias: siete planetas, independientes y desactivados inicialmente; seis meses por defecto, alternativas 1/3/12. Cada activación ancla su intervalo en el instante mostrado; cambiar expresamente el período reancla los activos. Se guardan anclas por planeta en la sesión y no se deslizan durante reproducción, cambios manuales ni selección de la curva. El intervalo total usa meses civiles IANA, con extremos centrados en ±N/2 meses para N par; para 1/3 se toma −15 días civiles adicionales al inicio y se suman N meses civiles. Los extremos se recortan al dominio 1900–2100 existente.
- Cálculo en Worker: `GeoVector(..., true)` geocéntrico EQJ con aberración, luz retardada del proveedor fijado y muestreo de 12 horas para Mercurio / 24 horas para los demás. Caché de hasta 14 curvas totales, identificadas por planeta/extremos. Yields cada 24 muestras y cancelación de solicitudes obsoletas. Todas las muestras se rotan juntas mediante `Rotation_EQJ_EQD` al instante observado y luego al horizonte del observador: nunca se calcula el horizonte a la fecha de cada muestra. Esto conserva el lazo respecto del cielo y evita trayectorias de rotación diaria.
- Directo/retrógrado se obtiene del signo de la diferencia central de longitud eclíptica desenrollada. Directo: color del planeta; retrógrado: ámbar y mayor grosor. Pasado tenue, futuro brillante, con división en el instante mostrado. Marcas mensuales discretas con colisiones y franjas libres para controles. Selección por proximidad a segmentos visibles, con interpolación del tiempo dentro de la muestra; el nuevo instante se recalcula con efemérides completas. El filtro Simple vista/Con instrumentos y los cuerpos topocéntricos existentes se conservan separados de la capa de curvas.
- La UI añade dos pestañas al panel plegable existente (Tiempo / Trayectorias), fecha manual explícita y reproducir/pausar junto al reloj. Sin panel permanente adicional. Se conserva el suelo opcional, ambas proyecciones, búsqueda, eventos y modo inmersivo.

Archivos principales: `mapa-estelar.php`, `includes/star-map.php`, `assets/js/star-map{,-core,-time,-worker,-background}.js`, `assets/css/star-map.css`, recursos `assets/data/star-map/milky-way-nasa-*`, generador offline y créditos editoriales. Tests nuevos: `tests/star-map-playback-browser.py`; se actualizaron expectativas de créditos/preferencias y configuración de textura en los tests previos, sin ejecutar sus recorridos amplios.

### Validaciones ejecutadas

- Sintaxis JavaScript con Node local temporal; `php -l` en `web-astro` para la página. `tests/star-map.php`: **34 aserciones OK**, con PHP normal y `php -n`; exclusivamente contratos puros y SQLite aislada, sin tocar WEB_DB.
- `tests/star-map-playback-browser.py`: **27 aserciones puras OK** sobre reproducción, registro NASA, IANA, intervalos y preferencias; Chromium local con WebGL: exactamente una descarga 4K de 3.330.884 bytes y subida de textura con hash validado. Duración observada de descarga local ~153 ms, no extrapolable a Internet o móviles físicos.
- Mismo test funcional: modos Manual/Real/Acelerado, tres velocidades, pausa/reanudar, detener al editar, reloj central y cámara estable: **OK**. Se ajustó el ancla monotónica para comenzar inmediatamente al pulsar; se repitió sólo `--case playback`: **OK**.
- Curvas: siete planetas y cuatro períodos, caché sin nuevas solicitudes durante reproducción, intervalo/cámara invariantes, curva estable pausada y selección para cambiar fecha: **OK**. Marte: muestras retrógradas desde **2024-12-07T03:00Z hasta 2025-02-23T03:00Z**, coincidentes al día con [NASA Night Sky Notes enero 2025](https://science.nasa.gov/solar-system/skywatching/night-sky-network/jan2025-night-sky-notes/). Curva de seis meses: 183 puntos, con tramos directos a ambos lados.
- `--case mobile`: **OK**, viewport 390×844 y 844×390, panel dentro del ancho, sin scroll horizontal e inmersión en ambas orientaciones. El primer recorrido completo detectó un selector ambiguo del test al estar ya en direccional; se especificó `button[data-view]` y se comprobó sólo el caso móvil afectado. No fue un defecto del mapa.
- `--case cpu`: **OK**, WebGL deshabilitado, fondo 2K en Worker, avances acelerados sin atascar la cola y composición completa. La solicitud CPU incluye un snapshot mínimo de su escena para que un cálculo nuevo no invalide su fondo en curso.
- Evaluación offline de la textura: **PSNR sRGB 42,31 dB** frente al EXR convertido sin comprimir; 4K sin resampleo espacial. Registro físico de referencia: centro galáctico RA 266,4051° / Dec −28,936175° en píxel (3112,1353), luminosidad media RGB ~0,35; parches de polos galácticos ~0,04–0,05. Complementa las pruebas analíticas de centro, ecuador y polos, sin ajuste empírico del mapa.
- Error de interpolación celeste medido en todos los puntos medios del intervalo 16/10/2024–16/04/2025: Mercurio ≤21,464″, Venus ≤18,937″, Marte ≤6,267″, Júpiter ≤1,546″, Saturno ≤0,793″, Urano ≤0,400″, Neptuno ≤0,261″. La posición del cuerpo en el instante elegido siempre se calcula sin esa interpolación.
- Diferencia geocéntrico de curva / topocéntrico del cuerpo a 16/01/2025 03Z, Buenos Aires: entre 0,285″ y 13,043″ para los siete planetas. Se conserva esta separación de modelos para evitar oscilaciones por paralaje diario en la curva de movimiento celeste. No es una simulación de contactos, ocultaciones ni astrometría de alta resolución.

### Límites, diferencias y continuación

Las nuevas funciones se crearon aquí; no se modificó Android y no hay código Android nuevo contra el cual verificar paridad. Se mantuvieron su navegación civil IANA y las convenciones del mapa existente. La Web utiliza Canvas/WebGL progresivo + Worker, sessionStorage/localStorage y el reloj central, sin arquitectura Android/DataStore.

Las pruebas fueron automatizadas y funcionales en Chromium local con escritorio y emulación de tamaños móviles, no inspección visual humana ni prueba en un teléfono físico. No se generaron ni guardaron capturas. Queda revisión visual manual de definición/contraste en los dispositivos reales y comportamiento en navegadores distintos de Chromium. No se afirma rendimiento de red o GPU de esos equipos. La variante 4K sigue siendo finita: a aumentos grandes puede verse su resolución, sin incorporar recursos 8K/16K. No hay tareas funcionales solicitadas conocidas pendientes; el muestreo y la diferencia geocéntrica están cuantificados arriba.

Para probar: abrir el entorno local en `http://<mini-PC>:18080/mapa-estelar.php` con ubicación confirmada. En Opciones → Tiempo elegir modo y velocidad; reproducir/pausar junto al reloj. En Opciones → Trayectorias elegir planetas/período; tocar la curva cambia a Manual. Para Marte usar 16/01/2025 y seis meses. Navegador de revisión local mantenido abierto (CDP 19223), sin despliegue. El generador se ejecuta sólo offline con el EXR NASA y sus dependencias temporales. Pruebas focalizadas: `/tmp/star-map-qa/bin/python tests/star-map-playback-browser.py --case <pure|texture|playback|paths|mobile|cpu>`; `all` cubre los cinco primeros. No repetir la batería completa por cambios ajenos.


## Revisión SEO del mapa (2026-11-10, hora de Buenos Aires)

Revisión HTTP de producción: página accesible, `robots=index, follow`, título, descripción y canonical `https://aquellaslunas.com.ar/astro/mapa-estelar.php` presentes. El robots.txt local no bloquea la ruta. Se encontró ausente en el sitemap público servido por el hosting y en la lista estática local de herramientas. Se agregó `/mapa-estelar.php` a `sitemap.php`, conservando la fachada común de SEO y las entradas dinámicas de artículos; `tests/sitemap.php` exige una única entrada canonical del mapa. No se modificó producción. Esta revisión comprueba capacidad de indexación, no presencia efectiva en el índice de Google ni acceso a Search Console.

Validación: `docker exec web-astro php /var/www/html/tests/sitemap.php` → Sitemap público OK; `docker exec web-astro php -n /var/www/html/tests/seo.php` → SEO técnico OK. Sin escrituras de catálogo ni despliegue. Para publicar la corrección basta actualizar `sitemap.php`; la URL pública sigue siendo `/astro/sitemap.xml`.
