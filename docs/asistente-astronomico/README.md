# Asistente astronómico experimental — contrato común

Extensión privada vigente: [negociación local `.3` y continuación](negociacion-local-android-debug-3.md).
Los clientes `.1` y `.2` conservan sus capacidades anteriores; anunciar una
compilación más reciente con `.2` no habilita los cálculos lunares nuevos.

Versión documental **0.3.0**, protocolo móvil propuesto **1**, 05/12/2026.
La [conciliación Android 0.2](conciliacion-0.2.md) conserva las políticas de eventos,
metadatos y continuación. Las [correcciones 0.3](cambios-0.3.md) prevalecen para
conocimiento, selección de datos, disponibilidad y contabilidad. Existe ahora un
[prototipo privado local](prototipo.md) y un [piloto móvil privado](android-experimental-03.md).
La [salida y observación lunar](salida-visibilidad-2026-12-06/README.md) usa interpretación
privada 4; mantiene el sobre 1 y la compatibilidad `android-debug.1`/`.2`.
GPT-6 Luna es el modelo provisional configurable; no fija
interfaz definitiva. Su presupuesto experimental es USD 5 y la generación permanece deshabilitada por defecto.

La [primera evaluación real del 05/12/2026](evaluacion-2026-12-05/informe.md)
completó las veinte preguntas con Luna y Terra en una campaña privada ya cerrada.
Conserva respuestas completas y métricas. Después de esa campaña el usuario adoptó
provisionalmente Luna; las correcciones actuales se validan sin generaciones nuevas.

El [catálogo funcional oficial Android](catalogo-funcional-android.md), de 75 fichas,
se consume directamente desde su JSON. Android conserva su propiedad: no se edita
ni mantiene una versión paralela en web. Ver [incorporación y revisiones](incorporacion-catalogo-android.md)
y [cambios para trasladar a Android](cambios-android-0.3.md).

El paquete portable está formado por este archivo, el [catálogo de operaciones](operaciones.md),
el [catálogo de navegación](navegacion.md) y los [ejemplos del protocolo](ejemplos.md).
La carpeta `antecedentes/` conserva el texto del informe Android (sólo finales
de línea normalizados a LF) y la síntesis
atribuida del informe de hosting/inventario web aportado. Se trasladan juntos
al repositorio Android, conservando versión y decisiones
pendientes. Los nombres de operaciones de la auditoría Android pasan a ser los
IDs propuestos de este contrato; todavía requieren adaptadores y validación.

## 1. Alcance y procedencia

Sólo astronomía y uso de Aquellas Lunas (AL); astrología y otros ámbitos reciben
una negativa breve. Cada pregunta es independiente. Una aclaración puede retener
temporalmente esa misma pregunta, sin crear historial conversacional. Las
respuestas son breves: explicación editorial pertinente y referencia cuando
existan; datos de nuestros motores cuando hagan falta; explicación conceptual
cuando no haya herramienta o artículo. Nunca inventar cálculos ni enlaces.
En una pregunta mixta se responde sólo la parte astronómica/de uso y se indica
brevemente que el resto queda fuera del ámbito.

Android aporta su ubicación confirmada. El acceso al asistente será igual para
todos los niveles, sin registro ni cuenta. Eso no habilita controles de una
pantalla que la política de nivel mantiene restringidos. Preguntar no cambia
ubicación, nivel, suscripciones, equipo fotográfico ni preferencias.

| Antecedente | Evidencia utilizada y límite |
| --- | --- |
| Reglas web | `AGENTS.md`, documentación operativa e implementación preservadas en `5aab4e28b31e3dfa1e911bc1caabd90fa094f69c`. |
| Hosting | [Auditoría aportada, síntesis atribuida](antecedentes/hosting-e-inventario-web.md), sin fecha explícita: inspección estática y lecturas previas de metadatos MariaDB 11.4.13/InnoDB, tras verificar identidad/read-only. Cita diagnóstico del 31/10/2026: PHP 8.5.12/LiteSpeed, 30 s, 512 MiB, JSON/cURL/PDO MySQL/OpenSSL, y antecedentes HTTPS Open-Meteo/OAuth2/FCM. No acredita conexión OpenAI/Integrity, plan comercial, concurrencia ni memoria agregada. No se repitieron esas consultas en esta tarea. |
| Inventario web | Inventario de familias incluido en esa auditoría, conciliado aquí con código actual, `docs/funcionalidades-y-motor.md`, `docs/android-events-history.md`, `docs/content-topics.md`, `docs/editorial-products.md` e `includes/aquellos-cielos.php`. Distingue el motor propietario AC de las copias de transición y no certifica igualdad Kotlin/PHP. |
| Motor compartido | Inspección de `web/engine/src/Api/Kernel.php` de Aquellos Cielos (AC), checkout observado `4051582ad6d08371592baa77ed04c675647635d7`, y sus informes `docs/motor-unificado/estado.md` y `docs/latencia-motor/README.md`. Son antecedentes de servicios existentes, no pruebas nuevas del asistente. |
| Android | [Informe original aportado](antecedentes/auditoria-android-2026-11-29.txt): **Auditoría técnica para el asistente astronómico de Aquellas Lunas Android**, 29/11/2026, Argentina. Árbol auditado 1.1.1/24, rama `codex/aquellos-cielos-modularizacion`, base `649eb0ff34bd9c54c48f0e7dc5bff26251da369c` que declara 1.0.1/21. Había cambios sin commit: el SHA no identifica todo el árbol ni una publicación. Verificación estática, sin compilación ni contraste numérico. Sus enlaces relativos pertenecen al repositorio Android original. |
| Revisión Android | [revision-android.md](revision-android.md), 05/12/2026: móvil 1.1.2/25 en `3bc355b479b361971012e8706ef59d2751f8874b`, etiqueta `antes-asistente-astronomico`. Ni 24 ni 25 implementan el registro del asistente. Wear puede compartir paquete: la versión mínima no autoriza una compilación. |
| Referencia Android antigua | El paquete parcial de mapa en `docs/referencia-android/` sólo corrobora patrones históricos. No sustituye la auditoría y revisión Android aportadas. |

Las rutas de código citadas en los anexos son relativas a cada repositorio:
**ALW** = web AL; **AC** = Aquellos Cielos; **AND** = repositorio Android no
modificado ni ejecutado en esta tarea. Las referencias AND proceden del informe
aportado, no de una inspección nueva del checkout Android.

