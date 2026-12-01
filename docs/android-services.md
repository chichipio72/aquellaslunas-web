# Servicios Android v1

Implementación PHP para el hosting público. El 31 de octubre de 2026 se aplicó
la migración Android y se verificaron los servicios en producción con autorización
expresa del usuario. La conexión local habitual sigue siendo remota y de sólo
lectura; las pruebas automatizadas usan SQLite en memoria y archivos temporales.

## Rutas y responsabilidades

| Ruta pública GET | Función |
|---|---|
| `/astro/android/v1/config` | Última configuración publicada |
| `/astro/android/v1/weather` | Pronóstico normalizado y proveedor encapsulado |
| `/astro/android/v1/notices?channel=debug` | Avisos Debug y Publicado vigentes |
| `/astro/android/v1/notices?channel=all` | Sólo avisos Publicado vigentes |

Apache resuelve las rutas sin extensión mediante `.htaccess`, sin redirecciones.
Las entradas PHP sólo montan `includes/android/http.php`. El servicio no carga
FastAPI, el motor astronómico, ubicación persistida ni reloj simulado. Los
endpoints son lecturas públicas y no requieren credenciales. No permiten crear,
editar o eliminar configuración, avisos ni conversaciones. La caché y los
contadores técnicos de solicitudes se mantienen internamente en el hosting.

La separación de acceso es explícita:

| Superficie | Acceso y permisos |
|---|---|
| `/astro/android/v1/*` | Lectura pública GET, sin credenciales. No admite modificaciones administrativas. |
| `/astro/admin/android/` | Sesión administrativa autenticada; autorización administrativa y CSRF válido para cada modificación por POST. |
| Avisos Debug | Públicamente recuperables con `channel=debug`; **no son confidenciales**, aunque Android Release no los muestre. |
| Comentarios Android | Módulo autenticado independiente desplegado y verificado en producción. No utiliza el canal público ni una clave de APK. Ver [su contrato](android-comments.md). |

La administración reutiliza los headers privados del sistema existente. Los
servicios de lectura no comparten una supuesta identidad de dispositivo con un
sistema de escritura. El módulo nuevo `/astro/android/comments/v1/` y su
administración se documentan en [Comentarios Android](android-comments.md); su
implementación local no altera estos endpoints públicos ni implica despliegue.

Las rutas contractuales están bajo `/v1/` y todos los documentos incluyen
`schema_version: 1`. Cambiar significados, unidades o campos obligatorios de modo
incompatible requiere una versión mayor nueva; añadir campos opcionales
compatibles no exige cambiar de ruta. El cliente debe ignorar propiedades nuevas
que no interprete y validar estrictamente los tipos y valores que sí utiliza.
La revisión de configuración y la de avisos son contadores independientes,
no versiones del esquema JSON.

Los cuerpos se sirven como `application/json; charset=utf-8`, con `nosniff` y
`X-Robots-Tag: noindex, nofollow, noarchive`. La consulta está acotada a 2048 bytes,
If-None-Match a 1024 bytes y la representación JSON a 512 KiB. Las respuestas
correctas usan ETag SHA-256 de la representación; aceptan If-None-Match, incluidos validadores
débiles y listas, y devuelven 304 sin cuerpo cuando corresponde. Los errores
usan `Cache-Control: no-store` y el sobre acordado:

```json
{"schema_version":1,"error":{"code":"invalid_parameters","message":"Los parámetros no son válidos","retryable":false}}
```

El texto del mensaje no es contractual; el cliente utiliza `error.code` y
`retryable`. Los códigos implementados incluyen
`invalid_parameters` (400), `period_out_of_range` (422), `rate_limited` (429),
`upstream_invalid` (502), `upstream_unavailable`, `no_usable_data`,
`config_unavailable`, `service_unavailable`, `storage_unavailable`,
`request_in_progress` (503) y `upstream_timeout` (504). Los errores temporales y
límites incluyen Retry-After. Otros métodos reciben 405 y `Allow: GET`.
No se publican errores internos, credenciales ni URLs privadas. Una respuesta
vacía con 304 confirma la representación anterior; no equivale a una lista vacía
con 200. No se probaron en producción todos los fallos inducidos del proveedor;
los casos de error y fallback se cubrieron con datos simulados localmente.

## Configuración

La administración publica `weather.mode` (`direct` o `proxy`),
`weather.automatic_proxy_fallback`, `play_review.enabled` y
`compatibility.min_version_code`. La primera publicación exige indicar un
versionCode; una instalación vacía no publica ajustes automáticamente. En esa
situación config devuelve 503 hasta la primera publicación. **En producción ya
existe la revisión inicial 1**, publicada durante la reparación del despliegue.
`min_version_code` permanece **provisionalmente en 1**: no acredita compatibilidad
con las APK actuales y debe ajustarse al versionCode de la primera versión
Android que implemente este contrato.

