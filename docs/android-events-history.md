# API histórica del hosting e integración Android

El cliente y los publicadores citados pertenecen al repositorio Android. Este
contrato compartido distingue el catálogo completo del hosting del perfil reducido.
El registro interno usa content-data, bloqueado para acceso HTTP por las reglas
existentes. Sólo la ruta PHP pública entrega páginas limitadas.

# Eventos: catálogo reducido y planes A/B/C

Estado de arquitectura: 2026-11-02. Sustituye la distribución Android del catálogo
histórico completo; MariaDB y el generador conservan sus datos y modelos.

## Coberturas e identidad

| Familia | Catálogo completo | SQLite Android | Histórico remoto anterior a 2000 |
|---|---:|---:|---:|
| Fases | 7471 | 2523 | 4948 |
| Perigeos/apogeos | 4003 | 1352 | 2651 |
| Nodos | 4053 | 1369 | 2684 |
| Libraciones | 8057 | 2721 | 5336 |
| Encuentros | 22852 | 7822 | 15030 |
| Eclipses | 681 | 681 | 0 |
| Total | 47117 | 16468 | 30649 |

SQLite conserva no eclipses en `[2000-01-01T00:00:00Z,2051-01-01T00:00:00Z)`
y eclipses en `[1900-01-01T00:00:00Z,2051-01-01T00:00:00Z)`.
Todos los registros retenidos son idénticos, incluidos UUID, ID fuente, event_key,
instante, payload científico y referencias a diccionarios. No se reconstruyen
modelos ni se modifican tolerancias. Las 8057 libraciones permanecen en el hosting.
La cobertura sigue el contrato del catálogo publicado, sin inventar un ledger
científico independiente. Ningún metadato del catálogo anuncia 2099.

El cálculo nativo conserva sus dominios existentes: generalmente 1900–2100;
circunstancias estelares, 1950–2050. Es cálculo identificado como tal, no ampliación
del catálogo publicado. Los centros de cúmulos no tienen una alternativa local
completa. Antes de 1950, los encuentros publicados se pueden presentar globalmente,
sin posición estelar, visibilidad, diagrama ni ventana local inventados.

## Selección compartida

`events/plans/EventPlansCoordinator` selecciona una fuente para toda la consulta
UTC de una familia/objeto, no mezcla el trozo SQLite con un modelo diferente al
cruzar el corte. `EventPlansDataset` conserva snapshots inmutables y resuelve familias
sólo al necesitarlas. La consulta de un widget de fases no busca otras familias.

| Familia | A | B fuera de cobertura A | C |
|---|---|---|---|
| Fases | SQLite completo | Cálculo nativo | Hosting |
| Nodos | SQLite completo | Cálculo nativo | Hosting |
| Ápsides | SQLite completo | Hosting | Cálculo nativo |
| Libraciones | SQLite completo | Hosting | Cálculo nativo |
| Encuentros | SQLite completo | Hosting si empieza antes de 2000 o supera 3 días; cálculo local en consultas puntuales restantes | Alternativa restante compatible |
| Eclipses | SQLite histórico completo | Hosting si no se pudo completar A | Ningún predictor global local inventado |

Resultados tipados: COMPLETE, PARTIAL, OUTSIDE_COVERAGE y ERROR. COMPLETE con lista
vacía es un resultado válido: nunca activa C. C se intenta cuando B falla o no cubre
/completa toda la consulta. Si ambos fallan, se conserva el motivo de error o cobertura,
no se transforma en un éxito vacío. Las cancelaciones se propagan y no lanzan C.
Un resultado parcial no se publica como completo. Los encuentros nativos que no
pueden sustituir todo el catálogo (centros/dominio estelar) quedan señalados como
parciales. Los eventos conservan fuente, revisión y modelo; los UUID remotos no se
reemplazan por IDs derivados de otra búsqueda.

Para fases que necesitan eventos vecinos se resuelve todo el contexto ampliado
existente (hasta 40 días anteriores y 8 posteriores) con una única fuente. Esto
incluye consultas visibles que empiezan en 2000 pero necesitan fases de 1999.
Encuentros históricos amplios utilizan una sola secuencia API para todos los objetos,
no una llamada por cada objeto y bloque mensual. Esta noche carga el catálogo local
al preparar posiciones y retrasa la consulta de encuentros hasta que se solicita.

