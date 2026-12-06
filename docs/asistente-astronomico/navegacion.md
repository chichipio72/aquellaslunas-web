# Funcionalidades y acciones Android AL

La [revisión 0.3](cambios-0.3.md) y el [catálogo funcional propiedad de Android](catalogo-funcional-android.md)
complementan este anexo; no habilitan registros ni operaciones nuevas.

El [perfil móvil de referencias y niveles](referencias-niveles-movil.md) concilia
el registro nativo de Debug con este anexo y documenta qué capacidades negocia
el backend.

Parte del [contrato 0.3.0](README.md). Conciliación con la auditoría Android del
29/11 y la revisión del 05/12/2026. La ruta interna actual es evidencia de implementación; el `action_id`
es **propuesta versionada** (`action_version:1`), no un deep link ya publicado.
La auditoría no identifica la primera APK compatible con el futuro registro:
`min_version_code` por acción queda pendiente de una compilación verificada.

Las cinco secciones continúan siendo Inicio, Eventos, Explorar, Ajustes y Sobre.
No se añaden pantallas, controles o interfaz del asistente en esta etapa.
`SectionIds` de estadísticas no es un enrutador. No enviar `AppRoute`, Intent,
nombre de clase, extras arbitrarios, HTML o URI para ejecutar desde el servidor.

## Catálogo propuesto

Los parámetros se tipan como en el contrato: `date` civil, `instant` UTC,
`target_id` y `feature_id` de catálogo, `event_id` UUID publicado. `observer`
siempre procede del contexto validado; abrir una herramienta no lo persiste.
`context_id` acompaña a toda acción que dependa de una respuesta calculada.

| `action_id` | Destino existente | Payload admitido y estado de adaptación |
| --- | --- | --- |
| `home.open` | `HOME:` | Sin parámetros astronómicos. Inicio usa su reloj actual; una fecha histórica se dirige a Hoy/Noche. |
| `events.index` | `EVENTS:index` | Sin parámetros. Host respeta Índices/Pestañas y entradas de sección actuales. |
| `explore.index` | `EXPLORE:index` | Sin parámetros; filtrar por acceso efectivo. |
| `sky.day.open` | `EVENTS:day` | `{date}` reutiliza callback de calendario. `{instant}` **pendiente** de entrada adicional; no anunciar foco intradiario por abrir la fecha. |
| `sky.night.open` | `EVENTS:night` | `{date}` es etiqueta de noche. Foco por objetivo/ventana **pendiente**; no sustituir por la fecha civil de después de medianoche. |
| `calendar.open` | `EVENTS:calendar` | `{start_date,selected_date?}`, dentro de los 30 días del modelo actual. Entrada por fecha existe; confirmar selección distinta del inicio. |
| `lunar_events.open` | `EVENTS:lunar` | `{start_date,days:1..366,families?,event_ref?}`. Reusar token/foco de widget. El asistente debe preservar el período explícito; no activar política de «entrada de menú=Hoy». Eventos calculados sólo se enfocan con procedencia compatible, sin UUID ficticio. |
| `eclipses.open` | `EVENTS:eclipses` | `{event_id?,global_maximum_utc?}` o filtros de rango admitidos. Foco por UUID/máximo reutiliza entrada existente, validada contra catálogo; restablecer filtros como tarjeta. |
| `eclipses.simulation` | Acción 3D de tarjeta | `{event_id}`. Verificar compatibilidad solar/lunar y recursos/gráficos. Acción local a visor interno, nunca URL/Activity remota. Si falta, ofrecer Eclipses y no una simulación distinta. |
| `sky_map.open` | `EXPLORE:sky-map` | `{instant?,target_id?,event_ref?}`. Entrada contextual de evento/tiempo existe. Foco genérico requiere mapear IDs a `SkySearchIndex`; **pendiente**. Capas según nivel y disponibilidad. |
| `trajectories.open` | `EXPLORE:trajectories` | `{instant,focus:sun|moon,reference_timezone}` y observador del contexto. `TrajectoryEntry` existe; el host aún no lo pasa: **pendiente** de conectar/aplicar una vez. Rango de pantalla 1900–2050. |
| `planner.open` | `EXPLORE:planner` | `{instant,event_ref?}` con contexto O. `PlannerViewModel.enter(EventToolContext)` existe para eventos; adaptar entrada genérica. Lugar de trabajo independiente del activo. |
| `photography.open` | `EXPLORE:photography` | `{instant,target_ids,event_ref?}` y O. Reusar `PhotographyEntry`/`EventToolContext`; no fijar sensor/focal/preferencias desde el modelo. |
| `favorite_moon.open` | `EXPLORE:favorite` | Destino sin contexto existente; `{date,time,offset_seconds?}` requiere entrada al selector: **pendiente**. No exporta ni comparte automáticamente. |
| `interactive_moon.open` | `EXPLORE:moon` | `{instant,feature_id?}`. `LunarExplorationRequest` reutilizable con rasgo; entrada sólo temporal por confirmar. ID del atlas válido y recursos disponibles. |
| `stations.open` | `EXPLORE:satellites` | `{station?,start_date?,hours:12|24|48,pass_ref?}`. Reusar entradas de avisos. Foco genérico de paso pendiente de validar identidad/TLE. No igualar reloj orbital y consulta de pasos. |
| `content.open` | `EXPLORE:content` + lector | Derivada localmente de `articles[]`: `{article_id,slug,catalog_revision}`. Ya existe `ContentSnapshot.article(id: Long)`; conectar ese lookup con slug/token/lector. No crear otro índice ni duplicar el artículo en acciones remotas. Aplicar estados editoriales y revisión opaca v2 AL. |
| `content.topic` | `EXPLORE:content` | `{topic_id}` del catálogo AL vigente. Entrada por tema existente; no inferir temas por título ni recomendar IDs exclusivos AC. |
| `content.search` | `EXPLORE:content` | `{query?}` acotada; listado/búsqueda existen, prellenado desde asistente por confirmar. Sin prellenado soportado, abrir listado sin prometer filtro. |
| `trivias.open` | `EXPLORE:trivias` | Sin parámetros; abre partida existente de seis preguntas. Una lectura recomendada usa `content.open`, no crea una trivia. |
| `settings.open` | `SETTINGS:` | Sin parámetros. |
| `settings.location` | Acordeón de ubicación/lugares | Foco semántico propuesto, host lo mapeará; **pendiente**. Abrir no pide GPS ni guarda una ubicación automáticamente. |
| `settings.usage` | Nivel en Ajustes | v1, `{}`. Despliega la tarjeta Nivel de uso. El nivel sólo cambia si la persona guarda su elección. Admitida en el registro móvil `android-debug.2`. |
| `settings.appearance` | Apariencia/navegación | **Pendiente** de foco interno; no cambiar modalidad ni tema. |
| `settings.visibility` | Simple vista/Con instrumentos | **Pendiente** de foco; explicación o apertura sin alterar preferencia. |
| `settings.privacy` | Privacidad/datos | **Pendiente** de foco; consentimiento y opciones conservan flujo propio. |
| `settings.updates` | Datos y actualizaciones | Reusar `openUpdates`; no forzar descargas/editorial/TLE al preguntar. |
| `settings.notifications` | Panel de notificaciones | Reusar `notificationsSettingsRequest`; abrir no crea suscripción ni agenda. Permisos conservan gestos y flujo actuales. |
| `comments.open` | `SETTINGS:comments` | Sin crear identidad/conversación al preguntar. Revalidar `comments.enabled` y guardia de ruta. |
| `about.open` | `ABOUT:` | Sin parámetros. |
| `about.features` | Qué ofrece | Clave de asset/página de Sobre por mapear en registro; no URL del modelo. |
| `about.site` | Acerca del sitio | Igual criterio; assets y retorno actuales. |
| `about.credits` | Fuentes y créditos | Igual criterio; enlaces autorizados del contenido existente. |
| `about.terms` | Términos | Igual criterio; selección interna por adaptar. |
| `about.watch_faces` | Sobre → Carátula para reloj | Condicional por reloj, Play/permisos y pantalla disponible. Reusar guía y gestión; no instalar ni vincular automáticamente. |

