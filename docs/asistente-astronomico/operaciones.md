# Catálogo unificado de operaciones

El piloto incorpora además la operación compuesta privada `moon.observation` v1:
[modos, proveedores y contrato Android futuro](salida-visibilidad-2026-12-06/README.md).
Esta extensión no habilita automáticamente las filas del inventario siguiente.

La [revisión 0.3](cambios-0.3.md) y el [catálogo funcional propiedad de Android](catalogo-funcional-android.md)
complementan este anexo; no habilitan registros ni operaciones nuevas.

Parte del [contrato 0.3.0](README.md). IDs propuestos con `operation_version:1`.
El inventario registra capacidades existentes; **no las habilita**. Las claves
de la auditoría Android se conservan para poder trasladar esta conciliación.
Cada fila es una operación semántica o una superficie identificada explícitamente
como no despachable. No se exponen todas las operaciones internas de AC.

## Convenciones y estado de equivalencia

- `t`: instante UTC. `D`: fecha civil. `O`: observador atómico. `R`: intervalo
  UTC semiabierto. `B`: cuerpo/objetivo tipado de catálogo, nunca texto ejecutable.
- Campos de resultado usan sufijos `_utc`, `_degrees`, `_hours`, `_km`, `_au`,
  `_seconds`, `_fraction` o `_percent`. AR en horas y Dec en grados. Cada resultado
  añade el sobre de procedencia/cobertura definido en el contrato.
- `P`: equivalencia semántica candidata, **contraste numérico pendiente**.
  `C`: complementaria o compuesta, sin sustitución completa comprobada.
  `I`: incompatibilidad concreta; prohíbe fallback directo de esa magnitud.
  `S`: sin proveedor/adaptador equivalente verificado.
- No se declara ninguna pareja Kotlin/AC numéricamente equivalente por el solo
  hecho de existir ambas. La igualdad de datos publicados está documentada en
  los informes de migración, no constituye una nueva prueba de esta tarea.
  Conversiones verificables por definición: AR grados/15 → horas, km/AU según
  unidad declarada, fracción ×100 → porcentaje; no convierten marcos ni modelos.
- **Android preferente** significa selección por registro y datos, no llamada
  directa a un cálculo que elude los repositorios. Hosting significa PHP AL
  coordinando AC/catálogos aprobados, sin FastAPI ni copias mantenidas aparte.

## Sol, Luna y horizonte

La [interpretación temporal privada v3](prompt-y-tiempo-piloto.md) distingue fecha
civil, estado instantáneo, próximo o último acontecimiento y tiempo restante.
El registro móvil actual mantiene las tareas diarias e instantáneas. Los
cruces relativos se resuelven en hosting mientras Android carezca de una
capacidad negociada para ellos. El modo identifica la relación con el reloj,
y el ejecutor valida cobertura y selecciona el instante.

