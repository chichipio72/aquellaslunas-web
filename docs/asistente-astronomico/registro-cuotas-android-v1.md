# Registro, respuesta materializada y cuota — extensión privada v1

Contrato de coordinación del 06/12/2026. El sobre y el registro astronómico
`android-debug.3` se conservan; esta extensión no incorpora cálculos ni cambia
instrucciones. Los clientes anteriores pueden omitir todos los campos nuevos.
La implementación Android de esta extensión se realizará en su propio proyecto.

## Anuncio e instalación

El nuevo cliente genera una vez 16 bytes criptográficamente aleatorios, los
codifica como **32 hexadecimales minúsculos** y los conserva por instalación.
Envía `X-Assistant-Installation: <id>` junto al Bearer privado existente. Este ID
no autentica ni representa una persona. El servidor guarda sólo su SHA-256 con
separación de propósito; no usa IP, hardware, Firebase ni identidad de Comentarios.
Reinstalar o regenerar el ID limita la eficacia de la cuota hasta contar con
mecanismos como Play Integrity, que no se implementan en esta etapa.

En `client` de query se admiten **opcionalmente**:

```json
{
  "version_name": "1.1.2-assistant.4",
  "extensions": ["daily_quota.v1", "final_response.v1"]
}
```

El nombre de versión es un dato declarado, no atestación. No se cambia el código
27 ni se anuncia otro registro de cálculo. Estas extensiones requieren el ID de
instalación. No se manda la conversación completa: la memoria local y los tres
pares acotados de contexto conservan su función previa.

Un cliente sin extensiones mantiene su respuesta actual, sin cuota ni metadatos
nuevos obligatorios. En el experimento no tiene límite diario. El registro central
puede conservar su pregunta y el texto generado en servidor, pero no inventa el
texto que Android calcule si el cliente no lo comunica.

## Estado de cuota

`GET /astro/android/assistant-experiment/v1/quota.php`, Bearer e ID de instalación.
No llama a OpenAI. Se solicita al abrir el asistente y se puede repetir después de
una recuperación. El estado también acompaña query/outcome si se anunció
`daily_quota.v1`.

Respuesta ilimitada (el contador debe ocultarse):

```json
{
  "schema_version": 1,
  "quota": {
    "limited": false,
    "daily_limit": null,
    "used": null,
    "reserved": 0,
    "remaining": null,
    "resets_at": null,
    "period_zone": null,
    "state": "unlimited",
    "config_revision": 1
  },
  "availability": {
    "can_query": true,
    "reason": "available",
    "scope": null,
    "history_access": true
  }
}
```

Ejemplo finito **de contrato/prueba**, no configuración experimental activa:

```json
{
  "schema_version": 1,
  "quota": {
    "limited": true,
    "daily_limit": 5,
    "used": 2,
    "reserved": 0,
    "remaining": 3,
    "resets_at": "2026-12-07T00:00:00Z",
    "period_zone": "UTC",
    "state": "available",
    "config_revision": 2
  },
  "availability": {
    "can_query": true,
    "reason": "available",
    "scope": null,
    "history_access": true
  }
}
```

`used` son unidades consumidas; `reserved` son preguntas en procesamiento.
`remaining` descuenta ambas. Un reintento con el mismo request_id no suma otra
unidad. Una pregunta de seguimiento con otro ID sí es una pregunta nueva.
`used` y `resets_at` pueden ser nulos cuando no hay período acordado. No calcular
ni renovar la cuota en Android ni deducirla del historial local.

Al agotarse: `quota.state="exhausted"`, `remaining=0`,
`availability.can_query=false`, `reason="daily_quota_exhausted"`, `scope="quota"`.
Para presupuesto global: `scope="budget"`, `reason="global_budget_exhausted"`;
la cuota individual no se pone artificialmente en cero. Otros motivos pueden ser
`pilot_disabled`, `pilot_expired`, `generation_disabled`, `request_pending`,
`installation_required` o `service_unavailable`. El historial local sigue accesible.
Un error transitorio al obtener estado no debe borrar conversación ni contador.

La renovación futura debe acordarse expresamente. La migración y esta entrega
mantienen `daily_limit=null`; el ejemplo UTC no decide la política productiva.
Una activación finita exige configurar explícitamente su zona de renovación y
coordinar antes los clientes que no anuncian identificación/cuota. No activar
límites finitos sobre el piloto instalado durante esta tarea.

