# Fotografías del widget — primera etapa

**Estado actual, 07/12/2026 UTC:** biblioteca, [gestión de publicaciones](fotografias-widget-publicaciones.md)
y [API pública del widget](widget-fotografias-api-v1.md) desplegadas y verificadas.
La administración y el catálogo siguen privados; sólo la foto vigente puede
descargarse con firma temporal. [Informe del despliegue](fotografias-widget-despliegue-2026-12-07.md).
Los apartados siguientes conservan la descripción e instalación histórica de la
primera entrega; las etapas posteriores reutilizan sus IDs y archivos privados.

Implementación del 06/12/2026. Sección privada en
`/astro/admin/widget-photos/`, titulada **Fotografías del widget**. Tiene acceso
desde el panel general y el menú administrativo. Es independiente de Galería,
Fotografía, Contenidos y de la aplicación Android.

**Desplegado y verificado en producción el 06/12/2026**, con autorización expresa
del usuario. Acceso: [Fotografías del widget](https://aquellaslunas.com.ar/astro/admin/widget-photos/).
Al finalizar aquella primera instalación, la biblioteca estaba vacía; requiere el login
administrativo habitual. Evidencia sanitizada:
[verificación de producción](fotografias-widget-despliegue-2026-12-06.json).

## Infraestructura reutilizada

Se revisaron `store-admin-auth.php`, navegación/panel administrativos, el upload
local de Contenidos, `store-photo-upload.php`, `store-photo-sync.php`,
`store-preview-generator.php`, `WEB_DB` y la documentación de administración y
despliegue. Se reutilizan sesión, CSRF, encabezados privados, validación de formatos,
SHA-256 y orientación EXIF. También estilos de formularios, carga y diálogos.

La carga de Contenidos conserva originales y genera JPEG públicos en `STORE_DB`;
no cumple este nuevo contrato. No se reutilizan su persistencia, precios, catálogo,
watermarks añadidos ni directorios. No se agrega otra dependencia de imágenes.
El único ajuste al procesador compartido es reemplazar el `imagedestroy()` sin
efecto al rotar un `GdImage` por liberación de su referencia, compatible con PHP 8.5.
No cambia la orientación ni la apariencia de los derivados existentes.

Diagnóstico real **de sólo lectura** del hosting: PHP 8.5.13, GD, JPEG, PNG,
lectura/escritura WebP y EXIF disponibles; `upload_max_filesize=50M`,
`post_max_size=50M`, `memory_limit=512M`, `max_execution_time=30`.
En el diagnóstico inicial se usó el ejecutor temporal existente y se verificó su
eliminación. La instalación posterior autorizada se describe al final del documento.

## Carga y optimización

- Selección múltiple o arrastrar y soltar; un lote puede contener varios archivos.
  El navegador los envía en cola, **uno por solicitud**, para limitar memoria y
  tiempo de cada petición y obtener progreso/resultado real por fotografía.
- Se muestran transferencia, procesamiento, éxito, duplicado y error individual.
  Un archivo inválido no interrumpe los restantes. No hay reintentos automáticos.
  Un error de sesión/CSRF detiene el lote; los restantes se marcan sin subir.
- Entradas: JPEG, PNG y WebP decodificables. Máximo aplicativo: 25 MiB por archivo,
  reducido automáticamente a los límites efectivos de PHP. Docker actualmente
  limita la carga normal a 2 MiB; el hosting admite los 25 MiB de la aplicación.
- Se valida el formato por contenido y extensión, dimensiones y memoria estimada
  antes de decodificar. Límite adicional: 40 megapíxeles; el límite efectivo puede
  ser menor según la memoria disponible. Se rechaza antes de agotar PHP.
- Se aplica orientación EXIF de JPEG mediante el helper compartido. Ajuste
  proporcional dentro de **1080 de ancho × 1920 de alto**, sin rotar para llenar
  el marco, recortar ni ampliar. Una horizontal 6000×4000 queda en 1080×720;
  una vertical 1600×3200 queda en 960×1920; una pequeña conserva dimensiones.
- WebP con calidad 88, perfil de procesamiento 1. Se conserva la transparencia.
  La marca de agua que forme parte de los píxeles se reduce junto con la fotografía;
  no se borra, sustituye ni se agrega otra marca.
- Una segunda versión WebP, hasta 270×480, sirve de miniatura. Ambas se muestran
  completas. La vista ampliada usa el archivo principal dentro de un diálogo;
  el enlace también funciona sin JavaScript.
- Los originales nunca se mueven ni copian a la biblioteca. Se leen desde el
  temporal de PHP y se eliminan al terminar la solicitud, también ante errores.
  La biblioteca conserva sólo el principal y la miniatura optimizados.

La deduplicación usa SHA-256 del archivo recibido y, adicionalmente, del WebP
principal generado. Cubre originales idénticos con distinto nombre y resultados
optimizados idénticos con bytes originales diferentes. No es deduplicación visual
o perceptual. Una fotografía duplicada inactiva **no se reactiva** al cargarla.
Tras eliminarla se puede incorporar nuevamente con un ID nuevo.

## Persistencia y seguridad

Una tabla nueva **`WEB_DB.widget_photos`**, InnoDB, guarda ID opaco estable de 32
hexadecimales, nombre original, hashes, dimensiones/pesos de ambos derivados,
actividad, versión de procesamiento y fechas UTC. No almacena originales, EXIF,
GPS, binarios, rutas arbitrarias ni publicaciones. Las restricciones únicas de
ambos hashes impiden duplicados. No se altera `STORE_DB.fotos` ni las tablas de
galerías/contenidos; sus modelos conservan originales y otras finalidades.

Los archivos tienen nombres derivados exclusivamente del ID y variante:
`ID.webp` e `ID.thumb.webp`. Carpeta fuera del árbol web, inicialmente 0700, y
archivos 0600. No basta con ponerlos bajo una carpeta pública protegida por regla:
el código rechaza el propio document root, subdirectorios, symlinks y aliases del
mismo árbol mediante comprobaciones de ruta e identidad física de los ancestros.
Los parámetros HTTP nunca eligen rutas, nombres físicos ni directorios.

Todos los endpoints están bajo el administrador:

| Ruta | Autorización y efecto |
| --- | --- |
| `index.php` | GET, sesión administrativa; galería paginada de 24, conteos y espacio utilizado. |
| `api.php` GET | Sesión; estado de galería, paginación, conteos y eliminaciones pendientes. No es un catálogo público. |
| `upload.php` POST | Sesión + CSRF + archivo genuino de PHP; procesa una fotografía. |
| `api.php` POST | Sesión + CSRF; activar/desactivar o eliminar con confirmación explícita. |
| `image.php` GET/HEAD | Sesión; entrega exclusivamente WebP de un ID vigente y variante full/thumb. |

Las vistas/imágenes sin sesión redirigen al login; los endpoints JSON devuelven
401. Acciones sin CSRF: 403; imagen inexistente/eliminada: 404; entradas inválidas:
422; solicitud excesiva: 413; almacenamiento no preparado/disponible: 503.
Todo conserva `no-store`, `noindex` y `nosniff`. No hay enlaces estáticos a los
archivos privados, listado público, CORS, catálogo público ni URL firmada aún.
Los nombres se escapan en HTML y se insertan como texto en JavaScript.

Las cargas concurrentes se coordinan mediante lock de biblioteca, transacciones
cortas y hashes únicos. La conversión sucede antes de la transacción. Un fallo
confirmado de SQL revierte la instalación de ambos archivos; un COMMIT incierto
conserva los derivados privados para no borrar un archivo que quizá ya esté
referenciado. Puede requerir conciliación manual tras una caída de conexión.
Los temporales de conversión contienen únicamente WebP y se limpian al finalizar.

Eliminar primero deja la fila inactiva y fuera del catálogo; después borra ambos
archivos. Si el filesystem falla, devuelve `cleanup_pending` (202) y el panel
ofrece completar la eliminación. No se pueden visualizar esas imágenes aunque
su borrado físico esté pendiente. El éxito borra también el nombre y los hashes,
dejando un registro mínimo de ID/fechas/dimensiones para futuras referencias.
El espacio mostrado es el tamaño real de los archivos de la carpeta privada,
incluidas miniaturas y cualquier derivado pendiente de limpieza; no cuenta el lock.
Los conteos de disponibles/inactivas excluyen eliminadas.

## Preparación de un entorno

La migración es manual y no bloquea ni ejecuta tareas del scheduler. Ya fue
aplicada al hosting; para preparar otro entorno autorizado:

```sh
php scripts/migrations/create-widget-photos.php
```

En desarrollo PHP se ejecuta siempre dentro de Docker. No ejecutar ese comando
contra el WEB_DB compartido local de sólo lectura. Usar una base de desarrollo
separada; la conexión debe apuntar a esa base antes de habilitar escritura.
La migración sólo crea la tabla nueva y es repetible; no modifica filas anteriores.

En la configuración privada existente del hosting, fuera de `public_html`,
preparar **únicamente cuando se autorice la instalación**:

```php
'widget_photos_path' => '/home/aquellaslunascom/widget-photos',
```

Usar un directorio dedicado y persistente, no compartido con originales de tienda.
El proceso PHP debe poder crear/escribir esa carpeta o recibirla preparada con
propietario correcto y permisos 0700. No usar 777. Incluir archivos privados y
tabla en un respaldo coordinado; el espejo de código no debe transferir ni borrar
estas fotografías.

La variable de entorno `WIDGET_PHOTOS_PATH` permite seleccionar la ruta en un
proceso de desarrollo/pruebas. Si no existe y `APP_ENV=local`, se usa
`/tmp/aquellas-lunas-widget-photos`, **temporal, no adecuada para fotografías
definitivas**. Para uso local duradero hay que configurar una ruta/volumen privado
persistente fuera de ambos mounts del proyecto. El despliegue no cambia `.env`
ni Docker; sólo agrega la ruta de esta biblioteca a la configuración privada
de producción, conservando el resto de sus valores y su código original.

Sin tabla/configuración preparadas, la sección muestra un aviso de preparación
y no habilita cargas. No crea tablas automáticamente ni sustituye el almacenamiento
por una carpeta pública. Para instalar, transferir sólo la sección, includes,
estilos/scripts, enlaces administrativos y migración revisados; conservar las
reglas de bloqueo existentes. `tests/` no se publica.

## Preparación para las siguientes etapas

El ID de fotografía es independiente del hash y de la actividad. El estado activo
es elegibilidad del recurso, **no publicación**. El registro mínimo de eliminadas
permite conservar referencias sin apuntar a una imagen existente.

Las siguientes etapas podrán agregar un modelo separado de publicaciones con
photo_id, modo, inicio/final UTC, estado y un historial; no mezclar esos campos con
la actividad del archivo ni deducir la fotografía vigente desde la galería. Ese
historial permitirá evitar repeticiones en la selección diaria y conservar
publicaciones manuales/programadas. Habrá que definir prioridad, zona civil de
rotación, concurrencia y comportamiento al desactivar/eliminar una fotografía
publicada antes de habilitarlo.

El endpoint público futuro consultará la publicación vigente y podrá emitir
una URL firmada que vincule ID/versión de contenido/vencimiento con una clave
privada. No deberá listar archivos ni exponer la carpeta. Esta etapa **no** crea
publicaciones, selección aleatoria, scheduler, historial de publicaciones, endpoint
público, firmas ni cambios Android. La tabla actual no es ese historial futuro.

## Pruebas y límites

- 31 comprobaciones de contratos con PHP normal y `php -n`: dimensiones, no ampliación, límites INI,
  nombres/IDs, permisos y rechazo de rutas públicas/symlinks/bind mounts.
- 48 comprobaciones de MariaDB 11.4 aislada y GD real: migración repetida, formatos/dimensiones WebP,
  miniaturas, bordes/marca de agua, alpha, orientación JPEG, ambos hashes, actividad,
  eliminación/reincorporación, rollback, symlinks, limpieza pendiente y dos cargas
  concurrentes del mismo archivo. No se escriben bases compartidas.
- HTTP y Chromium reales: autenticación, CSRF, carga multipart de dos fotografías
  y un archivo inválido, progreso/resultados por archivo, drag/drop de duplicado
  inactivo, vista ampliada/Escape, activar/desactivar, confirmación y borrado,
  HEAD/GET de imágenes privadas, XSS en nombre y paginación real.
- Escritorio/tablet/móvil: 1440, 768, 390 y 320 px, controles y miniaturas dentro
  de sus contenedores, capturas en `/tmp/widget-photos-browser/`. Sin errores JS.
- Sintaxis PHP y JavaScript. Se vuelve a comprobar la carga existente de tienda
  y la administración compartida en lo pertinente, sin modificar sus datos.

HEIC/RAW/TIFF/SVG/GIF no son entradas admitidas; no hay soporte para conservar
animaciones. El procesador GD
no realiza gestión avanzada de perfiles ICC/HDR; conviene exportar a sRGB antes
de incorporar fotos con esos perfiles. No se conservan EXIF/ICC: la orientación
JPEG se aplica antes de codificar. Una imagen ya muy comprimida puede no reducir
sus bytes al convertirla a WebP. Las marcas de agua reciben la misma reducción y
compresión que el resto de los píxeles. Las pruebas funcionales de producción
confirman uploads y escritura privada; no certifican rendimiento bajo carga.
Los contenedores de MariaDB y Chromium usados en las pruebas locales se eliminaron
al finalizar; no pasan a ser dependencias del sistema.

## Instalación y verificación de producción — 06/12/2026

Versión funcional `ecf2f4c`, rama `experiment/asistente-astronomico`. Se actualizaron
14 archivos y se verificaron los bytes de 18 archivos de implementación/dependencias
por FTPS con TLS. Los archivos compartidos se fusionaron sobre su versión remota,
conservando sus cambios ajenos. La entrada de migración de fotografías se agregó
al registro remoto sin trasladar entradas de otros experimentos pendientes.

Se confirmó `@@hostname=roma.mariadb`, `DATABASE()=aquellaslunascom_web`, zona de
sesión SYSTEM y conexión de escritura del propio hosting. El host lógico de esa
conexión es local; no se utilizó la conexión de sólo lectura del Docker local.
Se creó únicamente `widget_photos` (InnoDB) y se registró
`20261206_widget_photos` con el SHA-256 del SQL en `application_schema_migrations`.
No se ejecutó el scheduler ni se modificaron las galerías existentes.

La carpeta `/home/aquellaslunascom/widget-photos` quedó fuera de `public_html`,
con modo 0700 y escritura/lectura/borrado comprobados desde PHP del hosting.
Los cuatro WebP de prueba tuvieron modo 0600. `open_basedir` no restringe esa
carpeta en la configuración vigente. Sólo se agregó `widget_photos_path` al array
de configuración privado: se verificó la igualdad estricta del resto de sus
valores y se conservó una copia privada del archivo anterior en el propio hosting.
Ningún secreto se descargó ni se incorporó al repositorio.

Pasaron **39 verificaciones HTTPS reales**: acceso y navegación autenticados,
recursos CSS/JS, headers privados, rechazo anónimo y CSRF, cargas PNG vertical
y JPEG horizontal, formatos/dimensiones WebP, marcas de agua, permisos, acceso
a miniatura y archivo principal, duplicado inactivo, activación, archivo inválido,
confirmación de borrado y ausencia de imágenes eliminadas. La vertical quedó en
1080×1620 y la horizontal en 1080×540, conservando sus proporciones.

Se eliminaron las dos imágenes de diagnóstico, sus miniaturas y sus registros
de prueba. Se destruyó la sesión administrativa sintética y se comprobó la
eliminación de todos los helpers temporales. Estado final: **0 fotografías,
0 bytes de imágenes, sin eliminaciones pendientes**. Sólo queda el lock vacío
de la biblioteca. No se usaron fotografías reales del usuario ni OpenAI.

Respaldos de los archivos públicos y manifiesto de hashes:
`storage/widget-photos-deployments/deploy-46oil4vc/` (ignorado por Git y bloqueado
por HTTP). El respaldo de configuración permanece exclusivamente en el directorio
privado del hosting. La reversión debe restaurar sólo los archivos afectados y
revisar cambios posteriores antes de recuperar la configuración; **no borrar la
tabla, sus datos ni la carpeta de fotografías** como efecto de una reversión.
El deploy general incorpora ambos archivos nuevos de migración en su allowlist
y en sus órdenes FTPS explícitas.