Antes de editar documentación se preservaron los **172 archivos** pendientes
(código, pruebas, documentación e imágenes fuente) en ese commit, sobre
`codex/mapa-estelar-web`. Etiqueta anotada:
`pre-asistente-astronomico-2026-12-01`. Rama creada desde ella:
`experiment/asistente-astronomico`. Se revisaron nombres de archivos y patrones
de credenciales sin imprimir valores; los hallazgos eran ejemplos o referencias
a variables. `.env`, almacenamiento runtime y temporales continúan ignorados.
No se ejecutó ni se certificó la suite de los trabajos previos al respaldarlos.
El mismo procedimiento deberá realizarse en Android antes de modificarlo.

## 2. Fronteras y flujo normal

```mermaid
sequenceDiagram
    participant A as Android
    participant P as PHP AL en hosting
    participant O as OpenAI
    participant C as Motor AC / catálogo publicado
    A->>P: Pregunta + contexto congelado + capacidades
    P->>P: Acceso, abuso, idempotencia y reserva de presupuesto
    P->>O: Una interpretación estructurada y explicación conceptual breve
    O-->>P: Intención, operaciones, plantilla y referencias candidatas
    P->>P: Validación y selección determinista
    P->>C: Sólo operaciones asignadas al hosting
    C-->>P: Datos y procedencia
    P-->>A: Plan local + resultados hosting + plantilla validada
    A->>A: Ejecutar servicios existentes y formar respuesta
    opt Falla local con alternativa compatible aún no intentada
        A->>P: Continuación del plan guardado
        P->>C: Sólo tareas fallidas autorizadas
        C-->>P: Datos o estado explícito
        P-->>A: Resultados para la misma plantilla, sin OpenAI
    end
```

PHP AL es la única frontera de Android con OpenAI y AC para esta función.
MariaDB/InnoDB y los servicios del hosting bastan; no se presupone una cola,
vector DB, proceso permanente, SDK PHP nuevo o servicio genérico de agentes.
El motor AC conserva sus algoritmos y su cliente distribuido. No se modifica
su copia ni se duplica el motor. Ninguna ruta del asistente usará FastAPI o la
mini PC, tampoco como fallback oculto.

El modelo propone semántica, nunca el proveedor, clases ejecutables, SQL,
fórmulas, nombres de métodos o URLs. PHP usa un registro cerrado y versionado.
El resultado de OpenAI debe ser estructurado, con tipos/enums y sin claves
adicionales en los objetos de despacho. Se tratan negativas, salida incompleta
y error de API antes de intentar deserializar el plan. La forma válida no
prueba la validez de argumentos, referencias o afirmaciones. Es la distinción
descrita en [Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs).

No hay un segundo turno automático que envíe los cálculos al modelo. Horas,
direcciones, visibilidad, comparaciones y conclusiones basadas en ellos se
construyen después con plantillas. Si una pregunta requiere síntesis abierta
que el registro no puede expresar, se responde la parte soportada, se aclara
o se ofrece la herramienta; no se simula una síntesis informada por resultados.

## 3. Contexto y convenciones comunes

El contexto se captura una sola vez al enviar: instante de referencia UTC,
idioma y observador confirmado cuando corresponde. «Hoy», «mañana» y «esta
noche» se resuelven contra ese instante y la zona del lugar, no contra el reloj
del servidor ni la zona del teléfono. La etiqueta de noche puede pertenecer al
día anterior después de medianoche. Un contexto sin observador no habilita
preguntas locales; se pide configurarlo o aclarar la fecha, sin usar Buenos Aires
como default silencioso.

`observer` es atómico: latitud/longitud WGS84 en grados (este positivo), elevación
en metros e IANA confirmada. No se envían nombres de lugares guardados, domicilio
ni otros lugares del dispositivo. PHP valida finitud, rangos y zona admitida;
latitud −90..90, longitud −180..180 y elevación −500..10000 m según los
constructores actuales AL/AC. Android debe confirmar esa intersección; valores
fuera de ella no se recortan silenciosamente. La selección IANA de Android,
incluida una confirmación manual en una frontera, se conserva para el asistente:
no escribe cookies web ni altera el contrato de resolución geográfica de las
páginas. Una discrepancia IANA/dataset se informa, no se corrige en silencio.

En el corte piloto los instantes se normalizan a segundos UTC exactos
`YYYY-MM-DDTHH:mm:ssZ`; nanosegundos y fracciones se rechazan, no se redondean
ocultamente. El protocolo móvil completo acordará precisión por operación. Fechas
civiles: `YYYY-MM-DD`, sin offset. Intervalos: `[start,end)`, salvo contactos
puntuales. Días civiles se delimitan con IANA; nunca sumando 86400 s. Una hora
inexistente requiere corrección; una repetida exige offset explícito. Un día
omitido no produce un cálculo aparentemente válido.

Las unidades y referencias del anexo son contractuales. AR se normaliza a
horas, Dec/alturas/azimut a grados; distancias ordinarias a km, excepto cometas
y relaciones espaciales explícitas en AU; duración a segundos; iluminación y
oscurecimiento a fracción 0–1. Porcentaje es otro campo con sufijo `_percent`.
Azimut N=0°, E=90°; singularidades son `null` con motivo, nunca 0 inventado.
No se confunden altura geométrica y refractada, radio y diámetro, posición
geocéntrica y topocéntrica, ni magnitud de eclipse y oscurecimiento.

Cada adaptador declara marco, refracción, escala temporal/modelo y referencia
de distancia. Las conversiones de unidades son deterministas; convertir AR de
grados a horas no vuelve equivalentes dos marcos distintos. Dominio base de
efemérides: UTC `[1900-01-01,2101-01-01)`, **no garantía común para todas las
operaciones**. Catálogos, estrellas, TLE y búsquedas tienen restricciones menores.
Todo compuesto usa la intersección de sus dominios y datos disponibles.
Las fechas futuras conservan la política de escalas del proveedor: UTC≈UT1
o predicción declarada, ΔT/TT y tabla de segundos intercalares. AC declara
vencimiento IERS 28/06/2027 y no presume saltos no anunciados. La cobertura
2100 no promete conocer hoy la futura hora civil con exactitud de segundos.

## 4. Capacidades por compilación y datos efectivos

Se diferencian tres versiones: `schema_version` del protocolo, versión de cada
operación/acción/plantilla y `registry_revision` de una compilación. Cambiar
semántica/unidades/campos obligatorios exige versión nueva; añadir metadatos
opcionales compatibles no. Android puede ignorar metadatos desconocidos, pero
rechaza operaciones, plantillas, enums de control y acciones desconocidos.