| ID | Parámetros y resultado mínimo normalizado | Android auditado | Hosting existente y conciliación |
| --- | --- | --- | --- |
| `sun_moon.position` | `body=sun|moon`, t, O, `refraction=none|standard`. `geocentric`/`topocentric` con AR/Dec, `distance_km`, `angular_diameter_degrees`, alturas geométrica/observada, azimut y referencia de tamaño lunar. | `AstronomyEngine.position`, JVM, dominio base. | AC `position`/`planet` y servicios especializados Meeus. AR genérica AC en grados y distancia AU requieren adaptación. **P/I:** no equiparar diámetro/tamaño geocéntrico con topocéntrico. Validar refracción y marcos de cada salida. |
| `moon.phase_at` | t. `cycle_degrees`, `elongation_3d_degrees`, `incidence_degrees`, `illumination_fraction`, `sector`, `waxing`. Magnitudes no disponibles se omiten con motivo, no se cambian de definición. | `lunarPhase`, JVM. Sector instantáneo no es instante exacto de fase principal. | AC `moon-instant`, apariencia y relaciones. **I:** la fachada AL `MoonInstantFacade.geometry.elongation_degrees` es el ciclo eclíptico plegado, no elongación 3D; no poblar el campo 3D con él. Un perfil reducido común puede usar sólo iluminación/ciclo/sector tras validar su clasificación. |
| `moon.principal_phases` | `start,end` o `after,count=1..100` (formas excluyentes), `phase` opcional y `policy=published_strict|screen|calculated`. `items[{phase,instant_utc,identity}]`. | `nextPhases(after,count)` admite 100 en motor; `phasesBetween` ≤366 días transcurridos. Algunos consumidores usan `DatasetPhaseAstronomy`, que no expone toda la procedencia por fila. | AC `phases` para calculadas; `events.published` estricto o `events.screen` para políticas respectivas. **P/C:** un filtro por fase cuenta resultados del filtro y declara horizonte real. No imponer el límite de rango a nextPhases ni prometer 100 fases en 366 días. |
| `moon.age` | t y política de fase. `previous_new_moon_utc`, `elapsed_seconds`, `age_definition=since_previous_new_moon`. | `LunarEventsService`/`DayFactsSource`, proveedor de fases inyectable. | AC `phases` puede aportar evento previo dentro de cobertura; composición pendiente. **I:** `MeeusLunarCalculator`/`MoonInstantFacade.age_days` usa ciclo/360 ×29.530588853; no equivale a edad transcurrida. No usarlo como fallback de este ID. |
| `moon.next_full_sizes` | `after=t`, `count=12`. Doce eventos completos: instante, distancia **geocéntrica** km, diámetro grados y tamaño respecto de 384400 km en %. | API de `LunarEventsService`; la docena debe terminar antes de 2101. | Widget AL `embeds/lunas-llenas-tamano.php`, fases y tamaño del motor AC. **P:** preservar las mismas fases/modelo/base de tamaño; sin normalizar contra el máximo de esa docena. Serie incompleta es `partial`. |
| `sun_moon.daily_events` | `date=D`, O, cuerpos y crepúsculos solicitados. `day_start_utc/day_end_utc`, `events[{body,kind,instant_utc}]`, `initial_state` por cuerpo y convenciones. | `dailyEvents`, limbo superior + refracción estándar; crepúsculos centro a −6/−12/−18°. Vacío válido en día polar/sin cruces. | AC `daily`, `daily-events`, `twilights` y calculadores diarios. **P/C:** el resumen `daily` no basta: expone primeros cruces y puede perder multiplicidad/estado inicial. Validar extracción completa y día civil antes de habilitar fallback. |
| `horizon.crossing_details` | Resultado diario o D, O, cuerpo/cruce y día consecutivo. Azimut °, amplitud E/O °, `civil_time_change_seconds`, `elapsed_time_change_seconds`, motivos por dato. | `HorizonEventsService`/`DayFactsSource`. | Direcciones/posición AC disponibles. **C:** composición de variaciones no verificada. No restar horas locales como si fueran duraciones UTC al atravesar DST. |
| `sun.transit_and_bands` | D, O. `upper_transit_utc`, intervalos azul [−6°,−4°) y dorado [−4°,+6°), sentido y bordes parciales. | `SolarPhotographyService`, altura geométrica/ángulo horario. | `SolarDayCalculator`, crepúsculos y ventanas AC. **P/C:** bandas de color editoriales existentes deben compararse con estos umbrales exactos; no reasignar otro tramo a ese nombre. No hay meteorología/fotometría. |
| `horizon.geometric_crossings` | `body=sun|moon`, O, R ≤2 días transcurridos y `altitude_degrees`. Instantes/sentidos de cruce geométrico. | `GeometricAltitudeSearch`/`ExtendedAstronomyEngine`. | AC `observation-windows`/servicios de horizonte. **C:** falta validar salida como lista de cruces y umbral de centro, sin limbo/refracción. |
| `sun.equation_of_time` | t. `apparent_minus_mean_minutes`. | `ExtendedAstronomyEngine`; API sin consumidor AL directo confirmado. | AC motor solar/servicios anuales. **P:** verificar signo, escala y conversión a minutos; no inferir acceso a una pantalla inexistente. |
| `sun.seasons` | `year` y O/paso opcionales para perfiles. Cuatro instantes UTC, nombre astronómico y estación hemisférica (`null` en ecuador); perfiles opcionales separados. | `SeasonalProfilesService` y motor; composición de perfiles sin consumidor directo confirmado. | AC `seasonal-events` y perfiles. **P/C:** eventos candidatos comunes; perfiles son composición adicional. Dominios de año y muestras deben entrar completos. |
| `sun_moon.altitude_profiles` | `dates` 1–64 únicas, O, cuerpos, `step_seconds=30..21600`. Series UTC, fracción transcurrida y alturas geométricas. Extremos discretos opcionales con parámetros declarados. | `AltitudeProfileService`/`SkyRepository`/`SkyComparisonSource`/`SeriesExtrema`. | AC `altitude-profile`, series/Explorador. **P/C:** pasos y variables diferentes requieren intersección; limitar también muestras. No confundir extremo de muestras con extremo continuo ni proyectar como 24 h un día DST. |
| `moon.appearance` | t, O, referencia observacional. Subtierra/subobservador/subsolar en grados lunares E+, distancia topo km, diámetro °, iluminación, libración y ángulos de polo/limbo con marco. | `lunarAppearance`, JVM; ángulos singulares nulos. | AC `moon-appearance`, `moon-bright-limb`, payload AL. **P:** verificar convención de ángulos, origen y roll. Recursos de render y mapas no forman parte de la operación textual. |
| `moon.orbit_geometry` | t. Longitud/latitud eclípticas de fecha °, distancia km, argumentos medios ° y siglos TT; campos de geometría nodal identificados por modelo. | `CelestialGeometry`/`LunarNodeGeometryService`. | Meeus/AC `libration`, servicios especializados. **C:** datos parciales existentes; geometría nodal dedicada no verificada. Nodo medio y cruce real no son intercambiables. |
| `moon.apsides_nodes_libration` | R ≤366 días, grupos pedidos. Eventos con instante, tipo/eje, km/tamaño % o coordenadas/extremo ° y procedencia. | `LunarOrbitSearch`/`LibrationExtremaService`; consumidores publicados pasan A/B/C. | AC `lunar-events`, `libration` y catálogo. **P:** filtrar grupos antes de calcular. Publicado y calculado conservan políticas e identidades distintas; libración geo no es libración topo. |
| `moon.naked_eye_visibility` | t/O; `include_next` y referencia Odeh opcional para D. Categoría, umbral, margen, alturas/separación, próxima ventana/dirección y limitaciones. | `MoonVisibilityService`/`HomeMoonVisibilitySource`; búsqueda de siete días. | AC `visibility-evaluate`/`visibility-reading` y `MoonVisibilitySearch`. **P/C:** validar categorías/umbrales/ventana completa; Odeh es resultado aparte. No convertir la predicción en garantía ni sumar nubosidad implícita. |
| `moon.observation_opportunities` | R ≤366 días, O, reglas registradas. Ventanas de luz cenicienta/coincidencia Luna llena-horizonte solar, candidatos y exclusiones, alturas ° y duraciones s. | `ObservationOpportunitiesService`, feed local derivado. | `AstronomyEventsFacade`/AC `events` para derivados. **P:** comparar reglas geométricas y filtros editoriales; no sustituir por fase parecida. Los largos períodos pueden exceder plazo interactivo. |

