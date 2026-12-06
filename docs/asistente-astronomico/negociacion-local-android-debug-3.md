# Negociación local y continuación privada — android-debug.3

6 de diciembre de 2026. Extensión del piloto privado; sobre 1, interpretación
privada 4 e instrucciones generales existentes. Revisión de capacidades del
backend: **`android-lunar.1`**. No se amplía el alcance astronómico.

## Estado de la entrega Android

Se incorpora sin editar el par propietario del catálogo **2026-12-06.1** y el
informe [integracion-niveles-observacion-lunar-android.md](integracion-niveles-observacion-lunar-android.md),
transferidos desde el trabajo Android identificado por el usuario como `817e639`
en `codex/asistente-astronomico-android-debug`. El catálogo sigue siendo la fuente
informativa única de 75 fichas y 36 acciones; PHP lo consume directamente y
transfiere los mismos bytes al almacenamiento protegido del hosting.

El APK **1.1.2-assistant.3 / 27 instalado anuncia todavía `.2`**. Su informe
verificó los adaptadores lunares con `.3` simulado y declara pendiente la llamada
de continuación. El usuario confirmó expresamente que Android completará ambos
puntos. **No se activan los cálculos nuevos para `.2`**, aunque el APK sea más
reciente. Tampoco se infiere capacidad desde User-Agent, nivel o versión mínima.
Esta entrega prepara el backend para un cliente que anuncie `.3` explícitamente;
no afirma haber cambiado ni probado físicamente esa negociación en el Moto G52.

## Registro y selección

Coincidencia exacta de producto `aquellas_lunas`, paquete
`com.aquellaslunas.app.debug`, código 27 y revisión registrada. Wear, Release,
otro código o registro desconocido siguen rechazándose. `version_name` es la
identificación informativa del artefacto: el sobre privado vigente no lo envía.
El registro no sustituye la autenticación temporal ni acredita atestación.

| Registro declarado | Referencias | Cálculo local | Hosting |
| --- | --- | --- | --- |
| `android-debug.1` | Seis acciones históricas, artículos por ID; sin `feature_refs`. | Fase v2 y cruces diarios v2 que ya se delegaban, incluidos días futuros. | Observación lunar, cruces relativos y cruces lunares de hoy/pasados que requieren tiempos verbales. |
| `android-debug.2` | `feature_refs`, hasta tres fichas y dos candidatos por ficha; acciones separadas. | Mismas capacidades científicas que `.1`. | Mismas operaciones que `.1`. |
| `android-debug.3` | Mismo contrato de referencias que `.2`. | `moon.observation` v1; `sun_moon.daily_events` v3 según tabla inferior; fase v2. | Cruces relativos solares sin capacidad nativa registrada y continuación autorizada de tareas fallidas. |

El chat administrativo conserva ejecución en hosting, incluso si se prueba un
cliente `.3`. El laboratorio local anterior conserva su contrato. No se cambian
modelo, tarifas aprobadas, presupuesto, vencimiento, prompt ni historial.

| Operación local `.3` | Modos y condiciones exactos |
| --- | --- |
| `moon.observation` v1 | `current_and_next`, `visibility_now`, `next_visibility`; única tarea, `date=null`, `instant=null`, campos en el orden definido por Android. |
| `sun_moon.daily_events` v3 | `next`, `previous`, `time_until`: un campo `moon.rise` o `moon.set`, fechas/instante nulos. No se ofrece ese perfil relativo para Sol. |
| `sun_moon.daily_events` v3 | `civil_day`, `explicit`: fecha local ya normalizada por PHP, `instant=null`, campos solicitados de Sol/Luna. Incluye indicación de cruces ya ocurridos. |
| `moon.phase_at` v2 | `reference` o `explicit`, UTC ya resuelto y campos `phase`/`illumination` solicitados. Conserva el contrato anterior; no tiene continuación en esta extensión. |

Las seis magnitudes de `current_and_next` son `horizon`, `last_rise`, `next_set`,
`next_rise`, `visibility`, `next_opportunity`. `visibility_now` usa `horizon`,
`visibility`, `next_opportunity`. `next_visibility` usa `visibility`,
`next_opportunity`. La referencia es el reloj/observador congelados de la pregunta,
no una fecha candidata del modelo ni la hora de ejecución.