PHP mantendrá el manifiesto aprobado por producto **móvil**, módulo, paquete, certificado,
`version_code` y revisión del registro. Incluye operaciones/versiones,
adaptadores, plantillas, acciones, límites y **perfiles de compatibilidad
validados**. El cliente sólo declara el subconjunto que puede ejecutar ahora;
no puede ampliar la allowlist del servidor. Un cliente desconocido no recibe
tareas de cálculo por inferencia de un número de versión alto: recibe
`client_unsupported`, sin costo. La APK auditada 24 aún no tiene este registro;
no es el mínimo compatible del futuro asistente.

La disponibilidad efectiva incluye sólo resúmenes necesarios: perfil/revisión
de eventos y cobertura por familia/objetivo; snapshot editorial; revisión,
época y ventanas TLE por estación; catálogo y muestras de cometas; antigüedad y
ventana meteorológica. No se transfieren bases, TLE ni el atlas para declarar
capacidad. El estado se vuelve a comprobar al ejecutar porque puede cambiar.
Si un dato no se declaró o no se puede probar utilizable, PHP no presume que
está disponible. La limitación afecta esa operación, no la consulta conceptual.

Formas propuestas de `data_state` (campos opcionales sólo cuando pertinentes):

| Clave | Contenido tipado mínimo |
| --- | --- |
| `events` | `profile`, `revision`, `families:[{family,object_ids?,start,end,complete}]`. La cobertura incluye cualquier ventana ampliada necesaria. |
| `editorial` | `schema_version`, `revision`, `validated` y `fetched_at` UTC. No incluir títulos privados o catálogo completo. |
| `stations` | Lista `{norad_id,tle_epoch,tle_sha256,geometric_coverage,optical_coverage,transit_coverage}`. Cada cobertura es `{start,end}` o nula; no son necesariamente iguales. |
| `comets` | `revision`, `fetched_at`, `valid_until`, `targets:[{target_id,usable_segments}]`; cada segmento UTC indica nodos utilizables, no garantía por fecha de descarga. |
| `weather` | `revision?`, `upstream_fetched_at`, `coverage`, `has_gaps`; unidad/proveedor pertenecen al contrato meteorológico, no a campos arbitrarios. |

Un resumen sólo permite planificar; el adaptador verifica otra vez integridad,
procedencia, ventana y calidad reales. Metadatos desconocidos o declarados
como no validados no habilitan cálculo. El manifiesto de compilación mantiene
por separado las capacidades estáticas y los esquemas admitidos de estos datos.

`UsagePolicy` conserva su responsabilidad sobre controles y destinos. El
registro de cálculo no sustituye esa política. El asistente puede explicar un
fenómeno y ejecutar operaciones en cualquier nivel. Las referencias a funcionalidades
se eligen por pertinencia. Android evalúa cada candidato a destino con su política
efectiva al mostrarlo y al pulsar. Si cambiar de nivel es suficiente, Android
calcula el mínimo y puede ofrecer `settings.usage` v1. Servicios exclusivos de Aquellos Cielos en
módulos Android compartidos no habilitan pantallas AL.

## 5. Selección determinista y resolución de eventos

Para cada tarea, PHP aplica en orden:

1. Validar intención, parámetros, dominio, datos y presupuesto técnico de la
   operación. Separar pregunta conceptual, navegación y cálculo.
2. Determinar su política semántica. Un evento publicado tiene prioridad de
   identidad/modelo sobre una preferencia genérica de cálculo local.
3. Elegir `executor=android` si compilación, operación, contexto y datos son
   compatibles con el perfil registrado. Si no, elegir `hosting` sólo con
   proveedor y perfil compatibles. No hay elección por probabilidad del modelo.
4. Resolver hosting con AC para cálculo o con el catálogo publicado para
   identidades históricas. Registrar decisión, fuente y fallbacks permitidos.
5. Si no existe proveedor suficiente, producir el estado de cobertura/datos
   correspondiente, conservar resultados independientes y ofrecer una acción
   válida o explicación conceptual.

`executor` es el dueño lógico de una tarea. `source` identifica lo usado:
`android_native`, `android_sqlite`, `hosting_catalog`, `ac_engine` o un snapshot
identificado. `selection_policy` declara por qué. Una tarea con dueño Android
puede haber usado el hosting a través de su coordinador A/B/C; no se etiqueta
como cálculo nativo por haberla solicitado el teléfono.
Cuando el adaptador no conoce fuente, revisión, trazas o cobertura efectiva,
usa nulo y una advertencia tipada; una lista vacía de intentos no significa
«ningún intento». No se inventan segmentos ni event_key perdidos en una proyección.

**Catálogo estricto:** `events.published` sólo admite fuentes publicadas
compatibles SQLite/hosting, sin cálculo nativo. No delega su semántica al
coordinador de pantalla, aunque éste tenga datos de origen publicado.

**Resultados como pantalla:** el nuevo ID propuesto `events.screen` y el
componente de selección de `events.lunar_cards` reutilizan
**EventPlansCoordinator** una vez; pueden terminar con cálculo nativo. PHP no
crea un A/B/C paralelo. La política documentada es:

| Familia | A | B si A no cubre/completa | C |
| --- | --- | --- | --- |
| Fases y nodos | SQLite completo | Nativo | Hosting publicado compatible |
| Ápsides y libraciones | SQLite completo | Hosting publicado | Nativo compatible |
| Encuentros | SQLite completo | Hosting si empieza antes de 2000 o supera 3 días; nativo en el resto | Alternativa compatible restante |
| Eclipses | SQLite completo 1900–2050 | Hosting publicado | Ningún predictor global nativo |

Una consulta familiar completa, incluidos vecinos ampliados necesarios para
fases, usa una sola fuente. No se unen trozos SQLite y nativo al cruzar el corte.
Un `complete` vacío no activa fallback. La parcialidad sólo se expone si el
adaptador aún dispone de ella: A/B/C puede descartar filas y devolver ERROR/NONE.
`source:null`, `effective_coverage:null` y trazas no disponibles son estados
honestos; no reconstruirlos desde una tarjeta. Cancelación no dispara otra fuente.
Se respetan objetivos y modelos publicados, paginación
completa, revisiones y los límites cooperativos de A/B/C.

Si PHP es dueño desde el comienzo de una búsqueda **publicada**, reutiliza el
contrato de `includes/android/events.php`/registro publicado en MariaDB, sin
OpenAI adicional. No sustituye datos publicados por la operación `events` de
AC. Fuera de cobertura puede ofrecer un **cálculo identificado como otro
producto de resultado**, únicamente si la pregunta/plantilla lo admiten; no le
asigna UUID publicado ni lo presenta como la cronología de la app.

