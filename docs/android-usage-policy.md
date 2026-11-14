# Política de niveles Android

## Ampliación del mapa: catálogo 2 — 10/11/2026

Estado vigente: el administrador registra 49 capacidades. Ocho grupos nuevos del mapa, predeterminados en Completo: `map.advanced-layers`, `map.magnitude`, `map.ground`, `map.milky-way-controls`, `map.stations`, `map.comets`, `map.playback`, `map.planet-trails`. Las capacidades habilitan controles; sin permiso Android deriva magnitud 4, suelo visible, Vía Láctea 70 % con Realista y ausencia efectiva de capas avanzadas/estaciones/cometas/reproducción/trayectorias. No modifica la elección local de nivel, preferencias avanzadas ni Simple vista/Con instrumentos.

`GET usage-policy.php?catalog=2` entrega catálogo 2/mínimo Android 12, esquema 1. La URL sin parámetros mantiene catálogo 1/mínimo 9 y exactamente 41 reglas. Se valida el catálogo canónico 1 o 2 completo antes de proyectar. `androidUsageProject` conserva revisión, fechas, reglas compartidas y filtros: agrega defaults registrados al subir y recorta sólo los ocho IDs nuevos al bajar. Cada representación usa ETag propio. Otros parámetros se rechazan. No se reescribe la semilla ni una revisión publicada: si no hay estado se proyecta la misma revisión 1. La próxima edición administrativa publica revisión creciente de catálogo 2; restaurar una versión 1 también crea otra revisión con los defaults nuevos. Historial y backups conservan documentos originales.

Archivos adicionales protegidos: `content-data/android-usage-policy-default-v2.json` y `android-usage-catalog-v2.json`. Los JSON de catálogo 1 siguen intactos. No hay migración destructiva ni escritura en GET. La app nueva mantiene su caché independiente y puede bootstrapear una copia 1 validada sin reutilizar su ETag ni frescura. La política remota sigue fijándose al entrar a una pantalla.

Validación: 36 comprobaciones aisladas tanto con PHP normal como con `php -n`, incluidas proyección ida/vuelta, compatibilidad, restauración, estado corrupto y archivos anteriores preservados. Admin autenticado: 49 reglas + tres filtros, CSRF inválido 403 sin publicaciones. HTTPS de producción: revisión 1 en ambos catálogos, documento y ETag antiguo intactos, ambos 304 vacíos, ETag cruzado 200, consultas desconocidas 400, admin 303, storage/content-data 403.

Despliegue dirigido: cinco archivos (dos nuevos JSON, helper, admin y endpoint), sin DB ni estado productivo. Respaldo `/srv/proyectos/astronomia/backups/usage-policy-20261110T182558Z/`. Script `scripts/deploy-sky-map-policy.py`, TLS validado, backup/hash y verificación exacta de bytes. No se publicaron formularios de prueba en producción.

## Antecedentes: implementación inicial del catálogo 1


Implementación y despliegue dirigido: 10/11/2026. La clasificación inicial y el inventario completo están en el proyecto Android `docs/niveles-uso.md` y `docs/relevamiento-niveles-uso.md`.

## Contrato y administración

GET público HTTPS `/astro/android/v1/usage-policy.php`: esquema 1, catálogo 1, revisión 1 inicial, compatibilidad mínima Android 9; 41 IDs cerrados. Reutiliza contratos, cuotas y representación HTTP del módulo Android. ETag/304 y `public, no-cache, max-age=0, must-revalidate`; no consulta DB, FastAPI ni mini PC. Sólo GET sin parámetros. Expiración indica actualización debida, nunca bloqueo offline. Publicar una revisión no cambia el nivel elegido por el usuario.

Administración en `/astro/admin/android/usage-policy.php`, enlazada desde Android; sesión, POST, CSRF, navegación y estilos existentes. Nivel mínimo acumulativo basic < photography < complete, ocultación global, filtros lunares predeterminados acumulativos y restauración como nueva revisión. No permite agregar rutas ni capacidades desconocidas.

Defaults: Inicio completo desde Básico salvo cráteres Completo y detalle lunar globalmente oculto. Hoy: luz/eventos/meteorología Básico; fecha/resumen Fotografía; recorrido Completo. Noche: límites/destacados/encuentros/meteorología Básico, fechas Fotografía, cráteres/planetas/estrellas Completo, detalles astronómicos globalmente ocultos. Calendario/lunares/eclipses y Mapa/Trivias/fecha favorita/Luna interactiva/Contenidos Básico; Planificador/Fotografía desde Fotografía; planetas/Sistema Solar/satélites desde Completo.

Los archivos `content-data/android-usage-catalog.json` y `android-usage-policy-default.json` registran etiquetas y snapshot completo. Los filtros básicos son CONJUNCTION/PHASE/ECLIPSE; Fotografía añade EARTHSHINE/SOLAR_NEARNESS; Completo añade APSIS/NODE/LIBRATION. Las categorías no se restringen: el usuario Android puede elegir cualquiera.

