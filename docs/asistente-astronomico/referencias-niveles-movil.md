# Referencias móviles y niveles de uso

La [extensión `.3`](negociacion-local-android-debug-3.md) conserva estas referencias
y habilita operaciones locales sólo al anunciar ese registro explícito. El
catálogo propietario transferido vigente es 2026-12-06.1; los párrafos sobre
2026-12-05.2 describen la incorporación anterior.

## Contrato

La pregunta y las operaciones astronómicas son independientes del nivel. El cliente confirma el nivel en Android. El catálogo del hosting administra reglas de pantallas y controles, y Android aplica la revisión que pudo validar. El asistente web no mantiene una política paralela ni usa `minimum_level` o `default_hidden` del catálogo para diagnosticar acceso. Tampoco lo deduce de una acción que el cliente haya omitido.

PHP usa las fichas del catálogo Android **2026-12-05.2** para recuperar conocimiento por pertinencia. El Markdown, JSON y [registro de navegación](navegacion-interna-debug.md) se copiaron del commit Android `ba35996`, sin editar sus contenidos. El archivo transferido distingue la auditoría de base del registro nativo Debug 27. La clave `feature_id` identifica una ficha. Una acción contiene `action_id`, `action_version` y `parameters` tipados. Aunque algunos IDs coincidan, cumplen funciones distintas.

Al proveedor llegan fichas descriptivas y notas técnicas sin mínimos, flags de acceso, revisión de política ni acción efectivamente disponible en el teléfono. El texto general guardado y su historial se conservan. Al ensamblar la solicitud se retira la frase anterior que indicaba respetar mínimos de fábrica y se agrega una regla obligatoria para separar temas, cálculos y recomendaciones de acceso. PHP forma la ayuda de uso con pasos documentados y filtra afirmaciones explícitas de acceso en prosa general. La política efectiva y el nivel requerido nunca se publican como afirmación estructurada del modelo.

### Versiones de transporte

| Registro | Solicitud | Respuesta |
| --- | --- | --- |
| `android-debug.1` | Paquete Debug, compilación 27, sobre 1 y las seis acciones anteriores. | Sobre 1 sin `feature_refs`. `actions` conserva la intersección histórica. Es el registro del Moto G52 instalado. |
| `android-debug.2` | Mismo paquete, código 27 y sobre 1. Una futura compilación anuncia el registro nuevo de forma explícita una vez que sepa interpretarlo. Se acepta el subconjunto anunciado de las 36 acciones del registro transferido. | Sobre 1 con `feature_refs` en respuestas ordinarias. `actions` sigue para acciones concretas separadas y no duplica los candidatos de una referencia. Las tareas locales, los artículos y los errores mantienen su representación. |

`client.level` y `client.policy_revision` se conservan para compatibilidad, incluida revisión 0. No se transmite la política completa ni se elige un nivel a partir de otra revisión del hosting. El campo `client.actions` enumera acciones candidatas a emisión directa. Ausencia de un ID no significa ocultación global ni indica un nivel mínimo. Una APK que anuncie .2 contra un servidor anterior será rechazada. Publicar primero el backend compatible y cambiar Android después de verificarlo. Una compilación con otro código deberá negociarse expresamente.

Una referencia contiene `feature_id`, `label` obtenido del catálogo y `candidates`, cero a dos destinos concretos. El backend genera hasta tres referencias. Puede incluir un candidato a una acción aprobada para el registro aunque falte en `client.actions`. Usa sólo parámetros que conoce: apertura general, secciones fijas de Mapa/Ajustes o fecha validada de un cálculo o cruce. Omite ejemplos con marcadores, UUID o IDs que no puede verificar. Una referencia sin candidato es información útil y no ofrece un enlace. Los artículos siguen viajando por `articles`.

Fragmento de ejemplo para una consulta de ayuda con Fotografía. El resultado es igual con una política 0, anterior o vigente.

```json
{
  "schema_version": 1,
  "status": "answer",
  "actions": [],
  "feature_refs": [
    {
      "feature_id": "photography.open",
      "label": "Fotografía",
      "candidates": [
        {"action_id": "photography.open", "action_version": 1, "parameters": {}}
      ]
    }
  ]
}
```

Ejemplo contextual y definición de la acción local de alternativa.

```json
{
  "feature_id": "sky.day.open",
  "label": "El cielo hoy",
  "candidates": [
    {"action_id": "sky.day.open", "action_version": 1, "parameters": {"date": "2026-12-07"}}
  ]
}
```

```json
{"action_id": "settings.usage", "action_version": 1, "parameters": {}}
```

## Adaptación Android pendiente

1. Conservar el registro .1 hasta verificar el backend. Incorporar el parseo optativo de `feature_refs` y después anunciar .2. Limitar cantidad de fichas y candidatos y validar IDs, versiones y parámetros con el registro local. Mantener el cálculo desacoplado de las acciones, también si una referencia falla o no puede abrirse.
2. Para cada candidato, usar el mismo evaluador que hoy protege el destino. Aplicar la política validada local, su nivel confirmado, el contexto de la consulta y los requisitos independientes de versión, datos, recursos, visibilidad y permisos. Asociar cada ficha y variante a las claves de política que realmente controlan el acceso, incluidos los controles de una subsección. Una pantalla base permitida no acredita sus parámetros. `sky.day.open` con `date` exige también `day.date`. Con un instante exige el Recorrido. Si sólo hay un acceso general permitido, identificarlo como tal en vez de prometer un control específico.
3. Con la misma revisión y los mismos requisitos ajenos al nivel, probar Básico, Fotografía y Completo para obtener el mínimo que permite esa acción. Si el nivel actual alcanza, mostrar el enlace directo. Si el cambio por sí solo la habilita, mostrar el nivel calculado en Android y ofrecer `settings.usage` v1. La página sólo despliega la tarjeta y **Guardar** sigue siendo manual. Si está oculta a los tres niveles, falta en el APK o hay una barrera de contexto, permiso o recurso, conservar el texto sin sugerir subir de nivel. Una referencia sin candidatos conserva su etiqueta.
4. Reevaluar la disponibilidad al renderizar y al pulsar, también ante nivel o revisión nuevos, sin alterar una visita abierta. Distinguir acciones directas, referencias evaluadas en el cliente y artículos al componer los enlaces. Conservar el resultado científico y la conversación al volver de Ajustes.

## Validación y alcance

La regresión Docker `tests/assistant-mobile-levels.php` comprueba igualdad de contexto del proveedor, planes y resultados de prueba en los tres niveles con revisiones distintas, pertinencia de Fotografía y Mapa, referencias aunque `actions` esté vacío, fecha contextual, ayuda sin afirmaciones de acceso y compatibilidad del registro legado. La ocultación total y los problemas de recursos dejan la recomendación condicionada a la comprobación local. La explicación final, el enlace alternativo y su interacción deben verificarse cuando Android implemente la negociación.

El procedimiento dirigido del piloto permite incluir el mismo catálogo en su ruta protegida cuando se autorice un despliegue. Esta entrega conserva Android, el almacenamiento de política, los motores, el modelo, las operaciones, el presupuesto y el vencimiento. No se enviaron consultas facturables ni se desplegó el piloto.
