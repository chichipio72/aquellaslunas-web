# Navegación contextual Android

## Mapa del cielo — 08/11/2026

Explorar incorpora `sky-map` en Índices y Pestañas. Primera apertura en Ahora,
fecha/hora propias y retorno compartido; no cambia El cielo hoy. Las conjunciones
ofrecen una entrada contextual con su instante original, fijado una sola vez por
token; Atrás vuelve al origen conservado. No se dibujan aún la Luna ni los planetas.
Contrato temporal, catálogo y validación: [Mapa del cielo](mapa-cielo-android.md).

## Recortes físicos e insets compartidos — 08/11/2026

`LunasApp` usa la unión de `WindowInsets.systemBars` y `WindowInsets.displayCutout`
como `contentWindowInsets` del Scaffold. La unión toma el máximo por borde, no
suma dos veces la parte compartida por la barra de estado y el recorte. La fila
principal conserva `padding(insets).consumeWindowInsets(insets)`: el encabezado,
el rail y las pantallas hijas reciben un área protegida y no vuelven a sumar los
insets consumidos. En horizontal el rail queda después del recorte lateral.

La NavigationBar inferior, que está fuera de esa fila, usa la misma unión limitada
a los lados horizontal e inferior. Conserva su fondo hasta el borde y sitúa sus
acciones fuera de barras y recortes. No se añaden paddings propios al lector,
visualizaciones o pantallas desplazables. No se cambia el manejo de IME, los
breakpoints, la apariencia ni `enableEdgeToEdge`. La segunda etapa actualiza
Activity conservando esta corrección: [dependencias y APIs de compatibilidad](compatibilidad-edge-to-edge-android.md).

Comprobación del caso original en Android 16, horizontal con recorte de esquina de
126 px: Inicio pasa de `[0,70]–[200,210]` a `[126,70]–[326,210]`; su icono queda
dentro del área segura. El lector comienza en x=326 (126 de recorte y 200 de rail),
sin repetir el recorte ni agregar margen al extremo derecho. La superficie GL
conserva su padding habitual de 12 dp dentro del contenido protegido.

Validación de esta corrección: `assembleDebug` correcto e instalación en emulador
Android 16/API 36. Matriz de 16 combinaciones: vertical/horizontal, gestos/tres
botones, sin recorte/con esquina emulada y claro/oscuro (Apariencia Sistema).
En cada combinación se comprobaron los cinco controles de navegación, encabezado,
lector HTML y superficie/controles de Luna interactiva mediante límites de ventana
y accesibilidad. Todos quedaron dentro de los insets reservados. El viewport del
lector conservó sus límites al desplazar el artículo; en horizontal alcanza el
extremo seguro derecho e inferior sin espacio sobrante, y el rail conserva sólo
sus 4 dp habituales superiores después del inset consumido. Sin capturas ni suites
integrales. Sonda externa y resultados ignorados en `.local-tools/edge-fix-20261108/`.
Se deja Luna interactiva horizontal con esquina emulada para revisión visual.

## Contenidos por tema — 07/11/2026

Los libros de acontecimientos abren el listado por ID temático y token de entrada,
con el origen contextual compartido. El lector conserva filtro, búsqueda y posición.
Detalles: [Temas educativos](content-topics-android.md).

## Eclipse específico desde acontecimientos — 05/11/2026

La acción de una tarjeta de eclipse navega con UUID e instante global, consulta
su fecha, restablece los filtros de Eclipses y abre la tarjeta correspondiente.
El foco se aplica cuando finaliza la carga; Atrás conserva la consulta del origen.
Contrato: [Tarjetas de acontecimientos](contrato-tarjetas-acontecimientos.md).

## Eventos lunares: origen de entrada y Hoy — 31/10/2026

Las entradas explícitas del índice, pestaña o barra/rail cuando su destino ya es
Eventos lunares llaman a `enterFromMenu`: fecha inicial de hoy según la zona del
observador, conservando período y categorías. `back()` y `applyRoute()` no llaman
a esa política. El receptor de navegación del calendario usa la fecha tocada;
las recomposiciones y la restauración no representan nuevas entradas del menú.

`LunarEventsScreen` mantiene fecha, Hoy, días, Ver y ayuda encima de la lista,
de modo que el foco recibido de un widget no esconda Hoy. El control se mantiene
visible y deshabilitado si el borrador ya corresponde a hoy; respeta la validación
existente del período y la disponibilidad del observador. Hoy aplica directamente
la fecha local y el período válido del campo Días, sin tocar las categorías ni
exigir Ver. La selección manual y Ver conservan su aplicación explícita.
`DateRangeControls.dateAction` es opcional; sus otros consumidores no cambian.

El borrador registra su fecha/origen de menú para restaurar el texto sin imponer
un borrador histórico sobre una entrada nueva. SavedStateHandle conserva fecha
aplicada, días y filtros. MainActivity conserva el token de entrada del widget en
su estado guardado: recrearla no reinterpreta el Intent antiguo como otro toque.
El foco del widget se invalida al entrar desde el menú. Las consultas en curso
con idénticos parámetros se reutilizan y Hoy evita repetir una consulta ya válida.
No se modifican widgets, cálculos ni selección astronómica.

