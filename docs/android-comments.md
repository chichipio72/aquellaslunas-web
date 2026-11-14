# Comentarios Android v1

**Backend y administración desplegados y comprobados en producción.** Se aplicó
la migración de las tres tablas en WEB_DB y se registró su checksum mediante el
mecanismo existente, con autorización expresa. La validación usó dos identidades
sintéticas, luego eliminadas mediante la administración. No se tocaron
conversaciones reales ni los servicios de configuración, avisos, meteorología o ISS.
FCM está configurado en el hosting: OAuth2 y HTTP v1 validados sin entrega.
La recepción en un dispositivo queda pendiente de un token de prueba con consentimiento.

## Separación de acceso

| Superficie | Autenticación y permisos |
|---|---|
| `/astro/android/v1/*` | Lecturas públicas existentes; no dan acceso a conversaciones. |
| `/astro/android/comments/v1/identities` | Alta anónima POST con límites, sin credencial previa. |
| Demás `/astro/android/comments/v1/*` | Credencial Bearer individual; sólo conversación de esa identidad. |
| `/astro/admin/comentarios/` | Sesión y autorización administrativas existentes; cada modificación requiere POST y CSRF. |

No hay cuentas tradicionales, contraseñas del usuario, correo obligatorio,
perfiles, identificadores de hardware ni secretos compartidos dentro de la APK.
Cada credencial corresponde exactamente a una conversación. Android registra
una identidad una sola vez por instalación y conserva su credencial; el servidor
no intenta reconocer instalaciones por IP, apodo, FCM o datos técnicos.

La credencial es `alcm_<32 hex del ID>.<64 hex aleatorios>`, con secreto de 256
bits generado mediante random_bytes. Se entrega una vez y sólo se almacena su
SHA-256. La comprobación usa hash_equals. El ID de conversación no autentica,
no permite recuperación ni sustituye el Bearer. Todas las operaciones móviles
obtienen el ID de la credencial validada: no aceptan un conversation_id del cliente.
No hay recuperación entre dispositivos, ni rotación automática o vencimiento de
credenciales. Anonimizar o eliminar revoca el acceso. Bloquear impide nuevos
envíos pero conserva lectura autenticada del historial y contador.

Android debe proteger la credencial con su almacenamiento seguro, excluirla de
copias/restauraciones entre dispositivos y no imprimirla ni incluirla en URLs,
informes técnicos, Analytics o mensajes. Poseerla concede acceso a esa única
conversación; si se pierde, se registra otra identidad sin recuperar la anterior.
Si se pierde la respuesta del alta, no se puede volver a obtener el secreto: un
nuevo intento puede crear una conversación vacía adicional. Los reintentos de
mensajes sí son idempotentes.

Todos los endpoints requieren HTTPS en producción; sólo el entorno local permite
HTTP. Todas las respuestas, incluso errores, usan `private, no-store, max-age=0`,
X-Accel-Expires:0 y no-cache interno de LiteSpeed; no hay ETag/304 ni caché de
conversaciones. No se cambió la política de caché de otros servicios. No se usa
una cookie de usuario Android ni CORS abierto. Bearer y JSON evitan depender de
la sesión administrativa o de CSRF de navegador para el cliente nativo.

## Convenciones JSON y errores

Prefijo: `https://aquellaslunas.com.ar/astro/android/comments/v1/`.
La versión mayor está en la ruta y cada respuesta incluye `schema_version: 1`.
Campos nuevos opcionales de respuesta pueden ignorarse; los campos de petición
no definidos se rechazan. Los mensajes y apodos son texto plano UTF-8, sin HTML
interpretado. Se recortan espacios exteriores. Los instantes son UTC exactos
`YYYY-MM-DDTHH:mm:ssZ`, con segundos, sin offsets alternativos ni fracciones.
No se usa la simulación temporal del sitio para fechas de mensajes.

En toda escritura: `Content-Type: application/json` y cuerpo objeto JSON.
Excepto el alta: `Authorization: Bearer <access_token>`. No enviar credenciales
por query ni como una propiedad del JSON. Cuerpo máximo 32 KiB, query máximo
1024 bytes; los GET no tienen cuerpo. No añadir parámetros a escrituras o unread.

Sobre de error:

```json
{"schema_version":1,"error":{"code":"unauthorized","message":"Credenciales inválidas","retryable":false}}
```

| HTTP | Códigos y efecto |
|---|---|
| 400 | invalid_json, https_required; petición mal formada o transporte inseguro. |
| 401 | unauthorized; credencial ausente, inválida, revocada o conversación eliminada. WWW-Authenticate: Bearer. |
| 403 | sender_blocked; envío/cambios no habilitados. La lectura propia sigue disponible mientras la credencial sea válida. |
| 404 | not_found; ruta o mensaje no disponible en la conversación propia. No revela si existe en otra. |
| 405 | method_not_allowed; incluye Allow del endpoint. |
| 409 | idempotency_conflict o token_in_use. No sobrescribe mensaje ni transfiere token ajeno. |
| 413 | payload_too_large. |
| 415 | json_required. |
| 422 | invalid_fields; campos desconocidos, tipos, rangos o consentimiento inválidos. |
| 429 | rate_limited o message_rate_limited; Retry-After en segundos. |
| 503 | comments_unavailable, storage_unavailable o request_in_progress; sin detalles internos ni credenciales. |

