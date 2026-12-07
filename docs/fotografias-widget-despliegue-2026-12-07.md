# Fotografías del widget: despliegue completo

Verificado el **07/12/2026 UTC**. Biblioteca privada, publicaciones y API del widget
operativas en producción, sin cambios en Android ni motores astronómicos.

- [Administración](https://aquellaslunas.com.ar/astro/admin/widget-photos/).
- [Estado público vigente](https://aquellaslunas.com.ar/astro/android/widget-photos/v1/current.php).
- [Contrato completo para Android](widget-fotografias-api-v1.md): solicitudes,
  ejemplos, HTTP, actualización, ETag, firmas, errores y presentación offline.
- [Evidencia sanitizada](fotografias-widget-produccion-2026-12-07.json).

## Integración y despliegue

La rama `codex/widget-photo-api` parte de `experiment/asistente-astronomico`
(`b4f7eb6`). Se creó `backup/widget-photo-before-api-20261207` y se integró por
fast-forward `codex/widget-photo-publications`, commit `9e2777b`. El código nuevo
de API y sus pruebas están en `8accc96`. Respaldos y etiquetas anteriores intactos.

Se reutilizaron las credenciales FTPS disponibles en el entorno y el ejecutor PHP
temporal autenticado y con vencimiento ya existente. No se pidieron contraseñas ni
se crearon cuentas de acceso. Cada ejecutor se eliminó en finally y se verificó su
ausencia por FTPS; no queda endpoint remoto de diagnóstico.

Despliegue dirigido de 15 archivos, con comprobación SHA-256 tras la transferencia:
publicador/vista, biblioteca, administración, SQL/wrapper, registro/cron y API.
Se conciliaron los archivos remotos antes de escribirlos. El registro remoto
conserva sus diferencias anteriores: no se incorporó la migración pendiente del
asistente desde el checkout local. No se ejecutó el espejo general ni se publicaron
tests, storage, fotos originales o secretos.

Identidad real: `roma.mariadb`, base `aquellaslunascom_web`, sesión `SYSTEM`, conexión
de escritura desde el hosting. Se aplicó explícitamente la migración manual
`20261206_widget_photo_publications`; tres tablas nuevas InnoDB con FK, checks,
singleton y unicidad de publicación abierta. Se registró su checksum en
`application_schema_migrations`, conservando la migración anterior de biblioteca.
No se alteró la conexión local de sólo lectura ni `.env`.

El cron existente `*/1 * * * *` ya ejecutaba `scripts/run-scheduled-tasks.php`.
Se conservó exactamente su crontab; no se duplicó ni ejecutó manualmente el ciclo
completo de avisos/FCM. El nuevo bloque es independiente de sus restantes tareas y
registra éxito en `scheduled_task_status` con clave `widget_photo_publications`.

La única clave nueva es la firma HMAC de la API, necesaria para las URLs pedidas:
32 bytes aleatorios generados **dentro del hosting**, en
`/home/aquellaslunascom/config/astronomia.php`, campo `widget_photo_api`.
No salió del servidor ni se incluyó en Git, payloads de diagnóstico o logs. La API
se mantuvo deshabilitada durante las pruebas sintéticas; se habilitó al recuperar
la fotografía real. El resto del array privado se comparó íntegramente con su
respaldo y quedó igual.

## Verificaciones reales

Se respaldaron coordinadamente las 10 filas originales y sus 20 archivos privados
(WebP y miniaturas), bajo lock de biblioteca y transacción de lectura, con hashes
de copia verificados. La configuración y crontab también quedaron respaldados
fuera del árbol público.

Se usaron dos imágenes sintéticas identificadas y exclusivas de esta validación,
con la API pública todavía deshabilitada. Las pruebas cubrieron publicación manual
indefinida inmediata, rechazo de solapamiento, finalización anticipada y vuelta a
automática, edición futura con revisión y cancelación. Después se creó una manual
con final y una programada contigua, usando reloj real:

| Suceso | UTC observado |
| --- | --- |
| Final manual e inicio programado previstos | 2026-12-07 02:01:00 |
| Inicio efectivo por cron | 2026-12-07 02:01:03.300176 |
| Final programado previsto y guardado en historial | 2026-12-07 02:03:00 |
| Retorno efectivo automático por cron | 2026-12-07 02:03:02.559896 |

Durante las transiciones se consultó el estado SQL por lectura; la marca del cron
confirmó ejecuciones reales. Se verificó el cierre exacto en los límites conocidos
y el orden de vigencias. Los recursos sintéticos se eliminaron de archivos y
tablas exclusivamente por sus IDs y nombres de propiedad comprobada; no se
limpiaron tablas ni se tocaron las fotos reales. Se conservaron sus filas, actividad,
versiones y todos los bytes originales de los 20 archivos. Permanecen 10 fotos,
directorio 0700 y archivos 0600. No quedan filas ni contexto de diagnóstico.

La API pública real verificó 200/304 en estado e imagen, HEAD, tamaño y SHA-256 del
WebP (98.580 bytes en esa descarga), firma alterada 403, firma correctamente formada
pero vencida 403, y firma válida/no vencida de publicación anterior 404 incluso
con `If-None-Match`. Parámetros/rutas manipulados, método incorrecto, listado de
directorio y acceso directo a código/storage fueron rechazados. No se exponen
nombres privados, agenda, catálogo ni historial.

Cloudflare entregó `CF-Cache-Status: DYNAMIC`, `CDN-Cache-Control: no-store`,
`Surrogate-Control: no-store` y revalidación obligatoria; LiteSpeed conservó
`no-cache`. El ETag salió débil a través del proxy y se validó sin modificarlo.
El encabezado específico `Cloudflare-CDN-Cache-Control` se consume en el perímetro;
no se exigió que fuese reenviado al cliente. Se verificó 200 con `okhttp/4.12.0`.
El agente genérico Python-urllib recibió un bloqueo HTML del perímetro: se usó
Mozilla sólo en el diagnóstico y se documentó la necesidad de tolerar errores
no JSON. No se cambiaron reglas de Cloudflare.

Panel autenticado y fragmento privados 200/no-store, POST sin CSRF 403 y acceso
anónimo a APIs administrativas 401. Las sesiones técnicas se destruyeron y su
eliminación se comprobó. Portada, Contenidos, Qué podés hacer y Fuentes/créditos
respondieron 200. Esto es una prueba de humo real, no una certificación exhaustiva
de todas las funciones del sitio.

## Pruebas locales

PHP se ejecutó en `web-astro`; MariaDB 11.4 efímera en loopback 13381, sin escribir
en WEB_DB compartida. Chromium efímero para pruebas privadas HTTP y responsive.

| Suite | Resultado |
| --- | --- |
| Contratos de publicación, PHP normal y `php -n` | 15 en cada modalidad |
| MariaDB, transiciones, conflictos, rollback y concurrencia | 55 |
| Reinicio real de la base de pruebas y recuperación | 5 |
| Firma, expiración, renovación horaria, minimización, ETag y límites; PHP/`php -n` | 32 en cada modalidad |
| Snapshot indexado, consulta estable sin escritura, cambio de publicación y vacío | 13 |
| HTTP anónimo real, WebP, 304, revocación y vacío | 18 |
| Administración Chromium, CSRF, actividad, borrado y responsive 1280/768/360 | 24 |

Sintaxis PHP de todos los archivos publicados correcta; `git diff --check` sin
errores. Se retiraron los contenedores de base/navegador y los servidores HTTP de
pruebas. No son requisitos operativos del producto.

## Respaldos y operación posterior

- Base/configuración/crontab/fotos anteriores: carpeta privada del hosting
  `/home/aquellaslunascom/widget-photo-backups/api-20261207/`, 0700/0600.
- Código anterior/posterior y manifiesto local:
  `storage/widget-photos-deployments/api-20261207/`, excluido de Git.
- Rama y commit locales conservados; bundle incremental de los commits del widget
  en ese respaldo local y en la carpeta privada del hosting. Requiere como base
  el commit `b4f7eb6`, ya existente en los respaldos anteriores.
- El envío al remoto GitHub privado permanece pendiente por falta de una credencial
  Git válida en esta sesión. FTPS sí funciona. El helper de credenciales HTTPS no
  tiene credencial y la clave SSH existente no está autorizada por GitHub. No se
  generaron nuevas credenciales ni se utilizó el remoto público `origin`.

Para actualizar: comparar hashes remotos y cambios posteriores, respaldar primero,
desplegar sólo los archivos de la etapa, invalidar OPcache y revalidar estado,
descarga, firmas y cron. No publicar el registro local entero si contiene otras
migraciones pendientes. La clave permanece en la configuración privada; no incluirla
en bundles ni transferencias. El contrato detalla rotación y límites configurables.

Para suspender sólo la API: `widget_photo_api.enabled=false` en la configuración
privada, conservando sus demás campos. Estado e imagen responderán 503, sin afectar
administración ni historial. Para revertir código, restaurar los archivos dirigidos
conservando cambios posteriores; no borrar tablas/fotos/historial como reversión.

## Límites

No se modificó Android ni se probó un widget instalado. El estado vacío y la
renovación tras una hora se probaron con relojes/fixtures deterministas: no se
desactivaron las fotos reales para simular vacío, ni se esperó una hora en producción.
La rotación a medianoche Buenos Aires y recuperación de interrupciones se probaron
localmente; en producción se observaron inicios/vencimientos reales dentro de
segundos del ciclo de un minuto, sin prometer puntualidad estricta ante caídas.

No se midió carga sostenida ni se auditó la cuenta externa de Cloudflare. Los
límites globales/por dirección y las instrucciones de caché son controles iniciales,
ajustables según adopción. Los bytes ya descargados o de una transferencia ya
autorizada no pueden revocarse; sí se rechazan nuevas descargas/304 para cualquier
publicación anterior. No existe dependencia productiva de la Mini PC.
