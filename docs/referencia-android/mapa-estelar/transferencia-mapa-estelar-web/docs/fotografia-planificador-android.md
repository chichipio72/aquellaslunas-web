# Fotografía — Planificador lunar: Esquema

## Orientación de cámara — 01/11/2026

Fotografía refleja horizontalmente el plano ya orientado según el cenit local,
para representar la vista hacia el cielo de una cámara. Se proyectan juntos los
astros, la iluminación lunar y el horizonte; la inversión del arrastre usa la misma
transformación. Las demás escenas conservan su proyección anterior. Se verificaron
ambos hemisferios y los cuatro azimuts cardinales: altura creciente hacia arriba,
azimut creciente hacia la derecha, giro y proyección/inversa coherentes.

## Selectores con acontecimientos — 25/10/2026

Comparte `EventTemporalSelector` con Planificador, conservando calendario y reloj
manuales. Fecha, hora y «Ahora» quedan fijos bajo el encabezado y antes del esquema,
en coherencia con Planificador; los demás controles siguen debajo del visor.
Fecha ofrece hasta cinco acontecimientos reales de los 30 días siguientes
a la fecha elegida (desde ahora si es hoy): fases, encuentros, eclipses y luz cenicienta.
Reutiliza `ScreenSources.feed`, SQLite/cachés y `EventToolResolver`, fuera del hilo UI;
no rellena listas ni hace búsquedas nuevas al recomponer o abrir Hora.

Para encuentros propone la oportunidad local del resolvedor existente, diferenciada
de la hora del encuentro global. Para eclipses reutiliza circunstancias locales y
contactos; para luz cenicienta, referencia solar y oportunidad existentes. Sin instante
local adecuado la fecha sigue disponible pero no propone una hora: conserva la hora
manual del formulario. Las fases usan su instante real. Hora combina los tiempos del
acontecimiento/contexto con cruces del día civil, sin trasladar cruces de otra fecha.
La selección preserva sensor, focal, giro, guías, objetos y encuadre manual; no invoca
`enter`, no restablece la cámara ni cambia el renderizador.

Compilación debug aprobada. La prueba puntual verifica que un encuentro sin una
oportunidad local no genere una hora propuesta y que las fases conserven su instante.
La interacción de los selectores en emulador quedó pendiente por indisponibilidad
del dispositivo en ADB; no se iniciaron más recorridos ni se generaron capturas.

## Giro respecto del horizonte — 24/10/2026

El giro mostrado es relativo a la vertical local del instante y centro actuales: 0° nivela el horizonte geométrico. `PhotoFraming` recalcula la orientación de la base de proyección desde el cenit en cada composición y aplica después el giro del usuario; no conserva una corrección angular de un centro o instante anterior. Desplazar el encuadre o cambiar la hora conserva el centro elegido y el giro indicado, sin rotación oculta. No cambia efemérides, fase, orientación física ni diámetro lunar. Este criterio reemplaza la conservación de la orientación base descrita en el registro previo: se conserva el giro relativo elegido, no el ángulo absoluto respecto del norte celeste. Compilación debug y prueba puntual `PhotographyLevelTest` aprobadas (centro original, desplazamiento, cambio de cenit temporal; 0° y 23°).


## Luna fina y luz cenicienta: entrada contextual — 24/10/2026

Las oportunidades `EARTHSHINE` existentes (menguante matutina y creciente vespertina) incorporan `solarReference`, un cruce solar real del día y período del candidato, y la ubicación del cálculo. No se agregan detectores ni se cambia la selección de oportunidades. En esta implementación las tarjetas de Luna fina pertenecen a esta misma familia; no existe un detector independiente de crecientes sin oportunidad de luz cenicienta.

`lunarToolRequest` conserva el ID de la ventana y pasa el instante solar como referencia, coordenadas, elevación y zona IANA. Planificador geográfico abre en ese instante por la ruta compartida de Explorar. Fotografía mantiene la referencia y el desplazamiento entero en minutos: busca el instante más cercano, muestreando cada minuto dentro de ±90 minutos y de la misma fecha local, que cumpla `altura topocéntrica geométrica − diámetro topocéntrico aparente / 2 ≥ 0,05°`. El margen es geométrico, no una predicción de detectabilidad ni de obstáculos. En empates se prefiere después del ocaso para creciente y antes del amanecer para menguante. Si el instante solar ya cumple, no se desplaza; si ninguno cumple, se conserva exactamente ese instante y la posición real, aunque el disco esté bajo el horizonte. No se aplican márgenes fijos de tiempo, refracción ni búsquedas orbitales nuevas.