### Semántica mínima de DTOs frecuentes

Para `sun_moon.daily_events`, `kind` es
`rise|set|civil_dawn|civil_dusk|nautical_dawn|nautical_dusk|astronomical_dawn|astronomical_dusk`.
`initial_state` contiene por cuerpo `above|below|unknown` respecto del **mismo
umbral de limbo/refracción** de los cruces. El tránsito superior pertenece al
ID de tránsito; no se introduce en la lista con otra semántica. El estado
`complete` con `events:[]` exige día válido y estado inicial conocido para los
cuerpos pedidos. Un adaptador que sólo conoce primer rise/set no certifica
que no haya más cruces.

Para `moon.phase_at`, el perfil `phase_basic_v1` sólo exige
`cycle_degrees`, `illumination_fraction`, `sector`, `waxing`; otro perfil
`phase_geometry_v1` exige elongación 3D/incidencia y sus definiciones. Esos
nombres describen perfiles candidatos, no equivalencias aprobadas. La edad no
se agrega a ninguno por conveniencia; tiene su operación y definición propia.

En listas de eventos, `identity` contiene `kind=published|calculated`,
`published_id` UUID sólo para el primero, `event_key` si existe y revisión/modelo.
Los calculados usan una referencia acotada a operación/modelo/contexto y nunca
suplantan un UUID del catálogo. `data` conserva explícitamente dato global,
circunstancias locales y `observation_instant_utc` cuando difiera del máximo.