Los consumidores compartidos incluyen Eventos, Inicio, Esta noche, widgets,
Planificador, notificaciones y eclipses mediante sus adaptadores existentes.
El coordinador ejecuta trabajo síncrono dentro de los workers de esos repositorios,
con comprobaciones cooperativas de cancelación; no introduce red en constructores.
B dispone de 4 s y C de 8 s cooperativos, con bloques locales de hasta 31 días.
HTTP limita conexión/lectura a 1,5 s y llamada a 3 s; revisa cancelación entre lecturas
/páginas y cancela la llamada al abortar. No queda un cálculo paralelo abandonado.

Se comparten consultas simultáneas idénticas con single-flight y se serializan los
cálculos nativos del proveedor. Caché LRU de 64 respuestas completas, incluidos vacíos,
por cinco minutos. Los fallos no se conservan como datos válidos y admiten reintento;
429/503 respetan Retry-After hasta 60 s. Las cachés superiores que usaron hosting
incluyen una ventana de cinco minutos en su revisión, sin invalidar por tiempo las
instancias que sólo usaron SQLite. Una paginación rota se descarta entera.

## API histórica independiente del entorno de desarrollo

GET HTTPS `https://aquellaslunas.com.ar/astro/android/v1/events.php`.
Implementación PHP: `includes/android/events.php`; registro interno protegido en
`content-data/android-events-catalog.json`; acceso MariaDB de sólo lectura,
sin FastAPI, cálculos alternativos, ubicación del observador ni conexión a mini.

Parámetros: `family`, `start`, `end` obligatorios; UTC estricto `YYYY-MM-DDTHH:mm:ssZ`,
intervalo semiabierto. Familias: moon_phase, lunar_apsis, lunar_orbit,
lunar_libration, lunar_conjunction, eclipse. Opcionales: `subtype`, `object` (sólo
encuentros), `page_size` (1–200), `cursor`, `revision`. Los valores se validan contra
el catálogo publicado; no se aceptan columnas/SQL/rutas arbitrarias.

Respuesta JSON esquema 1: revisión y raíz del catálogo completo, `catalog_version`,
`catalog_models` de la familia aun sin eventos, `models` con descriptores completos
usados por la página, consulta normalizada y su hash, cobertura y segmentos faltantes,
`status`, `page` y `events`. Cada evento conserva UUID publicado, source_id,
event_key, familia, subtipo, objeto, instante UTC, título, descripción, importancia,
model_id y JSON científico. La revisión completa actual es distinta de la revisión
SQLite reducida: son perfiles del mismo inventario, no catálogos incompatibles.

Estados 200: complete (también total=0), partial y outside_coverage. La cobertura
corresponde al intervalo solicitado completo, no al tamaño de la página.
`page` contiene offset, count, total, next_cursor y last. El cursor codifica revisión,
hash de parámetros y siguiente offset: no es una credencial. El cliente verifica
revisión/raíz constantes, filtros, offsets contiguos, IDs únicos, modelos admitidos,
fin de páginas y total exacto. Sólo entonces expone un resultado. Un cursor de otra
consulta se rechaza; una revisión cambiada obliga a reiniciar la paginación.

Errores: 400 parámetros/cursor, 405 método, 409 revisión cambiada, 429 límite,
503 indisponibilidad o catálogo que ya no coincide con su registro de publicación.
No se devuelven excepciones, credenciales ni datos técnicos del servidor.
Cache-Control public max-age=300 y ETag/304 para éxitos; errores no-store.
Límites compartidos: 30 solicitudes/minuto de esta ruta/cliente, 60 por cliente,
600 globales. Páginas hasta 200 filas, reducidas si hace falta para mantener cuerpo
inferior a 512 KiB; query string hasta 2048 bytes. El registro publica UUID y huella
por fila; se comprueban inventario y contenido dentro de una transacción de lectura.

Las consultas Android habituales siguen los límites existentes de interfaz. Una
consulta externa de todo el histórico puede necesitar muchas páginas y respetar
el rate limit. Android no ofrece como válido un prefijo que excedió su plazo.

## Publicación y mantenimiento