Decisión del usuario: **mantener la renovación pendiente y seguir ilimitado**.
El backend bloquea la activación finita tanto en administración como en el
repositorio, salvo una futura aprobación privada explícita de la renovación.
El valor preparado (inicialmente cinco) se puede editar sin activar un límite.
No anunciar en Android una hora de renovación mientras `resets_at` sea nulo.

Reglas operativas implementadas:

- Cada request_id nuevo válido reserva una plaza si hay cuota finita. Una
  respuesta, aclaración, rechazo temático, vacío válido o plan local aceptado
  consume una sola unidad; el plan no mantiene una reserva indefinida mientras
  se espera al teléfono. Un parcial útil también cuenta.
- Rechazos de acceso, contrato, identificación o cuota ocurren antes del cálculo
  y no consumen unidad. No se guardan preguntas rechazadas por cuota.
- Un fallo técnico del servidor libera la plaza, incluso si hubo costo en
  OpenAI. Los procesos abandonados liberan su reserva operativa después de
  120 segundos. Esa liberación no borra mensajes ni libera dinero incierto.
- Un rechazo previo al envío a OpenAI puede reintentarse con el mismo ID y
  contenido cuando no existe recibo económico. Una generación ya enviada o
  incierta nunca se repite automáticamente. El costo conservado en el ledger
  sigue siendo independiente del contador diario.
- Un outcome `failed` con error técnico local/deadline/datos/presentación
  devuelve como máximo una unidad. Revisiones posteriores y continuaciones no
  suman unidades. Una recuperación posterior no vuelve a cobrar esa unidad
  devuelta. `cancelled` no es un reintegro técnico. Estos reintegros dependen
  de lo declarado por el cliente; no son protección contra abuso.

## Registro después de query

Si se anunció `final_response.v1`, query añade:

```json
{
  "registration": {
    "schema_version": 1,
    "request_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
    "materialization_status": "pending",
    "can_report_final": true,
    "next_revision": 1
  }
}
```

Los demás campos originales de query permanecen iguales. `pending` indica que el
servidor no conoce aún el mensaje final del teléfono. No se sustituye por el texto
parcial de una tarea. Los estados terminales son `complete`, `partial`, `failed`.
Una respuesta que ya llegó completa desde hosting puede registrarse también como
lo que efectivamente se mostró; el origen de esa materialización sigue siendo
**informado por Android**, distinto del resultado calculado/verificado en servidor.

## Comunicación de la respuesta final

`POST /astro/android/assistant-experiment/v1/outcome.php`, Bearer, mismo ID de
instalación y `Content-Type: application/json`. Máximo 65536 bytes. No requiere
la pregunta, historial, coordenadas, tokens, prompts ni resultados numéricos.

```json
{
  "schema_version": 1,
  "request_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "report_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "revision": 1,
  "status": "complete",
  "final_text": "La Luna ya salió hoy a las 03:31 y sigue sobre el horizonte. Su próxima salida es mañana a las 04:07.",
  "presented_at": "2026-12-06T17:00:00Z",
  "references": {
    "article_ids": [],
    "feature_ids": ["sky.day.open"],
    "actions": [{"action_id": "sky.day.open", "action_version": 1, "parameters": {}}]
  },
  "executions": [{
    "task_id": "task1",
    "operation_id": "moon.observation",
    "operation_version": 1,
    "provider": "android",
    "status": "complete",
    "duration_ms": 145,
    "error_code": null,
    "limitations": []
  }],
  "duration_ms": 850,
  "error_code": null,
  "limitations": []
}
```

IDs de 32 hexadecimales. `report_id` se conserva al repetir ese envío. La primera
`revision` es 1; una nueva presentación posterior usa la siguiente revisión y
otro report_id. Se conserva el último texto en la consulta y el historial de
materializaciones, sin duplicar preguntas ni costos. Mismo ID y datos → mismo
acuse. Mismo ID con otro contenido o revisión fuera de secuencia → 409.

Máximo 32 revisiones por consulta. Texto: 12000 caracteres; artículos: dos;
funcionalidades: tres; acciones: diez. No informar antes de recibir query:
`materialization_not_ready` (409) indica que aún se está procesando.

`status` es complete/partial/failed. complete y partial exigen texto no vacío;
failed admite texto de error o nulo. `presented_at` es UTC o nulo y se registra
como fecha declarada; la recepción del servidor es la referencia administrativa.
`duration_ms` es entero de 0 a 180000 o nulo, declarado por Android.