El backend interpreta con el mismo esquema e instrucciones y decide proveedor
**después**, con código determinista. Una tarea local no se calcula también en
hosting. Los filtros de acceso sólo afectan navegación: el nivel, la revisión
de política y `client.actions` no limitan los temas ni los cálculos. Las fichas
se recuperan por pertinencia. Android decide destino efectivo, nivel mínimo y
alternativa a `settings.usage`, y vuelve a evaluar al mostrar y pulsar.

## Contrato exacto para anunciar `.3`

Android debe completar y verificar, antes de cambiar su constante de registro:

1. Enviar el sobre privado 1 y los campos actuales de `client`: `product`,
   `package`, `version_code`, `registry_revision`, `level`, `visibility`,
   `policy_revision`, `actions`. Declarar **`registry_revision:"android-debug.3"`**
   sólo cuando soporte todas las operaciones, versiones y presentación anteriores.
   Un código nuevo requiere otro acuerdo del registro. No agregar `version_name`
   u otras claves no admitidas al cuerpo vigente.
2. Validar cada tarea por ID/versión/modo/campos y aplicar una sola vez el contexto
   UTC/IANA y observador original. Comparar instantes antes de formatear. Mantener
   listas de cruces, igualdad en horizonte, límites de ocho fechas y siete días de
   visibilidad de los servicios existentes. No confundir salida, horizonte y
   condiciones de observación. Un nuevo turno, como «¿y mañana?», genera su propio
   ID y contexto; no reinterpreta un plan anterior al abrir otra pantalla.
3. Consumir `feature_refs` como en `.2`, sin tratar ausencia de una acción como
   prueba de ocultación. Conservar resultados al volver desde Nivel de uso.
4. Implementar el bloque `plan` y el recurso de continuación descritos debajo.
   Si recibe `fallback_allowed:false`, no ofrecer recuperación remota. Conservar
   el plan y el contexto para las tareas elegibles y los éxitos locales separados.
5. Verificar con interpretaciones simuladas la respuesta local, el fallo local y
   el parche del hosting, incluido reintento idempotente, expiración, cancelación,
   cambio de lugar y retorno de Ajustes. Confirmar primero el backend desplegado
   con `X-Assistant-Capabilities: android-lunar.1`. Ese encabezado identifica código;
   no autentica ni activa el cliente automáticamente.

## Plan recuperable

Sólo `.3` recibe metadatos nuevos cuando hay una tarea local con proveedor
alternativo registrado. Se conservan `status:"plan"`, `tasks`, `actions`,
`articles`, `feature_refs` y diagnósticos del sobre actual. El campo `text` puede
ser nulo mientras Android compone mediante sus formateadores de operación. No se
introducen expresiones, HTML ni plantillas de ejecución remota.

Cada tarea elegible tiene `fallback_allowed:true`. Son elegibles observación v1
y cruces diarios v3, ambos cálculo local puro. Fase v2 y tareas A/B/C quedan
fuera. El servidor añade:

```json
{
  "plan": {
    "plan_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
    "revision": 1,
    "context_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
    "expires_at": "2026-12-06T14:10:00Z",
    "continuation_token": "TOKEN_OPACO_DE_EJEMPLO"
  }
}
```

IDs de 32 caracteres hexadecimales minúsculos; token real de 64. El plazo es el
mínimo entre diez minutos desde la emisión real y el vencimiento existente del
piloto. No depende de la fecha astronómica consultada. No se extiende en reintentos.
Un reenvío de query con el mismo ID/cuerpo devuelve el plan guardado sin OpenAI.
Otro cuerpo con el mismo ID produce 409. Si el proceso cayó después de interpretar
pero antes de guardar el plan, se conserva el recibo y no se repite la generación;
ese caso sigue sin recuperación de la interpretación perdida.

## Continuación técnica