Instantánea inicial publicada (no es una consulta nueva del estado actual):

```json
{
  "schema_version": 1,
  "revision": 1,
  "issued_at": "2026-10-31T23:14:57Z",
  "expires_at": "2026-11-01T00:14:57Z",
  "compatibility": {"min_version_code": 1},
  "weather": {"mode": "direct", "automatic_proxy_fallback": true},
  "play_review": {"enabled": false}
}
```

GET config no admite parámetros. `mode=direct` conserva Open-Meteo como Plan A;
si el fallback está habilitado, Android puede intentar el hosting una vez ante
fallo de transporte, timeout, 429/5xx o respuesta incompatible. No corresponde
hacerlo por cancelación, parámetros locales inválidos o falta conocida de
conectividad. En `mode=proxy`, Android debe omitir toda consulta directa,
incluso cuando el hosting falle, y conservar su último pronóstico válido.
Ambas rutas usan hoy Open-Meteo: todavía no hay independencia frente a una caída
general de ese proveedor, aunque la ruta del hosting permite reemplazarlo.

Los valores locales de arranque acordados son direct, fallback habilitado y
calificaciones deshabilitadas. La validación y persistencia atómica del documento,
los reintentos por ruta y la conservación del último pronóstico son tareas del
cliente Android; la publicación del servidor no demuestra que ya estén integradas.

Cada publicación incrementa la revisión, guarda una instantánea inmutable y fija
`issued_at`. Restaurar una revisión anterior copia sus valores a **una revisión
nueva**, sin reescribir historial ni retroceder el contador. El formulario lleva
la revisión esperada y rechaza una edición obsoleta. Las escrituras se serializan
con una fila InnoDB y `SELECT ... FOR UPDATE`, dentro de una transacción.

Se conserva `expires_at` por compatibilidad con la propuesta: equivale a
`issued_at + 1 hora` y expresa actualización debida, **no caducidad operativa**.
Un documento antiguo válido sigue vigente hasta una nueva revisión válida.
Al sincronizar la misma revisión o recibir 304, el cliente puede registrar el
éxito sin cambiar la antigüedad de publicación. La frecuencia de consulta al
abrir/recuperar la aplicación pertenece a Android: al menos una hora desde la
última actualización correcta, con espera de reintento independiente ante fallos.
La consulta no bloquea Inicio ni genera mensajes visibles de error.
No se genera una revisión por consulta ni se renuevan fechas para cambiar el ETag.
Cache-Control público: máximo cinco minutos con revalidación obligatoria.

El servidor valida tipos, enums y versionCode. Se ignoran campos adicionales al
normalizar los ajustes; extenderlos requiere añadir su validación explícita.
No hay ejecución remota ni cambio de preferencias privadas. La solicitud de
calificación sigue siendo una integración futura del cliente.

## Meteorología

Parámetros obligatorios:

| Parámetro | Validación y significado |
|---|---|
| `latitude` | Número finito entre −90 y 90. |
| `longitude` | Número finito entre −180 y 180. |
| `timezone` | Identificador IANA del observador; no cambia a hora local los instantes UTC de salida. |
| `start` | Inicio UTC, incluido y alineado a una hora. |
| `end` | Fin UTC, excluido y posterior a start; hasta 168 horas desde start. |

Ejemplo de solicitud (los valores de fecha deben pertenecer al período admitido):

```text
GET /astro/android/v1/weather?latitude=-34.6037&longitude=-58.3816&timezone=America%2FArgentina%2FBuenos_Aires&start=2026-11-01T00%3A00%3A00Z&end=2026-11-01T01%3A00%3A00Z
```

Ejemplo ilustrativo de respuesta para esa hora; no es un pronóstico actual:

```json
{
  "schema_version": 1,
  "location": {"latitude": -34.6037, "longitude": -58.3816, "timezone": "America/Argentina/Buenos_Aires"},
  "upstream_fetched_at": "2026-11-01T00:05:00Z",
  "issued_at": null,
  "grid_location": {"latitude": -34.6, "longitude": -58.4},
  "sources": [{"id": "open-meteo", "name": "Open-Meteo", "url": "https://open-meteo.com/", "licence": "CC BY 4.0"}],
  "units": {"cloud": "%", "low": "%", "middle": "%", "high": "%", "precipitation_probability": "%", "visibility": "m", "humidity": "%", "wind": "km/h"},
  "hours": [{"time": "2026-11-01T00:00:00Z", "cloud": 42, "low": 20, "middle": 15, "high": 30, "precipitation_probability": 10, "visibility": 24000, "humidity": 68, "wind": 12}]
}
```

