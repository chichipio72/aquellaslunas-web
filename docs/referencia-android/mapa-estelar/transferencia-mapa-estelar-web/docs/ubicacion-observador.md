# Ubicación del observador

## Resolución horaria vigente — 02/11/2026

Los puntos nuevos consultan `/astro/android/v1/timezone` en el hosting público;
las ubicaciones guardadas conservan IANA y continúan funcionando offline. Ajustes,
selector de mapa y marcador temporal del Planificador permiten elegir manualmente
una zona válida, incluso durante una consulta o sin conexión. Un cambio de punto
cancela el anterior y nunca reutiliza su zona silenciosamente. La zona del teléfono
sólo se propone para confirmación en una adquisición automática.

Se elimina el dataset geográfico Android y exclusivamente su caché ZIP conocida.
Los cálculos astronómicos y las reglas civiles de `ZoneId` permanecen locales.
El Planificador no escribe el lugar temporal en las preferencias globales.
Contrato, mediciones y límites: [Optimización horaria](optimizacion-zonas-horarias.md).
Los apartados fechados anteriores describen las implementaciones previas.


## Ajuste de formularios para prueba cerrada — 30/10/2026

La tarjeta desplegable Ubicación presenta primero la sección automática: obtener,
datos del candidato y guardar, antes de lugares guardados y controles manuales/mapa.
Sus opciones avanzadas permiten corregir nombre, altura y zona sin obligar a recorrer
el formulario manual. La adquisición sigue siendo una sola medición explícita.

Manual exige sólo coordenadas al usuario: nombre predeterminado «Lugar de observación»
y altura predeterminada 0 m, ambos modificables. Guardar queda junto a las coordenadas.
El mapa permite guardar desde su pie, con la zona del punto actual; no se aplica una
zona resuelta para coordenadas anteriores. El selector IANA manual sigue siendo avanzado.
El resolver geográfico offline, los cálculos y el esquema de persistencia no cambian:
si no hay zona inequívoca (océano/frontera/error), se conserva el borrador y se ofrece
la selección avanzada existente, sin inventar una zona ni guardar datos astronómicos
con un huso incorrecto.

También se corrige el origen de etiquetas inglesas del visor de escena en su capa de
presentación: `CelestialNames` conserva los nombres españoles ya usados en otras vistas
y cubre los siete planetas; Fotografía, textos/detalles de encuentros y avisos usan
el mismo criterio, incluyendo Urano/Neptuno.
Los identificadores del motor y los nombres propios del catálogo no se traducen de nuevo.

Validación acotada: compilación Kotlin y pruebas `RealSceneComposerTest`,
`ObserverSettingsTest`, `CoordinateTimeZoneResolverTest` aprobadas. No se ejecutaron
pruebas generales ni benchmarks. Con autorización posterior explícita se generó e
instaló únicamente APK debug en el emulador API 36.1; no APK Release ni AAB nuevo.
Comprobación de controles por accesibilidad, sin capturas: ubicación automática
medida y guardada con zona Buenos Aires; manual con sólo coordenadas, nombre por
omisión, altura 0 y zona Asia/Kathmandu; edición opcional a 250 m; mapa con guardado
directo, altura 0 y Europe/London. Lectura de DataStore confirma esos valores y que
Casa se conservó. La app actualizada muestra «La Luna junto a Marte» y «La Luna junto
a Júpiter»; se comprobó después de la compilación debug final. Se retiraron los dos
lugares temporales mediante la propia interfaz y queda abierta la tarjeta Ubicación.

## Arquitectura

La configuración se comparte mediante `ObserverStore`, que utiliza una única instancia
por proceso de Preferences DataStore (`observer.preferences_pb`, almacenamiento privado).
Contiene un esquema versionado con el modo seleccionado, el registro manual y el último
registro automático confirmado. Cada registro conserva nombre, coordenadas, elevación y
zona IANA; el automático agrega fecha de medición y precisión horizontal informada.
El mismo DataStore conserva ahora `AppearanceMode` (Sistema por omisión, Claro, Oscuro);
los registros anteriores sin ese campo conservan compatibilidad.
Cambiar de modo no elimina el registro del otro modo. Los errores de adquisición o de
escritura no reemplazan una ubicación válida por ceros ni por una ciudad predeterminada.