No depender del texto de error. Respetar Retry-After y aplicar backoff para red,
429 y 503. Los mensajes locales pendientes deben conservar su client_message_id
y el mismo contenido durante reintentos. Una respuesta vacía/error nunca borra
el historial local.

## Endpoints

| Método y sufijo | Función |
|---|---|
| POST identities | Crear identidad y conversación únicas para esa credencial. |
| POST messages | Enviar mensaje idempotente. |
| GET conversation | Metadatos y página de historial propio. |
| GET unread | Contador de respuestas administrativas sin leer. |
| POST read | Marcar respuestas hasta un mensaje propio inclusive. |
| POST nickname | Actualizar o retirar el apodo. |
| POST fcm | Registrar/rotar token con consentimiento o retirar token y preferencia. |

### Alta: POST identities

Petición: `{}` o `{"nickname":"Mi apodo"}`. nickname es opcional, string de hasta
80 caracteres o null. Respuesta 201, sin reutilizar el token como ID público:

```json
{
  "schema_version": 1,
  "conversation_id": "0123456789abcdef0123456789abcdef",
  "access_token": "alcm_0123456789abcdef0123456789abcdef.0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef",
  "token_type": "Bearer",
  "notifications_enabled": false
}
```

Valores ilustrativos, no credenciales reales. No se adjuntan datos técnicos al
alta. No hay aviso push ni suscripción automática.

### Enviar: POST messages

```json
{
  "client_message_id": "8f4d8a7b-8123-4e27-a284-970ddc7a2d01",
  "text": "Quería consultar sobre la pantalla de la Luna.",
  "include_technical_data": false
}
```

client_message_id es string de 16–64 caracteres `[A-Za-z0-9_-]`, generado por el
cliente antes de enviar y persistido con el borrador pendiente. Un UUID estándar
es válido. text es obligatorio, de 1–4000 caracteres después de trim. La clave es
única dentro de la conversación y no puede reutilizarse con otro contenido.

Respuesta 201 la primera vez, 200 si se repite exactamente el mismo mensaje:

```json
{"schema_version":1,"message_id":123,"duplicate":false}
```

Una edición con esa misma clave devuelve 409. El reintento idempotente devuelve
el ID existente sin duplicar mensajes, actividad ni FCM. No existe edición de
mensajes del usuario. Enviar reabre una conversación resuelta.

### Adjuntos técnicos explícitos

Por defecto include_technical_data es false. technical_data debe omitirse o ser
null en ese caso; un objeto adjunto sin consentimiento se rechaza. Si el usuario
elige adjuntar, enviar true y un objeto no vacío con algunos de estos campos:

```json
{
  "client_message_id": "c17e622d-0123-4567-89ab-012345678901",
  "text": "Adjunto el contexto que elegí enviar.",
  "include_technical_data": true,
  "technical_data": {
    "android_version": "15",
    "app_version_name": "1.0",
    "app_version_code": 20,
    "device_model": "Modelo de ejemplo",
    "observation_time": "2026-11-01T00:00:00Z",
    "screen": {"name":"home","width_px":1080,"height_px":2400,"density_dpi":420},
    "location": {"name":"Buenos Aires","latitude":-34.6,"longitude":-58.4,"elevation_m":25,"timezone":"America/Argentina/Buenos_Aires"}
  }
}
```

| Campo | Regla |
|---|---|
| android_version, app_version_name | String, 1–32 caracteres. |
| app_version_code | Entero 1–2147483647. |
| device_model | String, 1–80 caracteres. No identificador único. |
| observation_time | Instante UTC usado por la herramienta; puede representar la fecha explorada/simulada y no la fecha real del mensaje. |
| screen | Objeto con campos definidos; al menos uno. name sólo home, tonight, moon, events, planner, comments, settings u other. width_px/height_px enteros 1–20000; density_dpi entero 1–2000. |
| location | latitude/longitude finitos dentro de sus rangos y timezone IANA obligatorios. elevation_m opcional −500 a 10000; name opcional hasta 120 caracteres. |

Todos los campos técnicos de primer nivel son opcionales, y aquellos cuyo valor no se conoce
se omiten, no se envían con null. No se admiten campos adicionales ni payloads
arbitrarios/logs/archivos. Máximo 4096 bytes de JSON técnico normalizado. La
ubicación es el contexto astronómico reportado explícitamente; no se obtiene
mediante IP, no modifica las cookies del sitio y su zona no se usa como autoridad
para otros cálculos. Se guarda en tabla separada vinculada al mensaje.
No se capturan automáticamente User-Agent, hardware ID, correo, logs, GPS ni otros
metadatos. El servidor sólo añade fecha real y autor necesarios para el mensaje.

### Historial: GET conversation

Parámetros opcionales: after_id entero no negativo, predeterminado 0; limit entero
1–100, predeterminado 50. No admite conversation_id. IDs de mensajes y cursores
son enteros positivos; el cliente debe tratarlos como Long y no como índice de
lista ni como ID de conversación.