El elemento de `hours` está dentro de `[00:00,01:00)`; no se devuelve `01:00`.
Cada campo meteorológico puede ser null, nunca una cadena vacía o un centinela.
Los números pueden ser enteros o decimales. `location` identifica la solicitud;
`grid_location` identifica la grilla del proveedor y puede ser null.
Coordenadas finitas en sus rangos; timezone IANA; UTC exacto
`YYYY-MM-DDTHH:00:00Z`; intervalo `[start,end)` positivo y hasta 168 horas.
Se rechazan parámetros desconocidos. La validación inicial permite horas del día
actual del observador y fechas futuras con inicio dentro del horizonte de 16 días
del proveedor; no habilita un servicio histórico. La cobertura puede ser parcial
al final del horizonte. La correspondencia exacta con las horas recientes del
cliente sigue pendiente de comprobar **en Android antes de su integración y
despliegue**; el endpoint del hosting ya está publicado y fue probado.

`AndroidWeatherProvider` y `androidWeatherProvider()` encapsulan la selección y
adaptación exclusivamente en servidor. Hoy el único adaptador es Open-Meteo. La sustitución requiere implementar y
publicar otro adaptador y cambiar el factory en el hosting; no existe todavía un
selector administrativo de múltiples proveedores. Se
puede sustituir o añadir un proveedor modificando esa capa del hosting, sin cambiar
las rutas, las unidades ni Android. Un adaptador nuevo debe conservar la semántica
por campo y devolver null para campos incompatibles. La validación común se aplica
al resultado de cualquier adaptador y a los documentos recuperados de caché.

Mapeo de campos Open-Meteo:

| Contrato | Proveedor | Unidad |
|---|---|---|
| cloud / low / middle / high | cloud_cover / cloud_cover_low / cloud_cover_mid / cloud_cover_high | % |
| precipitation_probability | precipitation_probability | % |
| visibility | visibility | m |
| humidity | relative_humidity_2m | % |
| wind | wind_speed_10m | km/h |

La probabilidad mantiene el significado de superar 0,1 mm durante la hora
precedente. Las capas de nubes no se suman. Se rechazan porcentajes fuera de
0–100, números negativos, tipos incompatibles, unidades cambiadas y horas
duplicadas/desordenadas. Los huecos horarios internos se rellenan con todos sus
campos a null; no se inventan valores ni cobertura en los extremos. Una respuesta
sin ningún dato utilizable nunca es 200.

`upstream_fetched_at` es la obtención real; `issued_at` es null porque no se
conoce una emisión real. `grid_location` puede ser null. `sources` incluye la
atribución Open-Meteo y CC BY 4.0. Android deberá presentar esta atribución.
El usuario confirmó uso no comercial de la API gratuita. Las condiciones del
proveedor continúan aplicándose: <https://open-meteo.com/en/terms>;
definiciones y documentación: <https://open-meteo.com/en/docs>.

La solicitud upstream verifica TLS, no sigue redirecciones, tiene timeout total
de diez segundos, conexión de tres segundos y respuesta máxima de 128 KiB.
No reintenta automáticamente el proveedor dentro de la misma petición.

La caché distingue coordenadas exactas, timezone, intervalo y adaptador. No
redondea la ubicación. Durante 30 minutos se reutiliza; después intenta refrescar.
Sólo ante fallo permite el último documento válido de hasta seis horas, sin
renovar `upstream_fetched_at`. El próximo intento se demora al menos un minuto.
Sin respaldo válido se devuelve el error correspondiente. Las respuestas de
respaldo se sirven con max-age=0; las frescas, hasta cinco minutos, sin atravesar
el umbral de refresco. La fecha original y el límite de seis horas se conservan
también al revalidar mediante ETag.

## Límites y estado temporal

`AndroidRuntime` usa un directorio privado 0700 bajo el directorio temporal del
hosting, con nombre aislado por ruta de instalación. Nunca vive en un archivo
público ni se despliega. Usa locks no bloqueantes y reemplazo atómico de JSON.
La caché tiene 256 slots fijos y 32 locks; las colisiones sólo expulsan caché,
nunca mezclan ubicaciones. El estado de límites tiene un máximo de 2048
contadores y cada archivo un máximo de 512 KiB. Los archivos meteorológicos
individuales se validan además con el máximo de 128 KiB del contrato.

