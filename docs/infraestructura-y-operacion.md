# Infraestructura y operación

## Arquitectura actual

```text
Usuario → Cloudflare → hosting cPanel/LiteSpeed → PHP 8.5
                                     ├─ motor portable PHP
                                     ├─ MySQL/MariaDB WEB_DB
                                     ├─ archivos/JSON/assets locales
                                     └─ servicios externos puntuales
                                        (API Python sólo si se selecciona o como fallback)
```

El navegador consume páginas y proxies del mismo origen. No conoce la URL de la
API FastAPI ni credenciales. Producción no usa Docker. El motor PHP es la fuente
predeterminada de `daily`, `range`, `directions`, `moon/instant`,
`altitude-profile` y `tonight`; la fuente alternativa es fallback simétrico.
Los eventos tienen selección separada por grupo (`api`, `database`, `php`,
`auto`, `compare`) y por ello una configuración productiva en `api` sí conserva
dependencia de la mini PC.

## Arquitectura histórica de la API

La API en `/srv/proyectos/astronomia/api` se construyó para centralizar efemérides
con FastAPI, Skyfield, DE421, kernels de orientación lunar y generadores de
eventos. Calcula datos diarios y por rango, direcciones, perfiles, Luna
instantánea e imagen, visibilidad nocturna, eventos, eclipses y un endpoint
experimental de tránsitos lunares satelitales. PostgreSQL 17 almacena
`astronomical_events`, ejecuciones de generadores y mapas/metadatos; no almacena
la configuración editorial de la web.

Endpoints observados: `/`, `/ping`, `/v1/health`, `/v1/moon/instant`,
`/v1/moon/image`, `/v1/astronomy/daily`, `/directions`, `/altitude-profile`,
`/range`, `/events`, `/tonight`, `/satellite-lunar-transits` y endpoints locales
derivados declarados en el mismo router. Su README es la fuente contractual.

Históricamente el hosting llegaba server-side a esta API mediante un hostname
publicado por Cloudflare Tunnel. Ni el tunnel ni `cloudflared` están en Compose;
dominio, credencial y políticas son configuración externa. El navegador nunca
debía acceder directamente. Hoy la API sigue activa en la mini PC para
comparación, fuentes configurables y fallback, pero no es necesaria para los
contratos generales cuando PHP funciona y está seleccionado.

## Contenedores observados

| Contenedor/servicio | Imagen/base | Puerto/red/volumen | Desarrollo | Producción | Estado |
|---|---|---|---|---|---|
| `web-astro` / `web` | build `php:8.5-apache` | `18080:80`; bind del repo a `/var/www/html` y su ruta absoluta | sí | no | activo, principal local |
| `api-astro` / `api-demo` | build `python:3.14-slim` | `18000:8000`; redes `api_default` y externa `servicios_backend` | opcional para fallback/comparación | sólo si una fuente usa API | activo, legado operativo |
| `postgres` | `postgres:17` | `5432`; red externa `servicios_backend` (también compartida con otro proyecto) | API/eventos | no para el motor PHP; sí para API | activo, Compose fuera del repo API |

El Compose web no define DB. `WEB_DB` y `STORE_DB` son conexiones externas
MySQL/MariaDB. No se atribuyen a Aquellas Lunas los demás contenedores activos de
la máquina.

## Producción y despliegue

- URL y ruta documentadas: `https://aquellaslunas.com.ar/astro/` y
  `/home/aquellaslunascom/public_html/astro`.
- Hosting con reglas compatibles con Apache. En el diagnóstico web Android del
  31 de octubre de 2026 se comprobó PHP 8.5.12 con SAPI LiteSpeed, timeout de
  ejecución de 30 s y memoria de 512 MiB; la documentación previa lo describía
  como Alt-PHP/CGI-FastCGI.
- Configuración privada esperada:
  `/home/aquellaslunascom/config/astronomia.php`, fuera de `public_html`.
- Publicación: `scripts/desplegar.sh`, FTPS explícito, sin `--delete` y con dry
  run. `vendor/` sólo se incluye con `--include-vendor` para Web Push.
- La auditoría de septiembre no comprobó producción. La etapa Android del
  31 de octubre sí verificó sus rutas y conexión MySQL; esto no acredita el
  despliegue de todos los demás cambios del árbol local.

### Operación de los servicios Android

Los tres GET públicos `/astro/android/v1/config`, `/weather` y `/notices` operan
íntegramente en este hosting, sin credenciales de cliente y sin capacidad para
editar datos publicados. `/astro/admin/android/` usa la sesión administrativa y
POST con autorización/CSRF para las modificaciones. Los avisos Debug no son
confidenciales: channel=debug es público. Las conversaciones futuras exigirán
una capa de autenticación y autorización independiente, todavía no implementada.

