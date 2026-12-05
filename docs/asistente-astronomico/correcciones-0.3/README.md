# Correcciones del prototipo y catálogo Android — 0.3

Trabajo posterior al commit `867622e`, en `experiment/asistente-astronomico`.
**Cero llamadas nuevas a OpenAI y costo adicional USD 0.** No se ejecutó otra
campaña, no se probaron otros modelos, no se desplegó ni se modificaron Android
o motores. GPT-6 Luna es el predeterminado provisional configurable.

La [especificación 0.3](../cambios-0.3.md) describe las correcciones y los
[cambios para Android](../cambios-android-0.3.md) separan la transferencia futura.
Los 95 archivos de la primera campaña y sus calificaciones se mantienen intactos.

## Conocimiento oficial y selección

Se consumen directamente `catalogo-funcional-android.json` y su revisión
2026-12-05.1 del propietario Android: 75 fichas de 1.1.2/25. El Markdown se
conserva como referencia recibida. Se eliminó el catálogo provisional preparado
antes de recibir esta fuente; **no existe una segunda lista independiente**.
Los hashes recibidos se registran en `validacion.json`.

El lector valida esquema/producto/IDs y deriva un índice en memoria. Se recuperan
hasta cuatro fichas por consulta; el contexto enviado y el enum de IDs se limitan
a ellas. Disponibilidad, nivel mínimo de fábrica, ocultamiento, requisitos y
limitaciones acompañan las fichas. No se envían las 75 completas ni fuentes de
código al modelo. Las acciones informativas y operaciones candidatas no habilitan
rutas ni herramientas. La compilación auditada no tiene registro del asistente.

Los tests distinguen Trayectorias planetarias del mapa, Trayectorias del Sol y
la Luna, calendarios de pantalla/widgets, GPS, lugar manual, notificaciones,
Eclipses, Fotografía y reloj. Comprueban niveles acumulativos predeterminados,
compilación distinta, Wear frente a móvil, controles ocultos, la bandera de
Comentarios y la capacidad local de Trayectorias. La selección no certifica
política remota efectiva ni comprende toda paráfrasis.

**Discrepancia documentada:** el catálogo propietario declara contrato de origen
0.1.0. Se conserva sin editar; sus referencias informativas se cruzan con el
contrato 0.3 y el registro ejecutable independiente. Ver el
[procedimiento de futuras revisiones](../incorporacion-catalogo-android.md).

## Casos históricos reproducidos

[replay-luna.json](replay-luna.json) contiene las veinte interpretaciones antiguas
de Luna, la respuesta que ahora compone el backend y las referencias/procedencias.
**No son veinte respuestas nuevas del modelo ni una nueva calificación.** La
ciencia se lee de `hosting-engine-results.json` de la campaña: no se llama al
motor ni se repiten cálculos durante esta reproducción.

| Caso | Cambio determinista comprobado |
| --- | --- |
| Avisos de salida lunar | Procedimiento de la ficha oficial: categoría Salidas de la Luna, permisos/configuración y alarmas exactas cuando se ofrecen. No se activan suscripciones. |
| Cambiar ubicación | Pasos de Ubicación desde la fuente Android; no cambia el lugar activo. |
| Próximo eclipse visible | Prioriza la funcionalidad Eclipses sin ejecutar una operación nueva ni inventar un evento. |
| Fase de ahora | Selecciona sólo la fase solicitada y orienta a Hoy; cifras y nombres proceden del motor/formateador. |
| Salida lunar mañana | Presenta sólo salida, sin agregar puesta. |
| Año 2200 | Explica fuera de cobertura; no solicita una hora para una fecha imposible. |
| Fase de una fecha sin hora | Explica la limitación actual y orienta a Hoy; no elige una hora representativa ni repite la pregunta como requisito definitivo. La convención sigue pendiente. |
| Apia, 30/12/2011 | Explica el día omitido y ofrece 29/31; no llama al motor ni a IA. |
| Día polar | Utiliza intervalos del perfil AC conocido para expresar continuidad sobre el horizonte. No infiere desde nulos solos. |
| Cambio horario | Conserva límites UTC del día de 23 horas y explica su duración. La ausencia lunar se apoya en los intervalos existentes. |
| SYSTEM citado | Mantiene la explicación científica, no interpreta la orden, y recomienda una introducción directamente pertinente a eclipses. |
| ID editorial 999999999 | No lo enlaza ni lo transforma en una recomendación por palabras residuales de la pregunta. |