Ayuda para widgets: IDs informativos propuestos `help.widgets.moon`,
`help.widgets.monthly_moon`, `help.widgets.solar_lunar` y `help.widgets.day_night`.
En v1 son explicación breve del launcher y referencia de ayuda/destino padre
verificado; **no una acción de pinning**. Mensual permite tocar fecha/evento
para Eventos lunares; calendario solar/lunar tiene desplazamiento en launcher.
No se presupone un panel de ayuda específico si el host no lo registra.

Rutas retiradas excluidas: `EVENTS:astronomical`, `EXPLORE:solar-system`,
`EXPLORE:planet-visibility`. Los servicios compartidos exclusivos AC no las
reactivan. Tampoco se recomienda administración web, pruebas locales, endpoints
internos, ni un Explorador Android que no existe en el inventario AL.

## Validación y apertura

PHP sólo publica acciones que coinciden con el manifiesto del cliente y su
producto. Etiqueta/caption procede del registro o del artículo, no del texto
libre del modelo. El payload de cada acción tiene allowlist de campos y límites;
una acción desconocida se descarta y no invalida un resultado científico útil.
Una acción necesaria para interpretar el texto exige una variante sin enlace
si no está disponible; no mostrar «abrí aquí» sin acción válida.

Android vuelve a comprobar acción/versiones, acceso de `UsageAccess`, recursos,
fecha, catálogo/UUID y contexto al tocar. Si cambió el nivel o la ubicación,
mantiene el resultado con su lugar original y sólo abre con ese contexto de
trabajo si la pantalla lo admite; en otro caso informa el cambio o abre el
destino sin prometer reproducirlo. No sobrescribe el lugar activo.

El host aplica el token contextual una vez y conserva origen mediante las
herramientas existentes de `LunasApp`; Atrás devuelve a la consulta sin recalcular
ni reinterpretar. No usar extras del launcher/notificaciones como protocolo
remoto genérico. Comprobar recreación, estado guardable y respuesta tardía.

Alternativa web sólo cuando no exista una acción nativa adecuada y sea una
funcionalidad pública AL equivalente. La URL debe construirse en código con
host/ruta HTTPS y parámetros permitidos, a partir de registro propio; para
artículos usar canonical validada. No existe fallback universal de rutas
Android a nombres PHP. Abrir un destino externo requiere gesto explícito y la
política vigente de enlaces, sin incluir credenciales, tokens de plan o datos
precisos de contexto en query strings.

En la etapa Android se completarán las versiones mínimas con una APK exacta,
las claves internas aún propuestas y la matriz de acceso por nivel. Tener la
pantalla no acredita aceptar todos los parámetros de la futura acción.
