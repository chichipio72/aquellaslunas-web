# Widget de fotografías: contrato público v1

## Direcciones y alcance

- Estado: `https://aquellaslunas.com.ar/astro/android/widget-photos/v1/current.php`
- Imagen: `https://aquellaslunas.com.ar/astro/android/widget-photos/v1/image.php` con **todos** los parámetros de la URL devuelta por el estado.
- Administración: `https://aquellaslunas.com.ar/astro/admin/widget-photos/`, con la sesión administrativa habitual.

GET y HEAD, HTTPS, sin registro, cookie ni autenticación de usuario. No hay catálogo
público, búsqueda, paginación, historial ni consulta por ID. El cliente no construye
la URL de imagen. La biblioteca física permanece fuera de `public_html`.

## Estado

Solicitud inicial sin parámetros:

```http
GET /astro/android/widget-photos/v1/current.php HTTP/1.1
Host: aquellaslunas.com.ar
```

Respuesta 200, JSON UTF-8 (ejemplo ilustrativo):

```json
{
  "schema_version": 1,
  "status": "published",
  "publication": {
    "id": "123",
    "starts_at": "2026-12-07T15:00:00.000000Z",
    "ends_at": "2026-12-08T03:00:00.000000Z"
  },
  "photo": {
    "id": "0123456789abcdef0123456789abcdef",
    "version": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
    "width": 1080,
    "height": 1920,
    "bytes": 245678,
    "mime_type": "image/webp",
    "url": "https://aquellaslunas.com.ar/astro/android/widget-photos/v1/image.php?publication_id=123&photo_id=0123456789abcdef0123456789abcdef&version=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa&expires=1796662800&key_id=v1&signature=FIRMA_DEL_SERVIDOR",
    "url_expires_at": "2026-12-07T17:00:00Z"
  },
  "poll_interval_seconds": 3600
}
```

Los IDs son strings opacos; `publication.id` identifica una vigencia efectiva, no
una reserva administrativa. Una misma foto puede tener varias publicaciones.
`photo.version` es el SHA-256 hexadecimal de los bytes WebP optimizados. Dimensiones
y bytes describen exactamente esa imagen; no se envían miniaturas ni originales.
Todos los tiempos son UTC RFC 3339. `ends_at` puede ser null para una publicación
manual indefinida y puede anticiparse si empieza otra publicación. No identifica
ni describe la fotografía futura. `starts_at` es el comienzo efectivo registrado;
tras una interrupción puede ser posterior al comienzo originalmente programado.

Sin foto vigente se responde **200**, también con ETag:

```json
{"schema_version":1,"status":"empty","publication":null,"photo":null,"poll_interval_seconds":3600}
```

No se utiliza 204 ni una imagen de reserva implícita. Android debe presentar su
estado vacío y retirar la imagen anterior como publicación vigente.

## Consulta condicional y renovación

Guardar el ETag recibido y el cuerpo asociado. La siguiente consulta envía ese
valor exacto mediante `If-None-Match: "..."`. 304 no tiene cuerpo: conserva el JSON
anterior. Se admiten validadores débiles y listas HTTP. No usar `If-None-Match: *`
para mantener una copia: sólo comprueba existencia, no su versión.
Cloudflare puede entregar un ETag débil (`W/"..."`): conservarlo completo, sin
añadir otro prefijo. Esto se verificó sobre el dominio definitivo.

El ETag del estado incluye la publicación, la foto y la concesión de descarga.
Las concesiones cambian en cada hora UTC: vencen al comienzo de la hora siguiente
a la próxima, como máximo dos horas después de su emisión, o al final conocido
de la publicación si ocurre antes. La fecha límite subsegundo se redondea hacia
arriba a segundos para la firma; la vigencia se comprueba además con precisión
de microsegundos. Una nueva concesión produce **200 y otro ETag aunque no haya
cambiado la foto**. Así nunca se prolonga una URL vencida mediante un 304.

Consultar inicialmente cada 3600 s. Si se conoce un final más próximo, adelantar
la próxima consulta a ese límite. Comparar `photo.id` y `photo.version` con la copia
local íntegra: descargar sólo si cambian o falta una copia válida. Renovar una URL
no requiere descargar de nuevo la misma imagen. Una nueva `publication.id` con
idéntica foto actualiza sus tiempos, sin obligar a transferir los mismos bytes.

Descargar a un temporal, comprobar tamaño/SHA-256 y sustituir atómicamente la copia.
No anexar parámetros a la URL ni persistirla como identificador de imagen. Android
deberá definir su política de presentación offline: el servidor no puede revocar
bytes ya descargados. Tras `ends_at`, no presentar como vigente una copia antigua
sin revalidar el estado.