Por minuto: 600 solicitudes públicas globales, 60 por dirección remota, 10
meteorológicas y 30 por cada otro endpoint y dirección. Las peticiones que llegan
al proveedor se limitan adicionalmente a 60/minuto, 4500/hora y 9000 por cada 24 horas para
mantener margen bajo los límites gratuitos publicados. La cuota de 24 horas es
móvil; los límites por minuto y hora usan ventanas fijas.
No se confía en headers de IP de proxy sin validación: se utiliza REMOTE_ADDR,
hasheado en estado temporal. Si Cloudflare agrupa usuarios bajo una dirección de
origen, compartirán ese límite conservador. Antes de escalar tráfico deberá
verificarse la configuración real de IP del origen. Los límites a Open-Meteo
pueden ser compartidos también con otros usuarios del hosting; no se garantiza
una cuota exclusiva. Eliminar el estado temporal pierde caché y contadores.

## Avisos

IDs aleatorios e inmutables. Nuevos formularios con audiencia debug; al publicarlos
se usa all. Debug recibe ambos; channel=all sólo publicados. Los canales no son
permisos ni autenticación. Cualquier persona puede consultar channel=debug sin
credenciales. Ocultarlo en Release es una regla de presentación del cliente,
no una protección del contenido. Máximo 100 avisos, título de 120 caracteres y
texto plano de 2000; enlace HTTPS opcional con etiqueta. El conjunto admite hasta
500.000 bytes de JSON, validado antes de guardar; los formularios admiten hasta
64 KiB para preservar esos límites también con Unicode. El contenido se escapa
en HTML; no se interpreta como Markdown, HTML ni código. Se permiten desactivación, cambios
de vigencia y eliminación explícitamente confirmada. Cada modificación aumenta
la revisión de avisos, independiente de configuración.

Inicio inclusivo y fin exclusivo, con reloj real del servidor. La administración
interpreta todas las fechas en America/Argentina/Buenos_Aires y las respuestas
usan UTC, independientemente de la ubicación activa. La lectura de revisión y
avisos se hace en una sola consulta coherente. ETag refleja también cambios de
vigencia sin necesidad de escribir una revisión. Las respuestas correctas de
avisos, tanto 200 como 304 y para ambos canales/rutas equivalentes, usan
`Cache-Control: public, no-cache, max-age=0, must-revalidate`. Pueden almacenarse,
pero deben revalidarse antes de reutilizarse; no mantienen una publicación,
retirada o lista vacía durante cinco minutos. El ETag de una lista anterior
produce 200 si cambió la representación y 304 sin cuerpo si sigue idéntica.
También se envía `X-Accel-Expires: 0` al proxy nginx para impedir que guarde
nuevas respuestas de avisos. Esta política sólo afecta a avisos; config y weather
conservan sus propias cachés. El proxy debe conservar If-None-Match hacia PHP para devolver 304. Se confirmó
el funcionamiento real después de que el usuario desactivara la caché del hosting;
ver la sección de corrección de caché.

El parámetro `channel` es obligatorio: sólo debug o all. Omitirlo, enviar release
o añadir parámetros desconocidos produce 400. Ejemplo ilustrativo, no un aviso
creado en producción:

```json
{
  "schema_version": 1,
  "revision": 4,
  "notices": [{
    "id": "aviso-ejemplo",
    "audience": "debug",
    "active": true,
    "starts_at": "2026-11-01T12:00:00Z",
    "ends_at": "2026-11-02T12:00:00Z",
    "title": "Título del aviso",
    "text": "Texto informativo plano.",
    "link": {"label": "Más información", "url": "https://aquellaslunas.com.ar/"}
  }]
}
```

`link` puede ser null. Una fecha administrativa 2026-11-01 09:00 de Buenos Aires
se serializa como 2026-11-01T12:00:00Z. El servidor sólo devuelve activos cuyo
inicio ya ocurrió y cuyo fin todavía no ocurrió, según la audiencia solicitada.
La respuesta vacía comprobada al finalizar esta etapa fue
`{"schema_version":1,"revision":0,"notices":[]}` para ambos canales: no se crearon
avisos de prueba en producción.

Una lista vacía es válida. Android debe retirar avisos anteriores cuando la
reciba, ocultar vencidos incluso sin conexión y conservar su última respuesta
válida ante un error. La consulta horaria, la tarjeta que aparece sin bloquear
Inicio y la demora de retirada hasta sincronizar son responsabilidades del cliente.

## Administración autenticada

`/astro/admin/android/` permite publicar configuración, consultar las últimas 100
revisiones y restaurar cualquiera de ellas como una revisión nueva. Para avisos,
permite crear, editar, publicar cambiando la audiencia a all, desactivar, ajustar
fechas y eliminar con confirmación explícita. Los nuevos formularios parten de
Debug. El ID del aviso es aleatorio e inmutable.

