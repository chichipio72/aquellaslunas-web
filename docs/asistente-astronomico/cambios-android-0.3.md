# Cambios 0.3 que deberán trasladarse a Android

La [extensión lunar del 06/12](salida-visibilidad-2026-12-06/README.md#apk-instalada-administración-y-contrato-futuro-android)
identifica las capacidades adicionales necesarias para estado, cruces relativos,
visibilidad y presentación temporal. La intención 4 es privada de PHP/OpenAI;
no cambia las tareas v2 del APK instalado ni sus referencias `.1`/`.2`.

No se modificó Android. Este listado es una propuesta para la siguiente
integración; no afirma que la compilación 25 implemente el asistente.

| Cambio | Revisión necesaria en Android |
| --- | --- |
| Intención privada v2 | `schema_version`, `feature_ids`, `unavailable_reason`, nuevo kind `unavailable` y `requested_fields` por tarea. Ver schema exportado; no enviarlo a un decodificador v1 estricto. |
| Selección de magnitudes | Fase/iluminación y `sun.rise`, `sun.set`, `moon.rise`, `moon.set`, con combinaciones distintas por cuerpo. El compositor sólo expresa lo pedido. Plan privado usa operation_version 2; registrar DTO y versión por compilación. |
| Conocimiento Android | El JSON propietario de 75 fichas es fuente única. Confirmar su revisión y publicar las correcciones desde Android; revisar el metadato de contrato 0.1.0 conservado frente a la conciliación 0.3.0. |
| Recomendaciones informativas | Referencia por ID de ficha/revisión, condiciones y procedencia. Son independientes de `actions[]`; no crear un deep link sólo porque exista `common_action_ids`. |
| Registro por compilación | La 25 no tiene acciones del asistente. Definir una compilación real con identidad verificada, nivel/política, payload admitido y revalidación al tocar. No confundir Wear 26 ni proxy web con móvil. |
| Condiciones de acceso | Conservar mínimos por defecto, controles ocultos, política vigente, datos, permisos y capacidades. Explicar cómo usar una función aunque el asistente no ejecute ese cálculo. |
| Indisponibilidad | Dominio UTC [1900,2101), día civil omitido, fecha inválida, operación ausente y resultados parciales tienen salida breve determinista, sin otra llamada a OpenAI. |
| Cruces y ausencia | Mantener las listas y estado del servicio nativo. No inferir ausencia desde un dato faltante. Los intervalos AC mejoran el diagnóstico, pero no certifican equivalencia de radio/refracción/densidad ni lista solar completa. |
| Procedencia editorial | Referencias por ID editorial publicado, `selection_source` modelo/backend y pertinencia. Resolver ID → slug vigente con el lookup existente, sin duplicar en acciones. |
| Fase de una fecha | Propuesta de instante representativo y transición de sector pendiente de revisión. No fijar mediodía ni cambiar el criterio de Hoy hasta acordarlo. |

A/B/C, `events.published` frente a `events.screen`, dueño Android de consultas
de pantalla, UUID y continuación como parche conservan lo conciliado en 0.2.
No se amplía el catálogo ejecutable ni se habilita fallback con un perfil no
homologado. El ledger es backend; Android sólo deberá reflejar una disponibilidad
vigente, sin convertir una alerta de gasto del proveedor en autorización.

La reproducción local comprueba el compositor/validador, no un modelo nuevo ni
la apertura real de pantallas. DTOs móviles completos, serializadores,
accesibilidad por nivel, cancelación, IANA, fases/rounding, perfiles y navegación
requieren una etapa Android autorizada y sus propias fixtures.
