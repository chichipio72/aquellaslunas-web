# Instrucciones y referencias temporales del piloto Android

La [corrección de salida y observación lunar del 06/12](salida-visibilidad-2026-12-06/README.md)
extiende este contrato con interpretación privada **4**. Define la pregunta
genérica sin fecha, estado actual, visibilidad y oportunidad; conserva el
historial administrable y el sobre móvil descritos aquí. Las descripciones de
v3 que siguen documentan la corrección anterior.

## Causa y corrección

La solicitud del Moto G52 ya incluía un instante UTC y la zona IANA del lugar configurado. La interpretación v2 ofrecía un instante para fase e iluminación y un día civil para salidas y puestas. Faltaba un parámetro que expresara un cruce anterior o posterior. La tarea `sun_moon.daily_events` recibía una fecha, y el motor y la plantilla Android devolvían los cruces correspondientes a ella. Así, una consulta a las 21 podía recibir como «próxima» la salida de las 03 de ese mismo día. Los recibos anteriores no almacenan el plan ni el texto, por lo que no se atribuye al modelo una salida JSON concreta de aquel turno.

La interpretación privada v3 distingue estos modos. El sobre HTTP Android sigue en la versión 1 y las tareas locales siguen en la versión 2.

| Intención | Selección y ejecución |
| --- | --- |
| Hoy, mañana, ayer o fecha determinada | `civil_day` con desplazamiento civil o `explicit` con fecha. Android calcula los cruces de ese día, incluso los anteriores al reloj de la consulta. |
| Próximo cruce | `next`. Primer cruce estrictamente posterior al instante recibido. |
| Último cruce | `previous`. Último cruce estrictamente anterior. |
| Tiempo restante | `time_until`. Selecciona el mismo cruce que `next` y resta instantes, con presentación en horas y minutos. |
| Estado en un instante | `reference` para el reloj de la consulta o `explicit` para un UTC indicado. Android calcula fase e iluminación. Otros estados requieren una operación registrada. |

En los modos de cruce relativo se exige una tarea, un cuerpo y un campo, con `date=null`, `instant=null` y `day_offset=0`. El modelo elige la intención. PHP valida el resultado estructurado y rechaza contradicciones claras, como elegir un día civil ante «próxima salida» sin fecha indicada. El selector consulta al propietario Aquellos Cielos con el observador original, recorre hasta ocho fechas civiles desde la local y compara instantes. Un día omitido se salta y un día de 23 o 25 horas conserva sus límites reales. Ante cobertura incompleta, desajuste del perfil, error remoto o vencimiento de la búsqueda, el texto distingue ausencia comprobada de falta de confirmación. El segundo exacto se evalúa antes del formato visible.

La versión Android instalada sólo puede devolver horarios de un día y no reenvía resultados locales al servidor. Los modos nuevos se resuelven en hosting y vuelven como texto del sobre actual con indicación del motor web. Hoy, mañana, una fecha explícita y fase instantánea mantienen su ejecución local. Los cambios de fecha en una réplica se interpretan junto a los hasta tres pares de texto de la misma ubicación. El servidor no conserva un historial ni reutiliza un resultado de otra consulta.

## Administración

En **Administración › Asistente astronómico** se muestra la versión activa y se puede leer cualquier entrada del historial con fecha y hora de Buenos Aires.

1. Editá el campo de instrucciones y elegí **Guardar borrador**. Se crea una versión con ID estable que todavía no se usa en el teléfono.
2. **Enviar consulta de prueba** interpreta una pregunta con esa versión y con el reloj de Buenos Aires. Usa la misma tarifa, reserva, contabilidad y vencimiento que el piloto. Reenviar el mismo formulario conserva el recibo sin repetir el cobro. Un plan Android se muestra como tareas para el teléfono.
3. **Activar versión guardada** aplica esa versión a los próximos turnos. **Recuperar como nueva versión activa** copia una versión anterior y conserva ambos IDs en el historial. El formulario verifica cuál era la versión activa al abrirlo.

La versión 1 toma literalmente [las instrucciones generales originales](../../includes/assistant/instructions-v2.txt). Si todavía no se guardaron cambios, esa versión es la configuración inicial. Después del primer guardado, el historial y la activación se publican juntos en un JSON privado bajo lock, mediante reemplazo atómico. El hosting usa el directorio privado del piloto, fuera de la web. Docker usa `storage/assistant-mobile-prompts/`. No coloques claves ni datos privados en el texto editable.

## Qué se envía al proveedor

- **Instrucciones generales.** Texto de la versión seleccionada. En la ruta móvil se le agregan reglas del código sobre alcance, datos no confiables, contenido permitido, semántica temporal y uso de turnos anteriores.
- **Datos de la solicitud.** Pregunta, reloj UTC, fecha/hora local, zona IANA, contexto acotado de réplica, modo de observación, fichas Android, operaciones, referencias editoriales y acciones registradas. Las coordenadas de la app quedan en el backend y el motor de cálculo.
- **Contrato ejecutable.** Esquema estricto de Responses y validaciones PHP de campos, acceso, catálogo, operaciones, selección de resultados y presupuesto. El texto editable no cambia permisos, proveedor, modelo, parámetros aprobados, presupuesto ni herramientas.

Cada reserva nueva persiste `prompt_version` junto al recibo. Los reintentos conservan la versión de la reserva original. Los recibos anteriores a este cambio no identifican una versión. La respuesta devuelve `diagnostics.prompt_version`. El APK actual acepta ese campo adicional, aunque su panel no lo muestra.

## Contrato para una futura ejecución local

Registrar una capacidad Android nueva y negociarla por versión de cliente, sin enviar esos parámetros al registro `android-debug.1`. Su entrada debe indicar el modo `next`, `previous` o `time_until`, el instante UTC original, la zona IANA del observador, el evento/cuerpo, la dirección y el límite de búsqueda. Debe devolver el cruce exacto UTC o un estado explícito de ausencia, cobertura incompleta o error, con cobertura y procedencia. La duración se calcula entre instantes. El motor Android tendrá prioridad al anunciar capacidad y perfil compatibles. Para futuras operaciones se mantiene separada la interpretación de la intención, la selección cronológica y la presentación.

El proveedor actual expone sólo el primer cruce solar diario en su lista parcial. Se acepta como próximo si ese primer cruce ya es posterior al reloj. Si falta evidencia para elegir el último o saltar a otro día, la respuesta informa que no pudo confirmarlo. Los cruces lunares usan intervalos validados del motor propietario y no se afirma equivalencia numérica con Android. Queda pendiente validar físicamente el comportamiento del modelo real después del despliegue sin generar una campaña facturable.

## Actualización y verificación

En la Mini PC, `scripts/experiments/assistant-mobile.py upgrade <commit>` usa el canal FTPS existente. Comprueba las versiones alojadas y detiene la transferencia si hay una modificación ajena en los archivos afectados. Pausa el acceso y la generación durante una actualización activa y repone los mismos indicadores al terminar, sin cambiar el vencimiento, el modelo ni el presupuesto. Conserva el ledger y la configuración de instrucciones. Verifica los archivos transferidos y el rechazo de acceso anónimo en el endpoint y el panel.

Las regresiones se ejecutan con `docker exec web-astro php /var/www/html/tests/assistant-prompts-temporal.php` y los tests del asistente ya existentes. Usan propietario y proveedor simulados y persistencia aislada. Las comprobaciones del hosting no requieren una consulta a OpenAI.