La conexión WEB_DB se confirmó contra la identidad MySQL prevista: MariaDB
11.4.13, InnoDB, consultas preparadas nativas y zona de sesión SYSTEM. Se aplicó
la migración aditiva de las tres tablas Android y se publicó la revisión inicial
1. min_version_code permanece provisionalmente en 1. No se modificaron otros
módulos ni credenciales, y desarrollo conserva su protección de sólo lectura.

JSON, cURL, PDO/pdo_mysql y OpenSSL se comprobaron disponibles. Open-Meteo se
consulta por HTTPS desde PHP, con diez segundos de timeout total. La caché y los
contadores se guardan en un directorio temporal privado del hosting con locks y
reemplazo atómico; los datos duraderos se guardan en WEB_DB. La caché admite
respaldo de seis horas ante fallos, sin renovar su fecha; no necesita cron nuevo.

Las rutas sin extensión requirieron sustitución absoluta en .htaccess. Se
verificaron config 200/304, avisos 200, weather 200 con 168 horas y 400 para
parámetros inválidos, administración autenticada 200 y anónima 303. No se auditó
la configuración completa de Cloudflare ni se probó la integración Android.
Detalle y procedimientos: [Servicios Android](android-services.md).

## Configuración y credenciales (sólo ubicaciones)

| Archivo/ubicación | Entorno | Uso | Repositorio/ignore |
|---|---|---|---|
| `web/.env` | local | entorno, API, DB, Push, tienda, Mercado Pago y opciones | fuera de Git por `.gitignore` |
| `web/.env.example` | plantilla | nombres y ejemplos no sensibles | versionado |
| `api/.env` | mini PC | PostgreSQL y opciones API | fuera de Git por el `.gitignore` de API |
| `/home/aquellaslunascom/config/astronomia.php` | producción | API, DB, VAPID, administración, tienda y pagos | externo al repo y document root |
| credenciales FTPS consumidas por `scripts/desplegar.sh` | operación local | publicación cPanel | consultar el script/documentación; no registrar valores |
| configuración Cloudflare/Tunnel/Access | cuenta Cloudflare | DNS, proxy y posible acceso a API | externa; no hay archivo local verificable |
| `astronomy-engine/cache/satellite/tle-cache.json` | runtime | TLE públicos, no credenciales | ignorado por Git |

El ID público GA4 vive en `includes/analytics.php`; no es una credencial. No se
deben copiar valores de los archivos privados a documentación, HTML o logs.

## Cloudflare

El sitio público está documentado detrás del proxy Cloudflare y usa HTTPS. La
API fue publicada históricamente mediante Tunnel para llamadas PHP server-side.
No existen en los repositorios archivos que demuestren el estado actual de DNS,
modo SSL, certificados de origen, Page/Cache Rules, redirects, WAF, Analytics,
Access o Zero Trust. Deben auditarse en el panel externo. Compose no contiene
`cloudflared`; la API local sólo publica el puerto 18000 del host.

La auditoría de septiembre acreditó sólo los headers y URLs definidos localmente.
La etapa Android del 31 de octubre verificó además HTTPS y respuestas 200/304 con
ETag y Cache-Control a través del dominio público. Esa evidencia puntual no
acredita reglas internas de Cloudflare ni sustituye la auditoría de su cuenta.

## Scheduler y migraciones

La segunda etapa privada de [fotografías del widget](fotografias-widget-publicaciones.md)
reutiliza este mismo cron: concilia publicaciones después del lock común, con
migración manual no bloqueante y fallo independiente de FCM/avisos. Su despliegue
fue verificado el 07/12/2026 UTC; no agregar otro cron. Se confirmó la cadencia
existente de un minuto y las transiciones manual/programada/automática reales.
La tarea registra su éxito en `scheduled_task_status.widget_photo_publications`.
El estado público y la descarga revocable se describen en el
[contrato Android](widget-fotografias-api-v1.md) y el
[informe de producción](fotografias-widget-despliegue-2026-12-07.md).

El cron debe invocar por CLI `scripts/run-scheduled-tasks.php`. El comando exacto
documentado para cPanel usa el PHP 8.5 de CloudLinux y timezone
`America/Argentina/Buenos_Aires`, pero debe confirmarse en producción. El script:

1. toma un lock no bloqueante en el directorio temporal;
2. crea tablas de control si faltan;
3. valida y ejecuta en orden migraciones `automatic` de
   `scripts/migrations/registry.php`;
4. bloquea los jobs si hay una migración manual marcada como bloqueante;
5. ejecuta un ciclo común de pruebas programadas y notificaciones astronómicas;
6. persiste inicio/fin/éxito/error sanitizado y escribe resumen UTC a stdout.

No hay reintentos internos: la siguiente ejecución del cron vuelve a evaluar.
El registro actual incluye migraciones Push, trazabilidad, menú, plantillas de
widgets, fotografía, entradas nuevas de menú y `20261031_android_services`.
La migración Android se aplicó directamente con autorización; no se debe confundir
ese hecho con haber comprobado una ejecución posterior del cron. Para transferir
migraciones nuevas deben actualizarse tanto la allowlist como las órdenes FTPS
explícitas de `scripts/desplegar.sh`.

