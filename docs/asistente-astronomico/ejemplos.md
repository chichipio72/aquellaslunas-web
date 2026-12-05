# Ejemplos JSON del protocolo 1

La [revisión 0.3](cambios-0.3.md) y el [catálogo funcional propiedad de Android](catalogo-funcional-android.md)
complementan este anexo; no habilitan registros ni operaciones nuevas.

Parte del [contrato 0.3.0](README.md). Son **fixtures sintéticas**: horas, fases,
compilación 1000, revisiones, perfiles y artículo 900001 no acreditan cálculos,
publicaciones ni una APK real. Los tokens son marcadores sin valor. No se pueden
enviar a un servicio existente. Las rutas propuestas todavía no existen.

En tareas, el observador O y la zona se toman del `context` inmutable del sobre,
vinculado por `context_id`; no es necesario duplicarlos dentro de `arguments`.
Un argumento explícito incompatible con ese contexto se rechaza. Las tareas
sólo pueden leer resultados de dependencias declaradas, con campos registrados.
Ninguna cadena es una expresión evaluable.

Estos ejemplos ilustran el transporte móvil propuesto, todavía sin implementar.
No son el JSON del intérprete privado v2. Para selección de cantidades y motivos
actuales ver [0.3](cambios-0.3.md) y el [schema v2](schemas/prototype-intent-v2.json);
su integración en los DTO móviles está pendiente.

## 1. Solicitud independiente

`POST query`. Headers privados de autenticación e Integrity se omiten. Para
este ejemplo el registro ficticio sólo habilita fase local y la plantilla de
cruces puede recibir datos de hosting; la falta de capacidad diaria **no se
deduce de la APK auditada**, se simula para mostrar una respuesta mixta.

```json
{
  "schema_version": 1,
  "request_id": "a0718615-4b74-4f37-95d7-056f88c27d01",
  "client": {
    "product": "aquellas_lunas_mobile",
    "app_module": ":app",
    "package": "com.aquellaslunas.app",
    "version_code": 1000,
    "version_name": "fixture",
    "channel": "release",
    "registry_revision": "fixture.android.v1"
  },
  "locale": "es-AR",
  "question": "¿Qué fase tiene la Luna ahora y a qué hora sale hoy?",
  "context": {
    "reference_instant": "2026-12-01T15:00:00Z",
    "clock_mode": "real",
    "observer": {
      "latitude": -34.6037,
      "longitude": -58.3816,
      "elevation_meters": 25,
      "timezone": "America/Argentina/Buenos_Aires"
    }
  },
  "capabilities": {
    "operations": [
      {
        "id": "moon.phase_at",
        "version": 1
      }
    ],
    "templates": [
      {
        "id": "moon_phase",
        "version": 1
      },
      {
        "id": "daily_crossings",
        "version": 1
      }
    ],
    "actions": [
      {
        "id": "sky.day.open",
        "version": 1
      }
    ],
    "data_state": {}
  }
}
```

## 2. Plan mixto con datos hosting y tarea Android

`status:plan` significa que todavía no hay texto final completo. Una variante
de plantilla como `moon_rise_today` sólo puede usar los campos y condiciones
registrados; el modelo no escribió esa variante como código. La política
`android_preferred` exige perfil aprobado en una implementación futura.