```json
{
  "schema_version": 1,
  "conversation": {
    "id": "0123456789abcdef0123456789abcdef",
    "nickname": "Mi apodo",
    "status": "open",
    "blocked": false,
    "created_at": "2026-11-01T00:00:00Z",
    "updated_at": "2026-11-01T00:05:00Z",
    "latest_message_id": 124,
    "user_read_through": 123,
    "admin_read_through": 123,
    "history_revision": 0,
    "notifications_enabled": false,
    "fcm_token_registered": false,
    "unread_replies": 1,
    "pending_reply": false
  },
  "messages": [{
    "id": 124,
    "client_message_id": "admin-message-id-0001",
    "author": "admin",
    "text": "Gracias por escribir.",
    "created_at": "2026-11-01T00:05:00Z",
    "read": false,
    "redacted": false,
    "technical_data": null
  }],
  "next_after_id": 124,
  "has_more": false
}
```

status es open o resolved; author es user o admin. read significa leído por el
**destinatario**: en user indica lectura administrativa, en admin indica lectura
de Android. Las marcas son acumulativas y monotónicas. GET nunca marca lecturas.
Usar next_after_id para la página siguiente; cuando has_more sea false se llegó
al final disponible. Los IDs no tienen por qué ser consecutivos. Un mensaje
retirado permanece con redacted=true, texto de retiro y datos técnicos saneados.
La API nunca entrega secretos de identidad ni el token FCM guardado.

history_revision cambia cuando administración retira contenido de mensajes ya
existentes. Android debe compararlo con el guardado: si cambia, volver a paginar
desde after_id=0 y reemplazar el historial confirmado, para no conservar textos
retirados en una caché incremental. Si cambia mientras se pagina, reiniciar esa
sincronización. Las marcas de lectura de metadatos permiten actualizar read sin
volver a descargar todos los mensajes. Un 401 por revocación/eliminación invalida
el acceso local: no reintentar indefinidamente ni restaurar la credencial en otro
dispositivo; ofrecer comenzar una conversación nueva sin recuperar el historial.

### Cantidad: GET unread

```json
{"schema_version":1,"unread_replies":1,"latest_message_id":124}
```

No acepta query. El contador cuenta mensajes admin posteriores a user_read_through,
independientemente de notificaciones, bloqueo o estado resuelto. No envía sus textos.

### Lectura: POST read

```json
{"through_message_id":124}
```

Debe ser un mensaje existente de la conversación propia, visible en la pantalla.
Marca inclusivamente los mensajes anteriores de esa conversación, sin retroceder
la marca si se reintenta una lectura antigua. Android debe enviar el último ID
realmente presentado, no un ID ajeno ni el latest_message_id de una página aún no
mostrada. Respuesta 200: `{"schema_version":1,"conversation":{...}}`, con el mismo
esquema de metadatos anterior. No marca nada con un mensaje de otro emisor.

### Apodo: POST nickname

`{"nickname":"Nuevo apodo"}` o `{"nickname":null}`. La propiedad es obligatoria;
null o string vacío lo retira. Respuesta 200 con conversation. Cambiarlo no crea
un perfil ni otra conversación. Emisores bloqueados no pueden cambiarlo.

### Preferencia única y token: POST fcm

Activar/rotar: `{"notifications_enabled":true,"token":"<token FCM actual>"}`.
Desactivar/retirar: `{"notifications_enabled":false}` o con token:null. No enviar
un token cuando notifications_enabled sea false. Respuesta 200 con conversation.

La preferencia está desactivada por defecto y debe ser **la misma** en Ajustes y
Comentarios de Android. Sólo con consentimiento y permiso del sistema operativo
se obtiene/registra el token. En onNewToken, volver a registrarlo si esa misma
preferencia sigue activa. Un token idéntico es idempotente; rotarlo no cambia la
identidad ni la conversación. Al desactivar se borra inmediatamente el token y
su hash y se cancelan trabajos pendientes. Retirar token también se permite si
el emisor está bloqueado. Bloquear desde administración retira FCM.

Token: string ASCII imprimible sin espacios de 20–4096 bytes. Nunca se devuelve
al cliente ni se muestra en administración/logs. Un hash único evita asignarlo
simultáneamente a otra conversación; un conflicto no transfiere preferencias ni
historial. Si FCM responde UNREGISTERED se retira el token pero se conserva el
consentimiento, para que Android pueda registrar uno renovado. El historial y la
consulta de respuestas funcionan igual con las notificaciones desactivadas.

## Administración

`/astro/admin/comentarios/`, enlazada en panel y menú, reutiliza store-admin-auth,
la sesión administrativa y CSRF. Todos los cambios son POST; GET no marca como
leído ni modifica estado. La lista usa páginas de 50 por actividad reciente y
permite buscar apodo, referencia o texto, con SQL parametrizado y comodines
literales. Filtros: pendientes de respuesta, mensajes sin leer por administración,
respuestas sin leer por Android, resueltas, bloqueadas y «Sin mensajes».
Por defecto y en los demás filtros se exige al menos un mensaje de cualquier autor
mediante EXISTS antes de LIMIT/OFFSET. Las vacías no son pendientes y no admiten
respuesta administrativa (control servidor bajo lock y formulario oculto). Se
conservan identidades, credenciales y tokens; POST identities no cambia.

El listado presenta una fila compacta por instalación, inicialmente contraída,
con apodo o «Sin apodo», referencia abreviada, vista previa del último mensaje,
actividad local y flecha desplegable. «Sin leer» y «Pendiente de respuesta» son
indicadores independientes: marcar leído no retira el pendiente. El indicador de
lectura incluye texto, peso visual y borde, además del color. Se conserva el
orden por actividad, los filtros, la búsqueda y las páginas de 50 instalaciones.
Las vistas previas se obtienen con una lectura por lote desde la administración,
sin modificar el repositorio ni incorporar servicios nuevos.

