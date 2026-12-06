# Niveles y observación lunar en el asistente de Android

6 de diciembre de 2026. Compilación del piloto privado **1.1.2-assistant.3 / 27**.
Referencias web revisadas en `a6cb878`, `3c883d5` y `f677fca` en `mini`.
Los documentos web de referencia son `referencias-niveles-movil.md` y
`salida-visibilidad-2026-12-06/README.md`.

## Registro activo en el piloto

El protocolo sigue usando `schema_version: 1`. Android anuncia
`client.registry_revision: "android-debug.2"` y envía el nivel, la revisión
de política y el conjunto de acciones disponibles que admite el cliente. Esto
orienta la selección del backend. Android decide si cada enlace se puede abrir
con la política que efectivamente aplica, incluso si su revisión difiere de la
del hosting. El nivel y la política se usan para navegación. Las preguntas y el
ejecutor de operaciones astronómicas conservan sus propias condiciones.

El campo opcional `feature_refs` admite hasta tres referencias con
`feature_id`, `label` y hasta dos `candidates` de versión 1.
Android valida los candidatos contra sus destinos, parámetros, política y
recursos. Continúa aceptando `actions` y `articles`.

| Disponibilidad efectiva | Presentación |
| --- | --- |
| Candidato válido en el nivel actual | Enlace directo. |
| Candidato válido sólo a partir de un nivel superior | Indicación del mínimo disponible y enlace a Nivel de uso mediante `settings.usage` v1. |
| Destino oculto por la política en todos los niveles | Orientación textual cuando exista. |
| Destino desconocido o requisitos de parámetros, ubicación, permisos o recursos incumplidos | Orientación textual cuando exista. |

Para recomendar un nivel se evalúa la misma acción en los niveles superiores
con las mismas restricciones del dispositivo. Los controles con claves
propias de política también se validan cuando comparten ruta con una pantalla.
El catálogo Android documenta los mínimos de fábrica y las acciones
existentes. [Catálogo Android](catalogo-funcional-android.md).

Cambiar el nivel o aplicar una nueva revisión de política reevalúa los enlaces
de la conversación. Los textos y resultados astronómicos se conservan.
Ajustes abre y despliega la tarjeta de nivel. El guardado sigue dependiendo
de una acción explícita del usuario.

Para una consulta genérica como «¿Cuándo sale la Luna?», el backend
actualizado usa el modo `current_and_next`. Con `android-debug.2` el hosting
resuelve esa observación, los cruces relativos y los casos lunares con fecha
que requieren distinguir pasado y futuro. Android sigue ejecutando los planes
locales ya negociados con ese registro.

## Perfil lunar local preparado para negociación

El adaptador Debug ejecuta los siguientes planes con el reloj y la ubicación
congelados al hacer la pregunta. Se verificó con el registro simulado
`android-debug.3`. El cliente real sigue anunciando `android-debug.2` hasta que
se acuerde y se despliegue la negociación correspondiente en web.

| Operación | `time_basis` | Campos y parámetros |
| --- | --- | --- |
| `moon.observation` v1 | `current_and_next` | `horizon`, `last_rise`, `next_set`, `next_rise`, `visibility`, `next_opportunity`, en ese orden. |
| `moon.observation` v1 | `visibility_now` | `horizon`, `visibility`, `next_opportunity`, en ese orden. |
| `moon.observation` v1 | `next_visibility` | `visibility`, `next_opportunity`, en ese orden. |
| `sun_moon.daily_events` v3 | `next`, `previous`, `time_until` | Un solo campo, `moon.rise` o `moon.set`. |
| `sun_moon.daily_events` v3 | `civil_day`, `explicit` | Fecha ISO local y campos entre `sun.rise`, `sun.set`, `moon.rise` y `moon.set`. Etiqueta los cruces lunares ya ocurridos respecto de la consulta. |

La observación es la única tarea de su plan. En observación y cruces relativos
`date` e `instant` son nulos. En eventos por fecha `instant` es nulo.
El cliente conserva el soporte de `sun_moon.daily_events` v2.

- `AstronomyEngine.dailyEvents`, `CivilDay` y `CrossingIntervals.above`
  reutilizan el horizonte de los eventos del calendario y del cielo nocturno.
  En el instante exacto de la salida la Luna cuenta sobre el horizonte. En el
  de la puesta queda debajo. El indicador geométrico del centro lunar de Inicio
  puede diferir en el borde del horizonte por su convención.
- Las selecciones comparan instantes UTC antes de formatear en la zona del
  observador. Los cruces futuros son estrictamente posteriores a la consulta
  y pueden ocurrir el mismo día. Se recorren hasta ocho fechas civiles,
  contando la de referencia. La hora incluye información de zona si hay
  cambios de offset o una hora se repite.
- `MoonVisibilityService` usa los criterios de contraste de Inicio y El cielo
  hoy. Distingue una Luna difícil de distinguir de una oportunidad favorable,
  con la estimación compartida de cielo despejado y horizonte libre. Si la
  visibilidad es desfavorable, busca la primera oportunidad del servicio en
  siete días. Los horarios usan `AstroFormat` y el redondeo habitual.
- La falta de cruces en el intervalo se diferencia de un cálculo fallido.
  La observación puede mostrar datos parciales y conservar el turno.

## Coordinación con web

Para activar los planes locales en producción del piloto, web debe reconocer
la revisión de capacidades acordada, asociarla a la compilación compatible y
emitir las versiones y campos de la tabla. Se debe conservar el proveedor web
para clientes sin esas capacidades, así como la interpretación de la pregunta
genérica y las etiquetas temporales en ambos proveedores. Acordar y verificar
la continuación híbrida para un cálculo lunar local fallido antes de
prometer recuperación automática. Este adaptador no dispara otra consulta
al hosting ni solicita una nueva interpretación.

## Validación

- Android compiló Debug, AndroidTest y el código Kotlin de Release.
  Pasaron 19 pruebas unitarias sobre política, navegación, decodificación y
  observación. Incluyen los límites de salida y puesta, cruces del mismo día
  y días posteriores, días sin cruce, fallos de datos, fases finas y Luna
  sobre el horizonte con visibilidad desfavorable. La visibilidad se
  contrastó con el servicio que utiliza Inicio.
- En el Moto G52, la prueba con dos respuestas simuladas comprobó
  recomendaciones en Básico, Fotografía y Completo, entrada y regreso desde
  Nivel de uso, requisitos por fecha, política que oculta funciones y
  conservación de la conversación. También ejecutó un plan `moon.observation`
  local. La compilación Debug quedó instalada y abierta en el asistente.
- En el backend, pasaron las 67 comprobaciones de `assistant-mobile-levels.php`
  y las 241 de `assistant-moon-observation.php`. Se validó la compatibilidad
  del contrato sin llamadas a OpenAI ni costo de generación.