```json
{
  "schema_version": 1,
  "request_id": "a0718615-4b74-4f37-95d7-056f88c27d01",
  "context_id": "ctx_fixture_01",
  "status": "plan",
  "availability": {
    "state": "enabled",
    "revision": 4
  },
  "context": {
    "reference_instant": "2026-12-01T15:00:00Z",
    "clock_mode": "real",
    "observer": {
      "latitude": -34.6037,
      "longitude": -58.3816,
      "elevation_meters": 25,
      "timezone": "America/Argentina/Buenos_Aires"
    }
  },
  "plan": {
    "plan_id": "plan_fixture_01",
    "revision": 1,
    "expires_at": "2026-12-01T15:10:00Z",
    "selection_revision": "fixture.selection.v1",
    "continuation_token": "TOKEN_DE_EJEMPLO_NO_VALIDO"
  },
  "results": [
    {
      "task_id": "daily1",
      "operation_id": "sun_moon.daily_events",
      "operation_version": 1,
      "executor": "hosting",
      "source": "ac_engine",
      "selection_policy": "hosting_when_android_unsupported",
      "compatibility_profile": "daily_upper_limb_v1",
      "status": "complete",
      "requested_coverage": {
        "start": "2026-12-01T03:00:00Z",
        "end": "2026-12-02T03:00:00Z"
      },
      "effective_coverage": {
        "start": "2026-12-01T03:00:00Z",
        "end": "2026-12-02T03:00:00Z"
      },
      "provenance": {
        "model": "fixture.daily-model",
        "revision": "fixture.ac.v1",
        "refraction": "standard_upper_limb",
        "attempted_sources": [
          "ac_engine"
        ]
      },
      "data": {
        "date": "2026-12-01",
        "day_start_utc": "2026-12-01T03:00:00Z",
        "day_end_utc": "2026-12-02T03:00:00Z",
        "initial_state": {
          "moon": "below"
        },
        "events": [
          {
            "body": "moon",
            "kind": "rise",
            "instant_utc": "2026-12-01T22:00:00Z"
          }
        ]
      }
    }
  ],
  "local_tasks": [
    {
      "task_id": "phase1",
      "operation_id": "moon.phase_at",
      "operation_version": 1,
      "arguments": {
        "instant": "2026-12-01T15:00:00Z"
      },
      "selection_policy": "android_preferred",
      "compatibility_profile": "phase_basic_v1",
      "fallback_allowed": true,
      "depends_on": []
    }
  ],
  "answer": {
    "text": null,
    "conceptual_text": null,
    "blocks": [
      {
        "template_id": "moon_phase",
        "template_version": 1,
        "variant": "phase_basic",
        "bindings": {
          "phase": {
            "task_id": "phase1",
            "field": "data",
            "data_type": "moon_phase_basic_v1"
          }
        }
      },
      {
        "template_id": "daily_crossings",
        "template_version": 1,
        "variant": "moon_rise_today",
        "bindings": {
          "day": {
            "task_id": "daily1",
            "field": "data",
            "data_type": "sun_moon_daily_events_v1"
          }
        }
      }
    ]
  },
  "actions": [
    {
      "action_id": "sky.day.open",
      "action_version": 1,
      "context_id": "ctx_fixture_01",
      "parameters": {
        "date": "2026-12-01"
      }
    }
  ],
  "articles": []
}
```

Si Android calcula `phase1`, compone ambos bloques y puede enviar `outcome`.
Si falla, conserva `daily1` y usa exclusivamente la continuación siguiente.

## 3. Continuación técnica y respuesta

`continuation_id` tiene la misma disciplina idempotente que `request_id` en el
recurso continue; el ID de consulta original permanece. No se envían otra
pregunta ni argumentos científicos nuevos.

```json
{
  "schema_version": 1,
  "request_id": "a0718615-4b74-4f37-95d7-056f88c27d01",
  "continuation_id": "2515a489-1037-40d1-9442-a2d437ec5d52",
  "context_id": "ctx_fixture_01",
  "plan_id": "plan_fixture_01",
  "continuation_token": "TOKEN_DE_EJEMPLO_NO_VALIDO",
  "failed_tasks": [
    {
      "task_id": "phase1",
      "reason": "calculation_failed",
      "attempted_sources": [
        "android_native"
      ]
    }
  ]
}
```

La continuación es un parche: repite identidad y revisión de contexto/plan y
devuelve sólo los reemplazos. No cambia la fuente del texto final de un plan
local/mixto: Android conserva sus éxitos, acciones, artículos y plantillas y
materializa el texto. No recibe otra lista de instrucciones pendientes ni
arrays vacíos que borren elementos existentes. El laboratorio privado no
implementa este endpoint ni acredita la compatibilidad de los perfiles ficticios.

