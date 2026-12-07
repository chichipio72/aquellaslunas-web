# Fotografías del widget: gestión de publicaciones

Implementación inicial del 06/12/2026, **desplegada y verificada en el hosting el
07/12/2026 UTC**. Amplía la [biblioteca privada](fotografias-widget.md).
La API pública y las firmas se incorporan por separado con su
[contrato Android v1](widget-fotografias-api-v1.md), sin cambios en Android.
[Despliegue y pruebas reales](fotografias-widget-despliegue-2026-12-07.md).

## Reglas

- Todas las fechas administrativas se interpretan en
  `America/Argentina/Buenos_Aires`, independientemente del navegador, ubicación,
  zona del servidor o contexto temporal simulado de las herramientas astronómicas.
  La persistencia usa instantes UTC con microsegundos.
- Automática: al cambiar la fecha en Buenos Aires (00:00) se selecciona sólo entre
  fotos activas/no eliminadas. Primero las nunca publicadas; luego las de último
  inicio de publicación más antiguo. El historial considera todas las modalidades.
  La elección es aleatoria dentro del grupo empatado (`random_int`). Se excluye
  la última foto efectivamente publicada si queda alguna alternativa activa.
- Se conserva la elección automática del día mientras siga disponible; al terminar
  una especial se recupera esa elección, salvo que haya quedado inactiva/eliminada
  o provoque una repetición consecutiva evitable. Con una única foto puede repetirse.
- La publicación manual empieza al guardar: hasta la próxima medianoche, hasta un
  instante elegido o indefinidamente. Las programadas requieren inicio futuro y
  final estrictamente posterior; se pueden modificar/cancelar antes del inicio.
- Manuales y programadas prevalecen sobre la automática. **No se permite solapar
  dos publicaciones especiales**, incluidas las indefinidas. Se advierte el conflicto
  sin guardar cambios; hay que ajustar o finalizar/cancelar la otra. Ésta es la
  opción conservadora aplicada ante la prioridad relativa no especificada; no se
  interrumpen ni se pierden programaciones silenciosamente. Los extremos son
  `[inicio, fin)`, por lo que dos publicaciones contiguas sí están permitidas.
- Al finalizar anticipadamente una especial, o al vencer, se retoma la automática
  si no hay otra especial vigente. Finalizar no altera el período originalmente
  reservado; el fin efectivo se conserva en el historial.
- Desactivar/eliminar una foto cierra su publicación vigente e invalida todas sus
  reservas pendientes en la misma transacción. Reactivarla no restaura esas reservas.
  Si no quedan fotos activas, no hay publicación; al volver a haberlas se recupera
  la automática en la siguiente conciliación. No se publica una foto inactiva.

## Persistencia y concurrencia

La tabla existente `widget_photos` conserva su contrato y sus IDs/tombstones.
No se migran fotografías ni se guardan originales. La nueva migración agrega sólo:

| Tabla | Responsabilidad |
| --- | --- |
| `widget_photo_publications` | Reservas manuales/programadas, vigencias solicitadas, estado, revisión y clave de solicitud. |
| `widget_photo_publication_history` | Publicaciones efectivamente materializadas, foto/nombre al publicar, modalidad, inicio y fin reales. |
| `widget_photo_publication_state` | Fila única, elección automática del día y última conciliación. |

Las referencias apuntan a los IDs estables, nunca a rutas suministradas por HTTP.
El nombre del historial se conserva al eliminar una foto; las imágenes siguen
inaccesibles si se eliminó. Una reserva vencida sin haber comenzado queda `missed`,
no se convierte en una fila falsa del historial de publicaciones.

El lock `SELECT ... FOR UPDATE` de la fila única serializa cron, comandos de
administración y cambios de elegibilidad. El índice único sobre la columna generada
`open_slot` impide dos filas abiertas incluso ante una escritura incorrecta que
ignore el protocolo. Se revalida la actividad dentro del lock y los cambios son
transaccionales. Una caída antes del COMMIT conserva el estado anterior.

Cada formulario de creación lleva un ID aleatorio estable durante su envío.
Repetirlo con el mismo contenido devuelve la misma reserva, incluso desde procesos
simultáneos; reutilizarlo con otros datos se rechaza. Las ediciones/cancelaciones
futuras requieren la revisión esperada para no pisar cambios de otro administrador.