## Noche, objetos y planificación

| ID | Parámetros → resultado y restricciones | Android auditado | Hosting y conciliación |
| --- | --- | --- | --- |
| `sky.night` | D/O y t opcional. Etiqueta de noche, intervalo anochecer/amanecer, crepúsculo/oscuridad, Luna visible/iluminación y ventanas, estados polares. | `NightRepository`/`SkyRepository`. Objetos/encuentros enriquecidos tienen políticas propias. | AC `tonight`/`observational-tonight`. **P/C:** validar cómo se elige noche anterior tras medianoche y qué campos son geométricos o de catálogo. |
| `sky.daylight_calendar` | D inicial/O, 30 fechas. Intervalos de luz/Luna y datos diarios por fecha; reloj civil separado de tiempo transcurrido. | `CalendarRepository`/`DaylightIntervals`. | AC `range`, composición de días. **P:** 30 días civiles fijos; no cambiar silenciosamente el período de la pantalla. |
| `objects.position` | Objetivo tipado, t/O. Posiciones geo/topo, AR/Dec, alt/az geométricos, distancias/diámetros cuando definidos. | `ObjectAstronomyEngine`; 7 planetas dominio base; 20 estrellas Hipparcos y 3 centros aproximados entre 1950–2050, proper motion cuando existe. | AC `position`/`planet`; catálogos especializados lunares. **P/C:** planetas candidatos; estrellas/centros exigen mismo ID, marco y propagación. Catálogo del mapa distinto, no homologar por nombre. |
| `objects.constellation` | AR/Dec **de fecha**, t. Abreviatura IAU y nombre latino. | Motor/tabla de límites incluida. | Servicios/cartografía AC no acreditan por sí solos un clasificador con la misma entrada. **S:** falta proveedor equivalente y contraste de marcos. |
| `objects.observability` | Objetivo, t o D/O, reglas registradas. Condiciones, motivos, ventanas, mejor instante y bordes no resueltos. | `ObjectObservabilityService`/`NightObjectsSource`, por tipo de objetivo. | AC `observation-windows`/`tonight`. **P/C:** comparar umbrales, horizonte y catálogo; sin tiempo meteorológico ni relieve. |
| `moon.encounter_geometry` | Objetivo, R ≤62 días, O, umbral predeterminado 5°. Mínimos angulares **geocéntricos 3D**, geometría geo/topo y clasificación. | `MoonEncounterService`/`MoonEncounterCircumstances`. | AC conjunciones/`LunarEventCalculator` y geometría especializada. **I/P:** la búsqueda general puede ser conjunción eclíptica, AR o separación mínima; sólo la misma definición admite comparación. No son contactos de ocultación. |
| `moon.atlas_and_recommendations` | Rasgo/ID o noche t/O. Ficha/coordenadas y recomendaciones por iluminación/posición. Cámara sólo para proyección de visor, no texto. | `LunarAtlasCatalog`/`LunarAtlasGeometry`/`LunarCraterRecommendations`, recursos Android incluidos. | ALW `includes/moon-crater-recommendations.php`, índice compacto y geometría AC. **P/C:** comparar IDs/revisión y puntuación. El Gazetteer completo no se carga en cada request ni genera nuevas etiquetas. |
| `planning.directions` | t/O. Estado Sol/Luna, cruces, rayos geográficos y próximas fases con política declarada. | `PlannerRepository`/`DirectionGeodesy`, sin UI; lugar de trabajo propio. | ALW direcciones/AC `directions`, geodesia de presentación. **P/C:** no guardar lugar activo al abrir. Requisitos de teselas independientes del cálculo. |
| `planning.trajectories` | Punto, t, zona de referencia y foco. Muestras alt/az/cruces/recorridos; 5 min, calendario de pantalla 1900–2050. | `TrajectorySampler`/`TrajectorySession`/`TrajectoriesController`; render de visor aparte. | AC perfiles/recorridos y paquetes compartidos web. **C:** compositor/estado de sesión distinto; una serie del motor 2100 no amplía la pantalla Android. Preferir navegación hasta tener DTO compartido. |
| `photo.composition` | t/O, objetivos, sensor/focal mm, orientación/centro/roll. Campo ° y escena gnomónica, encuadre o motivo de invalidez. | `PhotographyRepository`/`PhotoFraming`/`RealSceneComposer`. | ALW `photography-scene.php`, `photography-geometry.php`, búsqueda propietaria AC. **P/C:** comparar proyección, plano, límites y convención este/norte. No recomendar equipo «ideal» ni alterar preferencias. |
| `moon.favorite_date` | Fecha/hora civil, O, offset en repetición. Instante resuelto + fase/apariencia/datos del día. | `FavoriteMoonRepository`/`PlannerClock`. | Página ALW + AC lunar, resolución temporal. **P/C:** adaptador pendiente; exportar/compartir son acciones explícitas, no efectos del cálculo. |