La fachada web `includes/astronomy-events.php` conserva su selección por grupo
y sus modos `api/database/php/auto/compare`. El asistente no cambia esa
configuración ni invoca un modo que termine consultando FastAPI. La selección
genérica web y A/B/C Android son contratos distintos; no se reconcilian
forzando la fuente administrativa web para todas las consultas Android.

Mezclar proveedores es válido entre tareas independientes o etapas compatibles
(evento publicado + circunstancias locales), nunca para formar una serie
supuestamente homogénea con modelos distintos. No comparar dos magnitudes sin
coincidencia explícita de perfil, marco, definición y cobertura.

## 6. Transporte propuesto

Espacio separado de los GET públicos existentes:
`/astro/android/assistant/v1/`. Rutas **propuestas, no implementadas**:

| Método y recurso | Contrato |
| --- | --- |
| `GET availability` | Estado sin pregunta ni coordenadas. Devuelve compatibilidad, habilitación efectiva, motivo público, revisión, época presupuestaria opaca y vencimiento de autorización de entrada. No revela saldos. |
| `POST credentials` | Bootstrap anónimo acotado con atestación válida e ID idempotente propio; emite una credencial individual del asistente. No crea cuenta, perfil ni conversación. |
| `POST query` | Nueva consulta o aclaración vinculada. Autenticación de app/instalación, idempotencia y reserva antes de OpenAI. |
| `GET query?request_id=…` | Recuperar resultado/estado ante respuesta de red perdida. Exige mismo propietario anónimo; IDs no autentican. No inicia una llamada nueva. |
| `POST continue` | Sólo completar tareas locales fallidas del plan guardado. No admite pregunta, instrucciones, plantilla nueva ni argumentos sustituidos. |
| `POST outcome` | Resumen mínimo de ejecución/presentación; sin texto libre ni resultados científicos por defecto. No condiciona el uso. No confundir con evaluación voluntaria detallada. |

Todos los cuerpos son JSON UTF-8, `schema_version:1`, `no-store`, `nosniff`,
`noindex`. No se cachean respuestas privadas en Cloudflare/nginx. Se verificará
que Authorization e idempotencia lleguen al PHP real. Sin streaming ni sockets
en v1. Los nombres JSON usan `snake_case` en ambos proyectos.

### Solicitud `query`

| Campo | Tipo y regla |
| --- | --- |
| `schema_version`, `request_id` | Entero 1 y UUID v4 generado por cliente. Clave de idempotencia dentro del propietario y recurso. |
| `client` | `product:"aquellas_lunas_mobile"`, `app_module:":app"`, paquete, `version_code`, `version_name`, `channel`, `registry_revision`. Declaraciones contrastadas con manifiesto/atestación; no autoridad por sí solas. |
| `locale`, `question` | `es-AR` inicialmente; texto plano UTF-8 no vacío y acotado. Sin historial ni mensajes de rol. |
| `context` | `reference_instant`, `observer` opcional (única IANA en `observer.timezone`) y `clock_mode:"real"|"simulated"` para el futuro móvil. El piloto privado usa instante explícito y O obligatorio para configurar pruebas. No duplica timezone a nivel raíz. Reloj real para costo/seguridad. |
| `capabilities` | Operaciones/versiones efectivamente ofrecidas, plantillas y acciones de esta compilación. Datos resumidos en `data_state`; servidor intersecta con su registro. |
| `clarification` | Ausente en primera consulta; en réplica contiene token opaco y selección o respuesta breve. No contiene otra copia autoritativa de la pregunta original. |

La réplica tipada de aclaración es una variante reducida: sólo versión, nuevo
`request_id` y `clarification={clarification_id,token,option_id}` o `reply_text`
(formas excluyentes). El token recupera raíz/contexto/manifiesto; no se admite
otro contexto en esa variante. Si cambiaron, se crea una consulta independiente.
Toda réplica registra `root_request_id` del lado servidor para agrupar costo y
análisis sin asociar otras preguntas independientes.

La autenticación viaja en headers, no en texto de pregunta ni logs. `context_id`
lo genera PHP y vincula el contexto normalizado inmutable al plan. Se devuelve
ese contexto en la respuesta para que Android detecte respuestas tardías y
formatee con la misma zona. Cambiar lugar/fecha crea otra consulta o invalida
la presentación; nunca reinterpreta la respuesta anterior con otro lugar.

### Respuesta y resultado

Respuesta inicial de query: `schema_version`, `request_id`, `context_id` (nulo antes de crear
contexto), `status`, `availability`, `context` cuando exista, `plan` opcional,
`results`, `local_tasks`, `answer`, `actions`, `articles` y `error` opcional.
Listas ausentes no se interpretan como búsquedas científicas vacías.

`plan` tiene `plan_id`, revisión fija, `expires_at`, `selection_revision` y
`continuation_token` sólo si hay tareas recuperables. Las tareas tienen
`task_id`, `operation_id`, `operation_version`, `arguments` ya normalizados,
`selection_policy`, `compatibility_profile`, `fallback_allowed` y `depends_on`.
No más de un nivel de dependencias en v1; sin ciclos ni planes arbitrarios.
Las tareas hosting no pueden depender de un cálculo local aún pendiente en
esta versión: PHP no recibiría ese resultado antes de responder. Se asigna
esa composición a un solo dueño o se pide aclaración. Una tarea Android sí
puede consumir un resultado hosting ya validado en el mismo plan. Si la
identidad de un evento se resolverá localmente, sus circunstancias y acciones
se resuelven con el repositorio Android correspondiente; no se envía a PHP un
UUID inventado ni un resultado local no verificado como nueva autoridad.

Un resultado conserva esos IDs y `executor`, `source`, `status`,
`requested_coverage`, `effective_coverage`, `provenance` y `data` tipado.
`provenance` incluye modelo, revisión/dataset cuando corresponda, referencias
de marco/refracción y `attempted_sources` sin URLs privadas ni excepciones.
`data` obedece al catálogo, no a claves inventadas por el modelo. Las coberturas
son `{instant}` para evaluación puntual, `{start,end}` para rango o fecha civil
con su intervalo UTC resuelto, nunca sólo «año 2050». La selección `requested_fields`, los estados por cantidad y referencias de función
se incorporan según [0.3](cambios-0.3.md); no habilitan acciones nativas. Un estado no completo
añade `reason_code`; bordes/huecos y advertencias se conservan por campo o
segmento según el DTO de la operación, sin convertir ausencias en ceros.