Las referencias son las **efectivamente presentadas**, no todas las propuestas.
Artículos y fichas deben pertenecer a la selección original. Las acciones deben
coincidir con candidatos/directas originales o una apertura general que retire
parámetros opcionales; `settings.usage` sin parámetros se admite como alternativa
local si había una referencia de funcionalidad. No se admiten URLs ni etiquetas
arbitrarias. Android puede omitir un artículo retirado o un enlace no disponible.

`executions` informa cada tarea/proveedor usado, hasta cuatro pares únicos. Debe
coincidir con las operaciones/versiones originales. provider es android/hosting;
status es complete/partial/failed/unavailable/empty. Un cálculo de hosting sólo se
identifica como verificado si el servidor lo ejecutó originalmente o registró su
continuación; un resultado local se etiqueta siempre `android_reported`, sin
certificar su valor científico. La respuesta completa comunicada por Android no
se atribuye al modelo.

Errores cerrados: null, `local_calculation_failed`, `local_deadline_exceeded`,
`data_missing`, `presentation_failed`, `cancelled`. Limitaciones cerradas:
`partial_data`, `outside_coverage`, `data_missing`, `weather_unavailable`,
`article_unavailable`, `feature_unavailable`, `unverified_android`, `cancelled`.
No enviar stack traces ni excepciones libres. Una cancelación o vacío válido no
se debe transformar en fallo técnico para recuperar cuota.

Después de una continuación, conservar request_id, reportar las ejecuciones
locales y hosting pertinentes y enviar el texto fusionado final. outcome no
solicita cálculos ni reinterpretaciones, no cobra otra unidad y no modifica el
ledger económico. Si primero se mostró un parcial y después se completó, usar
otra revisión, sin otra pregunta.

Acuse (con quota/availability si fueron negociadas):

```json
{
  "schema_version": 1,
  "request_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "report_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "revision": 1,
  "materialization_status": "complete",
  "source": "android_reported",
  "duplicate": false
}
```

Estados HTTP: 200 para acuse/repetición válida, 404 para acceso o consulta ajenos,
409 para conflicto de ID/revisión/procedencia de continuación, 410 si el registro
fue eliminado de administración, 413 tamaño, 422 contrato inválido y 503 servicio
no preparado/disponible. No se debe reenviar automáticamente como otra query.

Ejemplo de conflicto:

```json
{"schema_version":1,"error":"outcome_revision_conflict"}
```

Ejemplo de error de cuota en query (sólo tras acordar y activar una cuota finita):

```json
{
  "schema_version": 1,
  "request_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "error": "daily_quota_exhausted",
  "quota": {
    "limited": true, "daily_limit": 5, "used": 5, "reserved": 0,
    "remaining": 0, "resets_at": "2026-12-07T00:00:00Z",
    "period_zone": "UTC", "state": "exhausted", "config_revision": 2
  },
  "availability": {
    "can_query": false, "reason": "daily_quota_exhausted",
    "scope": "quota", "history_access": true
  }
}
```

Query usa 429 para cuota agotada y 428 para identificación requerida por una
cuota finita; una extensión anunciada sin su cabecera de instalación es 422.
No cambiar el ID al reintentar un mismo envío. No derivar disponibilidad del
costo nulo de un resultado ni confundir `request_pending` global con cuota cero.

## Privacidad y coordinación

La conversación única, búsqueda local y eliminación local de Android son
independientes de este registro central de análisis. Borrar la conversación local
**no envía una orden de borrado central** en esta versión. No hay sincronización
ni descarga del historial analítico al teléfono. Retención definitiva y efecto de
un borrado local siguen pendientes; no se aplican borrados automáticos de mensajes.

El registro central guarda pregunta/texto, clasificación determinista, referencias,
operaciones/proveedores, versión, estado, tokens/costo y tiempos. No recibe el
Bearer ni ID de instalación en claro como contenido persistente, ni coordenadas
exactas o historial completo. El texto libre puede contener datos personales;
antes del acceso público deben actualizarse finalidad, destinatarios, retención,
acceso/supresión, transferencia al proveedor y consentimiento/información aplicable.

Se omiten patrones reconocibles de claves `sk-…` y `Bearer …` antes de guardar
textos. Es una defensa adicional, no un detector completo de datos personales.
No se agregan coordenadas del contexto a los textos analíticos. Una pregunta o
respuesta libre puede contener datos escritos expresamente por la persona; el
acceso sigue siendo privado mientras no se cierre la política de privacidad.

Archivos para transferir a Android: **este documento** y los ejemplos/esquemas
que acompañen su validación. No transferir PHP, SQL, credenciales ni datos del
registro. Mantener los catálogos funcionales bajo propiedad Android.