`scripts/update-satellite-tles.php` es una tarea CLI independiente y fuerza una
descarga de ISS y Tiangong. El proveedor normal usa caché JSON con lock y TTL de
6 h; valida formato, checksum/catálogo mediante `TleParser` antes de reemplazar.
Si una resolución normal no puede actualizar, conserva el último TLE válido sin
límite duro, pero marca advertencia sobre la época a >24 h y baja confianza a
>72 h. El descargador PHP usa 8 s por defecto y conexión de hasta 4 s.

## PWA y Web Push

`manifest.webmanifest` fija identidad, scope y start URL `/astro/` e iconos
locales. `service-worker.js` atiende exclusivamente `push` y
`notificationclick`; no hay precache, caché offline ni actualización de assets.
`assets/js/install-prompt.js` adapta instalación normal, iOS y navegadores
embebidos, y emite eventos GA4.

Las suscripciones anónimas, configuración por dispositivo, preferencias,
catálogo de tipos, pruebas, historial y estado técnico viven en `WEB_DB` mediante
migraciones `web-push-*`. VAPID pública llega al navegador; la privada sólo al
servidor. Tipos comprobados: `moonrise`, `eclipse`, `lunar_conjunction`,
`satellite_transit` (ISS/Tiangong según evento) y `test` administrativo. Comparten
programación, No molestar, deduplicación y envío. `minishlink/web-push` llega por
Composer; `vendor/` no se versiona ni se despliega salvo opción explícita.

## Servicios externos

| Servicio | Uso | Criticidad/fallback |
|---|---|---|
| API FastAPI de mini PC | fuente/fallback astronómico configurable | prescindible para contratos migrados si PHP está seleccionado; requerida para tipos sin fallback o configuración `api` |
| MySQL/MariaDB `WEB_DB` | contenido, menú/config, Push y eventos persistidos | crítico para esas áreas; cálculos puros PHP no dependen de DB |
| MySQL/MariaDB `STORE_DB` | catálogo, pedidos y pagos de tienda | crítico sólo para tienda/galería comercial |
| CelesTrak | TLE ISS/Tiangong | caché local y último TLE válido como fallback |
| OpenStreetMap/Nominatim | mapa/geocodificación | ubicación por coordenadas sigue siendo posible; fallos se degradan |
| dataset local timezone-boundary-builder | zona IANA desde coordenadas | local, sin red; parte crítica del contexto de ubicación |
| Open-Meteo | nubosidad | mejora no crítica; se omite ante fallo y usa caché de sesión 30 min |
| Google Analytics 4 | métricas | no crítico; ID público fijo, sin consentimiento implementado en código observado |
| Mercado Pago | checkout/webhook de tienda | crítico sólo para compra; integración server-side |
| CDNs/Three.js | visualizaciones 3D | revisar assets vendor locales; cada superficie define fallback visual |



## Despliegue del módulo de comentarios Android

Nueva API autenticada bajo `/astro/android/comments/v1/`, administración privada
`/astro/admin/comentarios/` y tres tablas propias: desplegadas y migradas en
producción con checksum, integridad referencial y pruebas HTTPS verificadas. Su funcionamiento depende del hosting PHP/MySQL y de
Firebase sólo para notificaciones opcionales, sin dependencia de la mini PC.
No modifica configuración, avisos o meteorología públicos.

La migración aditiva `20261101_android_comments` se añadió al registro explícito
y a las dos listas de transferencia FTPS. Las respuestas de conversaciones son
privadas/no-store, con controles nginx y LiteSpeed específicos del prefijo nuevo.
Para publicar hay que verificar que el proxy entregue Authorization y no almacene
respuestas de otros usuarios. No se repitieron diagnósticos generales del hosting.

FCM quedó configurado el 31/10/2026 (Argentina) mediante la ruta privada
android_comments_fcm_credentials_path, sin modificar .env. El JSON está en
firebase-private fuera de public_html y conserva 0600. OAuth2 y FCM HTTP v1
respondieron correctamente; messages:send se probó con validate_only=true,
sin entrega. El cron existente registró android_comments_fcm=success a las
02:14:02 UTC del 01/11, comprobando lectura de la credencial y del directorio
privado. El ciclo corre antes de migraciones ajenas: no se ejecutaron ni
corrigieron módulos ajenos. No había tokens con consentimiento ni mensajes
pendientes; falta la prueba de recepción en una instalación Android de prueba y
contrastar su proyecto Firebase. Dos identidades sintéticas habían probado la
API y administración y se eliminaron con sus mensajes y adjuntos.
[Contrato, instrucciones FCM y estado del cron](android-comments.md).