`POST /astro/android/assistant-experiment/v1/continue.php`, con el mismo Bearer
privado y `Content-Type: application/json`. Cuerpo máximo 8192 bytes. Los siguientes
campos son exactos; no se admite pregunta, historial, contexto, cliente, argumentos
sustituidos ni resultados locales como autoridad:

```json
{
  "schema_version": 1,
  "request_id": "cccccccccccccccccccccccccccccccc",
  "continuation_id": "dddddddddddddddddddddddddddddddd",
  "plan_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "plan_revision": 1,
  "context_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "continuation_token": "TOKEN_OPACO_DE_EJEMPLO",
  "failed_tasks": [{"task_id": "task1", "reason": "calculation_failed"}]
}
```

Los IDs de consulta y continuación usan los 32 hexadecimales del piloto, no el
UUID con guiones propuesto para el protocolo público futuro. Se admiten de una a
dos tareas únicas, sólo de ese plan y autorizadas para continuación. Motivos:
`calculation_failed`, `deadline_exceeded`, `data_missing`, `data_became_stale`,
`unsupported_runtime`. No se admite `attempted_sources` en este sobre privado.
Cancelación, parámetros inválidos, vacío válido, fuera de cobertura o un resultado
parcial útil no disparan continuación. La unidad de recuperación es la tarea
completa; no se reenvían campos exitosos como otra tarea fallida.

El servidor recupera los argumentos y observador inmutables. Calcula sólo las
fallidas con el proveedor existente, sin llamar a OpenAI, reservar tokens o
consumir presupuesto de generación. El perfil AC es semánticamente compatible y
conserva su modelo/procedencia; **no se certifica identidad numérica Kotlin/PHP**.
Los parciales y errores del hosting mantienen su estado. La primera selección
futura siempre es estrictamente posterior al instante original.

La respuesta es un parche, sin texto terminal ni nuevas listas de ejecución:

```json
{
  "schema_version": 1,
  "message_type": "task_replacements",
  "request_id": "cccccccccccccccccccccccccccccccc",
  "continuation_id": "dddddddddddddddddddddddddddddddd",
  "plan_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "plan_revision": 1,
  "context_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "replacements": [{
    "task_id": "task1",
    "operation_id": "moon.observation",
    "operation_version": 1,
    "result": {"status": "partial", "provider": "hosting", "text": "Texto determinista de la tarea."}
  }]
}
```

`result` incluye los datos y metadatos del adaptador registrado, además de su texto
determinista; el ejemplo está abreviado. Android valida identidad, versión y
estado y **reemplaza sólo esa tarea**. Conserva éxitos locales, referencias,
artículos y contexto, y compone sin ejecutar otra vez las tareas. Para mostrar
un resultado del hosting usa su texto validado, sin atribuirlo al modelo.

La misma continuación recupera su parche sin calcular otra vez. Un ID de
continuación con otro cuerpo produce 409. Incluso con otro ID, una tarea admite
un solo intento de hosting; el resultado o fallo se reutiliza. Mientras está en
curso, responde 202 `status:"pending"`, `Retry-After:2`. El reintento técnico
conserva ID y cuerpo; nunca se transforma en otro query. Una caída después de
marcar despacho deja pendiente hasta el vencimiento, sin repetir automáticamente
un cálculo de estado incierto. No se mantiene el lock de archivo durante la red.

Errores: 404 para acceso/contexto/token no válidos, 410 para plan vencido,
409 para conflicto idempotente, 422 para cuerpo/tarea/motivo inválidos, 413 por
tamaño y 503 por fallo de persistencia. Se conservan no-store/nosniff/noindex.
La autorización y el vencimiento del piloto se aplican también aquí. Una pausa
sólo de generación no consume presupuesto ni impide completar un plan mientras
el acceso siga autorizado.

```mermaid
sequenceDiagram
    participant A as Android .3
    participant P as PHP privado
    participant M as OpenAI
    participant H as Motor del hosting
    A->>P: query + contexto congelado
    P->>M: una interpretación
    M-->>P: intención estructurada
    P-->>A: tareas locales + plan recuperable
    A->>A: cálculo y presentación nativos
    opt fallo recuperable de una tarea
        A->>P: continue + identidad del plan + task_id
        P->>H: sólo la tarea fallida con contexto original
        H-->>P: resultado y procedencia
        P-->>A: task_replacements
        A->>A: conservar éxitos y fusionar reemplazo
    end
```