## Eventos y eclipses

| ID | Parámetros → resultado | Fuentes y conciliación |
| --- | --- | --- |
| `events.published` | Familia/subtipo/objetivo, R, política **published_strict**. Sólo eventos publicados con UUID/event_key, instante, modelo y revisión del perfil/raíz. | SQLite/cliente histórico compatibles, nunca nativo ni A/B/C de pantalla como sustitución. ALW `includes/android/events.php` y registro publicado. Perfil Android: no eclipses 2000–2050, eclipses 1900–2050; hosting 1900–2050. Conservar identidad y cobertura verificables. Fuera de ellas no completar por cálculo. |
| `events.screen` | Misma consulta familiar, política **screen_abc**; resultado que selecciona la pantalla, con identidad publicada o calculada declarada por fila cuando esté disponible. | `EventPlansDataset`/`EventPlansCoordinator` decide A/B/C una vez. Vacío A completo es terminal; ERROR/NONE puede descartar filas y ocultar trazas. Admitir `source:null`, cobertura desconocida y advertencias; adaptar la frontera antes de prometer metadata que la proyección actual pierde. Excluido del prototipo y de continuación técnica inicial. |
| `events.lunar_cards` | D inicial, 1–366 días civiles, O, familias/filtros. Feed, circunstancias locales, oportunidades, acciones y fallas por familia. | AND `RealLunarEventsSource`/`LunarEventFeed`/`EventCardEnricher`/`EventToolResolver`. Web `astronomy-events.php`/contextos de evento, AC especializado. **C:** composición y políticas no idénticas. Reutilizar repositorio Android completo cuando se solicite semántica de su pantalla. El nivel filtra presentación, no redefine hechos. |
| `eclipse.local_circumstances` | UUID publicado/máximo conocido + O, o R para resolver primero el evento. Tipo global/local, máximo y contactos UTC, alturas, visibilidad, magnitud y oscurecimiento **separados**. | AND `EclipseRepository`/`EclipseEngine`: solar local; lunar usa contactos globales publicados y los interpreta/recorta localmente. AC calculadores solar/lunar y enriquecimiento web. **P/I:** conservar globales publicados al completar geometría local; no reemplazarlos por contactos recalculados diferentes. No hay predictor global nativo Android. |
| `eclipse.solar_3d` | UUID → recursos besselianos/escena. | AND `SolarSimulationInputs`/Activity: assets para 340 solares 1900–2050. ALW catálogo ALSG y renderer. **C, sólo acción de visor en v1**: no hay API Kotlin de consulta textual derivada de ese visor. No confundir IDs/paquetes de geometría con resultados del motor. |
| `eclipse.lunar_3d` | UUID → contactos/tipo/efemérides y escena de visibilidad. | AND `LunarSimulationInputs`/`LunarVisibilityEphemeris`; ALW simulación lunar. **C, sólo acción de visor**. Horizonte del visor y circunstancias de tarjeta tienen contratos distintos. No usar un mapa ilustrativo para resolver visibilidad textual. |