La entrada usa la escena compartida y activa el horizonte por defecto. `AstronomicalSceneView.showUnlitMoonOutline` permite un contorno de 0,6 dp al 28 % de opacidad exclusivamente en este contexto. La zona no iluminada usa el fondo del visor, sin brillo añadido. Se conservan fase, orientación topocéntrica, escala angular, focal, sensor y encuadre existentes. Las otras escenas mantienen su apariencia anterior.

El regreso reutiliza las rutas de origen y el `SaveableStateHolder` ya existente; la lista y la expansión conservan sus claves por ID. No modifica ubicación global, lugares guardados ni notificaciones. La ubicación del contexto debe coincidir con la activa para ofrecer el acceso; sin referencia solar no se muestran las herramientas.

Validación: compilación debug y cuatro pruebas puntuales `EarthshineToolTest` aprobadas: horarios solares reales de mañana/tarde, parámetros, disco completo, margen, búsqueda acotada, medianoche y fallback. Revisión mínima en emulador aprobada: tarjeta menguante del 7/11/2026 → Planificador de Explorar a las 05:47:00 (amanecer real), regreso a la lista en la misma posición; tarjeta creciente del 10/11/2026 → Fotografía/Esquema con referencia y hora mostrada 19:32:05 (ocaso real, desplazamiento cero porque el disco ya cumple). Se deja la lista filtrada por Luna fina con una tarjeta expandida. No se ejecutaron recorridos exhaustivos ni se generaron capturas.

## Refinamiento vigente (24/10/2026)