`ObserverSettings.kt` contiene validación y serialización independientes de Android.
Se reutiliza `ObserverProfile` y el contrato `ObserverProvider` existente para entregar
una instantánea inmutable a `HomeRepository`. `HomeViewModel` observa la selección de
DataStore, cancela resultados pendientes y recalcula con el nuevo observador. Mientras
cambia de observador se retira la instantánea anterior para no atribuir datos al lugar
equivocado. El motor y sus módulos siguen sin dependencias Android ni modificaciones.

La instancia de `ObserverStore(applicationContext)` también puede usarse desde futuros
widgets y tareas **en el mismo proceso**. Si se agregan procesos Android separados habrá
que adoptar explícitamente MultiProcessDataStore; esta entrega no lo necesita.

Una instalación nueva no tiene observador. Inicio ofrece «Configurar ubicación», sin
solicitar permisos y sin asumir Buenos Aires. La ubicación temporal de la entrega
anterior no se migra como si hubiera sido elegida por el usuario.

## Modos y permisos

- Manual: latitud entre −90 y 90 y longitud entre −180 y 180 obligatorias.
  El formulario permite omitir nombre (guarda «Lugar de observación») y altura
  (guarda 0 m). Si se ingresan, nombre de hasta 80 caracteres y elevación sobre el
  nivel del mar entre −500 y 10.000 m (rango del motor). Se admite
  coma o punto decimal y se rechazan vacíos, NaN e infinitos. La zona se resuelve
  por coordenadas; si falla, se ofrece selección IANA avanzada.
- Automático: el botón «Obtener ubicación» solicita permisos de primer plano, tanto
  aproximado como preciso. No se pide permiso al iniciar ni acceso en segundo plano.
  Se usa `LocationManager` de Android, sin Play Services ni servicios nuevos.
- La adquisición termina con el primer resultado válido, al cabo de 20 segundos o
  cuando la actividad sale de primer plano/se abandona Configuración. Se retiran los
  listeners. No hay seguimiento permanente ni actualización GPS al volver a Inicio.
- Se aceptan resultados de hasta dos minutos según el reloj monotónico. Los resultados
  automáticos nuevos son candidatos: se revisan y guardan desde su propia sección,
  con zona resuelta antes de guardarlos. Nombre y elevación se pueden ajustar
  opcionalmente. La fecha de medición guardada permite reconocer ubicaciones antiguas.
- La denegación de permisos, proveedores no disponibles, ubicación desactivada y tiempo
  de espera agotado se comunican en pantalla. Hay accesos a los ajustes de Android y
  siempre se puede volver al modo manual. La última ubicación guardada no caduca
  automáticamente: queda disponible offline, identificada como guardada y con su fecha.

Android puede informar altura elipsoidal WGS84, que no debe confundirse con elevación
sobre el mar. En API 34+ se utiliza la altura MSL cuando existe y está dentro del rango
del motor. Si no existe, se propone **0 m con una advertencia explícita**, para que el
usuario confirme o corrija la elevación antes de guardar. No se aplica una corrección
de geoide ficticia. La precisión horizontal es la informada por Android, no una garantía.

## Configuración actual: zona, mapa y apariencia

La resolución coordenadas → IANA funciona offline en ambos modos. Se reutiliza el
conjunto `timezones-1970` ya utilizado en la web, exportado exclusivamente en lectura
mediante `ssh mini`, sin modificar servidor ni bases. No se usa la zona del teléfono,
la ciudad más cercana ni longitud/15. Los identificadores completos, incluidos
`America/Argentina/Buenos_Aires` y otros con varios segmentos, pasan la validación
existente de `ZoneId`; no se encontró una expresión regular que los restringiera.

`CoordinateTimeZoneResolver` consulta el índice espacial y, donde corresponde,
polígonos/multipolígonos con huecos. La conversión conserva las coordenadas originales.
Ambigüedad en fronteras, polos, océanos sin zona regional, datos dañados o identificador
no disponible en la tzdb local producen resolución no disponible: no se inventa un
huso fijo. Se ofrece el selector avanzado, manteniendo coordenadas y último observador.
Una zona resuelta corresponde al par de coordenadas del borrador; al editarlo no se
arrastra una zona vieja mientras termina la nueva consulta. La cancelación descarta
resultados tardíos. Resolver e instalar el recurso de consulta ocurre en IO.

Los cálculos y formatos siguen recibiendo `ObserverLocation.zone`, con las reglas
históricas/DST de `java.time.ZoneId`, no un desplazamiento congelado. El conjunto
geográfico representa regiones equivalentes desde 1970; no reconstruye fronteras
horarias históricas anteriores. Las reglas de cada identificador son las de la tzdb
del dispositivo; ambos conjuntos pueden necesitar actualización con el tiempo.

