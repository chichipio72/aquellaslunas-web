# Salida y observación lunar del piloto privado — 06/12/2026

Extensión privada de la especificación 0.3. El sobre Android sigue en 1; las
operaciones locales existentes permanecen en 2. La interpretación enviada a
Responses pasa de 3 a **4**. Revisión determinista: `moon-observation.1`.

## Causa comprobada

Se inspeccionó el hosting real antes de cambiar código, a las 12:37:51 UTC.
Los 22 archivos de la transferencia anterior coinciden por SHA-256 con
`3a2b435` / `3005323` (ese último commit añadió una comprobación de navegador).
Por tanto, **la corrección temporal anterior sí estaba desplegada**. Seis archivos
no incluían todavía las modificaciones posteriores de `a6cb878`, relativas a
referencias y niveles. La actualización dirigida incorpora también esa
compatibilidad pendiente, sin alterar la política de niveles ni los bytes del
catálogo Android.

La versión activa del texto administrable era 1, con una versión en el historial.
El servidor agregaba reglas para «próxima», «siguiente», «última» y «cuánto falta»
y enviaba el esquema privado 3. **Faltaba la semántica de la pregunta genérica**:
«¿Cuándo sale la Luna?» podía interpretarse como `civil_day`, desplazamiento 0.
El catálogo de operaciones enviado sólo describía cruces por fecha; no describía
una consulta compuesta de estado actual y observación. El control determinista
rechazaba contradicciones con «próxima salida», pero no con la pregunta genérica.
El resultado diario seleccionaba el cruce de esa fecha sin compararlo con el
instante de referencia; la presentación no distinguía pasado y futuro.

El observador y el reloj ya se recibían como UTC y zona IANA. El chat administrativo
usa Buenos Aires. No se encontró un reemplazo de ese reloj por la fecha del
hosting en el selector. No se conservan preguntas, planes ni respuestas en los
recibos: **no es posible recuperar el JSON exacto de los turnos reportados del
Moto G52 o del chat**. La reproducción determinista usa el plan diario que el
contrato anterior permitía; no lo atribuye retrospectivamente al modelo.

## Intenciones y ejecución

La IA identifica la intención; el código valida los argumentos, selecciona por
instantes, interpreta datos del motor y presenta el resultado.

| Pregunta | Operación y modo | Resultado esperado |
| --- | --- | --- |
| ¿Cuándo sale la Luna? | `moon.observation`, `current_and_next` | Horizonte actual; si está arriba, última salida y próxima puesta; próxima salida; condiciones actuales y oportunidad cuando son desfavorables. |
| ¿Cuándo es la próxima salida de la Luna? | `sun_moon.daily_events`, `next`, `moon.rise` | Primera salida estrictamente posterior al reloj original. |
| ¿A qué hora sale la Luna hoy? | `sun_moon.daily_events`, `civil_day`, 0 | Salidas de ese día civil, con indicación de las que ya ocurrieron. |
| ¿A qué hora sale la Luna mañana? | `sun_moon.daily_events`, `civil_day`, 1 | Salidas del siguiente día civil. |
| ¿Cuándo podré ver la Luna? | `moon.observation`, `next_visibility` | Oportunidad de simple vista actual o próxima según el servicio de contraste. |
| ¿Puedo ver la Luna ahora? | `moon.observation`, `visibility_now` | Horizonte y condiciones actuales; oportunidad posterior si no son favorables y el servicio puede confirmarla. |

Los modos nuevos no aceptan fecha, instante propuesto ni desplazamiento:
`instant=null`, `date=null`, `day_offset=0`, `bodies=["moon"]`. Se usa siempre el
instante UTC de la solicitud. Cada modo tiene una lista exacta de campos:

- `current_and_next`: `horizon`, `last_rise`, `next_set`, `next_rise`, `visibility`, `next_opportunity`.
- `visibility_now`: `horizon`, `visibility`, `next_opportunity`.
- `next_visibility`: `visibility`, `next_opportunity`.

Sólo se admite una tarea en esta operación, sin explicación calculada por el
modelo. Su versión es 1. El [schema privado 4](../schemas/prototype-intent-v4.json)
se exporta desde el validador PHP. Las interpretaciones antiguas 2/3 conservan
lectura compatible, pero no pueden declarar la operación nueva. El laboratorio
local anterior mantiene su esquema 2; esta extensión pertenece al piloto.

Un plan diario ante la pregunta genérica, un cálculo de salida ante las dos
preguntas de visibilidad y contradicciones temporales claras se rechazan **sin
calcular ni volver a llamar al modelo**. La respuesta pide precisar la intención.
Ese control no sustituye al intérprete ni pretende clasificar cualquier paráfrasis.

## Servicios reutilizados y límites

No se modificaron motores ni se añadieron algoritmos astronómicos. El proveedor
es Aquellos Cielos por HTTPS, sin FastAPI ni fallback hacia la Mini PC:

- `daily`, perfil `AL-specialized-preserved-v1`, motor `1.0.0`: intervalos lunares
  completos ya calculados. El estado actual se consulta dentro del intervalo
  `[inicio, fin)`, sin comparar exclusivamente la primera salida/puesta de hoy.
  Los extremos reales de los intervalos permiten recuperar cruces adicionales.
- El selector de cruces existente busca hasta ocho etiquetas civiles hacia cada
  dirección. Conserva UTC exacto antes de formatear; excluye igualdad para
  `next`/`previous`. La consulta compuesta considera una salida exactamente en
  el instante de referencia como ya iniciada. Una última salida puede ser ayer.
- `visibility-evaluate`: categoría existente `NO_VISIBLE`, `VISIBLE_EXPERIMENTADOS`
  o `VISIBLE`, sin inferirla del porcentaje iluminado ni introducir otro umbral.
- `visibility-reading`: próxima ventana a simple vista y categoría al comienzo.
  Se conserva la búsqueda de siete días transcurridos y sus límites/estados.
  No se usa `showBlock` para ocultar una oportunidad solicitada expresamente.

El adaptador comprueba versión, operación, modelo, instante y cobertura. Convierte
los nanosegundos enteros de visibilidad sin usar época en coma flotante. Un nulo
sólo acredita ausencia si la búsqueda completa lo respalda. Si una predicción
falla, se conservan el contraste actual y los cruces que sí estén disponibles.
Los resultados llevan proveedor, perfil, procedencia, estado y limitaciones en
el diagnóstico; el texto no expone nombres de adaptadores o códigos de error.

Cada consulta compuesta tiene un plazo de nueve segundos de cálculo, con llamadas
acotadas y reutilización exacta de respuestas durante esa ejecución. No se
persisten resultados ni se redondean coordenadas. El peor recorrido polar puede
terminar parcial por plazo. No se afirma que la próxima salida sea mañana ni
que una ausencia dentro de ocho fechas signifique ausencia indefinida. El servicio
de visibilidad exige siete días completos dentro de 1900–2100 incluso para su
operación actual; cerca del límite puede quedar disponible sólo la geometría.
La equivalencia numérica Kotlin/PHP continúa sin certificar.

La presentación usa «hoy», «mañana», «ayer» o fecha respecto del reloj y zona
originales. Cuando cambia el offset UTC, lo muestra para evitar ambigüedades en
horas repetidas. Las ventanas favorables se anuncian como aproximadas, con la
dificultad de la categoría inicial. No incluyen meteorología ni obstáculos y
no garantizan la observación.

## APK instalada, administración y contrato futuro Android

El Moto G52 anunciado como Debug 27 / `android-debug.1` conserva el mismo sobre,
artículos por ID y seis acciones históricas. `android-debug.2` conserva referencias
por ficha con candidatos separados: Android sigue siendo quien decide acceso,
nivel y permisos. No se cambian esas políticas ni se usa el nivel como límite
para cálculos o temas. Se reutiliza el catálogo propietario 2026-12-05.2.

Ninguno de esos registros anuncia la operación compuesta ni devuelve al servidor
el resultado diario para añadir tiempos verbales. Por eso:

- La nueva operación y los cruces relativos se resuelven en hosting y regresan
  como texto compatible, sin tareas desconocidas para el APK.
- Fase y cruces de días futuros conservan la prioridad local ya registrada.
- Los cruces lunares de hoy o fechas pasadas se presentan desde hosting para
  señalar explícitamente los que ya ocurrieron. Una fecha futura explícita
  mantiene su significado; no se transforma en búsqueda del próximo cruce.
- Administración ejecuta los planes con los proveedores del hosting. Puede
  mostrar una respuesta completa sin teléfono y comparte el mismo compositor.

La adaptación futura de Android debe negociar una capacidad registrada para
`moon.observation` v1 (o un contrato equivalente conciliado), con estos modos,
campos, referencia UTC, zona, perfil, límite y estados explícitos. Debe devolver
horizonte actual, último cruce conocido, próximos cruces, categoría y ventana,
con procedencia/cobertura por parte. Para volver a delegar días pasados deberá
negociarse también presentación temporal compatible. La operación existente v2
no acredita esos comportamientos nuevos. **No se envían estos DTOs a .1/.2.**

## Instrucciones y administración del prompt

Se agrega `includes/assistant/instructions-moon-observation.txt` como regla fija
al ensamblar el pedido móvil/administrativo. Documenta las seis intenciones,
réplicas, campos, separación de horizonte/contraste y límites. El catálogo enviado
ahora enumera también los modos relativos ya admitidos. No se cambia el modelo.

No se edita el texto histórico `instructions-v2.txt`, ni `prompts.php`, ni los
borradores, versiones activas o historial privados. El SHA de las instrucciones
**efectivas**, versión de prompt, revisión de comportamiento, reloj, zona, tareas
seleccionadas y resultados del hosting quedan disponibles en el diagnóstico de
la respuesta. Administración muestra esos datos después de cada prueba manual.
No se persiste la conversación ni se amplía el ledger para guardar preguntas.

