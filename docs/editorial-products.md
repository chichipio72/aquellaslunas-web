# Publicación editorial compartida — 2026-11-21

**Activación productiva completada el 21/11/2026.** Informe y evidencia resumida en `/srv/proyectos/aquelloscielos/docs/despliegue/editorial-produccion-2026-11-21.md`.

## Contratos

Aquellas Lunas es la autoridad MySQL/editorial. `contenido_articulos_publicacion`
tiene una fila por artículo: `articulo_id` (PK), `aquellas_lunas`, `aquellos_cielos`.
Publicación por producto, visibilidad global, visibilidad de bloques y temas son
capas independientes. La migración asigna ambos productos a TODOS los artículos
existentes, incluidos los ocultos, sin actualizar ninguna fila editorial previa.
Las reglas lunares y todos los IDs `moon.*` conservan significado e identificador.

- `/astro/content-export.php` y `?schema=1` mantienen el esquema predeterminado.
- `?schema=2` mantiene el contrato y catálogo lunar de temas/reglas.
- `/astro/content-export-cielos.php?schema=2` publica el catálogo AC (lunar y general).
  También admite el formato 1. Conserva el sobre completo, base64/checksum y añade
  `product: aquellos-cielos` y `publication_state: published|empty|disabled` al payload.
- Cada representación tiene revisión/ETag propios. Cambios exclusivos de AC no
  invalidan las revisiones AL. Un despliegue modifica la huella del exportador y
  ocasiona una descarga completa normal, sin cambio de protocolo.
- Compartidos conservan canonical AL; exclusivos AC tienen canonical AC por el
  mismo slug. Las relaciones exportadas sólo incluyen destinos del producto.
- El conteo esperado se comprueba independientemente del listado SQL: un error de
  selección no puede producir una exportación completa aparentemente vacía.
- Validación precede a ETag/HEAD/304. Fallos de esquema, asignaciones incompletas,
  SQL o contenido publicado inválido producen 503/no-store, sin ETag.

Antes de registrar la migración, AL admite la lectura heredada si aún no existe
la tabla. AC exige la tabla desde su primera consulta. Después de registrar
`20261121_content_products`, perderla es un error incluso para AL. No borrar ese
registro como reversión. Una tabla existente con filas faltantes siempre falla.

## Administración e identidades

El editor incluye controles por producto, información en el listado y cambios de
publicación en la revisión masiva. `products` es opcional en los paquetes/revisión
JSON versión 1: omisión conserva productos al revisar/editar; un paquete antiguo
nuevo conserva publicación compartida. `[]` retira ambos productos sin cambiar
`visible`. Los temas generales tienen IDs `astronomy.*` controlados en PHP.

El formulario autenticado conserva `_database_id` de trivias, curiosidades y
opciones. Se comprueba pertenencia al padre y duplicación antes de usar IDs.
Se actualizan filas existentes; nuevas filas utilizan AUTO_INCREMENT. Cambiar
texto o reordenar no renumera opciones. Bloques retirados se conservan ocultos.
Las opciones explícitamente quitadas se eliminan; no se reutilizan sus IDs.
Llamadores antiguos sin IDs de opciones sólo pueden guardar colecciones de igual
cantidad, conservando su identidad por orden. Cambios estructurales sin identidad
exigen recargar el editor. Todo el guardado revierte ante un error.

No agregar IDs internos a paquetes portables. No usar el importador de altas como
actualizador ni restaurar el borrado/reinserción masiva del editor anterior.

## Widgets

`includes/content-widgets.php` describe únicamente embeds permitidos, con versión,
URL y fallback enlazable. No añade campos al exportador AL ni cambia su HTML o el
lector Android. No se trasladó ninguno de los cuatro widgets ni se alteró el
colisionador 2D. La web AC representa los iframes como enlaces por ahora.

## Aplicación manual y respaldo

La migración es manual en registry; el cron no la aplica. No ejecutar sobre WEB_DB
compartida desde desarrollo. El procedimiento productivo exige:

1. Respaldar privadamente los archivos afectados y registrar sus hashes. Capturar
   exportaciones v1/v2 previas, ETags, checksum e IDs. Suspender brevemente edición
   administrativa durante el cambio; no detener lecturas públicas.