`family` histórico y `type` público no son iguales. Adaptación explícita:
`moon_phase→moon_phase`, `lunar_apsis→apsis`, `lunar_orbit→lunar_nodes`,
`lunar_libration→libration`, `lunar_conjunction→conjunction`, `eclipse→eclipse`.
Subtipos de eclipse para contenido: `lunar_eclipse|solar_eclipse`. Conservar
subtipos históricos en la identidad original además del campo normalizado.

Encuentros publicados dependen de sus objetivos; tener posición de un planeta
no prueba que tenga encuentros en ese catálogo. Para estrellas antes de 1950,
puede existir evento global publicado sin circunstancias/ventana local válida.
Las libraciones publicadas conservan 8057 globales y 2721 en perfil Android según
informes; esos recuentos son evidencia de los antecedentes, no lecturas nuevas.

## Mapa, estaciones y datos externos

| ID | Parámetros → resultado y restricciones | Android / hosting y equivalencia |
| --- | --- | --- |
| `sky_map.layers_and_targets` | t/O, objetivo, capas y cámara para visor. Catálogo/objetos, marco de mapa, posiciones y visibilidad sobre horizonte. | AND `SkyMapObjects`/`FixedEquatorialSkyFrame`/`SkySearchIndex`; ALW Worker y catálogos derivados. **C:** render/proyección son superficies; para texto usar `objects.position` con su marco, sin tratar toda estrella de SQLite como objetivo del motor. Acción revalida nivel/capas. |
| `sky_map.planet_trails` | Planeta, instante central, meses, t de proyección/O → muestras y selección. | AND `SkyPlanetTrails`/`PlanetTrackEphemeris`; ALW curvas del Worker. **P/C:** ventana anclada, marcos y visualización requieren validación. No habilita la pantalla retirada de Visibilidad planetaria. |
| `comet.position_and_magnitude` | ID SPK, catálogo/revisión válidos, t/O y modo → posición topo °, distancia AU, elongación y magnitud/modelo si existen. | AND `SkyCometStore`/`SkyComets`/`CometEphemeris`, snapshot del hosting. ALW `android/v1/comets.php` **sólo sirve datos**; no calcula al leer. **C/S:** no hay cálculo PHP equivalente verificado. Sin cuatro nodos útiles, con huecos, fuera de cobertura o snapshot vencido no extrapolar. |
| `station.state` | `station=iss|tiangong`, t/O, TLE válido → TEME km/km·s⁻¹, WGS84, punto subsatelital, rango km, alt/az °, iluminación y calidad. | AND `SatelliteEphemeris`/`SatelliteSkyCoordinates`; AC `satellite-position`/`stations`. **P:** ventana Android ±72 h de época. Verificar DUT1, polar motion y propagador; nunca TEME como coordenadas aparentes lunares. |
| `station.passes_and_optical` | Estación/O, R ≤48 h, reglas → cruces/máximos/puestas, rango/alt/az, sombra y ventanas favorables. | AND `SatellitePassRepository`/`SatelliteOpticalService`; ALW `satellite-stations-visualization.php` y AC especializado. **P/C:** óptica Android ±24 h de época. Reproducir criterios de altura/oscuridad/iluminación; distinguir ventana pedida de cubierta. |
| `station.lunar_transits` | Estación/O, R ≤48 h, TLE → contactos/máximo/duración, separación al limbo ° y trayectoria de tránsito/cercanía. | AND `LunarTransitRepository`/`SatelliteEncounterService`; AC `satellite-search`/servicio común. **P:** política de pantalla ±6 h de época. No importar la política de avisos ni aprovechar TLE más viejo porque el servicio web lo acepte. |
| `station.disk_transit_candidates` | Estación, blanco Sol/Luna, O, t/TLE → candidatos con contactos completos UTC y duración. | AND fuente de notificaciones: próximas 12 h recortadas a ±12 h de época; AC detector ambos blancos. **P/C:** cálculo de candidato puede reutilizarse, jamás agenda alarmas desde el asistente. Solar incluye advertencia de seguridad. |
| `weather.lunar_night_clouds` | O, ventana nocturna/lunar, pronóstico válido → cobertura de nubes normalizada con fecha de obtención, modelo, huecos y ventana efectiva. | AND `WeatherRepository`/`WeatherRouting`/`LunarNightClouds`; ALW `includes/android/weather.php` y proveedor existente. **C:** fuente meteorológica, no efeméride. Muestras de hosting hasta 168 h y respaldo hasta 6 h según contrato; agregación de ventana y unidades exige adaptación. Respetar modo direct/proxy, sin añadir una nueva ruta directa en asistente. |
| `observer.zone` | Coordenadas exactas → resuelta/ambigua/no resuelta, candidatos y dataset. | AND `TimeZoneService`/`ObserverStore`, ALW `/android/v1/timezone`. **Contrato existente común de servicio**, no otra inferencia IANA del asistente. Se usa antes de confirmar ubicación; una consulta utiliza el lugar ya confirmado. No se cambia por una respuesta remota. |