Al expandir se carga el historial debajo de su fila desde el GET administrativo
existente, con sesión y cabeceras no-store. JavaScript incorpora sólo el fragmento
HTML de esa conversación, sin navegar ni marcar lectura. Si falla, queda el enlace
normal para abrirla; las URLs con id siguen renderizando la conversación en el
servidor. No se agregó un endpoint ni un contrato JSON.

Los mensajes compactos diferencian usuario y administración, conservan cada envío
individual y se ordenan cronológicamente. Se presentan 100 por página; «Cargar
siguientes mensajes» añade la página siguiente sin duplicar ni descartar mensajes,
conservando el borrador y su clave idempotente. Sin JavaScript continúa disponible
la navegación por páginas. Autor, fecha local de Buenos Aires y estado de lectura
son discretos; los datos técnicos adjuntos se despliegan individualmente y están
ocultos inicialmente. El formulario de respuesta y la acción explícita de lectura
pertenecen al historial. Resolver/reabrir, bloquear/desbloquear y privacidad están
en «Opciones de la conversación»; retirar contenido se despliega por mensaje.
Se mantienen POST, CSRF y las confirmaciones de retiro, anonimización y eliminación.

Responder guarda el texto con clave idempotente y marca lo presentado como leído;
un mensaje que llegue después de esa página no se marca por accidente. Se puede
marcar explícitamente una página y anteriores, resolver/reabrir y bloquear.
Resuelta es una decisión administrativa; un mensaje nuevo del usuario la reabre.
Bloquear no borra antecedentes; no impide consultar el historial propio.

Privacidad, siempre con CSRF y confirmación explícita:

- Retirar un mensaje: reemplaza texto, quita su hash de contenido y elimina
  ubicación, modelo y hora observacional; conserva versiones y pantalla curada.
- Anonimizar conversación: aplica lo anterior a todos los mensajes, borra apodo,
  FCM y credencial, bloquea y resuelve. Conserva fechas, autores y referencias
  técnicas saneadas. No permite recuperación o desbloqueo de esa credencial.
- Eliminar conversación: borra conversación, mensajes y adjuntos asociados por
  FK; es irreversible. Sólo por acción explícita, no por inactividad.

No se crean cuentas/perfiles. La búsqueda no devuelve contenido retirado original.
La limpieza de datos técnicos es selectiva, no una promesa de desidentificación
universal de cualquier dato que el usuario haya decidido escribir; el texto se
retira precisamente porque podría contener datos personales.

## MySQL, límites y concurrencia

Migración nueva `scripts/migrations/android-comments.sql`, wrapper
`create-android-comments.php`, registro `20261101_android_comments` automático y
no bloqueante. **Aplicada y registrada en producción**, con checksum verificado.
Se comprobó que las tres tablas faltaban antes de ejecutar únicamente esta entrada
del registro. El SQL es aditivo, sin alteración/borrado de tablas previas. Se
crearon y verificaron las siguientes tablas InnoDB:

- android_comment_conversations: PK id, hash de credencial, apodo, bloqueado,
  estado, fechas UTC, IDs de últimos mensajes/marcas de lectura, revisión de saneamiento del historial, consentimiento,
  token FCM y hash único nullable. Una fila por identidad/conversación.
- android_comment_messages: PK numérica, FK de conversación, client_message_id
  único por conversación, autor, texto, hash de idempotencia, fecha, redacted y
  estado/contador/próximo intento FCM. La cola comparte estas filas, sin duplicar
  mensajes ni añadir otro sistema de conversación.
- android_comment_technical: PK/FK message_id y technical_json. Su eliminación
  acompaña al mensaje. No mezcla adjuntos técnicos con el texto.

No modifica tablas previas ni configuración remota. Operaciones transaccionales
con lock de la conversación para escrituras; consultas parametrizadas. El envío
idempotente y la lectura no pueden cambiar una conversación ajena. Un error
revierte su transacción. SQLite en memoria prueba el repositorio con esquema
equivalente; no sustituye la validación del DDL y locks reales en MariaDB.

Límites iniciales independientes de los otros servicios:

- Por dirección remota: 120 solicitudes/minuto; global: 1000/minuto.
- Alta: cinco/hora por dirección remota y 100/hora global, ventanas fijas.
- Mensajes nuevos de usuario: cinco/minuto, 30/hora y 100/día, comprobados contra
  los mensajes de esa conversación bajo lock en ventanas móviles. Los duplicados
  idempotentes no consumen ese cupo de mensajes nuevos.
- Por identidad autenticada: 120 solicitudes/minuto.

Los contadores IP son hashes transitorios en un directorio privado separado de
los otros servicios; no se guardan IP en MySQL ni se acepta un forwarded header
sin validar su origen. Detrás de un proxy varios usuarios pueden compartir cuota.
Revisar la IP efectiva y capacidad del hosting antes de escalar; no confiar a
ciegas en X-Forwarded-For. Reutiliza AndroidRuntime sin modificarlo, con directorio
propio para no consumir cuotas de weather/config/notices. No hay CAPTCHA.
Un bloqueo afecta la credencial, no identifica físicamente una persona: el alta
limitada reduce, pero no elimina, el abuso por nuevas identidades distribuidas.

## FCM: configuración privada y operación