Comprobaciones focalizadas: Debug compiló. En el emulador, tocar el 15/07/2019
en el widget abrió esa fecha y su encuentro con Nunki, manteniendo Hoy visible.
Abrir Ajustes desde el encabezado y volver mediante Atrás conservó la fecha;
entrar desde Eventos → Eventos lunares mostró el 31/10/2026 (día local actual).
Hoy actualizó sin Ver el período a 31 oct–6 nov y conservó siete días y solo
Encuentros; una nueva entrada del menú también conservó período/categoría.
El nodo del botón Hoy quedó deshabilitado cuando la fecha ya era la actual.
El diagnóstico Debug `lunar-navigation` pasó fecha por zona del observador,
restauración de fecha/días/filtros desde SavedStateHandle y recreación real de
MainActivity sin reaplicar la fecha histórica del Intent. No se cambió el reloj
ni la ubicación del dispositivo. Sin capturas, suites generales ni benchmarks.

## Formato superior vigente — 25/10/2026

### Controles temporales compartidos

`TemporalDateControl` aporta contenedor discreto y área táctil mínima de 48 dp. `DayTimeNavigation` se reutiliza en El cielo hoy y Esta noche (anterior/fecha/acción actual/siguiente), Luna interactiva (fecha y hora/Ahora) y la consulta de pasos de ISS/Tiangong (fecha/Hoy). Los callbacks y dominios siguen siendo propios de cada pantalla; la consulta de pasos no cambia el reloj de simulación orbital.

`DateRangeControls` unifica fecha inicial, días y acción «Ver» en Calendario y Eventos lunares, adaptando a dos filas cuando falta ancho o aumenta el texto. Calendario conserva 30 días fijos, selecciona la fecha inicial antes de aplicar y rotula el panel como «Día seleccionado»; Hoy y la ayuda se agrupan con los controles, sin una fila vacía para Actualizar. Eventos conserva la edición y validación de 1–366 días y sus filtros.

`CalendarDateDialog` ofrece calendario Material en español, selección de año y entrada manual opcional, respetando los límites de cada consumidor. Las fechas del selector se convierten en UTC solo como fechas civiles; la zona del observador sigue resolviendo los instantes. `LocalMomentDialog` combina calendario y reloj para Luna interactiva y conserva la validación existente de horas inexistentes/ambiguas, sin restablecer cámara ni zoom.

`TemporalMetricCard` separa hora principal y día secundario en salida/puesta de El cielo hoy y Anochecer/Amanecer. El instante explorado de El cielo hoy permanece únicamente en los detalles. No cambian búsquedas ni cálculos astronómicos.

Validación acotada: compilación debug correcta; tres pruebas de `SectionNavigationTest` y `NightBoundaryPresentationTest` aprobadas. Comprobación en teléfono de ambos formatos temporales, apertura del calendario/reloj, aplicación explícita de rango, navegación por noche y consulta de pasos independiente de la simulación. Revisión funcional mínima en temas claro y oscuro, sin capturas ni suites generales. No se añaden capacidades al período fijo del Calendario ni edición del reloj orbital.

Índices es la modalidad predeterminada cuando no hay una elección guardada; una elección explícita anterior se conserva. `ScreenHeadingBar` se sitúa fija bajo `NavigationHeader` y centraliza título, tipografía y retorno. `LocalScreenHeaderProvided` evita títulos y ubicaciones duplicados en el contenido; `ScreenHeadingOverride` permite que artículos y subpáginas de Sobre usen esa barra con su título y retorno existentes. Inicio conserva su composición. Este criterio sustituye las descripciones históricas incompatibles siguientes.

Trivias se incorpora a ambas modalidades de Explorar. Sus enlaces «Leer artículo» y los de las tarjetas editoriales de Inicio usan la ruta Contenidos existente y el origen contextual; cerrar el primer artículo devuelve la pantalla original sin seleccionar otra pregunta ni reiniciar la partida. Contrato e historial: [Trivias y curiosidades](trivias-android.md).

## Modalidades de secciones y recuperación — 24/10/2026

La preferencia `ObserverSettings.sectionNavigation` se guarda en el DataStore compartido mediante `ObserverCodec`, sin invalidar ubicación, notificaciones ni cálculos. Valores: Pestañas (`TABS`) e Índices (`INDEXES`, predeterminado). Se cambia en Ajustes → Apariencia → Navegación de secciones y se aplica inmediatamente. Su setter no llama al mantenimiento de ubicación/alarmas.

En Pestañas se conservan la barra inferior/rail y las pestañas horizontales de Eventos y Explorar. En Índices, cada pulsación inferior de Eventos o Explorar limpia los retornos y abre `index` de esa sección. `SectionIndex` ofrece las mismas pantallas y rutas; no crea ViewModels ni repositorios nuevos. Contenidos ya está implementado y se ofrece; Luna interactiva solo aparece si su motor está disponible.

