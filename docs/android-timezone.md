# Zonas horarias Android v1

Implementado el 02/11/2026. GET público HTTPS:
`https://aquellaslunas.com.ar/astro/android/v1/timezone?latitude=-34.6037&longitude=-58.3816`.
También existe el archivo `.php`; la ruta sin extensión usa la reescritura absoluta del hosting.

## Contrato

Sólo acepta `latitude` y `longitude`, escalares numéricos finitos en [-90,90] y
[-180,180], respectivamente, hasta 40 caracteres cada uno. No redondea coordenadas.
HTTP 200, JSON esquema 1:

```json
{"schema_version":1,"status":"resolved","zone_id":"America/Argentina/Buenos_Aires","candidates":["America/Argentina/Buenos_Aires"],"dataset":"geo-tz-1970-ed663141"}
```

`ambiguous` contiene varias zonas únicas ordenadas y `zone_id:null`; `unresolved`
contiene `candidates:[]` y `zone_id:null`. Nunca se elige el primer candidato.
Polos y zonas oceánicas `Etc/*` no se convierten en una zona civil regional.
La respuesta describe el dataset geográfico vigente, no reconstruye fronteras políticas históricas.
El cliente usa sus reglas IANA para la fecha elegida; el endpoint no devuelve un offset como sustituto.

Errores: 400 `invalid_parameters`, 405 `method_not_allowed` con Allow: GET,
429 `rate_limited` y Retry-After, o 503 temporal. Se conserva el sobre común
`schema_version:1,error:{code,message,retryable}` de los servicios Android.
Todos los resultados y errores son `Cache-Control: no-store`; no hay caché de coordenadas,
ni credenciales de cliente, escritura en base de datos, FastAPI o dependencia de la mini PC.

## Implementación y límites

`includes/android/timezone.php` reutiliza directamente el Finder PHP y los datos
`timezones-1970` existentes, sin cambiar la política de resolución de las páginas web.
`http.php` conserva el control común de método/tamaño y `AndroidRuntime::clientLimit`:
30 solicitudes por minuto/ruta/cliente, 60 por cliente y 600 globales. El estado efímero
contiene contadores con referencias hash, no coordenadas ni IP en claro.
No se confía en encabezados de IP suministrados por el cliente. No se añaden extensiones PHP.

Android conserva IANA con cada lugar y ofrece selección manual offline, también en mapa y
Planificador. Cambiar coordenadas cancela la consulta anterior. La zona del teléfono sólo
es una propuesta confirmable para una adquisición automática.

## Pruebas y despliegue

`docker exec web-astro php tests/android-timezone.php` y el mismo comando con `php -n`:
Buenos Aires, Londres, Katmandú, Nueva York, Tokio, ambos lados de la frontera Portugal–España,
océano, polos, ambigüedad inyectada y parámetros inválidos. El límite 31/30 se verificó con
un directorio temporal aislado. `android-services.php`: 64 comprobaciones correctas.
`android-timezone-http.php`: siete casos HTTP y límite aislado 31/30 correctos.
La suite HTTP general falla en la comprobación administrativa de CSRF de su línea 63;
no se cambió esa funcionalidad. Se verificaron separadamente los métodos y parámetros
de la ruta nueva por HTTP local y HTTPS de producción.

Despliegue dirigido por FTPS con validación TLS, comparando previamente todos los archivos
del resolver geográfico con los existentes en producción. Se publicaron sólo
`android/v1/timezone.php`, `includes/android/timezone.php`, la rama de `http.php` y la regla
de `.htaccess`, conservando el resto de sus versiones de producción. No ejecutar un mirror
general para actualizar únicamente este endpoint. Las comprobaciones públicas con curl y
cliente Android deben verificar respuestas de coordenadas distintas y `no-store`.

Respaldo previo: `bb2dbda8314f1268340068acaa4098a5881758ec` en el remoto privado
`backup-private` (`aquellaslunas-web-respaldo`). `origin` es público y no recibió este trabajo.


### Frontera real verificada en desarrollo y produccion

En `38.8542,-7.068607` la respuesta es ambiguous, zone_id null, candidatos
Europe/Lisbon y Europe/Madrid. Con longitud -7.068707 resuelve Lisboa y con
-7.068507 Madrid: aproximadamente nueve metros a cada lado. Son coordenadas
compartidas reales de los poligonos, ademas del caso ambiguo inyectado de contrato.
