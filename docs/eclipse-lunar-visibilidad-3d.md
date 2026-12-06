# Visibilidad geográfica 3D de eclipses lunares

Implementación inicial del 27/11/2026; composición centralizada y publicación
comprobadas el 05/12/2026. Complementa la
[integración solar existente](eclipse-simulacion-web.md); las descripciones
históricas de botones con texto o de rechazo de eclipses lunares de ese documento
quedan sustituidas por el comportamiento descrito aquí.

## Integración y accesos

La entrada existente `eclipse-simulacion.php` admite los UUID solares de siempre
y selecciones lunares `id=lunar-AAAA-MM-DD`, con fecha del máximo **global UTC**.
La fecha lunar es una selección de presentación, no un nuevo UUID astronómico ni
una identidad ALSG. El servidor valida la fecha, el rango 1900–2050 y que exista
exactamente un eclipse ese día. Fechas mal formadas responden 400; días sin eclipse,
404. No hay herramienta experimental nueva, selector público, menú ni sitemap.

El helper común conserva su nombre histórico `renderSolarSimulationLink()` y
resuelve ambos tipos con `eclipseSimulationEntryForEvent()`. Todas las acciones
usan el globo SVG existente, `calendar-action context-action`, sin texto visible,
con `aria-label` y `title` «Simulación 3D». Se conserva el atributo histórico
`data-solar-simulation-id` para ambos tipos y la reapertura del modal al regresar.
Las tarjetas y las fichas no descargan geometrías ni Three.js. La disponibilidad
lunar no depende de las circunstancias locales; la solar sigue dependiendo del
catálogo y paquete ALSG existente.

Los accesos abarcan Eclipses, Eventos, portada (aviso, próximos eventos y eclipse
de esta noche), Esta noche y la ficha compartida. Se conservan el esquema lunar
atravesando la sombra, mapas NASA, contactos y circunstancias locales. El regreso
valida la consulta de Eclipses; sin contexto usa un intervalo de ±1 día, filtro
lunar/solar y visibilidad mundial. El fragmento permite reabrir la ficha correcta.

## Cálculo y representación

`includes/lunar-eclipse-simulation.php` solicita la composición completa mediante
`lunar-simulation` al propietario Aquellos Cielos, que calcula contactos y clasificación
mediante el mismo `LunarEclipseCalculator`. Reutiliza sólo los vectores terrestres del Sol y la Luna
de `SolarEclipseShadowGeometry`, calculados con las posiciones Meeus existentes.
No modifica clases del motor ni consulta FastAPI desde el navegador. No utiliza
la geometría de sombras solares para decidir visibilidad lunar.

El payload JSON incluido en la página contiene vectores cada 30 segundos desde
10 minutos antes de P1 hasta aproximadamente 10 minutos después de P4 y una serie
adicional con los contactos exactos. Sólo se genera al abrir la simulación.
No se persisten polígonos. Desde el 05/12/2026 se reutiliza la respuesta científica
exacta en cachés privadas por fecha y revisión del modelo, validada mediante el
contexto del propietario; nunca se reutiliza una máscara geográfica del navegador.
Se evita una llamada HTTP por muestra: una apertura fría requiere un POST de cálculo
y una repetida válida ninguno, además de la consulta pequeña de contexto.

`assets/js/solar-eclipse/lunar-visibility.js` construye una máscara efímera de
720×360 celdas, con la normal geodésica de cada lugar y su posición WGS84 a nivel
del mar. El centro lunar es visible cuando
`dot(moonPosition - observerPosition, geodeticNormal) > 0`. Esto incluye paralaje.
La unión de muestras de U2–U3, U1–U4 y P1–P4 asigna una única categoría por celda:

1. Totalidad visible (rosa), si existe alguna muestra visible de totalidad.
2. Parcialidad sin totalidad (ámbar), si existe alguna muestra parcial visible.
3. Sólo penumbra (verde), si existe alguna muestra penumbral visible.
4. Sin eclipse visible, sin color.

Se incluyen extremos exactos de los intervalos, además de las muestras regulares.
La clasificación se construye una sola vez y permanece fija al mover el tiempo.
Desactivar una capa sólo oculta su color: no reclasifica esos lugares como otra
fase. Las capas de totalidad y parcialidad quedan deshabilitadas cuando no existen.

El shader lunar evalúa el mismo horizonte WGS84 para el instante seleccionado:
borde blanco y realce blanco leve de la zona sobre el horizonte. Los vectores
solares animan día/noche por separado. La fase textual usa los contactos, sin
inferirla de la visibilidad del observador. No se confunde «totalidad visible»
con la franja estrecha de un eclipse solar: la totalidad lunar puede observarse
desde un hemisferio terrestre amplio y su unión temporal es aún mayor.

## Reutilización y archivos