Se usa HTTP v1 y OAuth2 de cuenta de servicio, con RS256 en OpenSSL. No hay claves
legacy ni secretos en Git/APK. Para habilitarlo, configurar exclusivamente una
ruta **fuera de public_html y de todo document root**, con archivo privado
0600 o 0400; permisos de grupo/otros se rechazan:

- Variable ANDROID_COMMENTS_FCM_CREDENTIALS_PATH, o
- clave privada android_comments_fcm_credentials_path en el archivo de
  configuración del hosting ya existente.

No se modificó .env. Sólo se agregó la ruta a la configuración privada existente;
no se copió el JSON ni se alteraron sus permisos. El JSON de cuenta de
servicio debe incluir type=service_account, project_id, client_email y private_key
válidos; el proyecto debe tener Firebase Cloud Messaging API habilitada y el
permiso mínimo de envío. No copiar su contenido al repositorio. El token_uri del
JSON no selecciona servidores: OAuth usa exclusivamente oauth2.googleapis.com y
los envíos exclusivamente fcm.googleapis.com con verificación TLS, sin redirects.
Timeout: cinco segundos por petición, respuesta máxima 64 KiB. OAuth se cachea en
archivo privado hasta un máximo de una hora, con margen de renovación. El
directorio de ejecución debe ser 0700 y del usuario PHP; el cron debe correr con
ese mismo usuario. No resolver errores de permisos mediante chmod 777.

Al responder, si hay consentimiento y token, se marca el mensaje para FCM. El
cron existente scripts/run-scheduled-tasks.php procesa una notificación por ciclo,
sin cron separado ni mini PC. El ciclo de comentarios corre después de adquirir
el lock y **antes** de las migraciones/trabajos ajenos. Registra su resultado en
scheduled_task_status bajo android_comments_fcm. Un fallo FCM no impide guardar o
leer respuestas ni altera el resumen/excepciones de Web Push. Se verificó su
invocación real por cron, aun cuando la migración ajena que ya estaba pendiente
impedía continuar el ciclo astronómico. Sin credenciales se omite el envío,
no se inventa un éxito. La cola sigue siendo consultable en sus columnas.

Cada mensaje tiene hasta cinco intentos, con backoff y límite de 24 h para el
aviso. No se notifican respuestas ya leídas, retiradas o de conversaciones
bloqueadas, ni trabajos cancelados al retirar consentimiento. El lock serializa
cambios de token/preferencia y el envío. Un envío ya aceptado por FCM no puede
retirarse desde el hosting. La entrega es al menos una vez ante una interrupción
posterior al envío; Android debe tolerar duplicados y actualizar desde la API.

Payload genérico, sin texto de conversación, apodo, ubicación ni adjunto:

```json
{
  "message": {
    "token": "<FCM token>",
    "data": {"type":"comment_reply","screen":"comments","schema_version":"1","title":"Aquellas Lunas","body":"Tenés una nueva respuesta."},
    "android": {
      "priority":"normal",
      "ttl":"3600s",
      "collapse_key":"comment_reply"
    }
  }
}
```

