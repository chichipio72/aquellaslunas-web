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