`answer` incluye `conceptual_text` opcional, bloques de plantilla y `text`
completo **sólo cuando esté calculado y listo**. Con tareas locales, `text` es
nulo y Android materializa los bloques; nunca muestra placeholders. PHP puede
enviar un texto conceptual independiente mientras se resuelven cálculos, si
no adelanta ninguna conclusión dependiente de ellos.

### Estados

| Capa | Estados y efecto |
| --- | --- |
| Respuesta | `answer` lista; `plan` espera tareas locales; `processing` está en curso en PHP; `clarification` pide un dato; `partial` conserva parte útil; `out_of_scope` rechaza ámbito; `unavailable` no admite ejecución; `error` fallo técnico sin respuesta útil. |
| Tarea | `complete`, `partial`, `outside_coverage`, `data_missing`, `stale_data`, `unsupported`, `error`, `cancelled`. Pendientes sólo en `local_tasks`, no como resultados completos. |
| Búsqueda sin coincidencias | `complete` con `items:[]` y cobertura completa. No existe un estado ambiguo `empty` que oculte error/cobertura. |
| Aclaración | `clarification_id`, token, pregunta breve, `required_slots`, opciones con IDs cerrados y caducidad. Máximo una aclaración pendiente por consulta. |
| Disponibilidad | `enabled`, `disabled`, `budget_paused`, `maintenance`, `client_unsupported`, `verification_required`, `temporarily_unavailable`. Motivos acotados y sin datos internos. |

`availability.state` y su revisión son obligatorios en respuestas; el GET de
disponibilidad añade `valid_until`, `budget_epoch` y versión mínima/registro
compatibles. El booleano `enabled`, si se incluye, es una proyección del estado
efectivo, no el interruptor administrativo. Android conserva la autorización
de entrada sólo hasta su vencimiento; una respuesta parcial sin `valid_until`
no la prolonga. Tras ejecución local, Android deriva `answer|partial|error` de
las tareas requeridas por los bloques y sus variantes disponibles.

HTTP: 200 para respuesta/plan/aclaración/parcial/fuera de ámbito; 202 para
consulta ya en curso (`status:processing`); 400/422 para parámetros o semántica inválidos; 401/403
para autenticación/atestación; 409 para mismo ID con otro contenido o plan
incompatible; 410 para contexto/continuación vencidos; 413 para tamaño; 429
para abuso; 503 para corte/indisponibilidad; 504 para plazo agotado conocido.
`error={code,message,retryable}`. Reintentos temporales incluyen `Retry-After`.
Un timeout de transporte no prueba que OpenAI no haya procesado la consulta.

## 7. Plantillas, aclaraciones y continuación

Registro pequeño de plantillas, con ID/versión y variantes de estado. Cada
binding apunta a `task_id` y un campo permitido; las transformaciones son
formateadores registrados, sin expresiones remotas. PHP valida bindings,
tipos y dependencias antes de devolverlos. Android reutiliza `AstroFormat`,
`HomeFormat`, `HomeMoonVisibilityText`, `SatellitePassFormat`,
`EclipseDetailFormat` y reglas del evento; cualquier extracción desde Compose
se hará después, sin implementar otro cálculo en el renderer.

Iniciales propuestas: `daily_crossings`, `moon_phase`, `night_summary`,
`event_summary`, `eclipse_local`, `object_direction`, `station_passes` y
`conceptual_with_reference`. Las del ejemplo son `daily_crossings` y
`moon_phase`. Una plantilla debe existir en ambos registros antes de elegirse.
Las variantes contemplan sin cruce, siempre arriba/abajo, datos incompletos,
no observable, día omitido y próximo instante con su fecha. Precisión de
presentación no equivale a exactitud física. Advertencia solar obligatoria en
acciones/resultados de observación solar: nunca mirar el Sol directamente ni
con instrumentos sin filtro solar certificado.

La aclaración móvil futura conserva la pregunta/contexto sólo por su TTL y
rellena un slot tipado sin OpenAI. La aclaración libre con segunda reserva se
difiere. El prototipo muestra la pregunta/opciones, pero no mantiene un diálogo:
una reformulación es otra consulta con ID propio, una llamada máxima y gasto
independiente. TTL privado de contexto: diez minutos.

Continuación técnica: Android envía `request_id`, `context_id`, `plan_id`,
token, ID idempotente del envío y lista de `{task_id,reason,attempted_sources}`.
El ID idempotente propio del envío se llama `continuation_id` (UUID v4).
Motivos cerrados: `calculation_failed`, `deadline_exceeded`, `data_missing`,
`data_became_stale`, `unsupported_runtime`. Cancelación voluntaria y parámetros
inválidos no disparan fallback. No se envían resultados locales como autoridad
para que PHP genere nuevos cálculos.

PHP recupera argumentos y plantilla guardados, verifica propietario, contexto,
plazo y tareas autorizadas, y calcula sólo las fallidas con equivalencia
aprobada. Se guardan hosting/results originales; el teléfono conserva sus
éxitos locales. La respuesta continúa con el mismo plan/contexto y devuelve
sólo reemplazos, que se fusionan por `task_id`; no agrega tareas ni llama a
OpenAI. Cada tarea admite a lo sumo un intento técnico de hosting, más replay
de su resultado. Una falla de comunicación se recupera por el mismo ID.
Para un plan Android/local/mixto la continuación es siempre un parche
`message_type:task_replacements`, con identidad/revisión del plan y reemplazos;
sin texto terminal, listas vaciadas ni nuevas instrucciones de ejecución.
Android conserva éxitos, plantillas, acciones y artículos y deriva el cierre.
La repetición del POST original recupera el parche. Un índice lógico por
plan/tarea impide dos intentos con distintos IDs de continuación.

Las tareas A/B/C quedan excluidas de continuación técnica en el piloto.
La lista de fuentes intentadas es observación del cliente, no autoridad.
Sólo una tarea local pura puede tener reemplazo compatible registrado, por
error recuperable, sin cancelación ni vencimiento. Si no hay alternativa compatible se
conserva su estado, aunque AC tenga una operación de nombre parecido.
Los resultados locales no requieren un roundtrip de éxito; `outcome` permite
conocer el cierre final sin convertirse en dependencia para mostrarlo.

## 8. Artículos y referencias

Las fichas funcionales informan sobre herramientas y los candidatos de navegación
identifican acciones versionadas con parámetros concretos. Su inclusión no
autoriza una apertura. El [perfil móvil negociado](referencias-niveles-movil.md)
documenta `feature_refs`, las acciones y la compatibilidad con `android-debug.1`.