TLE es dependencia por estación: registrar NORAD 25544/48274, época y huella,
adquisición y cobertura efectiva. No enviar líneas TLE sólo para declarar
capacidad. Para un fallback de la misma predicción se necesita TLE equivalente;
si el hosting sólo tiene otro más reciente, devolverlo como **nuevo cálculo
con revisión distinta**, no reemplazar silenciosamente la predicción original
ni reutilizar la identidad de un paso anterior. Si no hay plantilla que presente
esa diferencia, terminar parcial. La política web que admite caché antigua no
extiende los límites Android.

## Capacidades web complementarias y exclusiones de producto

AC `relation` admite distancia espacial, separación angular geocéntrica y
topocéntrica; `conjunctions` distingue longitud eclíptica, AR y mínimo angular.
Pueden incorporarse después como `relation.at`/`relation.events`, versión 1,
con cuerpos, definición/origen, t o R, O cuando corresponda y resultado AU/° o
instantes. **No tienen un adaptador Android AL equivalente completo verificado**
por la auditoría. No se habilitan usando una función del vendor por su nombre.

AC `solar-year`, `solar-analemma`, `solar-annual-sky`, `solar-time-year`,
`solar-trajectory-comparison`, `explorer` y `lunar-explorer` son capacidades
existentes de series/extremos. En v1 del asistente se reutiliza un dato acotado
mediante operaciones anteriores o se ofrece la herramienta correspondiente
si está en AL. No transferir consultas de año/millones de muestras a una
llamada interactiva ni inventar un Explorador Android AL.