## Persistencia y operación

Se reutiliza el patrón de archivos privados, locks y reemplazo atómico. Hosting:
`/home/aquellaslunascom/config/assistant-mobile-continuations`; local: `storage/assistant-mobile-continuations`.
Directorios 0700 y archivos 0600. No se guarda pregunta, historial ni clave OpenAI.
Sólo contexto de ejecución necesario, argumentos, respuesta calculada, metadatos
y semilla privada para reproducir el token. No se escriben tokens literales en
logs ni en el ledger. El Bearer no se almacena; la vinculación usa su digest.

Al vencer, el contexto preciso y la semilla se eliminan del registro cuando pasa
la limpieza oportunista de query, continue o `assistant-mobile.py status` (hasta
64 contextos por pasada). Queda una marca mínima `.expired`, sin coordenadas,
respuesta ni semilla. Expirar impide su uso inmediatamente, aunque no haya una
petición que haga la limpieza física. Al cerrar el piloto, ejecutar status hasta
completar la limpieza; no hay daemon ni infraestructura nueva. La transferencia
no incluye estos archivos y evita actualizar con continuaciones en curso.

## Validación y límites de esta entrega

`tests/assistant-mobile-capabilities.php` comprueba selección por registro,
prioridad local sin cálculo duplicado, hosting legado y administrativo, fase y
cruces compatibles, niveles, réplica temporal, plan/continuación, replay,
expiración, tokens alterados, argumentos inyectados y concurrencia entre procesos.
Usa Responses simulado, ledger aislado y servicios astronómicos simulados.
Las regresiones lunares y de referencias siguen vigentes. No se cambian criterios
astronómicos ni se hacen llamadas facturables a OpenAI.

La comprobación alojada usa interpretaciones fijas, no otra campaña.
El commit **`cbba62e`** se transfirió por el procedimiento privado dirigido
(20 rutas revisadas, respaldo, pausa y restauración de los mismos indicadores).
A las **16:44:22 UTC del 06/12/2026** se verificaron los hashes de las 27 rutas
del conjunto completo y la revisión activa `android-lunar.1`.

La ejecución real de PHP confirmó `.1/.2 → answer` con servicios del hosting y
`.3 → plan` sin invocar esos servicios. Se ejecutó una continuación con el motor
real: conservó referencia y cronología, recuperó el mismo parche al repetir el ID
y reutilizó el resultado con otro ID. Se verificaron también cruces relativos v3,
el rechazo del plan antiguo ante la pregunta genérica y la ejecución administrativa
en hosting. **No se ejecutó Kotlin ni se atribuye esta prueba a un APK `.3`.**

Ambos endpoints anónimos conservaron 404 y administración siguió exigiendo login.
El archivo de configuración móvil, el prompt y su historial y el ledger conservan
exactamente sus bytes. El presupuesto sigue en USD 5, el modelo es `gpt-6-luna` y
el vencimiento es **12/12/2026 a las 23:08:38 UTC**. El ledger mantiene 18 recibos
del piloto y el consumo inicial de la campaña cerrada: USD 0,049026335 estimados.
Los ejecutores temporales y el contexto privado de la verificación se eliminaron.
**Cero llamadas nuevas a OpenAI y costo adicional USD 0.**

Evidencias: [validación local](integracion-local-2026-12-06/validacion-local.json)
y [verificación del hosting](integracion-local-2026-12-06/verificacion-hosting.json).
Las ocho suites pasaron con PHP normal y `php -n`, incluidas 161 comprobaciones
nuevas, junto con 21 lint PHP y las pruebas HTTP privadas.

Queda pendiente la implementación Android de
negociación y continuación y su verificación física con `.3`; el teléfono actual
continúa en `.2` y usando hosting donde corresponde. El formato de reemplazos es
el contrato que deberá incorporar ese cambio Android, no una capacidad que se
atribuya al APK ya instalado.