### Procedencia, licencia y costo de almacenamiento

- Límites: timezone-boundary-builder / OpenStreetMap, ODbL.
- Datos codificados: node-geo-tz, commit `ed663141f27ffa7057c3cfd1a1c7438150631e9f`.
- Lector de origen: mamluk/geo-tz 0.2.1, MIT; el exportador usa el lector PHP existente.
- `assets/timezones/`: `SOURCE.json`, `NOTICE.md`, licencia MIT y `DATA_LICENSE` ODbL.
- `tools/import-timezone-polygons.py` reproduce la exportación de lectura. El resultado
  es un archivo ZIP de fragmentos GeoJSON gzip, sin simplificar geometrías: 43.022.682
  bytes (~41,03 MiB). Se incluye completo en el APK. Una copia desechable versionada
  en caché permite consultas aleatorias; se recrea si Android elimina esa caché.
- La importación no agrega dependencia de biblioteca, endpoint remoto, servicio de
  pago ni sincronización. Los datos derivados y las licencias están en el APK; el
  conjunto completo puede extraerse y regenerarse con el script documentado.

### Mapa manual

`LocationMapPicker` mantiene un borrador separado de DataStore. Permite desplazamiento,
zoom, toque para marcar, usar el centro, coordenadas editables y zona resultante.
En Configuración, «Guardar ubicación» en el pie del diálogo guarda directamente
con zona resuelta para ese punto (o la modificación avanzada explícita), sin regresar
al formulario para una segunda confirmación. Cancelar no altera el observador.
El componente conserva «Confirmar punto» como contrato predeterminado para sus
usos diagnósticos. Se reutilizan MapLibre
Android 12.0.1, el inicializador HTTP y `OsmInteractiveMap` del Planificador. No se
incorpora ninguna dependencia cartográfica nueva ni se cambia su política de red.

MapLibre es BSD-2-Clause. Las teselas OpenStreetMap requieren Internet y atribución,
respetan su caché HTTP y no se descargan regiones ni se hace precarga masiva. No hay
clave ni tarifa incorporada; el servicio comunitario no garantiza disponibilidad y
su política puede exigir cambiar de proveedor a mayor escala. Ante error o ausencia
de conexión quedan disponibles las coordenadas, el resolver horario local y la
ubicación anterior. La proyección Mercator limita el dibujo a ±85°; los campos
permiten el rango geográfico completo y no cambian esas coordenadas por el recorte.

La búsqueda opcional usa `Geocoder` de Android, solo al pulsar Buscar, fuera del hilo
principal y con hasta cinco resultados. Su backend puede requerir Internet o no estar
disponible en algunos dispositivos; un fallo no bloquea el ingreso de coordenadas.
No se contrata un proveedor nuevo ni se envían consultas por cada pulsación.

Los campos y puntos seleccionados muestran cinco decimales, aproximadamente un metro
en latitud. La ubicación ya almacenada conserva su precisión mientras no se edite y
vuelva a guardar. El resumen conserva sus cuatro decimales habituales.

### Apariencia y notificaciones

Los chips Sistema/Claro/Oscuro persisten en el DataStore existente. `MainActivity`
resuelve Sistema con `isSystemInDarkTheme`; los otros modos fuerzan la paleta compartida
sin recrear Activity. Las barras de sistema también siguen la preferencia elegida,
aunque difiera del tema de Android. La recolección de preferencias aplica el cambio a la composición
completa. Los consumidores científicos siguen aislados por `ScientificViewerTheme` y
sus fondos oscuros existentes. Los ViewModels de datos observan `selected` con
`distinctUntilChanged`: cambiar apariencia no dispara nuevos cálculos de observador.

Notificaciones solo tiene título y explicación de disponibilidad futura: no hay
preferencias, permisos ni programación de avisos añadidos.

### Verificación específica de esta actualización

Compilación offline del APK y nueve pruebas de `ObserverSettingsTest` y
`CoordinateTimeZoneResolverTest` aprobadas. Cubren persistencia real de ubicación y
apariencia, compatibilidad de registros anteriores, Buenos Aires, Londres, Katmandú,
Nueva York con DST, identificadores de varios segmentos y propagación de observador
al día civil/posición sin usar la zona del teléfono. No se ejecutaron suites completas.