Servicios de módulos Android compartidos exclusivos de AC: visibilidad
planetaria, Sistema Solar, fenómenos planetarios, satélites galileanos y
meteoros del catálogo 2026. La auditoría identifica implementaciones, pero
**no son destinos recomendables de AL** ni garantizan equivalentes PHP. Pueden
servir como antecedentes de futuras operaciones tras validar contrato y producto.

Notificaciones, widgets y Wear ensamblan datos de los servicios de dominio.
No son operaciones de consulta que envíen mensajes, creen alarmas, instalen
widgets o administren relojes. El asistente puede explicar y enlazar su ayuda.
Embeds didácticos, fondos, texturas y simulaciones no acreditan nuevas
efemérides. OpenAI puede explicar conceptualmente temas sin cálculo disponible,
con artículo si existe, sin atribuirles predicciones de nuestros motores.

## Incompatibilidades y campaña de equivalencia

| Hallazgo | Regla de contrato / validación |
| --- | --- |
| Edad aproximada por ciclo vs duración desde Luna nueva | ID `moon.age` exige el segundo. Si no puede recuperarse el evento previo con política compatible, estado explícito. |
| Elongación eclíptica plegada vs separación 3D | Campos distintos; validar con fixtures cerca de nodos/cuadraturas. |
| Tamaño relativo de `daily` web topocéntrico vs referencias geocéntricas Android | Declarar referencia. No comparar porcentajes sin normalizarlos a la misma distancia/modelo. |
| Resumen con primer cruce vs lista diaria completa | No certificar día polar/ausencia/multiplicidad a partir de campos `rise/set` nulos. |
| Astronomy Engine Kotlin/JS vs Meeus/VSOP87D y modos AC | Diferencias de marco, TT/UTC≈UT1, refracción/modelos y precisión: perfiles por operación y modo realmente aplicado. El modo `precise` no cambia todos los modelos especializados. |
| Eventos publicados vs buscadores nuevos | Conservar UUID/revisión/modelo/cobertura y dueño A/B/C. No fusionar cronologías ni inferir equivalencia por proximidad temporal. |
| Eclipses lunares marginales | AC documenta 04/04/2015 parcial frente a clasificación NASA total umbral; Android usa contactos publicados. No forzar coincidencia cambiando factor de sombra. |
| Noche y «hoy» | Resolver D con IANA/contexto congelado; pruebas de madrugada, DST, polos y día omitido. |
| TLE reutilizable en web vs ventanas Android por finalidad | Validar por operación, época y cobertura solicitada, no sólo por fecha de descarga. |
| Dos catálogos de estrellas y tres centros aproximados | ID/marco/dominio propios. Nombre visible o presencia en mapa no autoriza circunstancias locales ni ocultaciones. |
| Circunstancias de tarjeta vs visibilidad geográfica 3D | No extraer un dato textual de la escena como si tuviera la semántica científica de la tarjeta. |
| Diferencias meteorológicas o geometría sin clima | Datos complementarios con cobertura/frescura propias; nunca convertir «sobre horizonte» en «se verá sin nubes». |

Por perfil se guardarán fixtures conjuntas: entrada idéntica, build/registro,
modelos/modo aplicado, datasets/TLE, salida de cada proveedor, referencia y
tolerancias por campo/estado. Incluir límites polares, históricos/futuros,
singularidades y cambios de clasificación, no sólo números medios. Las
tolerancias se acordarán tras medir y según precisión mostrada; no se inventan
umbrales universales en este documento. La aprobación de un perfil habilita
sólo esa pareja de proveedores/operación/versiones y restricciones.

**Android debe confirmar:** ubicación de cada adaptador y posibilidad real de
invocarlo sin UI; esquema exacto y estados disponibles antes de comprimirlos
para tarjetas; semántica usada por cada pantalla; cobertura por objetivo;
cancelación y deadlines; IDs compartidos de objetos/atlas; extracción de
formateadores. La auditoría aporta existencia estática, no prueba numérica ni
promesa de que la compilación publicada implemente estos DTOs.