Abrir una tarjeta índice reutiliza `navigate` y guarda el índice como origen. Flecha y Atrás de Android consumen el mismo retorno; una entrada contextual desde Inicio u otra pantalla conserva ese origen en lugar de forzar el índice. Sin un origen explícito, una herramienta en modo Índices vuelve a su índice. Cambiar de botón inferior no acumula historial. Al volver a Pestañas se eliminan los orígenes `index` y las páginas índice restantes se normalizan a las pestañas iniciales. Las claves guardables de las herramientas no cambian entre modalidades.

`design/NavigationCard` comparte Surface, icono, título, resumen y chevron entre índices, entradas de Sobre y acordeones de Ajustes; en estos últimos solo la cabecera alterna la expansión existente. `NavigationHeader` es fijo y contiene marca compacta, lema y acceso al lugar activo. `LocalAppHeaderProvided` evita repetir la marca dentro de Inicio, El cielo hoy y Eclipses. La portada editorial grande y sus fases siguen siendo exclusivas de Sobre.

**Recuperación Git:** se partió de `main` en `51ad7f5`, con 59 archivos modificados y 36 nuevos legítimos, sin conflictos. Se revisaron exclusiones, rutas generadas, posibles credenciales y conectividad de objetos Git. Se conservaron datos científicos y recursos de reproducción; APK, build, cachés, logs y configuración local quedaron fuera. El commit `c18aa0a` guarda el estado anterior y las exclusiones; etiqueta anotada `antes-rediseño-navegacion`. Implementación en `feature/navegacion-alternativa`. No se hizo push. Para inspeccionar o recuperar usar esa etiqueta; no ejecutar un reset destructivo sobre cambios posteriores.

Compilación debug y cuatro pruebas puntuales (`SectionNavigationTest`, `AppRouteTest`) aprobadas. Revisión mínima del emulador: navegación Pestañas → Esta noche; selector de Apariencia → Índices; Explorar → Planificador → flecha de retorno al índice; Inicio → enlace El cielo hoy → Atrás de Android devuelve Inicio con el mismo límite del enlace ([53,1347]–[521,1393] en ese escenario). Se comprueba persistencia al reiniciar la app y se deja Explorar en Índices. No se ejecutaron suites completas, benchmarks ni capturas.

## Navegación contextual compartida

Actualización del 24/10/2026, conforme a las reglas de presentación y validación del README.

`LunasApp` conserva la barra inferior y las pestañas como destinos principales. Sólo los
enlaces internos guardan un origen mediante `AppRoute` y `contextualOrigins`. Se admiten
retornos encadenados (Inicio → Eventos lunares → Fotografía). La flecha del encabezado
y Atrás de Android consumen el mismo origen. Usar la barra o una pestaña limpia esos
retornos, sin crear un historial de pulsaciones de pestañas.

Un `SaveableStateHolder` por clave de pantalla conserva scroll y estados guardables,
incluidas las expansiones de tarjetas. Los ViewModel existentes no se duplican.
Los recursos gráficos se siguen creando y liberando con el ciclo de vida existente;
no se mantienen mapas o simulaciones invisibles en ejecución para conservarlos.

Eventos: El cielo hoy, Esta noche, Eventos lunares, Eclipses, Calendario.
Explorar: Planificador, Fotografía, Luna de tu fecha favorita, Luna interactiva,
ISS y Tiangong, Contenidos (ya implementado). Planificador utiliza la misma pantalla
MapLibre y el mismo ViewModel; sus acciones contextuales llevan únicamente a Explorar.
Fotografía conserva su herramienta Esquema independiente del mapa geográfico.

`CardDetails` establece el orden compartido resumen → acciones → detalle. Lo utilizan
las expansiones generales, ayuda contextual, Eventos lunares, Eclipses, detalles de
Esta noche y Lo próximo. Los controles que ya estaban en el encabezado permanecen allí.
Cada tarjeta guarda su expansión independientemente; abrir una no cierra las demás.

Lo próximo utiliza `LunarEventAdditionalFacts` en modalidad en línea, sin la identidad
de la ficha autónoma ni repetir la explicación del resumen. Planificador y Fotografía
conservan sus acciones y datos; el icono de información sólo abre/cierra el detalle.
El enlace final «Ir a Eventos lunares →» abre el listado mediante navegación contextual.

Los enlaces contextuales no agregan cálculos, búsquedas ni dependencias. La preferencia de modalidad se describe arriba.

Verificación acotada: `assembleDebug` correcto y cinco pruebas JVM aprobadas
(`AppRouteTest`, dos; `LunarDetailPresentationTest`, tres). En el teléfono emulado,
el control de información de Lo próximo mantuvo los mismos límites antes/después
de expandir ([869,371]–[995,497] en ese escenario). El enlace general abrió Eventos
lunares con flecha; Atrás de Android devolvió Inicio con el mismo desplazamiento.
Se comprobaron Planificador primero en Explorar y Calendario después de Eclipses
en Eventos, sin Planificador. No se recorrieron las demás pantallas ni se generaron
capturas. Se dejó Inicio abierto.