Reutiliza `store-admin-auth.php`, la sesión `aquellas_lunas_admin` y su indicador
de autorización administrativa. No hay roles nuevos ni autenticación Android en
esta pantalla. Una visita sin sesión válida recibe 303 hacia login. Los cambios
exigen POST, sesión autenticada y token CSRF válido; un token ausente o inválido
se rechaza con 403 antes de consultar el repositorio. Otros métodos reciben 405.
Los formularios validan tipos, rangos, tamaños y revisión esperada; las ediciones
obsoletas se rechazan para evitar sobrescribir cambios de otro operador. Después
de guardar se redirige con 303. Los errores y valores editoriales se escapan en la
vista. HTML y respuestas administrativas llevan no-store y noindex.

La carga autenticada de la pantalla se verificó en producción; los rechazos CSRF
y las operaciones de persistencia se probaron localmente. No se enviaron
formularios de avisos de prueba en producción.

## Base de datos y migración aplicada

Migración `scripts/migrations/android-services.sql`:

| Tabla InnoDB en WEB_DB | Columnas y responsabilidad |
|---|---|
| `android_service_state` | PK `id`, `config_revision`, `notices_revision`; una fila con id=1 coordina los contadores y serializa escrituras. |
| `android_config_revisions` | PK `revision`, `issued_at_utc`, `settings_json`, `restored_from`; historial de ajustes, fecha UTC y referencia opcional de reversión. |
| `android_notices` | PK `id`, `notice_json`; documentos editoriales validados, acotados por cantidad y tamaño. |

Estado comprobado al completar la reparación: fila de estado con
config_revision=1 y notices_revision=0, una configuración inicial y ningún aviso.

No duplica valores en admin_configuracion_sitio: la configuración Android tiene
su propio contrato de publicación con revisión e historial; no es una preferencia
web individual. No hay tablas de usuarios, conversaciones ni comentarios.

La migración es aditiva/idempotente, figura al final del registro automático como
no bloqueante de otras tareas y sus dos archivos están incluidos explícitamente
en el despliegue. Su identificador de registro es `20261031_android_services`;
el wrapper CLI es `scripts/migrations/create-android-services.php`.
**Aplicada contra WEB_DB de producción el 31 de octubre de 2026 con autorización.**
La aplicación directa del SQL quedó verificada; no se comprobó en esta etapa una
nueva ejecución automática del cron ni se afirma que su registro de aplicación
haya sido actualizado por ese proceso.

El SQL usa CREATE TABLE IF NOT EXISTS y una inserción de id=1 cuyo manejo de
duplicados no cambia los contadores. No contiene DROP, TRUNCATE, ALTER ni borrado
de registros existentes. Las páginas no crean tablas ni aplican migraciones
durante consultas públicas o formularios.

## Reescritura y futuras actualizaciones

La regla vigente, dentro del .htaccess de `/astro/`, es:

```apache
RewriteEngine On
RewriteRule ^android/v1/(config|weather|notices)$ /astro/android/v1/$1.php [L]
```

La sustitución es absoluta respecto del dominio y conserva el prefijo público
`/astro/`; el patrón se evalúa relativo al directorio de ese .htaccess. Conserva
los parámetros y no redirige al cliente. El destino relativo se había publicado,
pero devolvía 404 bajo LiteSpeed; la variante absoluta se verificó por HTTPS.
No debe reemplazarse por una redirección a las rutas PHP ni ampliarse a otros
módulos.

Para futuras actualizaciones:

1. Revisar cambios y respaldos; obtener autorización de producción y publicar sólo
   el alcance aprobado. El estado de Git no acredita lo ya desplegado.
2. Mantener el SQL de migraciones aplicadas sin reescribir. Cualquier migración
   nueva requiere su entrada ordenada en registry.php y tanto la allowlist
   DEPLOY_EXPLICIT_FILES como las órdenes FTPS de transferencia de sus archivos.
   Revisar el dry run antes de transferir. Las destructivas no son automáticas.
3. En instalaciones nuevas, aplicar la migración por el mecanismo normal del
   scheduler o SQL vía phpMyAdmin antes de utilizar el módulo. En la instalación
   pública actual ya existen las tres tablas: no reinicializar contadores, borrar
   avisos ni volver a publicar defaults encima de ajustes existentes.
4. Conservar las credenciales en el mecanismo privado WEB_DB y el estado de
   ejecución fuera del despliegue. No modificar .env ni deshabilitar globalmente
   el modo de sólo lectura local para una tarea de mantenimiento.