Los cambios de disponibilidad usan el mismo lock antes de actualizar metadatos.
Eliminar conserva el lock de biblioteca existente, toma luego el lock SQL, deshabilita
y concilia, confirma SQL y finalmente elimina los archivos; conserva el tratamiento
`cleanup_pending`. No adquirir el lock de biblioteca desde el publicador: así se
evita invertir el orden y se conservan los uploads concurrentes existentes.

## Cron y recuperación

Se reutiliza `scripts/run-scheduled-tasks.php`, después de adquirir su lock común.
El ciclo de fotografías es independiente: su fallo se registra sanitizado y no
impide intencionalmente FCM/avisos. Si la migración no está preparada se omite, sin
crear tablas automáticamente ni bloquear la biblioteca anterior. La administración
concilia también al consultar el panel o ejecutar acciones.

El cron debe ejecutarse al menos una vez por minuto para la puntualidad esperada.
La hora lógica de rotación es 00:00 Buenos Aires; el cambio se materializa en el
primer ciclo/consulta posterior. No se promete ejecución en tiempo real si el cron
está retrasado, conserva un lock ajeno o el servidor no está disponible. No se
crean procesos permanentes ni otro cron. No requiere la mini PC una vez desplegado.

Al recuperar una interrupción:

1. Se cierran vigencias vencidas en su límite conocido; las invalidadas se cierran
   al detectarse, sin prolongarlas más allá de un vencimiento anterior.
2. Las reservas completamente transcurridas se marcan no ejecutadas, sin fabricar
   publicaciones ni selecciones diarias durante la caída.
3. Si una especial sigue vigente, se materializa desde la recuperación. Si no,
   se selecciona la automática para la fecha actual. Puede quedar un hueco histórico
   durante la interrupción; el historial no prueba entrega al futuro widget.
4. Repetir el ciclo no agrega filas ni cambia una publicación ya vigente. Un reloj
   de proceso ligeramente atrasado se acota a la última conciliación guardada.

## Administración y acceso

Se conservan cargas, optimización WebP, duplicados, imágenes privadas y borrado de
la biblioteca. La sección añade foto/modo/período vigentes, formularios manual y
programado, edición/cancelación futura, finalización anticipada, historial paginado
(20) y agenda paginada (25). Las reservas no ejecutadas/canceladas/invalidadas se
muestran aparte del historial efectivo. Los controles reutilizan los estilos,
confirmaciones, sesión y CSRF existentes y funcionan con formularios nativos.

`admin/widget-photos/publications.php` es exclusivamente administrativo:
GET autenticado para refrescar el panel privado; POST autenticado y CSRF para
acciones. No es el endpoint del futuro widget. Conserva no-store, noindex y nosniff.
La galería refresca el panel tras uploads/cambios de actividad/borrado mediante su
JavaScript existente, sin polling ni borrar el progreso de carga. Los nombres
se escapan en HTML. La imagen administrativa sigue pasando por `image.php` con
sesión. La API sólo permite la foto vigente con firma temporal; no publica el
catálogo, enlaces al filesystem ni imágenes de la agenda/historial.

## Procedimiento de despliegue

1. Revisar el diff de esta rama contra los cambios posteriores en hosting. Respaldar
   coordinadamente tablas y carpeta privada. No ejecutar el espejo general sobre
   otros experimentos pendientes ni sobrescribir archivos compartidos remotos.
2. Verificar identidad de la base productiva: `@@hostname`, `DATABASE()`, versión,
   zona de sesión y conexión del hosting. Usar la configuración privada existente,
   nunca la conexión compartida de sólo lectura de Docker. No imprimir secretos.
   Se requieren PDO MySQL/MariaDB, InnoDB, FK, columna generada almacenada e índices
   únicos; se validó MariaDB 11.4. La base del hosting debe soportar esos contratos.
3. Transferir sólo los archivos revisados de esta etapa: includes del publicador,
   vista y biblioteca; archivos de `admin/widget-photos/`; cron común; registro de
   migraciones y los dos archivos nuevos de migración. No transferir `tests/`,
   originales, storage, secretos ni otros experimentos. La allowlist y órdenes
   FTPS explícitas del script general ya incluyen la nueva migración antes del
   registro. Instalar primero los nuevos helpers y archivos SQL, después la
   biblioteca/vistas/endpoint y finalmente cron/registro; activar las tablas al
   terminar. Reemplazar archivos compartidos de forma atómica. El espejo general
   no sustituye este despliegue dirigido y su orden cuando hay cambios ajenos.