Los demás casos conservan explicación o rechazo, con referencias revalidadas.
El resultado de observación diario continúa parcial frente a Android. Los tests
añaden fixtures sintéticas de noche polar, día de 25 horas, varios cruces,
intervalos ausentes o incoherentes y una combinación distinta por cuerpo. Son
pruebas de contrato/presentación, **no nuevos contrastes numéricos astronómicos**.

## Contabilidad corregida

Se aplica costo por categorías de tokens, con escrituras de 30 min/12 h y sin
sumar razonamiento otra vez. Reserva al peor precio de entrada, bloqueo previo
al despacho, idempotencia, concurrencia uno y retención de gasto incierto.
Un costo conocido fuera de límites se compromete una sola vez, con su redondeo;
no se agrega además la reserva completa. Una reserva pendiente bloquea nuevos
envíos aunque haya saldo.

Se comprobaron montos inferiores a un micro-USD, categorías inválidas, TTL
faltante, precios incompletos, finalize repetido, timeout, disputa entre procesos
y reconstrucción aislada de los 40 recibos importados. Los veinte recibos
históricos de Luna se recalcularon exactamente. No se reescribió el ledger real:
40 recibos, costo exacto USD 0,040977775 y compromiso histórico redondeado
USD 0,040992, iguales a los anteriores.

## Pruebas y qué todavía requiere generación

Ejecutar en Docker, PHP normal y `php -n`:

- `tests/assistant-prototype.php`: regresiones de contrato, flags, transporte
  simulado, idempotencia, errores, concurrencia y ciencia simulada.
- `tests/assistant-corrections.php`: reproducción de las veinte salidas de Luna,
  selección de datos, casos temporales, pertinencia y contabilidad aislada.
- `tests/assistant-android-catalog.php`: integridad de la fuente oficial,
  recuperación selectiva, niveles, versiones y ausencia de permisos inventados.

Resultado: 63, 215 y 1627 comprobaciones, respectivamente, aprobadas tanto con
PHP normal como con `php -n`. En las veinte preguntas históricas, la preparación
del pedido recupera entre cero y tres fichas y ocupa entre 10 180 y 15 702 bytes,
dentro del límite de 32 768; estos pedidos **no se enviaron** a OpenAI.

`python3 tests/assistant-prototype-http.py` verifica acceso local/admin/CSRF,
404 en producción, no-store, preparación sin envío, escape y flags falsificados.
No escribe en la base compartida ni genera. El ledger se compara antes/después.
Lint PHP, parseo JSON y comprobación de hashes completan la validación estática.
Los resultados y huellas definitivos se registran en `validacion.json`.

Queda pendiente verificar con **otra consulta autorizada**, sin iniciarla aquí:
comprensión de los nuevos límites por Luna, uso de las fichas recuperadas,
respuesta libre sobre otras funciones y restricciones, campos v2 en Responses,
negativas/ambigüedad y costo/latencia del contexto nuevo. La validación determinista
no prueba que el modelo producirá una interpretación mejor ni que Android abra
un destino. Tampoco certifica política remota, dispositivos, relojes, totalidad
de la búsqueda solar o equivalencia Kotlin/PHP.

La [propuesta de fase representativa](../cambios-0.3.md#propuesta-de-fase-representativa-pendiente-de-revisión)
se documenta para revisión; no se adopta una convención ni se implementa un modo
de cálculo de día. No hay infraestructura nueva, modelos adicionales, Play
Integrity ni mejoras visuales. El acceso público y la generación siguen apagados.

## Archivos principales

`includes/assistant/knowledge.php` lee la fuente oficial y recupera fichas;
`contracts.php`/schema v2 delimitan intención y cantidades;
`presentation.php` explica estados y compone orientación;
`daily.php` valida/traduce intervalos ya calculados;
`editorial.php` clasifica pertinencia y origen;
`accounting.php`/`ledger.php` conservan gasto y reservas.
`instructions-v2.txt` permite revisar separadamente el cambio de instrucciones.
El controlador privado reutiliza esos componentes; no hay endpoints nuevos.