5. Después de una actualización autorizada, comprobar por HTTPS las tres rutas
   sin extensión: 200 JSON, errores contractuales, ETag/304 y Cache-Control.
   Validar ambos canales y acceso administrativo; no interpretar un desafío HTML
   de Cloudflare como JSON. No se auditó la cuenta de Cloudflare completa.
6. Publicar cambios operativos desde la administración como nuevas revisiones,
   incluida una reversión. Ajustar **min_version_code provisional=1** al primer
   versionCode Android realmente compatible. Verificar las horas recientes y la
   coordinación de fallback en el proyecto Android antes de su integración.
7. Retirar cualquier prueba temporal y destruir su sesión al finalizar. Los
   diagnósticos y la prueba administrativa usados aquí ya fueron retirados.

El servicio no necesita procesos de la mini PC, cron meteorológico nuevo,
Composer ni modificaciones en ISS/CelesTrak. La caché meteorológica se actualiza
por demanda. La ISS no fue modificada; su inspección está en
[Verificación previa](android-hosting-preflight.md#iss-inspección-sin-modificaciones).

## Pruebas puntuales

```sh
docker exec web-astro php /var/www/html/tests/android-services.php
docker exec web-astro php -n /var/www/html/tests/android-services.php
docker exec --user www-data web-astro php /var/www/html/tests/android-services-http.php
```

Las pruebas de contratos, repositorio y caché son aisladas. SQLite verifica las
operaciones y transacciones del repositorio con un esquema equivalente en memoria;
no demuestra la ejecución del DDL MariaDB ni sus locks concurrentes. La prueba
HTTP sólo acepta el loopback local, comprueba las rutas reales, 400/405, acceso
administrativo y 403 por CSRF. La sesión sintética se crea como www-data y se
elimina al terminar. No consulta DB ni proveedores externos. Estos resultados
locales no sustituyen las verificaciones productivas concretas registradas más
abajo ni acreditan integración o pruebas dentro de Android.

## Archivos de esta implementación

- `android/v1/{config,weather,notices}.php` y regla correspondiente en `.htaccess`.
- `includes/android/{contracts,repository,runtime,weather,http}.php`.
- `admin/android/index.php`, `assets/css/android-admin.css`, enlace en
  `admin/index.php` y entrada en `includes/store-admin-navigation.php`.
- `scripts/migrations/android-services.sql`, `create-android-services.php`,
  entrada en `registry.php` y allowlist de `scripts/desplegar.sh`.
- `tests/android-services.php` y `tests/android-services-http.php`.
- Este documento, actualización de `android-hosting-preflight.md`, enlace en
  `docs/README.md` y regla permanente 29 de `AGENTS.md`.

Resultados locales: 55 comprobaciones de contratos, repositorio, caché y límites,
con ejecución normal y con `php -n`; nueve comprobaciones HTTP de rutas,
validación, autenticación y CSRF. Sintaxis PHP, sintaxis del script de despliegue
y revisión de whitespace satisfactorias. El listado local confirma que los
archivos ejecutables nuevos están incluidos, sin conexiones ni transferencias.
No se ejecutaron pruebas de navegador sobre la nueva interfaz; su responsive se
revisó por código, con columnas que pasan a una sola en pantallas angostas.


## Corrección y verificación en producción — 31 de octubre de 2026

Se confirmó que faltaban las tres tablas Android en la base de producción, tras
validar el host lógico, `@@hostname`, `DATABASE()` y zona de sesión. Se revisó el
SQL antes de aplicarlo: sólo CREATE TABLE IF NOT EXISTS y una fila de estado
insertada sin sobrescribir contadores. No se alteraron tablas de otros módulos.
La conexión utilizada por el módulo coincide con `getWebDatabaseConnection()`
desplegado; no se cambiaron credenciales, configuración privada ni el modo de sólo
lectura de desarrollo. La conexión de mantenimiento fue independiente.

Se publicó la revisión inicial 1: modo direct, fallback true, calificaciones false
y min_version_code 1 como base inicial. Este último debe ajustarse desde la
administración cuando se confirme el primer versionCode Android compatible.
El valor 1 es provisional y no se verificó contra el versionCode de la APK.
No se crearon avisos.

La regla relativa existente en el .htaccess desplegado devolvía 404 bajo el
hosting LiteSpeed. Se corrigió únicamente su destino a
`/astro/android/v1/$1.php`, sin redirección. Se publicó sólo ese cambio y los dos
archivos de migración Android. El script de despliegue ahora incluye también las
órdenes FTPS explícitas de esos archivos, que faltaban aunque figuraban en su
allowlist. No se realizó un despliegue general.

Resultados reales por HTTPS:

- config.php y config sin extensión: 200, revisión 1.
- If-None-Match contra config: 304, sin cuerpo, con ETag y Cache-Control.
- notices?channel=debug y notices?channel=all: 200, listas vacías válidas.
- weather con parámetros inválidos: 400 y no-store.
- weather válido: 200, 168 horas, unidades correctas e instantes dentro de
  `[start,end)`.
- Vista administrativa autenticada: 200, formularios presentes y sin aviso de
  módulo no disponible. Verificación de lectura con sesión sintética efímera;
  sesión y archivo de prueba eliminados. URL temporal comprobada en 404.
- Administración anónima: 303 hacia login.

No se enviaron formularios de avisos de prueba ni se alteraron datos de otros
módulos. La integración Android y su selección exacta de horas recientes siguen
pendientes en ese proyecto. Sin commit ni push.


## Pendientes al cerrar esta etapa

- Ajustar **min_version_code provisional=1** al versionCode de la primera versión
  Android compatible; el valor actual no demuestra soporte en APK existentes.
- Validar en el proyecto Android las horas recientes, persistencia de documentos,
  sincronización al abrir/recuperar, esperas tras fallos, fallback y modo proxy sin
  llamadas directas. Verificar la presentación de avisos y atribuciones.
- Antes de escalar tráfico, comprobar la dirección remota efectiva detrás de
  Cloudflare y las cuotas compartidas del hosting. No se auditó su cuenta completa.
- La ejecución automática posterior de la migración por cron no fue comprobada;
  sí su aplicación directa, las tablas y la configuración publicada.
- Comentarios/conversaciones siguen sin implementarse. Su futura autenticación y
  autorización deberán proteger participantes y conversaciones de forma
  independiente de estos GET públicos y del canal Debug.


## Corrección de caché de avisos — 31 de octubre de 2026

Se investigó una URL Debug que había mostrado revisión 0 vacía mientras otras
variantes devolvían revisión 1. Al investigar ya no se reprodujo la revisión 0:
las cuatro combinaciones de notices/notices.php y debug/all devolvieron revisión
1 con el aviso publicado. El origen directo también devolvió revisión 1. Las
respuestas por Cloudflare indicaron DYNAMIC, sin evidencia de HIT o Age; el
validador de la revisión 0 recibió 200 con la revisión nueva.

El defecto concreto comprobado era la política `public, max-age=300,
must-revalidate`: cada URL podía conservar independientemente su representación
hasta cinco minutos **sin** contactar PHP. must-revalidate sólo se aplica cuando
ya no está fresca. El endpoint PHP lee el snapshot MySQL por solicitud y no usa
una caché propia de avisos; sus archivos desplegados coincidían con los locales.
No se observó un error de reescritura ni un 304 incorrecto generado por PHP. Al publicar la corrección se aisló una caché HTTP en el origen: solicitudes
curl sin Cloudflare a URLs ya visitadas seguían recibiendo max-age=300, mientras
variantes equivalentes nuevas recibían la cabecera nueva no-cache del mismo
archivo PHP. Los hashes FTPS confirmaron que el código corregido estaba
publicado. Esto localiza la retención delante de PHP en el origen, cuyo frente
HTTP se identifica como nginx; las cabeceras no identifican su motor interno de
caché. No fue un cambio de datos entre canales ni la caché propia del endpoint.
Cloudflare DYNAMIC no mostraba un HIT de su caché en las peticiones observadas.

Se sustituyó esa frescura únicamente para avisos por revalidación obligatoria
con no-cache, max-age=0 y must-revalidate, manteniendo ETag y 304. No se cambiaron datos, canales, reglas permanentes de Apache ni cuotas. El
usuario informó haber realizado una purga en el hosting; no se modificó la
configuración global de caché desde este proyecto. Las copias preexistentes del proxy requirieron invalidación externa: seguían
retenidas incluso después del TTL público anunciado. Tras la purga informada
por el usuario, las URLs habituales entregaron la revisión 1 con el aviso y
la política nueva. No se afirma que se haya verificado el alcance de esa purga.

Las pruebas aisladas ampliadas pasaron 60 comprobaciones normales y con php -n,
incluyendo publicación después de lista vacía, ETag anterior, 304 sin cuerpo y
cambio de representación por vencimiento. No se modificaron avisos para probar.


### Revalidación de nginx y comprobación final de 304

Tras retirar las representaciones previas se comprobó otra condición del origen:
una petición condicional directa, omitiendo Cloudflare, no entrega
HTTP_IF_NONE_MATCH ni el encabezado equivalente a PHP. Una prueba protegida
confirmó su ausencia también en getallheaders(); se retiró automáticamente y su
URL devolvió 404. Invalidar OPcache sólo para http.php y notices.php tampoco
cambió las respuestas retenidas. No es una caché del repositorio ni un error de
comparación del ETag en PHP.

Los casos 304 y el ETag obsoleto pasan en pruebas aisladas. Antes del cambio del hosting, las
respuestas no almacenadas devolvían 200 incluso con el ETag vigente porque nginx
eliminaba el validador. Las respuestas antes almacenadas sí podían
producir 304 en el proxy, sin demostrar ejecución condicional de PHP.

Para cumplir el contrato se necesita un ajuste **exclusivo** en nginx del hosting
para las rutas /astro/android/v1/notices y /astro/android/v1/notices.php: excluirlas
de proxy_cache y conservar If-None-Match hacia PHP, manteniendo el upstream y las
demás reglas existentes. No deshabilitar la caché de la cuenta ni de otros módulos.
Esto no puede garantizarse desde PHP o .htaccess. Se comunicó el impedimento;
el usuario informó después que desactivó la caché del hosting. No se auditó el
alcance de esa opción del panel ni se alteraron otros módulos desde este proyecto.
Tras ese cambio, la comprobación real de las cuatro URLs habituales pasó:

| Rutas comprobadas | GET | ETag vigente | ETag de revisión 0 |
|---|---|---|---|
| notices?channel=debug | 200, revisión 1, un publicado vigente | 304 sin cuerpo | 200, revisión 1 |
| notices?channel=all | 200, revisión 1, un publicado vigente | 304 sin cuerpo | 200, revisión 1 |
| notices.php?channel=debug | 200, revisión 1, un publicado vigente | 304 sin cuerpo | 200, revisión 1 |
| notices.php?channel=all | 200, revisión 1, un publicado vigente | 304 sin cuerpo | 200, revisión 1 |

Todas enviaron la política de revalidación nueva. Si se reactiva la caché del
hosting, configurar la exclusión y el forwarding sólo para avisos y repetir estas
comprobaciones antes de dar por conservado HTTP 304.
Referencia oficial: [proxy_cache de nginx](https://nginx.org/en/docs/http/ngx_http_proxy_module.html#proxy_cache).


## Etapa posterior: comentarios en desarrollo

El backend de conversaciones y su administración están implementados localmente
como un módulo separado. Las referencias anteriores a comentarios no implementados
corresponden al alcance de la etapa de lecturas públicas. No se desplegó ni se
migró ese módulo nuevo en producción. Su credencial individual, permisos, privacidad,
FCM y contratos se definen en [Comentarios Android](android-comments.md).


## Despliegue posterior de comentarios

El módulo separado de comentarios ya está desplegado, con migración de tres tablas,
registro de checksum y pruebas reales de API y administración. FCM espera la
cuenta de servicio; el cron ya invoca su ciclo independiente. Este despliegue no
alteró los servicios públicos de este documento. [Estado detallado](android-comments.md).

## Ampliación: habilitación global de comentarios

Config v1 incorpora el booleano `comments.enabled` (true si la revisión heredada
omite el campo). Se publica desde un formulario administrativo independiente que
conserva los ajustes meteorológicos, calificación, compatibilidad y avisos.
Reversiones y validación de revisión esperada siguen el contrato existente.

Desde esta ampliación, config y config.php requieren revalidación en cada consulta:
`public, no-cache, max-age=0, must-revalidate`, ETag/304 y `X-Accel-Expires: 0`.
Esta es una ampliación explícita de la política antes limitada a notices; weather
no cambia. Las copias previas con frescura deben invalidarse en el proxy si aún
existen. El bloqueo servidor de comentarios nunca depende de la config almacenada
por Android. [Contrato completo y recuperación](android-comments.md#interruptor-global-de-comentarios).


## Resolución horaria — 02/11/2026

GET `/astro/android/v1/timezone`: IANA y estados resolved/ambiguous/unresolved,
sin caché geográfica ni dependencia de base de datos. Reutiliza los polígonos PHP
existentes y los límites públicos. [Contrato y pruebas](android-timezone.md).

## Geometrías solares ALSG (implementación local, sin desplegar)

`GET|HEAD /astro/android/v1/solar-eclipses.php` incorpora catálogo, disponibilidad,
manifiesto y descarga íntegra por identificador estable, más próximo máximo global.
Comparte los paquetes con el visor experimental web, sin motor ni base de datos.
Contrato HTTP, ejemplos, límites y procedimiento de despliegue separado de storage:
[Geometrías solares ALSG 1.0](solar-geometries-api.md).