```json
{
  "schema_version": 1,
  "message_type": "task_replacements",
  "request_id": "a0718615-4b74-4f37-95d7-056f88c27d01",
  "continuation_id": "2515a489-1037-40d1-9442-a2d437ec5d52",
  "context_id": "ctx_fixture_01",
  "plan_id": "plan_fixture_01",
  "plan_revision": 1,
  "replacements": [
    {
      "task_id": "phase1",
      "operation_id": "moon.phase_at",
      "operation_version": 1,
      "executor": "hosting",
      "source": "ac_engine",
      "selection_policy": "continue_failed_android_once",
      "compatibility_profile": "phase_basic_v1",
      "status": "complete",
      "requested_coverage": {
        "instant": "2026-12-01T15:00:00Z"
      },
      "effective_coverage": {
        "instant": "2026-12-01T15:00:00Z"
      },
      "provenance": {
        "model": "fixture.phase-model",
        "revision": "fixture.ac.v1",
        "attempted_sources": [
          "android_native",
          "ac_engine"
        ]
      },
      "data": {
        "cycle_degrees": 60,
        "illumination_fraction": 0.25,
        "sector": "waxing_crescent",
        "waxing": true
      }
    }
  ]
}
```

La plantilla de fixture produce, tras fusionar: «La Luna está creciente, con
un 25 % iluminado. Hoy sale a las 19:00». **No es una efeméride real**. Si no
hubiera cruce, otra variante diría que no sale durante ese día civil; nunca
usaría `null` como medianoche. Esa variante necesita `initial_state` para
distinguir que ya estaba arriba o no cruza el umbral ese día.

## 4. Aclaración sin historial

«¿Cuándo es el próximo eclipse?» admite aclarar local/global si la intención
no queda resuelta. El servidor guarda la pregunta original por el TTL, no en
el historial de una cuenta. En esta fixture las opciones rellenan un slot
conocido y no necesitan otra llamada a OpenAI.

```json
{
  "schema_version": 1,
  "request_id": "4bb04859-b5bb-43cd-b925-b84eb56c313b",
  "context_id": "ctx_fixture_02",
  "status": "clarification",
  "availability": {
    "state": "enabled",
    "revision": 4
  },
  "clarification": {
    "clarification_id": "clar_fixture_01",
    "token": "TOKEN_DE_ACLARACION_NO_VALIDO",
    "expires_at": "2026-12-01T15:10:00Z",
    "question": "¿Buscás uno visible desde tu ubicación o el próximo en cualquier lugar?",
    "required_slots": [
      "visibility_scope"
    ],
    "options": [
      {
        "id": "local",
        "label": "Visible desde mi ubicación"
      },
      {
        "id": "global",
        "label": "En cualquier lugar"
      }
    ]
  },
  "results": [],
  "local_tasks": [],
  "actions": [],
  "articles": []
}
```

La réplica `POST query` lleva un request_id **nuevo** para no cambiar el cuerpo
de una operación idempotente. Token vincula la raíz/contexto previos; no
permite alterar ubicación ni sumar otra pregunta.

```json
{
  "schema_version": 1,
  "request_id": "eb9df066-a9bf-42cc-9f22-afbf54837552",
  "clarification": {
    "token": "TOKEN_DE_ACLARACION_NO_VALIDO",
    "clarification_id": "clar_fixture_01",
    "option_id": "local"
  }
}
```

Ésta es la variante reducida de solicitud de aclaración: identidad de app ya
autenticada y raíz/contexto guardados. No exige repetir `question`, `client`,
`capabilities` o `context`. Si cambiaron, se abandona el token y se envía nueva
consulta independiente con contexto nuevo.

## 5. Explicación conceptual y artículo

El ID, slug, título y canonical siguientes pertenecen sólo al catálogo ficticio
de la prueba. En producción se copian del snapshot AL validado.

```json
{
  "schema_version": 1,
  "request_id": "47f3ca81-b161-4eb6-8c5b-155770ca6af9",
  "context_id": "ctx_fixture_03",
  "status": "answer",
  "availability": {
    "state": "enabled",
    "revision": 4
  },
  "results": [],
  "local_tasks": [],
  "answer": {
    "text": "Las fases cambian porque vemos distintas porciones de la mitad de la Luna iluminada por el Sol.",
    "blocks": []
  },
  "actions": [],
  "articles": [
    {
      "article_id": 900001,
      "slug": "articulo-fixture-fases",
      "catalog_revision": "fixture.editorial.v1",
      "title": "Artículo de prueba sobre fases",
      "canonical_url": "https://aquellaslunas.com.ar/astro/contenido.php?slug=articulo-fixture-fases"
    }
  ]
}
```