## Descarga y revocación

200 entrega `Content-Type: image/webp`, `Content-Length` y ETag de los bytes. HEAD
entrega los mismos encabezados sin cuerpo. `If-None-Match` puede dar 304, **sólo
después** de comprobar firma, vencimiento y publicación vigente.

La firma HMAC-SHA256 vincula publicación, foto, versión, expiración y clave. Cada
petición verifica que esos tres identificadores coinciden con la publicación
vigente; desactivar, eliminar, finalizar o sustituir una foto invalida sus URLs
anteriores aunque no hayan vencido. No hay descarga histórica por ID, ni rutas
elegidas por el cliente. Una transferencia ya autorizada/en curso no se interrumpe
a mitad; no se mantiene un lock SQL durante la transferencia.

Al recibir 403 por vencimiento o 404 por cambio de publicación, consultar de nuevo
el estado una vez y usar su URL si aún se necesita descargar. Evitar bucles de
reintento. Nunca reutilizar la firma con IDs modificados.

## Caché, errores y límites

Estado: `Cache-Control: public, no-cache, max-age=0, must-revalidate, no-transform`.
Imagen: `private, no-cache, max-age=0, must-revalidate, no-transform`. CDN/LiteSpeed
reciben instrucciones explícitas para no servir copias sin pasar por PHP. Se
aprovechan ETag/304 y la copia de Android; no una caché fresca que impida revocar.
No registrar URLs firmadas en analytics o informes de fallos.

| HTTP | Código JSON / significado | Acción |
| --- | --- | --- |
| 200 | Estado publicado/vacío o WebP | Guardar cuerpo y ETag |
| 304 | Representación vigente sin cambios; sin cuerpo | Reutilizar copia validada |
| 400 | `invalid_parameters` | Corregir petición; estado no acepta parámetros |
| 403 | `invalid_signature`, `signature_expired` | Obtener nueva URL del estado |
| 404 | `image_not_current` | Actualizar estado; nunca inferir otro ID |
| 405 | `method_not_allowed`, `Allow: GET, HEAD` | Corregir método |
| 429 | `rate_limited`, `Retry-After` | Esperar; no reintento inmediato |
| 503 | `service_unavailable` o indisponibilidad del limitador | Esperar `Retry-After`; conservar último estado como dato antiguo |

Errores JSON, sin ETag y con `Cache-Control: no-store`:

```json
{"schema_version":1,"error":{"code":"signature_expired","message":"La URL de imagen venció","retryable":true}}
```

Los mensajes son orientativos; ramificar por HTTP/código, no por texto. HEAD no
devuelve cuerpo tampoco en errores. Límites iniciales por minuto: estado 600
globales y 60 por dirección observada por PHP; imagen 120 globales y 20 por dirección.
Ventanas atómicas en filesystem privado, identidades HMAC, sin persistir IP en el
limitador. No confiar en encabezados de IP enviados por el solicitante. NAT/proxy
pueden compartir límites. Se pueden ajustar en configuración privada del hosting;
no equivalen a protección contra un ataque distribuido volumétrico.
El limitador puede responder `storage_unavailable` o `request_in_progress` con
HTTP 503; se conserva el código existente del componente compartido.

La capa Cloudflare puede responder con un error HTML antes de llegar a PHP.
El cliente debe contemplar cuerpos no JSON y evitar bucles. En producción se
verificó acceso anónimo con `okhttp/4.12.0`; el agente genérico `Python-urllib`
fue bloqueado en el perímetro y se sustituyó sólo para la herramienta de diagnóstico.

## Operación y compatibilidad

La configuración privada `astronomia.php` contiene `widget_photo_api.enabled`,
`active_key_id`, `keys` y opcionalmente `limits`. Sin habilitación explícita falla
cerrado con 503. Claves aleatorias de 32 bytes, nunca Git/APK/logs; para rotación,
emitir con una nueva clave y conservar la anterior hasta dos horas, o retirarla
inmediatamente para revocación total. El campo `key_id` es público, la clave no.

La API reutiliza el publicador SQL y cron común de un minuto; las consultas
recuperan una transición vencida si el cron llega tarde. El caso estable usa
consultas indexadas y no recorre el catálogo ni escribe en cada petición. El
indicador `scheduled_task_status.widget_photo_publications` permite comprobar
ejecuciones reales del cron, independiente de las consultas públicas.

Contrato v1 independiente de los servicios del asistente y de Android. Campos
aditivos deben tolerarse; cambios incompatibles requieren otra versión de ruta.
No requiere Mini PC, FastAPI, registro de usuarios ni integración Android aquí.