Se aplican los criterios generales de público, comunicación, alcance y validación del
[README](../README.md#interfaz-y-experiencia-de-usuario). Este apartado reemplaza las
conductas anteriores incompatibles descritas en el registro inicial de abajo.

- El visor reserva permanentemente el 38 % de la altura disponible. Conserva la
  última composición durante el cálculo; el progreso ocupa una franja fija y los
  avisos quedan después del deslizador. No se desmonta el Canvas por cambios de hora.
- El desplazamiento temporal toma el último valor cada 80 ms; los cálculos anteriores
  se cancelan y una generación más la identidad temporal impiden publicar resultados
  superados. Cámara, sensor y gestos siguen recomponiendo geometría sin efemérides.
- La entrada directa prepara una sola escena por ingreso: pareja con el candidato
  destacado observable más cercano a menos de 10°; en su ausencia, Luna baja con
  horizonte o Luna alta a 600 mm. Usa los cinco planetas y cinco estrellas destacados
  ya existentes, exige altura positiva y no consulta estrellas arbitrarias.
- El encuadre compartido incluye los discos completos y aplica el margen existente
  del 82 % para la focal. Con pareja baja, el horizonte se incluye si conserva esa
  proporción de la escala disponible para la pareja. Sensor y orientación participan
  de la focal; no hay un valor universal independiente del equipo.
- Si la Luna está bajo el horizonte, busca la próxima salida en hasta 35 días,
  dentro de 1900–2050, y avanza por minutos hasta comprobar que el limbo inferior
  geométrico supera el horizonte con margen. No supone un retraso fijo desde la
  salida aparente. Si no puede preparar la escena, muestra un problema real y deja
  elegir otra fecha/hora; no inventa una salida.
- La inicialización fija centro y orientación. Cambiar la hora mueve los astros,
  sin mover la cámara ni cambiar focal u horizonte; cambiar sensor modifica el campo
  óptico sin recentrar. Activar explícitamente Centrado o Restablecer siguen siendo
  acciones del usuario. Reingresar desde el menú genera una escena actual nueva.
- **Entradas con contexto:** la primera entrega agregó `PhotographyEntry` sin
  accesos desde otras pantallas. La navegación contextual posterior ya conecta las
  tarjetas reales; su contrato y validación vigentes se describen a continuación.
- El resumen Sol/Luna reutiliza `design/SunMoonSummaryBlock` con el Calendario:
  alturas iguales, horarios destacados y duración solar en el encabezado. La capa
  compartida solo recibe cadenas y acciones; cada pantalla conserva sus cálculos y
  formatos. Tocar Salida/Puesta en Fotografía conserva el salto al evento.
- Distancia focal: título y valor discreto en mm, sin campo editable ancho; conserva
  el deslizador logarítmico 1–3000 mm y redondeo entero. Sensor/tamaños personalizados,
  orientación y guías siguen en el DataStore existente; la focal es de la escena y
  ya no se restaura/escribe como preferencia de equipo. Ese refinamiento visual no
  alteró Planificador; su entrada contextual se incorporó en la entrega siguiente.

### Archivos y validación de este refinamiento

Producción: `photography/PhotographyScreen.kt`, `PhotographyViewModel.kt`,
`PhotographyData.kt`, `PhotographyPreferences.kt`, `design/SunMoonSummaryBlock.kt`
y la delegación visual de `calendar/CalendarScreen.kt`. Pruebas:
`PhotographyTest.kt`, `PhotographyRefinementProbe.kt` y registro de su modo en
`MoonRendererInstrumentation.kt`.

Compilación debug y APK de pruebas correctas. Ocho pruebas unitarias de Fotografía:
óptica/proyección existentes, selección observable, prioridades alta/baja/próxima
salida, margen de discos y ajuste a sensores/orientaciones. Comprobación en
`emulator-5554`, temas claro y oscuro, sobre pantalla/modelo de producción: visor
904 px estable durante arrastre real del deslizador, 14 actualizaciones durante el
gesto en cada tema, resultado final del instante solicitado y conservación de centro,
rotación, focal y horizonte manuales. Bloques paralelos de 127 px iguales, sin
superposición; recepción completa de escena explícita; nueva escena al reingresar;
sensor personalizado 27×18 recuperado por una instancia nueva desde DataStore;
control focal y salto al horario solar desde el resumen comprobados.
Preferencias globales intactas y equipo original restaurado tras el ensayo.
Sin capturas, suites completas, commit ni push. La comprobación de disposición usa
medidas y accesibilidad; no certifica una inspección exhaustiva de píxeles.

## Navegación contextual a las herramientas — 24/10/2026

Este apartado es la referencia compartida de Android para los accesos a Planificador
y Fotografía. Sustituye la ausencia de accesos documentada en las entregas iniciales.
La implementación web tiene su propio contrato HTTP en
`docs/funcionalidades-y-motor.md`, apartado «Navegación contextual a herramientas»,
del repositorio web; Android no depende de esas URLs ni del servidor.

### Orígenes y disponibilidad

Las acciones se integran en los cruces lunares de Inicio, sus encuentros destacados,
«Lo próximo», las tarjetas de Eventos lunares y Eclipses y los encuentros de Esta
noche. En Esta noche, los cruces también tienen acciones dentro del detalle lunar
existente. No se agregan accesos para fases, ápsides, nodos, libraciones, ejemplos
DEMO ni objetos sin soporte. La preferencia de visibilidad de planetas se respeta.

`navigation/EventToolContext.kt` centraliza `EventToolRequest`, `EventToolContext`
y `EventToolResolver`. La solicitud conserva ID, instante de referencia, observador
completo (coordenadas, elevación y zona IANA), tipo y objeto cuando corresponde.
`EventToolActions.kt` resuelve la oportunidad fuera del hilo principal, admite
cancelación y usa un caché acotado por solicitud y observador. Mientras no haya una
resolución válida no ofrece acciones; descarta contextos de una ubicación anterior.
No infiere el tipo de cruce ni el objeto a partir de títulos o textos formateados:
`CalculatedLunarItem.horizonEvent` conserva el evento tipado de la fuente.

### Selección temporal y recepción

- **Planificador:** `PlannerViewModel.enter(context)` recibe la ubicación de trabajo
  y el instante de referencia exactos. Conserva segundos y offset horario durante
  activación y Aplicar, sin sustituirlos por la hora actual ni redondearlos al minuto.
- **Salida/puesta en Fotografía:** la referencia y hora base son el cruce original.
  Se busca hacia adelante en salidas y hacia atrás en puestas, en pasos de un minuto,
  hasta aproximarse a 3° de altura geométrica. El minuto se calcula para esas
  coordenadas, no se utiliza una demora fija. Si no llega a 3°, se usa la mayor
  altura muestreada dentro de esa aparición y del límite de 18 horas. Los cruces
  diarios del motor delimitan la aparición; se valida el evento de origen antes
  de buscar. No se salta a otra salida o puesta.
- **Conjunción:** reutiliza `ObjectObservabilityService` y
  `ObjectObservationRules.photograph()`: Luna y objeto al menos a 3°, Sol a −3° o
  menos y separación de hasta 10°. Si el instante de referencia no cumple, busca
  el instante válido más cercano en ±24 horas, con muestras de cinco minutos y
  refinamiento de la frontera. Sin oportunidad, no aparecen acciones.
- **Eclipse:** exige visibilidad local conocida y ventanas no vacías del repositorio
  existente. Usa el máximo local disponible (o el global) dentro de una ventana;
  si queda fuera, elige el punto válido más cercano. No aplica el desplazamiento
  de 3° a eclipses. Un máximo local es la referencia cuando se entra desde su
  tarjeta de Eclipses; las tarjetas del catálogo global conservan su referencia
  publicada. No se modifica el cálculo de contactos ni la geometría del eclipse.
- **Referencia frente a observación:** en conjunciones/eclipses, Fotografía conserva
  la referencia del evento pero toma el instante observable como base, con offset
  inicial cero. En salidas/puestas usa base + `timeOffset` en tiempo transcurrido.
  El rango habitual de ±120 minutos se amplía cuando hace falta alojar el offset
  inicial. Fecha, segundos y zona se conservan al cruzar medianoche.

`PhotographyViewModel.enter(context)` reutiliza `PhotographyEntry`; esta entrada
explícita tiene prioridad sobre las reglas de ingreso directo por menú. Compone
una sola vez el encuadre con el sensor guardado, los objetos y el horizonte del
contexto. El catálogo existente aporta cualquier estrella seleccionada aunque no
pertenezca a la lista corta de sugerencias iniciales. El visor y la hora mostrada
consumen el mismo instante efectivo; el evento sigue visible como referencia al
explorar con el deslizador. No se añade un simulador de eclipses a Fotografía.

`LunasApp` aloja el enrutamiento compartido y guarda el origen de un acceso
contextual: Atrás regresa a esa pantalla. La selección manual de destinos/pestañas
conserva la navegación habitual. Los dos modelos trabajan con el contexto recibido
sin escribir `ObserverStore`, duplicar lugares, cambiar la ubicación global ni
modificar suscripciones o programación de avisos. El dominio de estos accesos es
1900–2050, correspondiente al admitido por las dos herramientas.

### Evidencia de la implementación

La entrega compiló debug y su APK de instrumentación. Pasaron 21 pruebas unitarias
acotadas: 7 de `EventToolContextTest`, 8 de `PhotographyTest` y 6 de `PlannerTest`.
Cubren altura calculada en salida/puesta, medianoche, aparición rasante de Tromsø,
conjunciones con máximo no observable, ausencia de oportunidad, ventanas de eclipse,
ubicaciones desactualizadas, precisión de contexto y selección de estrellas.

La sonda `EventToolNavigationProbe` (`event-tool-navigation`) pasó en el emulador:
acciones reales desde Inicio, Eventos lunares, Eclipses y Esta noche; instante exacto
al abrir Planificador y pulsar Aplicar; referencia, offset y escena de Fotografía;
regreso a cada origen y comparación de preferencias globales, suscripciones y
recordatorios antes/después, sin cambios. No hubo capturas ni suites completas.
El APK final para el emulador se empaquetó para x86_64 por espacio disponible, sin
cambiar la configuración de compilación del proyecto. Esta evidencia corresponde
a la entrega del 24/10/2026; no implica una nueva validación científica exhaustiva
ni una comprobación sistemática de temas o dispositivos.

## Registro inicial: alcance y referencia web (21/10/2026)

Implementación nativa en Explorar → Fotografía. Únicamente **Esquema**, sin Simulador
de cielo y sin modificar Eventos → Planificador. Investigación por SSH en lectura:
`fotografia.php`, `includes/photography-geometry.php`, `includes/photography-scene.php`,
`assets/js/photography-planner.js`, `assets/css/photography.css` y
`tests/photography-planner.php` de `/srv/proyectos/astronomia/web`.

La web combina un esquema SVG con controles de instante, cámara y elementos. El
simulador 3D es otro modo: sus texturas y globo no son necesarios para Esquema.
En móvil el visor permanece visible y los controles se recorren debajo. Ofrece
sensor, focal logarítmica, orientación, giro, tercios, centrado, arrastre, zoom,
elementos cercanos, horizonte y sugerencias de focal. Guarda equipo/guías en
localStorage y parámetros de sesión en URL. También existen variantes editoriales,
referencias fotográficas y contextos especiales que no forman un catálogo Android offline.

## Implementación y responsabilidades

- `photography/PhotographyData.kt`: cámara óptica, repositorio de efemérides y
  composición del encuadre. No contiene otra proyección o renderizador.
- `PhotographyViewModel.kt`: observador compartido, tiempo, selección y cámara de
  esta herramienta. Cálculos en `Dispatchers.Default`, cancelación y debounce 180 ms.
- `PhotographyPreferences.kt`: DataStore exclusivo de equipo y guías; no duplica
  persistencia de ubicación. Escritura agrupada a 400 ms.
- `PhotographyScreen.kt`: visor fijo oscuro en ambos temas, controles nativos,
  arrastre y pellizco, navegación Explorar e inferior existentes.
- `MainActivity.kt` y `LunasApp.kt`: habilitación de Fotografía y ciclo de vida.

Reutilización real: `AstronomicalScene`, `SceneObject`, `SceneObjects.moon`,
`SceneFrame`, `SceneViewport`, `GnomonicProjection`, `SceneDisk`,
`AstronomicalSceneView`, superficie científica oscura, componentes de diseño,
`ObserverStore`, `PlannerClock`, `Astronomy` y `ObjectEphemeris` existentes.
El estado/control de Fotografía no depende del de Luna interactiva ni de conjunciones.
No se usa OpenGL ni se duplican texturas o cálculos de fase/orientación.

El disco geométrico compartido muestra fase, tamaño angular y orientación del limbo
reales. No pretende representar relieve o accidentes de la superficie; la libración
no tiene rasgos de textura que desplazar en este modo esquemático.

## Parámetros y comportamiento

- Sensores: Full Frame 36×24; APS-C 23,5×15,6; Canon 22,3×14,9;
  Micro 4/3 17,3×13; 1 pulgada 13,2×8,8; personalizado 1–100 mm por lado.
- Focal 1–3000 mm, inicial 200 mm; escala logarítmica. Campo óptico
  `2 atan(dimensión/(2 focal))`. Vertical intercambia dimensiones, sin deformar astros.
  La focal editable se expresa en milímetros enteros: teclado, deslizador, pellizco
  y sugerencias aplican valores enteros. Preferencias antiguas fraccionarias se
  redondean al leerlas. La focal máxima se muestra redondeada hacia abajo para
  no exceder el encuadre; los campos angulares conservan decimales.
- Giro −45° a +45°. Cenit local como referencia de arriba, con convención de
  giro de cámara; no altera posiciones celestes. En el cenit exacto la referencia
  azimutal de arriba es singular, como en cualquier encuadre de horizonte local.
- Fecha 1900–2050; hora base local, Ahora, desplazamiento −120/+120 minutos y
  accesos a salida/puesta solar/lunar del día. Saltos conservan hora al minuto.
  Zona IANA del observador; horas inexistentes rechazadas y horas repetidas con
  elección explícita de offset. El desplazamiento expresa tiempo transcurrido.
- Tercios y centrado independientes. Arrastre conserva dirección; cambiar focal,
  sensor, giro o elementos no reinicia el encuadre manual. Un cambio temporal
  vuelve a centrar solamente si Centrado está activo. Restablecer recupera focal
  inicial de la sesión y giro cero; conserva dirección cuando Centrado está apagado.
- Candidatos reales: Mercurio, Venus, Marte, Júpiter, Saturno y Aldebarán, Pólux,
  Régulo, Spica, Antares del catálogo validado. Se ofrecen a ≤10° de la Luna o si
  ya estaban seleccionados. No son predicciones de visibilidad meteorológica.
- Horizonte ofrecido a altura lunar ≤20° o mientras esté seleccionado.
- Focal máxima para incluir los discos seleccionados y punto de horizonte;
  sugerencia al 82 % para dejar margen. Arrastre puede cambiar esta sugerencia.
  No se aplica una sugerencia fuera del dominio permitido.
- Avisos útiles: Luna bajo horizonte, nombres fuera de encuadre, objetos muy bajos
  y seguridad solar. No hay datos DEMO ni secciones pendientes vacías.

Equipo, orientación y guías sobreviven al cierre. Fecha, giro, objetos y encuadre
manual permanecen en el ViewModel durante navegación, no se exportan a URL ni se
restauran tras muerte del proceso. Ubicación y zona se obtienen del almacén común.
Un cambio de observador invalida la escena y restablece el instante para ese lugar.
El repositorio conserva el último instante compatible y hasta cuatro días de eventos;
focal, gestos y guías recomponen geometría sin consultar efemérides.

## Extensiones compartidas y diferencias

`SceneLayers.thirds` y `SceneLayers.horizon` son optativas. `SceneCompositionGeometry`
recorta la región bajo horizonte en el mismo plano gnomónico; puede recortar el disco
lunar sin dibujar suelo. `SceneViewport.unproject` sirve al arrastre. El visor acepta
gestos y descripción accesible externos. Conjunciones conserva defaults y autoencuadre.
`ObserverSkyFrame` adapta la rotación HOR→EQD ya existente del proveedor para obtener
cenit y punto de horizonte compatibles; no cambia algoritmos orbitales.

Diferencias deliberadas respecto de web:

- Proyección gnomónica común, equivalente a cámara rectilínea ideal, en vez del
  posicionamiento angular plano de la web. Cerca del eje las diferencias son pequeñas;
  en campos amplios pueden ser apreciables. FOV manual admite hasta 179° para
  sensores/focales extremos; autoencuadre de conjunciones sigue limitado a 120°.
- Horizonte **geométrico de 0°**, etiquetado así. No reproduce la corrección de
  refracción estándar de −34′ de la web, obstáculos ni horizonte topográfico.
  El recorte lunar se aplica aunque se oculte el suelo. No se falsea una salida aparente.
- Se informa el nombre de objetos fuera del cuadro; no se añaden flechas de borde.
- Los atajos solares nativos están disponibles cuando existe el evento, sin el
  condicionamiento adicional web de Luna visible durante ese atajo.
- Selección nativa de fecha/hora en vez de formularios HTML; visor acotado al 38 %
  de la altura disponible, controles inferiores desplazables.

## Pendientes y límites

No se implementan variantes editoriales/referencias fotográficas de base web, enlaces
de composición compartibles ni contexto fotográfico especial de eclipses. No se inventa
su equivalente ni se simula un eclipse. Refracción/obstrucciones exigirían una capa
definida y validada aparte. No simula óptica real, distorsión, exposición, seeing,
meteorología, contaminación lumínica ni exactitud fotográfica subpíxel.
Las estrellas conservan la cobertura y límites del catálogo existente. Si falla un
objeto se indica disponibilidad parcial; nunca se sustituye por posición sintética.

## Validación acotada

`assembleDebug` correcto. `PhotographyTest` (5) y `SceneTest` (12): 17 pruebas,
sin errores ni fallos. Cobertura: FOV de referencia web Full Frame/50 mm
(39,5978° × 26,9915°), seis sensores y focales extremas, intercambio vertical,
escala común e inversa gnomónica, cenit arriba con efemérides reales, reutilización
de instantánea al editar cámara, horizonte/recorte opcional sin alterar escena por
defecto, arrastre con giro/cruce de AR, límites de entrada y horas DST omitidas/repetidas.
Se compararon fórmulas y valores de los tests web; no se ejecutó su suite PHP
(la mini PC no dispone del intérprete CLI). Esto no es una nueva validación orbital.

Revisión funcional en teléfono oscuro mediante controles y árbol de accesibilidad,
sin imágenes ni capturas. El Canvas se comprueba numéricamente con las pruebas;
esta revisión no certifica una inspección visual exhaustiva de sus píxeles.

Casos comprobados en `emulator-5554`: entrada inicial con Luna bajo el horizonte;
atajo al 21/10/2026 19:13 local (altura lunar 50,9°, iluminación 80,2 %); sensor
horizontal/vertical intercambia 10,29°×6,87° y 6,87°×10,29° a 200 mm; arrastre
con aviso de objeto fuera de campo; edición inválida de 3001 mm mantiene la última
focal válida y muestra error, 200 mm se aplica; giro/restablecimiento; preferencias
de equipo conservadas tras reinstalar sin borrar datos.

El 24/10/2026 a las 19:13 se ofreció Saturno a 9,1°. Su selección produjo una focal
máxima de 86,5 mm y sugerencia de 70,9 mm, aplicada a un campo 28,48°×19,20°.
Se comprobó desplazamiento +37 min → 19:50, navegación a Luna interactiva/Atrás y
retorno con parámetros conservados. Sin errores AndroidRuntime durante la revisión.
La última compilación, incluida la corrección de edición del campo numérico, pasó.
Queda Fotografía → Esquema abierta en oscuro, con la composición Luna–Saturno.