En el teléfono emulado, con zona del dispositivo GMT y modo avión, se configuró Tokio:
la consulta local devolvió `Asia/Tokyo`, se guardó y persistió tras reiniciar el proceso.
El mapa informó falta de conexión y mantuvo los campos utilizables. Se comprobaron
selección de punto tras desplazamiento y Cancelar (conserva el observador), y chips
Oscuro/Claro/Sistema; Claro persistió al reiniciar. Se restauraron el observador
original de Buenos Aires, Sistema y la conectividad. No se generaron capturas.

Límites: sin hardware físico, sin batería exhaustiva de fronteras y sin garantizar
backend de geocodificación o teselas. La validación de tema por accesibilidad y
composición no equivale a una revisión de píxeles capturados.

Referencias actuales: [MapLibre](https://maplibre.org/maplibre-native/android/examples/),
[política de teselas OSM](https://operations.osmfoundation.org/policies/tiles/),
[Geocoder Android](https://developer.android.com/reference/android/location/Geocoder),
[timezone-boundary-builder](https://github.com/evansiroky/timezone-boundary-builder).

## Registro de la implementación inicial (histórico)

## Archivos

En `app/src/main/java/com/aquellaslunas/app/`:

- Nuevos `observer/ObserverSettings.kt`, `ObserverStore.kt`, `AndroidLocationSource.kt`,
  `ObserverViewModel.kt` y `ObserverScreen.kt`.
- Modificados `MainActivity.kt`, `LunasApp.kt`, `home/HomeData.kt`, `HomeViewModel.kt` y
  `HomeScreen.kt` para conectar la misma selección y reemplazar la configuración fija.
- `app/build.gradle.kts`: Preferences DataStore 1.1.1, compatible con el proyecto actual.
- `app/src/main/AndroidManifest.xml`: permisos de ubicación aproximada/precisa y hardware
  opcional. No se agrega permiso INTERNET ni de ubicación en segundo plano.
- Pruebas `ObserverSettingsTest.kt` y adaptación de `HomeRepositoryTest.kt`: Buenos Aires
  sólo permanece como fixture de prueba, no como fuente en producción.

## Validación inicial (histórica)

```powershell
$env:JAVA_HOME = (Resolve-Path '.local-tools/jdk17/jdk-17.0.20.1+1').Path
.\gradlew.bat :app:assembleDebug :app:testDebugUnitTest :astronomy-engine:test :app:lintDebug --offline --no-daemon
```

La primera resolución de DataStore requiere descargar la dependencia. El uso de la app,
la persistencia y los cálculos no requieren Internet.

Se agregan siete pruebas JVM: límites/formatos de coordenadas, nombre y zona explícitos,
instalación sin observador, serialización y selección de modos, rechazo de registros
inválidos, persistencia con DataStore real tras cerrar y reabrir su archivo, y cambio de
posición/día civil al cambiar de observador. Se conservan las 22 pruebas anteriores.

Resultado: **29 pruebas JVM aprobadas**, compilación debug correcta y Android Lint
sin incidencias. Se inspeccionó el manifiesto del APK: sólo agrega los permisos de
ubicación de primer plano, sin INTERNET ni ACCESS_BACKGROUND_LOCATION.

En el emulador `Medium_Phone_API_36.1` se verificaron:

| Caso | Resultado |
| --- | --- |
| Primer uso sin configuración | Inicio ofrece selección explícita, sin diálogo de permisos |
| Tokio manual, zona Asia/Tokyo | Inicio muestra las coordenadas y el día local correcto, diferente al del teléfono |
| Cierre forzado y reapertura | El observador manual se conserva |
| Permiso denegado | Mensaje visible, acceso a ajustes y posibilidad de volver al manual conservado |
| Sólo permiso aproximado | Android entrega coordenadas ofuscadas y precisión de 2000 m; se guardan esos valores, sin inventar precisión |
| Falta de resultados | La solicitud termina a los 20 segundos con mensaje; no sustituye la configuración |
| Ubicación del dispositivo desactivada | Mensaje específico y conservación de la ubicación guardada |
| Permiso preciso | Se obtiene el punto de prueba 40.7128, −74.0060 y se confirma America/New_York |
| Modo avión, Wi-Fi apagado y reapertura | Inicio sigue calculando con la última ubicación automática guardada |
| Alternar manual/automático | Recupera Tokio/Nueva York respectivamente y actualiza Inicio |

Los resultados de adquisición son **ubicaciones simuladas del emulador**, no mediciones
reales de campo. Se usó un proveedor temporal de Android para reproducir resultados
aproximados y precisos; el permiso aproximado se concedió en el diálogo del sistema,
y el preciso mediante `pm grant`. Los registros `dumpsys location` mostraron la retirada
de listeners y solicitudes OFF tras completar las mediciones. El proveedor temporal
se elimina al terminar. Las capturas están en `docs/capturas/ubicacion/`.

`scripts/validate-observer-emulator.ps1` automatiza el flujo principal en el emulador
de referencia (API 36.1, 1080×2400, densidad 420, fuente normal). Requiere la opción
**`-ResetAppData`**, que borra solamente los datos de prueba de esta aplicación en
`emulator-5554`. No ejecutarlo sobre datos que se quieran conservar. Instalar primero
el APK debug; ejecutar desde PowerShell con el SDK configurado. El script restaura
conectividad, el interruptor de ubicación y el permiso mock de shell; conserva los
observadores de prueba al finalizar. La ausencia de resultados se verificó además
sin el proveedor simulado, para reproducir el plazo de 20 segundos.
La ejecución completa del script sobre el APK final terminó con `PASS`; no se
registraron fallos de la aplicación en el buffer de crashes de Android.

La prueba visual anterior `validate-home-emulator.ps1` ahora requiere configurar un
observador previamente; ya no presupone Buenos Aires y reconoce Configuración real.

Límites de la validación: no se probó hardware físico ni todas las versiones de Android.
La disponibilidad y precisión de la ubicación automática dependen de los proveedores
del dispositivo. Sin señal ni resultado previo se necesita una ubicación manual.
Un archivo de preferencias inválido se informa como error y no se reemplaza
silenciosamente; no hay herramienta de reparación/migración de esquemas futuros.

Referencias consultadas:

- [Permisos de ubicación Android](https://developer.android.com/develop/sensors-and-location/location/permissions)
- [LocationManager](https://developer.android.com/reference/android/location/LocationManager)
- [DataStore](https://developer.android.com/jetpack/androidx/releases/datastore)

No se modificó la web ni se realizaron commit, push o despliegues.


## Corrección transversal de estados — 20/10/2026

La causa del caso Casa/automático era la diferencia entre registro guardado y selección
efectiva: existe Casa en `manual`, pero seleccionar AUTOMATIC sin un registro automático
confirmado produce `selected=null` por diseño. No se encontró un segundo proveedor de
ubicación en ISS/Tiangong: usa el mismo ObserverStore de MainActivity. No se introduce
fallback silencioso ni se alteran coordenadas.

`manualAlternative` solo ofrece el registro manual cuando falta uno automático. Se elige
explícitamente con Usar [nombre] guardada en Configuración o en ISS/Tiangong, persistiendo
únicamente el modo. Seleccionar Automático desde Configuración inicia la solicitud acotada
de Android y pide permisos si faltan; una medición requiere confirmación y guardado. Si
ya existe ubicación automática confirmada, sigue siendo la efectiva mientras se busca
una nueva. La denegación, ubicación desactivada y espera/error conservan sus mensajes
específicos. No se inicia seguimiento al abrir la app. Cancelar elimina el estado de espera
y una solicitud cancelada no puede finalizar la nueva solicitud en la interfaz.

SatelliteUiState ahora diferencia lectura inicial, fallo de lectura, ausencia de observador,
carga, error de cálculo y consulta completada. Se retiran resultados viejos al cambiar
observador y se ocultan contadores/filtros de resultados antes de una consulta válida.
Los controles dependientes de ubicación quedan deshabilitados con una explicación común.

Verificación de esta entrega: assembleDebug correcto y 12 pruebas específicas aprobadas
(ObserverSettingsTest 8, SatellitePresentationTest 2, NightRecommendationPresentationTest 1,
NightDetailPresentationTest 1). En teléfono emulado, por jerarquía accesible e interacción
sin capturas: Inicio mantiene los tres nombres destacados; automático con Android
desactivado muestra el motivo y conserva Casa; ISS sin observador no presenta conteos;
Usar Casa guardada recalcula 11 pasos en 24 h; tránsitos indica vigencia insuficiente
sin afirmar ausencia de encuentros. Se abrió un detalle de paso con cronología, duración
y direcciones. Se restauró la ubicación de Android a activada y el modo original MANUAL;
no se guardaron mediciones nuevas ni se editaron coordenadas o TLE. ISS/Tiangong queda
abierta. No se probó en esta entrega una nueva medición automática exitosa ni todos
los diálogos de permisos; sus ramas conservan la API y mensajes específicos existentes.