## 6. Cobertura parcial y vacío válido

Fragmentos de `results[]`, no sobres completos. El primer ejemplo solicita
1999/2000 dentro del dominio, pero sólo tiene la parte del catálogo local
desde 2000, sin intentar hosting. `partial` tiene cobertura
efectiva menor; `complete` vacío certifica búsqueda válida sin coincidencias.
El primer resultado nunca autoriza decir «no hay más eventos».

```json
[
  {
    "task_id": "events1",
    "operation_id": "events.published",
    "operation_version": 1,
    "executor": "android",
    "source": "android_sqlite",
    "status": "partial",
    "reason_code": "catalog_coverage_incomplete",
    "selection_policy": "published_strict_local",
    "compatibility_profile": "published_fixture_v1",
    "requested_coverage": {
      "start": "1999-12-31T00:00:00Z",
      "end": "2000-01-02T00:00:00Z"
    },
    "effective_coverage": {
      "start": "2000-01-01T00:00:00Z",
      "end": "2000-01-02T00:00:00Z"
    },
    "provenance": {
      "model": "fixture.published",
      "revision": "fixture.catalog.v1",
      "attempted_sources": [
        "android_sqlite"
      ]
    },
    "data": {
      "items": [],
      "missing_segments": [
        {
          "start": "1999-12-31T00:00:00Z",
          "end": "2000-01-01T00:00:00Z"
        }
      ]
    }
  },
  {
    "task_id": "events2",
    "operation_id": "events.published",
    "operation_version": 1,
    "executor": "android",
    "source": "android_sqlite",
    "status": "complete",
    "selection_policy": "published_strict_local",
    "compatibility_profile": "published_fixture_v1",
    "requested_coverage": {
      "start": "2026-12-01T00:00:00Z",
      "end": "2026-12-02T00:00:00Z"
    },
    "effective_coverage": {
      "start": "2026-12-01T00:00:00Z",
      "end": "2026-12-02T00:00:00Z"
    },
    "provenance": {
      "model": "fixture.published",
      "revision": "fixture.sqlite.v1",
      "attempted_sources": [
        "android_sqlite"
      ]
    },
    "data": {
      "items": []
    }
  }
]
```

## 7. Pausa presupuestaria y recuperación

`GET availability`. `budget_epoch` es opaca, no saldo. Al vencer autorización
o quedar pausado, Android oculta el acceso; el hosting impide cualquier nuevo
gasto aunque el teléfono conserve una respuesta anterior.

```json
{
  "schema_version": 1,
  "availability": {
    "state": "budget_paused",
    "enabled": false,
    "revision": 5,
    "budget_epoch": "budget_fixture_01",
    "compatibility": {
      "min_version_code": 1000,
      "registry_revision": "fixture.android.v1"
    },
    "valid_until": "2026-12-01T15:05:00Z",
    "retry_after_seconds": 300
  }
}
```

`POST query` en pausa: HTTP 503, sin enviar texto a OpenAI. Una consulta en
curso recuperable usaría 202 y `error.code=request_in_progress`; una incierta,
503 y `request_uncertain`, sin redispatch. Ambos son consulta del mismo ID.

```json
{
  "schema_version": 1,
  "request_id": "405ba93b-b855-46e5-990e-ebf117ff89e5",
  "context_id": null,
  "status": "unavailable",
  "availability": {
    "state": "budget_paused",
    "revision": 5
  },
  "error": {
    "code": "assistant_budget_paused",
    "message": "El asistente no está disponible por el momento.",
    "retryable": true
  }
}
```

Una recarga confirmada y bandera aún habilitada permiten publicar estado enabled
y época nueva. El ejemplo no prueba que exista una API de saldo disponible;
ese punto sigue pendiente en el contrato.