2. Publicar sólo el cuerpo de migración y su runner, sin activar aún el consumidor.
3. En CLI del hosting, con configuración propia y directorio privado existente:
   `php scripts/migrate-content-products.php --backup-dir=/ruta/privada/existente`.
   El runner rechaza conexiones read-only y directorios dentro del document root,
   adquiere el lock común, respalda las siete tablas en snapshot consistente,
   verifica el archivo y aplica únicamente tabla/asignaciones nuevas. Registra el
   checksum en el ledger al terminar. Si falta una precondición, aborta.
4. Publicar los módulos/editor/exportadores verificados. Comparar payloads v1/v2
   con los capturados antes: idénticos antes de nuevas decisiones editoriales.
   Comprobar GET/HEAD/200/304/503 y origen/proxy real de If-None-Match.
5. Provisionar el caché AC con el usuario de PHP y su actualización CLI programada,
   validar la primera descarga y luego habilitar consumo/navegación AC.
6. No exigir actualización Android: su endpoint, sobre, IDs y cuerpo HTML siguen
   siendo los anteriores. La comprobación de APK/offline real sigue siendo una
   validación adicional pendiente; no se obtuvo el código editorial Android.

El runner no respalda una tabla de publicación preexistente de una ejecución
parcial: antes de reintentar un despliegue interrumpido, respaldarla también y
revisar su estado. Su cuerpo es idempotente: no reemplaza decisiones ya existentes.

Reversión: conservar la tabla nueva, el ledger y los lectores que filtran por
producto; desactivar el consumo/actualización AC y restaurar únicamente componentes
compatibles. NO restaurar lectores antiguos una vez publicados exclusivos AC:
volverían a exponerlos en AL. NO restaurar el guardado antiguo que recrea IDs.
Ante un fallo de migración parcial, conservar lo creado y completar hacia adelante;
no borrar tablas o registros. Restaurar datos desde respaldo requiere evaluación
específica y no forma parte de este cambio.

## Pruebas y estado

`tests/content-products.php`: SQLite en memoria; identidad, productos, retiradas,
importación/revisión heredadas, canonical, temas, vacíos/errores y filtro defectuoso.
`tests/content-products-http.php`: servidor PHP efímero; endpoint real con inyección
exclusivamente de DB/config aisladas, 200/304/HEAD/400/405/503 y ETags distintos.
`tests/content-products-mysql.php`: SOLO MariaDB efímera en 127.0.0.1:13379,
base editorial_central_test; DDL/FKs reales, migración, AUTO_INCREMENT y reordenado.
`tests/fixtures/editorial-schema.sql` contiene únicamente DDL, sin datos reales.

Pasaron además exportación, temas, embeds, relaciones, búsqueda, breadcrumbs y
pruebas PHP base. Payload/checksum v1 y v2 comparados byte a byte con el exportador
anterior usando las mismas fixtures: iguales. La migración sin cambios editoriales
conserva también la revisión; la publicación de código nuevo cambia la huella del
exportador una vez, como en el mecanismo anterior.

Durante la etapa local previa no se aplicó la migración ni se desplegó a hosting. La activación posterior está documentada en el informe enlazado arriba. No se
modificaron filas del CMS compartido. No ejecutar tests históricos de editor,
portada o MySQL que llaman WEB_DB con escrituras; usar los aislados anteriores.

Comprobación adicional de solo lectura del CMS actual desde el código local nuevo:
ambos esquemas entregaron 30 artículos, 67 trivias, 83 curiosidades y 259 opciones.
No se modificó ninguna fila. Durante esa comprobación previa, la publicación por producto aún no estaba activada
en la base compartida; se comprobó también la lectura heredada durante el rollout.
La administración obtiene las asignaciones por lote, sin una consulta de productos
por cada artículo.

## Particularidades comprobadas en producción

El consumidor AC usa cURL ya instalado porque el hosting deshabilita
allow_url_fopen. Envía User-Agent explícito y verifica TLS; no requiere cambiar
php.ini. El proxy puede debilitar ETags: se admite W/ sólo si la revisión opaca
es idéntica, sin relajar checksum, complete ni validación de referencias.
El cron AC quedó cada cinco minutos; se observaron ejecuciones reales 304.
El crontab AL y las siete tablas editoriales originales permanecieron iguales.

Los formularios administrativos incluyen `products_present=1`. Su ausencia en
un formulario antiguo conserva los productos; no equivale a desmarcar ambos.
Se probó esta distinción en SQLite y se publicó la corrección sin editar datos.
No se modificó Android y no se verificó directamente la aplicación instalada.