## Almacenamiento y recuperación

`includes/android/usage-policy.php` implementa validación y `AndroidUsageStore`. Sobre propio en `storage/android-usage-policy/state.json`, con vigente y últimas 100 anteriores, protegido por la regla Apache de storage y excluido del despliegue. GET sin estado sirve semilla inmutable revisión 1 sin escribir. No hay tablas, migraciones o inicialización de configuración ajena.

Publicación: flock, revisión esperada, validación completa, temporal/fsync/rename. Antes de cambiar el vigente se escribe `previous.json` con el sobre anterior. Directorio 0700 y archivos 0600. Un estado corrupto falla: no se toma por ausente ni se restaura semilla encima. Restaurar desde admin publica revisión creciente y conserva historial; no reemplazar manualmente un archivo por una revisión vieja que Android rechazaría.

Compatibilidad y reglas se validan antes de publicar. Conservar exactamente catálogo y sus IDs; nuevos puntos Compose requieren nueva versión Android y evolución explícita del catálogo. La política es independiente de weather/comments, contenidos editoriales y menú web.

## Pruebas y despliegue

`docker exec web-astro php /var/www/html/tests/android-usage-policy.php` y variante `php -n`: 23 comprobaciones cada una. Almacenamiento temporal aislado: defaults, rechazo de claves/tipos/filtros/compatibilidad, revisión esperada, publicación, backup, restauración creciente, preservación ante fallo, ETag débil/fuerte y corrupción.

`docker exec -u www-data web-astro php /var/www/html/tests/android-usage-http.php`: sesión sintética local eliminada al terminar, GET autenticado 200 con 41 reglas y tres grupos de filtros, POST sin CSRF 403; sin publicaciones reales.

`scripts/deploy-android-usage-policy.py` publica sólo seis archivos mediante FTPS TLS validado y credencial del entorno existente, sin imprimir secretos, y copia el índice administrativo productivo antes de agregar su enlace. Verifica protección de storage/content-data, crea backup con hashes y comprueba bytes transferidos; revierte archivos si falla transferencia. No publica storage ni un mirror general del checkout. No hay migración persistente productiva; primera edición administrativa creará su sobre propio.

Destino operativo verificado: hosting `/home/aquellaslunascom/public_html/astro`, no checkout Docker. Respaldo previo: `/srv/proyectos/astronomia/backups/usage-policy-20261110T165445Z/`. Publicados helper, dos JSON protegidos, admin de niveles, endpoint e índice administrativo. No se alteraron reglas operativas ni se enviaron formularios de prueba en producción.

HTTPS público comprobado: 200 JSON, revisión 1, 41 reglas, catálogo 1/mínimo 9; ETag/304 vacío; error de parámetro 400; admin anónimo 303; storage y content-data 403. El seed es la revisión publicada mientras no haya ediciones administrativas. No se afirma haber probado una publicación administrativa en el hosting: las escrituras se probaron aisladas localmente.

## Presentación administrativa de capacidades

La edición mantiene un único formulario completo, organizado en Inicio (portada,
Hoy y Esta noche), Eventos (calendario, Eventos lunares y eclipses) y Explorar
(resto de herramientas). Las capacidades transversales se ubican según su pantalla
principal: avisos, actualización y resúmenes en Inicio; filtros lunares en Eventos;
controles del mapa y accesos a herramientas en Explorar, sin duplicar capacidades.
Cada pantalla usa un acordeón nativo inicialmente cerrado. Las pestañas sólo
ocultan paneles y conservan controles y valores en el DOM; sin JS quedan las tres
áreas disponibles. Los IDs se consultan en el tooltip del nombre.

«Ocultar para todos» deshabilita el selector conservando su nivel mediante un
input oculto habilitado únicamente en ese estado. Los paneles o grupos cerrados
no deshabilitan sus controles. No cambian catálogo, validación, publicación,
revisiones, filtros ni almacenamiento. Verificación de interacción y geometría
responsive sin capturas: `tests/android-usage-browser.py` con sesión local temporal.

Despliegue de esta presentación: 10/11/2026, únicamente admin y sus dos recursos
nuevos, por FTPS con TLS validado, backup y comprobación exacta de bytes remotos.
Respaldo local protegido: `storage/usage-ui-deploy-backup-20261110T201613Z/`.
Estado persistido sin cambios; ambos catálogos conservan revisión 1, documento y
ETag idénticos, con 304 vacío. Admin anónimo 303; estilos compartidos 200.
Pruebas locales: PHP lint; 36 comprobaciones aisladas con PHP normal y `php -n`;
GET autenticado/CSRF; Chromium para 49 capacidades/16 grupos, teclado, FormData,
ocultación y recuperación de nivel, fallback sin JS y anchos 1440/768/390/320.
No se generaron capturas ni publicaciones de prueba. La navegación autenticada
se probó localmente; no se abrió sesión ni se publicó/restauró en el hosting.
