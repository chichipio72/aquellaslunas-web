# Reparación aditiva del inventario de libraciones — 2026-11-02

El generador conserva DE421/MOON_ME_DE421, la malla canónica de seis horas,
el refinamiento y todas las reglas científicas. Sólo cambia la identidad.
Los 8007 eventos publicados mantienen sus claves mediante el registro inmutable
`app/generators/data/lunar_libration_published_keys.json` del repositorio API.
Las nuevas claves usan `lunar-libration:v2:<eje>:<dirección>:<fecha UTC>`.
El día procede del mismo refinamiento canónico para cualquier intervalo; extremos
distintos de igual dirección no comparten día en el dominio 1900–2050.
Una coincidencia inesperada se rechaza: no ampliar o reconstruir automáticamente
el registro de compatibilidad desde un catálogo regenerado.

El generador rechaza claves repetidas; el combinador rechaza eventos de instantes
diferentes con una misma clave. La persistencia serializa escritores de libración
mediante advisory lock transaccional y rechaza una clave ya asociada a otro instante.
La reparación usa INSERT, nunca el upsert general.

## Datos y operación

`app/generators/data/lunar_libration_recovered_events.json` (API) y
`scripts/data/libration-repair-20261102.json` (web) contienen sólo los 50 eventos
recuperados con el generador corregido. Todos son extremos norte: 33 anteriores
a 2000 y 17 entre 2000 y 2050. No se altera el modelo ni la política editorial.

La fuente PostgreSQL y MariaDB tienen procedimientos CLI separados:
`app/scripts/repair_libration_catalog.py` y `scripts/repair-libration-catalog.php`.
Exigen un archivo de respaldo nuevo y verifican su lectura antes de escribir.
La herramienta web comprueba host lógico, hostname y base de producción y abre
una conexión de escritura exclusiva para esta operación; no cambia .env ni
WEB_DB_READ_ONLY. El modo predeterminado es simulación; `--apply` habilita las altas.
La transacción compara todas las filas anteriores, conserva sus IDs/referencias,
exige inventario final 8057 y revierte ante cualquier discrepancia. Una repetición
válida informa cero altas. No utilizar UPDATE/DELETE ni regenerar las 8007 filas.

Respaldos fuera de los repositorios y del document root:
`/srv/proyectos/astronomia/backups/libration-repair-20261102/`.
Incluyen dump PostgreSQL completo de astronomical_events, DDL/filas MariaDB
comprimidas y respaldos inmediatamente anteriores a cada transacción. Las copias
Windows y huellas quedan en el directorio externo de evidencia de la tarea.
Nunca incorporar credenciales ni respaldos completos a Git.

La reparación de MariaDB cambia los datos que consume el hosting existente:
no necesita desplegar un servicio ni mantener la mini PC encendida.
Las fachadas públicas y los modelos astronómicos no cambian.

## Validación focalizada

Pruebas de claves conservadas, colisión histórica, intervalos separados,
rechazo en generador/combinador/persistencia y conservación de payload científico.
La verificación completa contrasta 8057 eventos con sus 151 particiones anuales,
comprueba exactamente las 50 fechas auditadas y compara los 8007 anteriores.
No ejecutar suites generales ni repetir campañas de precisión o rendimiento.
La consulta PHP directa `astronomyEventsFromDatabase` verifica los 50 nuevos
registros sin ejecutar fachadas que escriben trazas.

Android mantiene esquema 2 y recibe una nueva revisión materializada a partir de
MariaDB. El delta empaquetado agrega únicamente estos 50 registros; las revisiones
anteriores conocidas se reconocen por revisión Y raíz exacta. La importación es
transaccional, valida hashes/raíz, mantiene IDs, historial y otras tablas, y nunca
reemplaza una revisión desconocida o más reciente. Esta actualización offline se
activa al abrir el dataset con la app actualizada; el endpoint Release de sync
sigue sin publicarse. No hay publicación en Google Play como parte de esta tarea.

La base histórica reducida y los planes A/B/C siguen pendientes y fuera de alcance.

## Resultado verificado

- Fuente PostgreSQL: 55832 → 55882 filas; libraciones 8007 → 8057.
- MariaDB de producción y SQLite: 47067 → 47117 filas; libraciones 8057.
- Todas las filas anteriores se conservaron; ningún cambio en otras familias.
- Generación completa y 151 particiones anuales: igualdad exacta, incluidas claves,
  instantes y datos científicos de los 8007 eventos publicados.
- Seis pruebas focalizadas del generador/combinador/persistencia: aprobadas.
- Segunda ejecución de cada reparador en las bases reales: cero altas.
- Los 47117 registros SQLite coinciden con MariaDB en IDs fuente, claves, fechas,
  títulos, descripciones, created_at, importancia y JSON científico reconstruido.
- Las 8057 libraciones de PostgreSQL coinciden con MariaDB en clave, instante,
  payload científico, título, descripción e importancia (IDs locales independientes).
- Las 50 consultas del adaptador PHP del sitio recuperan el payload esperado.
  La página HTTPS pública mostró el evento del 11/06/2025 y su enlace de calendario
  con instante 20250611T122240Z, sin cambiar selección de fuentes ni configuración.
- Emulador: migración desde revisiones 1, 2 y 3; 50 consultas, filas previas intactas,
  tabla adicional conservada, rollback por raíz inválida, reapertura idempotente y
  revisión futura 999 preservada. No se generaron capturas.
- Compilación Debug y Release correcta; sólo se construyeron APK Debug de prueba.
  No se cambió versionName/versionCode ni se generó/publicó un AAB.

Revisión final de semilla: `r00000004-9be32713f0f9c2ad`, esquema 2.
SHA-256 SQLite: `f8cb39a0ca9ffdeed16510ec28ee91e7ef77650c2d08b1e2455af0b65f206322`.
El delta comprimido usa extensión `.bin`: AAPT descomprime y renombra assets `.gz`.
El validador `scripts/validate-libration-repair.py --before <respaldo>` verifica
integridad, raíz, unicidad, las 50 altas y conservación byte por byte de filas previas.

Respaldos iniciales verificados por SHA-256:
- PostgreSQL `postgres-before.dump`:
  `e5d042728539c4356433e9343f75fa0623fc487bec182ee30e56b47178d16941`.
  Se leyó el archivo completo con pg_restore sin modificar bases.
- MariaDB `mariadb-before.json.gz`:
  `934de4924f345edf12bcc697fd51e24917cb3b5738ab45b12b6ee7b6f8783164`.
  Contiene DDL y filas; descompresión y contenido verificados.
- SQLite anterior:
  `7fa45750fe3742260418842065cc1b96ac6257a0b9dc67d16aa8b4313f2115d8`.

Las apps ya distribuidas recibirán la reparación al instalar una versión que
contenga estos recursos. No se publicó una actualización de Play ni un servicio
remoto de sincronización; el hosting reparado ya utiliza los datos nuevos.