El push es **data-only**: no incluye el bloque notification de FCM para evitar
que el SDK muestre automáticamente un aviso después de un opt-out local. Android
comprueba su única preferencia y el permiso del sistema antes de mostrarlo en el
canal comment_replies, con tag comment_reply. El toque abre explícitamente la
pantalla propia de comentarios y usa la credencial persistida; no sigue URLs ni
IDs arbitrarios del push. La notificación no trae el historial: se obtiene con
GET conversation y no se marca leído hasta mostrarlo. Al desactivar, Android
oculta localmente avisos pendientes y sincroniza la retirada del token con
reintentos si está offline. Una preferencia local apagada descarta pushes tardíos.
La entrega en segundo plano depende de las restricciones de Android y no se
promete inmediatez; la conversación sigue disponible sin push.
Referencia oficial: [FCM HTTP v1](https://firebase.google.com/docs/cloud-messaging/send/v1-api).

## Pruebas locales y procedimiento de futuras instalaciones

```sh
docker exec web-astro php /var/www/html/tests/android-comments.php
docker exec web-astro php -n /var/www/html/tests/android-comments.php
docker exec --user www-data web-astro php /var/www/html/tests/android-comments-http.php
```

Pruebas focalizadas: 73 comprobaciones de contratos, identidad, aislamiento,
reintentos, lecturas, bloqueo, borrado/anonimización, límites y cola; OAuth firmado
y transporte FCM simulados, sin envíos reales. La prueba HTTP crea un servidor y
SQLite privados temporales con inyección PHP de repositorio, no controlable por
una petición Android; incluye 21 comprobaciones de rutas, autenticación, acceso
ajeno, consentimiento, bloqueo, límites, acceso admin y CSRF. Retira la base,
archivos y sesión sintética al terminar. Nunca utiliza WEB_DB real.

Antes de publicar, con autorización:

1. Revisar SQL y respaldo; aplicar la migración nueva a WEB_DB y desplegar sus
   archivos junto con módulos PHP, admin, CSS, navegación y reescrituras. El
   registro y las órdenes FTPS explícitas ya incluyen los dos archivos nuevos.
2. Conservar sin cambios los endpoints públicos previos. Verificar que el proxy
   entregue Authorization a PHP y no almacene **ninguna** respuesta de este
   prefijo, incluyendo errores y altas. No probar con credenciales reales en
   logs ni con cache público de otros dispositivos.
3. Comprobar HTTPS, 401/403, aislamiento entre dos instalaciones de prueba y
   formularios administrativos. El despliegue actual ya fue comprobado en
   MariaDB/HTTPS y con formularios reales; no se realizó automatización visual
   de navegador para responsive.
4. La cuenta de servicio ya quedó configurada fuera del document root y se
   verificaron OAuth2 y FCM HTTP v1 con validate_only=true (sin entrega). Falta
   probar recepción en una instalación de prueba con consentimiento, retirada
   y token renovado; no usar conversaciones ni tokens de usuarios reales.
5. Android integrará almacenamiento de credencial excluido de backups, borradores
   idempotentes, paginación, contador y lectura explícita; una sola preferencia de
   notificaciones en ambas pantallas, permisos Android/FCM y adjuntos desactivados
   por defecto con confirmación explícita antes de incluirlos.

No hacer commit, push ni desplegar sin autorización.


## Despliegue real comprobado — 31 de octubre de 2026 (Buenos Aires)

La operación y los registros MySQL corresponden al 1 de noviembre en UTC. Se
verificó la identidad del hosting antes de modificar WEB_DB. La migración
20261101_android_comments creó sólo las tres tablas nuevas; se usó
scheduledTaskRunMigrations con esa única entrada, sin ejecutar migraciones ajenas.
application_schema_migrations conserva fecha, duración y checksum coincidente.
Se verificaron FK messages→conversations y technical→messages con DELETE CASCADE.

Parte de los archivos ya estaba publicada por el operador y coincidía con la
versión local, incluidas rutas, admin, CSS, navegación, registro y SQL. Se
completaron contratos.php y fcm.php con las protecciones finales y el payload
data-only; también se actualizó el runner común para aislar su ciclo. No hubo
un mirror general ni transferencias de cambios ajenos.

Validación real, sin repetir las suites locales: 111 comprobaciones agrupadas en
solicitudes HTTPS/formularios y verificaciones de estado:

| Comprobación | Resultado real |
|---|---|
| Alta POST identities de A y B | 201; credenciales diferentes. |
| Bearer y misma URL conversation para A/B | 200, ID e historial exclusivos del titular. |
| Anónimo, credencial mezclada y revocada | 401, sin contenido privado. |
| Selección explícita de otro conversation_id | 422. |
| Marcar un mensaje ajeno como leído | 404; no alteró la otra conversación. |
| Mensajes y reintento | 201 y 200 duplicate sin duplicación. |
| Límite básico | Sexto mensaje nuevo en un minuto: 429. |
| Historial, unread, read, nickname y opt-out FCM | 200 y estado correcto; token ausente con preferencia apagada. |
| Caché compartida | Todas las respuestas de API privadas/no-store, Cloudflare DYNAMIC; cambios y credenciales alternadas reflejados sin mezcla ni datos antiguos. |
| Admin anónima y CSRF inválido | 303 al login y 403 sin persistencia. |
| Listado/búsqueda/filtros, técnicos y escape HTML | 200, datos esperados y texto escapado. |
| Respuesta, lectura admin, resolución/reapertura y bloqueo | Formularios 303 y estado verificado desde API; bloqueado 403 al enviar y 200 al leer. |
| Retiro de contenido y anonimización | Texto/ubicación/modelo/hora retirados; versiones y pantalla conservadas, history_revision incrementada y credencial revocada. |
| Eliminación de las dos identidades | Formularios 303; cero filas de esas identidades/mensajes y cero adjuntos huérfanos en MySQL. |
| Sesión de prueba y bootstrap protegido | Sesión cerrada con logout 303, archivo autoeliminado y URL 404. |
| Cron de comentarios durante el despliegue inicial | android_comments_fcm ejecutado con not_configured; configuración Firebase completada posteriormente, ver actualización siguiente. |

Los permisos de escritura, integridad referencial y operaciones administrativas
quedaron probados en MariaDB con datos sintéticos. No se usaron conversaciones
reales para pruebas destructivas. Los secretos de prueba no se imprimieron y las
credenciales locales efímeras fueron retiradas.

### Cron previo bloqueado: aislamiento del módulo

El cron general ya fallaba por la ausencia de create-web-push-local-slots.php para
una migración de Web Push no registrada. También tenía pendiente el registro de
la migración anterior de servicios Android. No se ejecutaron esas migraciones ni
se modificaron preferencias de avisos para solucionar comentarios.

Se movió únicamente el ciclo FCM de comentarios antes de esa fase, con registro
propio. La ejecución automática observada a las 01:55:02 UTC dejó
android_comments_fcm=not_configured, mientras scheduled_tasks conservó su fallo
previo. Esto acredita integración real de comentarios sin atribuir éxito al resto
del cron. Su problema previo queda fuera de este despliegue; no impide consultas,
mensajes, administración ni la invocación independiente de FCM.

### Configuración Firebase completada — 31/10/2026 (Argentina)

En `/home/aquellaslunascom/config/astronomia.php` se agregó exclusivamente:

```php
'android_comments_fcm_credentials_path' => '/home/aquellaslunascom/firebase-private/aquellas-lunas-firebase-adminsdk-fbsvc-2623c06bb5.json',
```

El archivo existe fuera de public_html, conserva permisos **0600** y PHP puede
leerlo. No se descargó ni publicó su contenido o clave privada; los demás valores
de configuración se conservaron. No hay una variable de entorno que reemplace
esta ruta. La conexión interna del hosting usa localhost y se verificaron
roma.mariadb, aquellaslunascom_web y zona de sesión SYSTEM mediante lecturas.

La credencial identifica el proyecto esperado `aquellas-lunas`. El APK disponible
en el repositorio no contiene recursos Firebase project_id/google_app_id: queda
pendiente contrastar el proyecto en el google-services.json de la compilación
Android que integrará comentarios. No se asumió una configuración del cliente.

Pruebas reales desde PHP en el hosting, a las 02:13:12 UTC del 01/11/2026
(23:13:12 del 31/10 en Argentina):

- OAuth2 de la implementación existente obtuvo autorización con el scope
  firebase.messaging; el access token no se mostró ni registró.
- FCM HTTP v1 respondió **200** a messages:send con **validate_only=true** y
  payload genérico data-only sobre un tópico exclusivo de validación. Esto
  comprueba API habilitada y permiso cloudmessaging.messages.create, sin entrega,
  suscripciones, mensajes almacenados ni destinatarios reales. No se auditó ni
  modificó el conjunto completo de roles IAM de la cuenta; conservar el mínimo
  permiso de envío al administrarla en Firebase.
- La consulta de producción encontró **cero tokens con consentimiento** y cero
  mensajes pendientes/reintentables. No se creó ninguna identidad/conversación
  ni se envió una notificación real.

El cron automático existente ejecutó `android_comments_fcm` a las **02:14:02 UTC**
del 01/11/2026 (23:14:02 del 31/10 en Argentina) y registró **success**, con
last_success_at actualizado. No se lanzó el scheduler completo manualmente.
Ese ciclo cargó/validó la credencial y el directorio privado de ejecución, por lo
que PHP web y cron tienen acceso con los permisos actuales. Con la cola vacía,
este éxito acredita preparación, no entrega. Continúa sin depender de la mini PC
ni del éxito de las migraciones ajenas descritas arriba.

La herramienta temporal de configuración, protegida por secreto efímero
y vencimiento, con respuestas privadas/no-store, se retiró al finalizar; su URL
respondió 404. No se dejó un endpoint público de diagnóstico o configuración.

[Referencia oficial de validate_only y permiso de envío](https://firebase.google.com/docs/reference/fcm/rest/v1/projects.messages/send).

Pendiente únicamente para la entrega: registrar el token de una instalación
Android de prueba con consentimiento, confirmar el proyecto Firebase del cliente,
responder en su conversación y comprobar el envío por el cron, la recepción del
aviso genérico y la apertura de esa conversación. Retirar consentimiento y
eliminar los datos sintéticos al terminar. Nunca reutilizar un token de usuario
real para esta prueba. Los fallos remotos y la recepción real no se consideran
probados mediante validate_only.

### Interfaz compacta publicada — 01/11/2026 UTC

Se publicaron únicamente `admin/comentarios/index.php`, la vista privada
`admin/comentarios/conversation.php`, `assets/css/comments-admin.css` y
`assets/js/comments-admin.js`. No se cambiaron contratos Android, esquema,
autenticación, repositorio, FCM ni otros módulos.

La prueba real HTTPS con Chromium completó **51 comprobaciones puntuales**, con
tres conversaciones sintéticas sin token ni consentimiento FCM: listado contraído,
orden por actividad, indicadores independientes, expansión/cierre sin navegación,
dos mensajes consecutivos separados, texto escapado, técnicos desplegables,
historial de 104 mensajes en dos páginas, borrador y límite de lectura conservados,
lectura explícita, respuesta, filtros, resolver/reabrir, bloquear/desbloquear,
retirar contenido, anonimizar y eliminar con confirmación. Se inspeccionaron
capturas en escritorio 1440×1000 y móvil 390×844, sin desborde horizontal ni
errores JavaScript. No se repitieron las suites del backend.

Las tres conversaciones se eliminaron mediante los formularios administrativos;
la consulta final comprobó cero filas de esas identidades. Se cerró la sesión
sintética y retiró la herramienta efímera protegida (404). La administración sin
sesión respondió 303 al login y la vista parcial directa respondió 404. No se
usaron conversaciones reales ni se enviaron notificaciones. La entrega FCM al
dispositivo continúa pendiente de la integración Android descrita anteriormente.

## Interruptor global de comentarios

La administración `/astro/admin/android/#comentarios` ofrece «Habilitar comentarios»,
con enlace desde Comentarios. Usa sesión administrativa, POST y CSRF existentes.
El formulario publica exclusivamente `comments.enabled` dentro de una nueva revisión
Android, con revisión esperada para rechazar ediciones obsoletas. Conserva los demás
ajustes, avisos y preferencias. No necesita migración: las revisiones anteriores sin
`comments` se interpretan como `{"enabled":true}`; un valor presente debe ser booleano.
Restaurar una revisión restaura también su estado de comentarios (true en revisiones
anteriores a este campo).

Contrato Android:

- `GET /astro/android/v1/config` mantiene schema_version 1 y añade
  `comments: {enabled: true|false}`. Android debe ignorar campos nuevos desconocidos.
  La revisión, issued_at, expires_at, ETag y validaciones siguen el mecanismo existente.
- Config ahora exige `Cache-Control: public, no-cache, max-age=0, must-revalidate`
  y `X-Accel-Expires: 0`, también en 304. Consultar con If-None-Match; un cambio
  devuelve 200 y nueva revisión/ETag. Weather conserva su política y notices su
  revalidación actual. El proxy debe conservar el validador y no servir copias previas.
- Con el servicio pausado, **todo** `/astro/android/comments/v1/` responde HTTP 503:
  `{"schema_version":1,"error":{"code":"comments_disabled","message":"Los comentarios están deshabilitados","retryable":false}}`.
  Se comprueba antes de autenticación, parsing, registro o acceso al historial.
  No hay Retry-After ni WWW-Authenticate para este estado. Todas las respuestas
  conservan `private, no-store, max-age=0` y exclusión de caché del proxy.
- Android debe reconocer `error.code` antes del tratamiento genérico de 503,
  suspender operaciones de comentarios y conservar credencial, historial,
  preferencias y mensajes pendientes. No tratarlo como 401 ni registrar otra identidad.
  Volver a consultar config mediante la sincronización existente; al recibir true,
  reanudar con la misma credencial y claves idempotentes. Una config local antigua
  nunca elude el bloqueo del servidor.

La administración y el historial siguen disponibles. La pausa no escribe ni borra
conversaciones, mensajes, adjuntos, tokens ni preferencias. El ciclo FCM retorna
`disabled=true`, sin cargar credenciales ni contactar Firebase. El dispatcher también
comprueba el estado, incluso dentro de la transacción antes de tocar cada pendiente;
el lock de `android_service_state` serializa envíos con publicaciones del interruptor.
Un envío ya iniciado puede terminar antes de confirmarse la desactivación; la pausa
no retira notificaciones ya entregadas a Firebase. Los pendientes se conservan y al
reactivar siguen las reglas previas de lectura, antigüedad y reintento.
El scheduler registra `disabled`, diferenciado de `not_configured`.

### Validación del interruptor — 1 de noviembre de 2026 (Buenos Aires)

Desplegados por FTPS únicamente estos archivos, con respaldo previo y comparación
byte a byte posterior: `admin/android/index.php`, `admin/comentarios/index.php`,
`includes/android/contracts.php`, `includes/android/http.php`,
`includes/android-comments/repository.php`, `includes/android-comments/http.php`
y `includes/android-comments/fcm.php`. Sin migraciones, commit ni push.

En Docker pasaron 75 comprobaciones de comentarios, 34 HTTP de comentarios,
64 de servicios y nueve HTTP de servicios. Las suites de contratos/repositorios
pasaron también con `php -n` (75 y 64). Se ampliaron
`tests/android-comments.php`, `tests/android-comments-http.php`,
`tests/android-services.php` y `tests/fixtures/android-comments-db.php`.
Sintaxis de los siete PHP y whitespace correctos. La integración visual responsive
se revisó por código reutilizando las clases existentes; no se hizo prueba de
navegador para este interruptor.

En el hosting se validó la identidad MySQL antes de operar (host lógico,
@@hostname, DATABASE() y zona de sesión). El formulario administrativo publicó
revisión 2 deshabilitada y revisión 3 habilitada, partiendo de revisión 1.
Se comprobaron persistencia, CSRF inválido 403, edición obsoleta 422, las siete
operaciones API con 503 comments_disabled y el prefijo/base del módulo bloqueado.
Config y config.php terminaron coherentes, con true y revisión 3; se verificaron
200 ante ETag anterior, 304 ante ETag vigente y revalidación HTTP obligatoria.

Una identidad sintética conservó su credencial e historial al reactivar. Durante
la pausa se compararon conteos y hashes íntegros de las tres tablas de comentarios,
incluidos secretos sólo dentro del hash calculado en servidor: no hubo cambios.
La administración siguió mostrando el historial. El dispatcher invocó cero veces
al sender y el ciclo FCM devolvió disabled con cero envíos, sin contactar Firebase.
No se probó recepción física en Android ni se enviaron notificaciones de prueba.
Se conservaron weather, play_review y compatibility sin cambios.

La identidad sintética y su mensaje se retiraron mediante la administración;
la sesión de prueba se cerró y el diagnóstico protegido temporal se eliminó,
comprobando que su URL ya no estaba disponible. El servicio quedó habilitado.


## Wear feedback metadata (13/11/2026)

El adjunto consentido admite `wear`: lotes, nodo, versiones, fechas, cobertura,
planificacion estimada y evidencia de recepcion. `historical: true` identifica
datos persistidos, no una consulta actual. Lista cerrada y validacion en
`includes/android-comments/wear-diagnostics.php`. No se aceptan nombres de lugar,
elevacion ni coordenadas precisas Wear: se usan grados enteros. Android aplica
esa misma aproximacion a toda ubicacion saliente, incluida la principal.
Se conserva el contrato y la idempotencia de clientes anteriores. Limite de
adjunto: 12 KiB con Wear, 4 KiB sin Wear; cuerpo HTTP sin cambios. Preparar el
adjunto no consulta al reloj ni genera ni transfiere datos astronomicos.

Pruebas: `php tests/android-comments-wear.php` (9 comprobaciones puras),
`php tests/android-comments.php` (75 comprobaciones, SQLite aislado).
Desplegar solo los dos archivos de contrato: primero wear-diagnostics.php y
luego contracts.php. Sin migraciones ni cambios en bases de datos.