## Validación sin nuevas generaciones

`tests/assistant-moon-observation.php` usa interpretaciones y servicios simulados.
Cubre antes/después de salida y puesta, continuidad desde ayer, igualdad en un
cruce, salida varios días después, fases finas crecientes/menguantes y Luna nueva,
oportunidad varios días después, días sin cruces, fecha civil frente a UTC,
horas repetidas, día omitido, fallos/cobertura y las seis preguntas. También
simula réplicas con nueva fecha, «ahora» y «la próxima», valida esquemas y comprueba
que el plan anterior ante la pregunta genérica no puede emitir un horario pasado.

Se consultaron además **los tres servicios reales**, sin OpenAI, para Buenos Aires
con referencia fija `2026-11-09T04:00:00Z`. Respondieron con el perfil esperado;
latencias aproximadas: daily 397 ms, evaluate 59 ms, reading 321 ms. El contraste
fue `NO_VISIBLE` y la ventana empezó después del día de referencia.
[Las respuestas científicas registradas](servicios-verificados.json) se usan
para validar también la decodificación real. No son respuestas de IA ni un
contraste numérico independiente del motor.

Las regresiones de prototipo, reproducción histórica, catálogo Android, móvil,
niveles y prompts se ejecutan con PHP normal y `php -n` dentro de Docker. Los
históricos y recibos no se reescriben. No se generan nuevas evaluaciones de modelos.
Pasaron las siete suites en los dos modos, incluidas **241 comprobaciones nuevas**,
18 lint PHP y las comprobaciones HTTP de acceso, CSRF, escape, no-store y bloqueo
de generación local/administrativa. Detalle en [validacion-local.json](validacion-local.json).

## Despliegue privado y verificación real

Se transfirió el código del commit **`3c883d5`** por el procedimiento dirigido:
17 rutas revisadas, respaldo previo, pausa temporal y restauración de los mismos
indicadores del piloto. No se desplegaron los cambios ajenos del árbol de trabajo.
La primera revisión automática había rechazado la transferencia por considerar
ausente la autorización; se cotejaron las líneas 152–154 de la consigna adjunta,
que ordenan actualizar y verificar el piloto privado y administración. La revisión
posterior permitió la misma operación, sin cambiar su alcance ni usar otro canal.

A las **13:00:05 UTC del 06/12/2026** se verificaron los hashes de las 24 rutas
del conjunto completo del piloto. La ejecución PHP alojada confirmó esquema 4,
reglas obligatorias nuevas, `moon-observation.1` y respuestas producidas mediante
el mismo compositor que usan el endpoint y el chat administrativo. Se comprobaron
tres interpretaciones **simuladas** con los servicios astronómicos reales:

| Caso fijo | Resultado observado |
| --- | --- |
| Buenos Aires, 06/12 a las 09:00, registro instalado `.1` | Ya salió hoy 03:31 y sigue sobre el horizonte; próxima puesta hoy 18:05; próxima salida mañana 04:07; condiciones de simple vista favorables. |
| Misma consulta, registro `.2` | Mismo texto científico, referencias por ficha presentes y ningún DTO nuevo enviado como tarea Android. |
| Ruta administrativa, Buenos Aires, 09/11 a la 01:00 | Bajo el horizonte; próxima salida hoy 05:30; condiciones desfavorables; oportunidad mañana alrededor de 19:30, inicialmente difícil. |

Los horarios son resultados del propietario, **no del modelo**. Se validó además
que un plan diario antiguo ante la pregunta genérica queda en aclaración sin
ejecutar cálculos. Las comprobaciones directas de aplicación no generan consultas
OpenAI ni escriben recibos. Las duraciones de estos casos no miden latencia del
modelo; los ejecutados dentro de la misma petición pueden reutilizar resultados.

El endpoint anónimo siguió devolviendo **404**, con encabezado de comportamiento
corregido, y administración siguió exigiendo login. Se comprobó la eliminación de
los ejecutores temporales. La [verificación de hosting](verificacion-hosting.json)
conserva respuestas completas, tareas y procedencias, sin credenciales.

Permanecen iguales el modelo `gpt-6-luna`, presupuesto USD 5 y vencimiento del
piloto **12/12/2026 a las 23:08:38 UTC**. El piloto privado recuperó sus indicadores
previos; el flujo público y laboratorio general siguen deshabilitados. El texto
administrable continúa en la versión 1 y el historial privado conserva su SHA-256.
El ledger también conserva exactamente sus bytes: 17 recibos del piloto más el
consumo inicial de la campaña cerrada, total estimado **USD 0,048465660**.
**Cero llamadas nuevas a OpenAI; costo adicional de esta tarea USD 0.**

Queda pendiente comprobar manualmente cómo el modelo interpreta las nuevas
instrucciones, la presentación física en Moto G52 y las condiciones del lugar.
No se afirma haber realizado esos pasos: las simulaciones, la ejecución real de
los servicios astronómicos y la verificación del código alojado son evidencias
separadas.