ALW sigue siendo autoridad editorial MySQL. Reutilizar catálogo validado,
`astronomyContentSearchArticles()`, temas, reglas de evento y publicaciones
por producto; sólo artículos válidos, visibles y publicados para AL. No crear
otra tabla de artículos, ni inferir relaciones inversas, ni usar catálogo AC
como si todo estuviera publicado en AL. Un fallo de lectura es indisponibilidad,
no evidencia de que no existe un artículo.

Primero se recuperan candidatos acotados por búsqueda existente y tema
explícito; el modelo recibe IDs/títulos/resúmenes y, si hace falta, un fragmento
limitado. Puede elegir entre ellos. PHP revalida toda referencia contra el
snapshot usado y antes de entregar. No requiere embeddings ni una llamada
facturable de búsqueda adicional. Si la interpretación revela otro tema,
una búsqueda determinista posterior puede añadir una referencia sin atribuir
al modelo haber leído ese artículo. Priorizar una referencia pertinente;
máximo técnico propuesto de dos, sin llenar cupos con artículos secundarios.

Referencia: `{article_id,slug,catalog_revision,title,canonical_url,selection_source,relevance}` con ID
editorial estable; no título o URL creados por OpenAI. Android **ya tiene**
`ContentSnapshot.article(id: Long)` y lookup por slug. Falta conectar el lookup
existente ID→slug vigente→token/lector, no crear otro índice. La acción nativa
se deriva de `articles[]`, sin duplicar la referencia en `actions[]`. Una
única revalidación acotada/deduplicada del snapshot v2 puede reparar una copia
antigua. Si falla, conservar la respuesta y ofrecer Contenidos. La ausencia en
una copia local no prueba retirada. La revisión v2 AL es opaca: se compara
por igualdad, no por orden ni con otra representación/producto. No hay ledger de retiradas ni redirects de
slugs antiguos: sólo se informa retirada confirmada si la autoridad editorial
la distingue. Offline una copia antigua puede conservar un artículo retirado;
no se promete revocación inmediata.

Conservar el sobre v2 completo, checksum, revisión y actualización atómica;
no modificar schema1 ni añadir widgets por defecto. HTML del lector sigue su
política existente; la respuesta del asistente es texto plano y acciones
tipadas. Canonical opcional sólo procede del catálogo/constructor autorizado,
no ejecuta navegación arbitraria ni sustituye un destino interno disponible.

## 9. Disponibilidad remota y presupuesto preventivo

Bandera propuesta `assistant.enabled`, **false si falta**, en una extensión
explícita de la configuración Android existente. Separar la habilitación
administrativa, la compatibilidad de compilación, el estado técnico y el
cupo preventivo. No agregar el asistente a planes de pago ni requerir cuenta.

La configuración operativa existente conserva su última revisión válida. El
asistente añade una autorización de disponibilidad breve independiente:
`availability.valid_until`. Al caducar sin revalidación se oculta la entrada;
al recibir `budget_paused` se oculta inmediatamente. La app revalida al entrar
y al recuperar primer plano según ese TTL. El servidor comprueba siempre el
corte antes de cualquier gasto. No se garantiza desaparición instantánea en
un teléfono sin conexión; esa copia nunca autoriza gasto en el servidor.

Control contable local con transacción InnoDB: comprobar saldo preventivo,
reservar costo máximo por solicitud y marcar `dispatching` antes de salir a
OpenAI. La reserva considera entrada máxima, salida acotada y tarifa
configurada/versionada del modelo provisional configurable. Se separan entrada
ordinaria, lectura y escrituras de caché y salida; razonamiento no se suma dos veces.
El prototipo conserva los recibos y utiliza la reserva máxima según 0.3. No mantener el lock
SQL durante HTTP. Concurrencia incluye reservas pendientes. Al cerrar, conciliar
uso real, liberar excedente y registrar moneda/tarifa. Un estado incierto
retiene la reserva hasta reconciliarse; nunca libera por un simple timeout.
No depender de que una alerta del proveedor imponga un límite estricto.
Importes se almacenarán como DECIMAL o unidades monetarias enteras, sin float
binario; la reserva redondea conservadoramente hacia arriba.

Al alcanzar el margen preventivo, denegar nuevas interpretaciones. Una
respuesta ya interpretada y sus cálculos/continuaciones **sin OpenAI** pueden
terminar durante una pausa presupuestaria, hasta el vencimiento del plan.
Deshabilitación administrativa/seguridad sí corta nuevas ejecuciones, incluida
continuación; conserva datos y permite recuperar un resultado ya cerrado.

Rehabilitación automática sólo cuando la fuente contable confiable confirme
crédito/saldo disponible y publique una nueva `budget_epoch`, manteniéndose la
bandera habilitada. No resetear gasto al cambiar de mes ni tomar un 200 de
OpenAI como prueba de recarga. **Pendiente crítico:** determinar si el esquema
de créditos elegido permite conocer recargas automáticamente. Si no hay una
fuente automatizable comprobada, una acreditación administrativa será necesaria
y la app se rehabilitará al revalidar; eso no cumpliría por sí solo una detección
automática de recargas. Resolverlo antes de habilitar el piloto. Ante cuota del
proveedor, pausar y reconciliar, sin pruebas facturables periódicas.

Se dejan sin fijar importes, margen, modelo, tarifas finales y cuotas por
persona. Los límites técnicos de cuerpo, tareas, tiempo y frecuencia serán
configurables en el módulo existente cuando se implemente; no se crea ahora
configuración ni tabla.

## 10. Seguridad, idempotencia y abuso

No hay secreto compartido en APK. Clave OpenAI y credencial Google quedan en
configuración privada fuera de Git/document root. No reutilizar Bearer de
Comentarios, FCM, ID Push `AL-…`, Android ID, publicidad o hardware. Propuesta:
credencial aleatoria individual anónima del asistente, hash en servidor y
almacenamiento privado del cliente; no cuenta ni historial del usuario. La
atestación valida la aplicación; el Bearer delimita propietario para replay,
continuación y cuotas. El mecanismo de emisión/renovación se implementará sólo
tras validar Integrity y su política DEV/Release. `POST credentials` valida
paquete/certificado/versión y un `bootstrap_id` UUID vinculado por requestHash;
genera al menos 256 bits aleatorios en servidor y devuelve Bearer una vez,
sin escribirlo en logs. Limitar bootstrap por red/global antes de consultar
Google. Si se pierde la credencial no hay recuperación entre instalaciones:
la nueva no obtiene consultas previas. Rotación/expiración y revocación deben
acordarse antes del piloto; no se conserva identidad por hardware.