- `eclipse-simulacion.php`: selección, validación y configuración de ambos tipos.
- `includes/lunar-eclipse-simulation.php`: adaptador lunar de posiciones/contactos.
- `includes/solar-eclipse-simulation.php`: disponibilidad, icono y retorno común.
- `includes/solar-eclipse-simulation-view.php`: plantilla y leyenda por tipo.
- `assets/js/solar-eclipse/viewer.js`: mismo globo, texturas, relieve, iluminación,
  rotación por arrastre/teclado, zoom, reproducción/pausa, velocidad y barra temporal.
  La rama lunar añade horizonte y seguimiento del hemisferio lunar. La cámara
  inicial queda desplazada del punto sublunar para mostrar también los límites.
- `assets/js/solar-eclipse/lunar-visibility.js`: máscara acumulada y fase lunar.
- `assets/css/solar-eclipse-simulation.css`: cuatro claves de leyenda lunar.
- `assets/css/styles.css`: tamaño del globo dentro del control de acción existente.
- `assets/js/eclipses.js`: reapertura de fichas lunares, conservando las solares.
- `index.php`, `cielo-de-esta-noche.php`: accesos en las superficies adicionales.
  Eclipses, Eventos y ficha usan los llamados ya existentes al helper común.
- `tests/lunar-eclipse-simulation.php`,
  `tests/lunar-eclipse-simulation-browser.py`: comprobaciones básicas.
  `tests/solar-eclipse-public-browser.py` adapta únicamente la expectativa del
  botón, que ahora contiene el icono y su descripción accesible.
- `AGENTS.md`: contrato permanente de visibilidad lunar y acceso común.

La API de distribución ALSG, el cargador, Worker, decodificador y todos los datos
precalculados solares permanecen sin cambios. La rama solar continúa leyendo sus
paquetes publicados, con la misma aproximación de iluminación por eje Besseliano.
Las comprobaciones iniciales no incluyeron despliegue ni escrituras en bases de
datos. La publicación del 05/12/2026 sí desplegó la composición centralizada,
compresión y caché; conserva los modelos y no modifica bases ni paquetes ALSG.

## Comprobaciones y límites

Comprobaciones básicas locales, sin auditoría de rendimiento:

- PHP dentro de `web-astro`; prueba lunar con `php -n`: total del 03/03/2026,
  parcial del 28/08/2026 y penumbral del 20/02/2027, paso temporal, validaciones,
  independencia de visibilidad local y regreso seguro. Horizonte contrastado con
  `EclipseTopocentricGeometry` en seis ubicaciones, incluidos polos y antimeridiano,
  diferencia inferior a 0,02° al máximo en los tres casos. Aprobado.
- Prueba de ficha compartida y asociación solar de 340 identidades con `php -n`:
  aprobadas. En ese modo sin extensiones aparecen los avisos esperados de conexión
  PDO/configuración no disponible; las comprobaciones de PHP base pasan.
- Chromium local, escritorio 1440×1000 y móvil emulado 390×844: total, parcial y
  penumbral; acceso de tarjeta, leyenda, regiones por tipo, fase al máximo y fuera
  del eclipse, movimiento del horizonte, reproducción/pausa, velocidad, barra,
  rotación, zoom, capas, seguimiento y regreso a ficha con NASA/visibilidad local.
  Seis recorridos aprobados, sin errores JS ni desbordamiento horizontal.
- Regresión solar con Chromium: ocho recorridos total/anular/parcial/híbrido en
  escritorio y móvil, apertura desde tarjeta/ficha y regreso, carga diferida,
  reproducción, zoom, seguimiento e iluminación previa. Aprobados, sin errores JS.
  Los wrappers de laboratorio general y piloto original también cargan correctamente.
- Sintaxis PHP de los archivos modificados y `git diff --check`: aprobados.
- Revisión visual mediante capturas locales en ambos tamaños.

La unión es un muestreo temporal de 30 s, con resolución gráfica de 0,5°; no
constituye un límite geográfico certificado. Se usa horizonte geométrico del
**centro** de la Luna, sin refracción, relieve del horizonte ni elevación del
observador. Las circunstancias locales existentes conservan su criterio de limbo
superior y refracción; una pequeña diferencia junto al horizonte es esperable.
La vista no garantiza detectar la tenue penumbra o vencer la luminosidad del cielo.
La oblicuidad del adaptador de vectores y del cálculo topocéntrico tiene una
pequeña diferencia ya existente, dentro de la tolerancia básica contrastada.

Requiere JavaScript y WebGL; conserva el mensaje integrado si no están disponibles.
El móvil fue emulado: no se probó un teléfono físico ni el hosting de producción.
No se hicieron auditorías de rendimiento, certificaciones astronómicas ni rondas
de optimización. Los límites históricos de precisión solar siguen vigentes.

## URLs locales

Base local existente: `http://192.168.1.74:18080`.

- Total: `/eclipse-simulacion.php?id=lunar-2026-03-03`
- Parcial: `/eclipse-simulacion.php?id=lunar-2026-08-28`
- Penumbral: `/eclipse-simulacion.php?id=lunar-2027-02-20`
- Listado: `/eclipses.php?filters_submitted=1&start_date=2026-03-03&end_date=2026-03-03&type_filter=lunar&visibility_filter=all`
- Solar de control: `/eclipse-simulacion.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5`
