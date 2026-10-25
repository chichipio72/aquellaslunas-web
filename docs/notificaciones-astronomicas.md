# Notificaciones astronómicas

El cron único `scripts/run-scheduled-tasks.php` procesa pruebas programadas y
cuatro tipos públicos desde el catálogo `web_push_notification_types`:

- `moonrise`: 15 minutos antes, con No molestar `omit`;
- `eclipse`: último turno local estrictamente anterior al evento, con `postpone`;
- `lunar_conjunction`: último turno local estrictamente anterior al evento, con `postpone`;
- `satellite_transit`: 60 minutos antes, con `omit`.

`includes/web-push-astronomy-providers.php` adapta cada fuente al contrato
común `notification_type`, `event_key`, `event_time_utc` y datos de plantilla.
El procesador común resuelve programación, silencio, deduplicación, render,
envío e historial.

## Relevancia

Un eclipse se notifica sólo cuando `AstronomyEventsFacade` devuelve
`details.local.visible === true`. La clave usa grupo, clasificación local o
global estable y máximo global canónico.

Una conjunción debe tener `object_kind=planet` y separación mínima menor o
igual al parámetro `maximum_separation_deg` (3° inicialmente). Su instante
canónico es el mínimo entregado por la fachada.

Un evento satelital debe pertenecer a ISS o Tiangong, apuntar al Sol o la Luna
y estar clasificado `transit` o `very_close`. `close`, `near_pass` y `none` no
se notifican. El TLE sigue entrando exclusivamente por
`CachedCelesTrakTleProvider`.

## Silencio y cadencia

El modo reutilizable `fixed_local_slots` usa inicialmente 08:00 y 20:00. Los
defaults se guardan como una lista JSON en
`web_push_notification_types.default_local_slots_json`; las preferencias guardan
su lista en `parameters_json.local_slots`, junto a sus parámetros de proveedor.
Una nueva preferencia copia los defaults; editar el catálogo no pisa preferencias.
Los turnos se construyen en la zona del dispositivo y luego se convierten a UTC.
Un evento exactamente a las 08:00 usa las 20:00 del día anterior; uno exactamente
a las 20:00 usa las 08:00 del mismo día. Se conservan los modos de hora fija para
las programaciones personalizadas anteriores.

La migración automática `20261024_web_push_local_slots` es nueva e idempotente:
añade la columna de defaults y convierte únicamente las programaciones que
conservan los valores anteriores (hora 08:00, anticipación nula, desplazamiento
−1 para eclipses o 0 para conjunciones, política `postpone` y parámetros de
proveedor predeterminados). Mantiene habilitación y personalizaciones, incluidos
textos; sólo reemplaza textos editoriales que coinciden con los originales y
cuya programación del catálogo fue convertida. No modifica migraciones previas.

Procesador y agenda administrativa comparten `astronomyPushLongSchedule()`:
primero resuelven turno nominal, luego silencio y entrega efectiva. Una
postergación igual o posterior al evento se descarta y la agenda no promete una
entrega. El procesador también evita iniciar un envío cuando el evento ya ocurrió.

`postpone` mueve la entrega al final del silencio sólo si la demora no supera
12 horas y todavía es anterior al evento. Eclipse se evalúa cada 15 minutos;
conjunciones y satélites cada 5; moonrise cada minuto. El lookback de eclipse
es 16 minutos y el de los demás tipos 6. Los resultados se reutilizan dentro
del ciclo por tipo, coordenadas, zona horaria y parámetros.

La URL satelital inicial es la portada (`./index.php`), porque allí ya se
presentan los eventos y todavía no existe una página pública específica.