Prever Play Integrity **Standard**: token por acción costosa, `requestHash`
vinculado a método, ruta, ID idempotente del recurso y bytes exactos UTF-8 del cuerpo enviado,
separados por saltos de línea. Calcular SHA-256 y base64url sin padding; el
servidor hashea los mismos bytes recibidos antes de interpretar JSON, sin
reserializar números. Token viaja aparte, en header. Verificar en backend con
Google identidad de paquete/certificado/versión, hash, frescura y veredictos.
La [documentación Standard](https://developer.android.com/google/play/integrity/standard)
explica verificación server-side, vinculación de contenido y protección de replay;
no sustituye nuestra idempotencia ni controles de presupuesto. El hash no debe
contener pregunta o coordenadas en claro.

Antes de producción: registrar certificados, proyecto/cuotas Google, pruebas
de distribución y política ante instalación lateral, DEV, Google no disponible
y fallos transitorios. No exigir todavía un nivel de integridad específico ni
inventar que Integrity está integrado. Un endpoint de desarrollo nunca queda
como bypass público; el `channel` declarado no autoriza DEV.

Idempotencia: índice único lógico `(owner,resource,idempotency_id)`, huella SHA-256
de bytes del cuerpo y estados `received/reserved/dispatching/completed/uncertain`.
`idempotency_id` es `request_id` en query, `continuation_id` en continue y
`outcome_id` en outcome; el `request_id` raíz siempre se conserva como vínculo.
El bootstrap usa `bootstrap_id` en un ámbito independiente con atestación,
sin tomar un UUID no autenticado como permiso para recuperar una credencial.
Mismo ID/cuerpo devuelve estado o respuesta guardados; distinto cuerpo, 409.
Los retries de red conservan bytes e ID; una nueva atestación puede transportarse
sin cambiar el cuerpo. Una operación en curso no hace otra llamada. Tras caída
en `dispatching`, marcar incierta: **no reenviar automáticamente a OpenAI**.
La idempotencia de nuestro servidor no demuestra ejecución exactamente una vez
en un proveedor externo. TTL de replay propuesto: 24 h, por confirmar; después
de él no se promete replay y no se debe reintentar automáticamente ese ID.
La respuesta completa sólo se conserva mientras vive su contexto (diez minutos
propuestos); después permanece el registro de deduplicación/costo sin ubicación
precisa ni pregunta original, y la recuperación recibe 410 `context_expired`.
Ese registro impide repetir el gasto durante las 24 h aunque el cuerpo original
ya se haya eliminado. La credencial por sí sola no prolonga retención de contexto.

Limitar antes de costo por credencial, origen de red y total global; también
concurrencia, bytes, tareas, cardinalidad y tiempo de CPU/AC. Evitar usar sólo
IP (NAT) o sólo credencial (reinstalación). Reutilizar identificación segura de
proxy del hosting; no confiar en `X-Forwarded-For` arbitrario. Respuestas 429
incluyen espera; un retry nunca inicia un gasto distinto accidentalmente.

Límites técnicos iniciales propuestos para contrastar: cuerpo 32 KiB, pregunta
2000 caracteres Unicode/8 KiB, respuesta 128 KiB, cuatro tareas, dos artículos
y tres acciones. Rangos/muestras siguen además cada operación. PHP puede
contar UTF-8 con PCRE/base sin exigir mbstring/intl. El hosting auditado tiene
30 s de ejecución: fijar un plazo interno menor, reservar margen de respuesta
y no heredar timeouts de 90–180 s del cliente AC. Las búsquedas que no quepan
se limitan o se derivan a herramienta; medir los plazos antes de activarlas.

No fetch de URLs aportadas, herramientas web de OpenAI, código remoto, SQL
dinámico ni ejecución de directivas de artículos. Pregunta, contenido y salida
del modelo son datos no confiables. Escapar por contexto, guardar texto plano
y proteger administración/logs contra XSS. Errores públicos sin stack traces,
secretos, endpoints privados o cuerpos del proveedor.

## 11. Registro central y evaluación con privacidad

Las preguntas se registrarán en el hosting para encontrar necesidades
editoriales y funcionales. Es un registro de consultas independientes, no una
conversación. Se requiere información de privacidad previa a usarlo y acceso
administrativo autenticado/CSRF para gestión. No reutilizar tablas de mensajes,
suscripciones, Analytics o trazas como almacén de texto de preguntas.

| Finalidad | Datos mínimos previstos |
| --- | --- |
| Demanda editorial | ID raíz opaco, fecha, pregunta saneada/acotada con datos personales evidentes redactados, categoría/intención, temas, artículo/acción elegidos, ausencia de cobertura o de contenido y resultado. No guardar el texto íntegro antes de sanearlo. El saneamiento no garantiza detectar todo dato personal. |
| Costo e idempotencia | ID de solicitud, hash, estado, reserva/uso/costo real o incierto, versión de tarifa/modelo/prompt/esquema, época, ID técnico de proveedor si hace falta reconciliar. Nunca credenciales ni cuerpos completos de OpenAI. |
| Calidad operativa | Operaciones/versiones, dueño/fuente, modelos/datasets, cobertura y códigos de estado, ruta A/B/C, fallback, latencias por etapa, errores enumerados y plantilla/referencias. |
| Cierre Android | `outcome` por tarea y estado de presentación, fuentes intentadas, latencia agregada, acción abierta opcional según política de privacidad. Sin coordenadas, texto adicional ni valores científicos por defecto. |
| Evaluación detallada futura | Fixtures controladas o participación optativa para desacuerdos y resultados comparados. No activar captura masiva de coordenadas/respuestas locales por el hecho de habilitar el asistente. |

La extensión privada implementada el 06/12/2026, por pedido explícito de registrar
preguntas y respuestas finales, está en
[registro-cuotas-android-v1.md](registro-cuotas-android-v1.md). Para el piloto
prevalece ese contrato: texto final informado por Android, report_id de 32 hex,
revisión secuencial, instalación seudónima, referencias efectivamente presentadas
y sin coordenadas del contexto. No vuelve obligatorios los campos para clientes
anteriores. Persistencia y privacidad:
[persistencia-administracion-2026-12-06.md](persistencia-administracion-2026-12-06.md).
La renovación permanece pendiente y la cuota ilimitada por decisión del usuario.

El borrador común anterior proponía un `outcome` opcional y acotado: `schema_version`, `outcome_id` UUID,
`request_id`, `context_id`, `plan_id`, `status` final de presentación y
`tasks[{task_id,status,source,reason_code?,elapsed_ms}]`. El servidor verifica
pertenencia y catálogo de fuentes; lo trata como reporte del cliente, sin
modificar reservas de OpenAI ni convertir sus datos en autoridad científica.
Una caída de este registro no impide mostrar la respuesta. No añade preguntas
ni necesita un seguimiento permanente de instalación.

Separar las retenciones. Los siguientes plazos son propuestas anteriores, no
autorización para borrar mensajes del nuevo registro central: contexto preciso/continuación y respuesta completa de
diez minutos propuestos; deduplicación/replay de estado por 24 h propuesto;
análisis editorial con plazo por decidir y agregados posteriores sin texto.
Ubicación exacta sólo en el contexto temporal imprescindible para calcular;
excluirla del análisis y de logs de HTTP/errores. No enviar al modelo coordenadas
cuando baste saber que existe observador y su fecha/zona; PHP/Android añaden
coordenadas después. Preguntas con ubicación explícita se tratan como datos
potencialmente personales. No inferir otro lugar a partir de texto en v1:
aclarar que se usa el configurado o abrir Ajustes.

Para abuso, referencias de instalación/IP seudónimas y acotadas por retención
separada; no correlacionarlas con Comentarios, FCM o Analytics. El texto usado
en continuación es transitorio; los registros analíticos no se usan como memoria
en preguntas futuras. Definir eliminación, acceso y política de conservación
antes de recopilar datos reales. No fijar aquí afirmaciones sobre retención o
tratamiento de datos de OpenAI: verificar la modalidad contratada al elegirla.

La implementación podrá necesitar estructuras mínimas nuevas para consultas,
planes/idempotencia y contabilidad, después de revisar el esquema; no un motor
genérico de workflow. Reutilizar configuración/administración/conexión existentes.
En esta etapa no se diseña DDL, no se migra y no se escribe WEB_DB.

## 12. Validaciones y decisiones pendientes

| ID | Validación requerida / responsable |
| --- | --- |
| P01 | Hosting: confirmar límites completos del plan, HTTPS OpenAI/Google sin solicitudes facturables, plazos reales, concurrencia, límites de proxy y configuración privada. La viabilidad informada es condicionada, no una habilitación productiva. |
| P02 | Android: preservar árbol actual con commit/etiqueta/rama antes de editar. Publicar manifiesto exacto de compilación y registro; no usar 24 como compatibilidad implícita. |
| P03 | Campaña conjunta de equivalencia por operación (anexo), fixtures, perfiles, tolerancias y restricciones. Sin ella no habilitar fallback entre modelos. |
| P04 | Android: adaptadores sin UI, cancelación cooperativa, A/B/C como dueño único, fuentes intentadas y formateadores puros. Verificar estados que hoy comprime una tarjeta. |
| P05 | Android: navegación contextual, parámetros admitidos y aplicación una vez; resolvedor editorial por ID; acceso real por nivel; Trayectorias y focos aún no conectados al host. |
| P06 | Integridad/autenticación: emisión de credenciales, certificados, política por canal/instalación y fallos de Google. No habilitar llamadas costosas sólo con metadatos declarados. |
| P07 | Presupuesto: fuente de saldo/recargas y reconciliación automatizable, margen, importes, tarifas, modelo y plazos de reservas. Detección de recarga es condición explícita pendiente. |
| P08 | Privacidad: información al usuario, redacción de preguntas, retención de análisis y replay, borrado y evaluación voluntaria. |
| P09 | Límites técnicos y TTL propuestos: medir contra PHP/proxy/AC y pruebas Android. Decidir subconjunto inicial de familias; el inventario no equivale a habilitarlas todas. |
| P10 | Congelar schemas concretos de cada DTO/plantilla de las operaciones elegidas y compartir fixtures JSON; los anexos fijan semántica y campos mínimos, no acreditan serializadores existentes. |

Matriz mínima de aceptación de la implementación futura:

- Contrato: versiones desconocidas, tipos/enums/NaN, límites, bindings no válidos,
  acciones inexistentes y cuerpos maliciosos; conceptual, editorial, fuera de
  ámbito, aclaración tipada y libre, respuesta mixta y parcial.
- Astronomía: misma pantalla frente a adaptador, polaridad, DST, medianoche,
  día omitido, extremos del dominio y noche anterior; semánticas de fase/edad,
  altura/refracción, marcos, tamaño geo/topocéntrico y eclipses marginales.
- Eventos: consulta que cruza 2000, vecinos de fases en 1999, encuentro >3 días,
  centros no calculables, vacío válido, página rota/revisión cambiada y UUID
  estable. Cancelación no activa C ni continuación.
- Datos: ventanas TLE por finalidad, pronóstico con huecos, cometa sin nodos,
  retirada editorial/cambio de slug y snapshot obsoleto.
- Seguridad/costo: identidades aisladas, token alterado/repetido, mismo ID con
  otro cuerpo, concurrencia al borde del presupuesto, crash/timeout después de
  despacho, recuperación sin cobro nuevo, renovación real de crédito y copia
  de disponibilidad vencida. Continuación sin OpenAI y sin repetir A/B/C.
- Android: cambio de contexto/nivel durante ejecución, rotación/recreación,
  respuesta tardía, Atrás/origen, desconexión y uso desde todos los niveles.
- Hosting: no dependencia de mini PC, sin fallback Python, extensiones realmente
  disponibles, cabeceras y proxy por HTTPS. Pruebas PHP en Docker y `php -n`
  sólo para módulos que deban funcionar con PHP base; DB de prueba aislada.

**Comprobado en la etapa 0.1 (01/12):** inspección estática de fuentes citadas y revisión
documental. Se parsearon los diez bloques JSON y se verificaron sus IDs de
consulta/plan/tareas, fusión, aclaración, coberturas y disponibilidad, las
referencias de operaciones/acciones, los enlaces locales y el cierre de bloques
Markdown. El informe Android copiado conserva el contenido del adjunto,
normalizando exclusivamente finales CRLF a LF. SHA-256 del adjunto original:
`28ab60fa99cbc73468a307472804f26f5bf7a49fd5ca6e3dff83d543648adaa4`.
Son comprobaciones documentales, no pruebas de un endpoint. No se ejecutaron
motores para comparar Android/AC, compilaciones
Android, nuevas consultas SQL, servicios ni pruebas de producción. No se
implementó el asistente, desplegó, migró ni llamó a OpenAI de forma facturable.

La etapa 0.2 del 05/12 sí implementa el laboratorio privado local; sus
verificaciones de código, Docker, HTTP/Chromium, catálogo y conexión no
generativa OpenAI se detallan en [prototipo.md](prototipo.md). No habilita el
servicio móvil ni valida numéricamente equivalencias entre motores.