El catálogo completo y el perfil Android usan registros de revisión separados:
`research/event-sync-state` (completo) y `research/event-sync-android-state`
(reducido). Respaldarlos fuera de Git; las claves privadas no se distribuyen.
El publicador admite `--retention android-2000-eclipses-1900-v1` y
`--identity-snapshot <snapshot completo>` para reutilizar siempre el registro de
identidad completo, incluso en futuras correcciones que atraviesen el corte.

`scripts/build-historical-event-registry.py` construye el registro del hosting a
partir de la exportación de sólo lectura y del snapshot COMPLETO correspondiente.
Valida su raíz y coincidencia científica; nunca usar la semilla reducida como fuente
histórica. Publicar el registro y el PHP mediante FTPS validado, sólo `android/v1/events.php`, `includes/android/events.php` y
`content-data/android-events-catalog.json`, con subida temporal, verificación y rename. No ejecutar un mirror general.
Si MariaDB cambia antes del registro, el servicio devuelve error explícito durante
la publicación en lugar de mezclar revisiones. No hay cron ni dependencia operativa
nueva del entorno de desarrollo.

La sincronización remota de snapshots sigue siendo un mecanismo separado, firmado.
Release mantiene su endpoint sin configurar. Un store reducido rechaza paquetes
que no declaren este perfil o que pretendan ampliar su cobertura histórica.
Las respuestas históricas A/B/C se conservan sólo en memoria: no reconstruyen la base
completa ni reinsertan los eventos históricos retirados.

## Migración y recuperación

Esquema SQLite 2 conservado. Las revisiones conocidas 1–4 se reconocen por revisión
y raíz exactas. Se verifica SHA-256, raíz y metadatos del nuevo asset antes de usarlo.
Una sola transacción elimina exclusivamente no eclipses anteriores a 2000, conserva
las filas restantes y agrega sólo registros retenidos que falten (17 libraciones en
revisiones 1–3; ninguna alta en 4). La raíz debe coincidir exactamente con la semilla
antes de confirmar. Se preservan sync_history, otros datos y tablas adicionales.
No se toca preferencias, ubicaciones, comentarios ni otras bases.

SQLite revierte una transacción interrumpida. El archivo temporal se elimina al
terminar; VACUUM libera páginas después del commit. Si falta espacio para compactar,
la base lógica sigue válida y se reintenta la compactación en aperturas posteriores.
Las revisiones desconocidas o más recientes se conservan intactas y requieren una
migración específica para aplicar el recorte; no se sobreescriben con una semilla vieja.
Una reapertura de un perfil ya reducido no restaura datos eliminados.

Para revertir desarrollo: conservar copia coherente del SQLite completo, estado del
publicador y commits previos. Con la app detenida puede restaurarse sólo su base
astronómica desde ese respaldo; no borrar el resto de sus datos. Instalar un APK
antiguo no garantiza restaurar automáticamente el histórico. El hosting mantiene
MariaDB intacta: su reversión consiste en retirar/revertir sólo los archivos nuevos
del endpoint, usando sus respaldos FTPS. No se revierte ni regenera el catálogo.

Sin conexión, las fechas recientes y todos los eclipses históricos conservados siguen
usando A. El resto utiliza los cálculos locales admitidos y sus modelos identificados;
los centros de cúmulos y dominios no calculables requieren conexión o quedan incompletos.

## Validación del servicio desplegado

Se comprobaron 10 casos de contrato con PHP sin extensiones configuradas y 8126
aserciones de lectura/inventario/paginación con la conexión MariaDB de producción,
sin escrituras. La paginación completa recuperó 8057 UUID únicos de libraciones.
Por HTTPS se verificaron páginas consecutivas, filtros inválidos, método, vacío
válido, cobertura parcial y exterior, ETag/304, modelos declarados sin filas y
protección HTTP del registro interno. Los intervalos [1900,2000) y [2000,2051)
declararon respectivamente 5336 y 2721 libraciones. MariaDB no se modificó.

El despliegue fue dirigido por FTPS con TLS validado, comparación de bytes y rename:
únicamente la ruta, el helper y el registro protegido. Respaldos de archivos en
`/srv/proyectos/astronomia/backups/event-plans-20261102/`; punto Git previo
`89681f3c6cec9de23e6dde8d059927e850bf413e`, publicado en el remoto privado.
La copia pública transitoria del registro creada durante esta tarea se retiró;
la ubicación definitiva es content-data, que devuelve 403/404 al acceso HTTP.