4. Aplicar explícitamente desde PHP CLI del hosting:

   ```sh
   php scripts/migrations/create-widget-photo-publications.php
   ```

   La migración es idempotente, manual y no bloqueante; crea sólo las tres tablas
   nuevas y su fila de coordinación. No modifica la tabla de fotos existente.
   Registrar `20261206_widget_photo_publications` y el SHA-256 de
   `scripts/migrations/widget-photo-publications.sql` en el ledger existente
   `application_schema_migrations` tras verificar el resultado, como en la primera
   etapa. No cambiar el checksum de la migración antigua ya aplicada.
5. Confirmar el cron CLI existente y su cadencia de un minuto; no duplicarlo. Revisar
   permisos de escritura de las tablas y conservar la carpeta privada y sus 0700/
   0600 existentes. No se necesita otra variable, carpeta, clave o extensión de imagen.
6. Verificar autenticación/CSRF, foto/modo/vigencia, medianoche Buenos Aires, cierre
   y recuperación, conflictos, actividad y borrado con recursos autorizados. No
   borrar fotografías reales como diagnóstico. Controlar que las imágenes sigan
   fuera de public_html y sin acceso anónimo. Esta entrega no certifica producción.

Reversión: detener sólo el uso de publicaciones/revertir sus archivos revisando
cambios posteriores, conservando tablas, historial y fotos. Restaurar la biblioteca
y cron anteriores de forma dirigida si corresponde; no borrar datos ni aplicar
resets de tablas como efecto de revertir código. No reutilizar IDs de solicitudes.

## Validación realizada

Las pruebas usan una copia aislada en `storage/widget-publications-review-20261206`,
no el checkout compartido, y MariaDB efímera en loopback 13381 en el namespace del
contenedor PHP. No se ejecutó el cron completo (incluye jobs ajenos) ni se escribió
en WEB_DB real o en el hosting.

- Contratos PHP con y sin extensiones configuradas: fecha IANA, entrada inválida,
  prioridad nunca publicada/antigua, selección dentro del grupo y no repetición.
- MariaDB/InnoDB real: migración repetida, tres duraciones manuales, prioridad de
  especiales, períodos contiguos, conflictos, revisión de ediciones, cancelación,
  fin anticipado, agotamiento/reactivación, biblioteca real y tombstones.
- Cron concurrente en tres procesos; reservas solapadas concurrentes; formulario
  manual repetido; fallo SQL con rollback y terminación del worker antes del COMMIT.
- Reinicio real de la base efímera: retoma especial vigente, marca la omitida,
  no inventa historial y vuelve a automática al vencer.
- Chromium/HTTP real: autenticación, CSRF, no-store, imagen vigente, publicación
  manual, conflicto sin guardado, edición/cancelación, cierre anticipado, actualización
  al cambiar fotos, XSS, agotamiento, vuelta a automática y anchos 1280/768/360.
  Sin capturas ni errores JavaScript. No se agregó dependencia al producto.
- Regresión GD/WebP/SQL de la biblioteca antes de la migración nueva.

Las pruebas sintéticas no miden carga prolongada ni garantizan puntualidad de cron
bajo fallos del hosting. La selección uniforme se valida dentro del grupo empatado;
no es una certificación estadística de la distribución del generador aleatorio.

Resultados: 15 comprobaciones de contratos, aprobadas tanto con PHP normal como
con `php -n`; 55 de MariaDB/transiciones/rollback/concurrencia; 5 tras reiniciar
la base; 24 de HTTP/Chromium; 48 de regresión de biblioteca sin migración nueva.
Sintaxis correcta en los 13 archivos PHP afectados, JavaScript y Bash. El script
Bash se conserva con LF para Linux. No se ejecutó el despliegue ni el cron completo.
Los contenedores y el servidor HTTP de pruebas se retiran al terminar; no son
requisitos del producto. La copia de revisión y resultados sanitizados son evidencia
local, no un servicio ni una dependencia del hosting.

Base de trabajo: `b4f7eb6` (biblioteca privada desplegada), rama independiente
`codex/widget-photo-publications`. No se cambiaron la rama ni archivos rastreados
del checkout compartido, y no se integraron experimentos ajenos.
