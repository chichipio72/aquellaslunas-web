# Cometas del Mapa del cielo

Implementación y publicación del servicio: 09/11/2026. Reglas generales: README.
Se conserva íntegro el catálogo SQLite estelar y no se modifica ninguna base
astronómica ni las otras secciones de la aplicación.

## Arquitectura y fuente

Android sólo consulta `https://aquellaslunas.com.ar/astro/android/v1/comets.php`.
El hosting adapta [JPL SBDB Query](https://ssd-api.jpl.nasa.gov/doc/sbdb_query.html)
y [Horizons](https://ssd.jpl.nasa.gov/horizons/manual.html). No depende de FastAPI
ni de la mini PC en operación. El mismo documento permite un consumidor web
futuro; esta entrega no incorpora cometas a la interfaz del mapa web.

El GET público sólo lee la última instantánea y admite ETag/304: no calcula
efemérides ni inicia descargas. `scripts/update-comets.php` es exclusivo de CLI.
Su ejecución se registra como tarea de cierre del scheduler existente, después
de los trabajos habituales, incluso si éstos terminan con error. Tiene lock
propio no bloqueante, un intento diario tras éxito y espera de seis horas tras
fallo. Las llamadas a JPL son secuenciales, con TLS, sin redirecciones, User-Agent
del producto y URL de contacto, límites de tamaño y timeouts. Se comprueban las
versiones SBDB 1.0 y Horizons 1.2; un formato diferente conserva la copia anterior.
Se respeta la [política de uso de JPL](https://ssd-api.jpl.nasa.gov/doc/).

La primera selección parte de los elementos y parámetros M1/K1 de SBDB. Un
prefiltro amplio de distancia heliocéntrica evita solicitar miles de efemérides;
su aproximación de dos cuerpos se utiliza exclusivamente para seleccionar
candidatos, nunca para representar posiciones. Los objetos sin parámetros
fotométricos no se inventan ni se sustituyen por magnitudes nucleares.
La búsqueda comprende aproximadamente tres meses futuros y retiene 30 días
anteriores. Las series llevan puntos adicionales de guarda para interpolar.
La selección automática exige magnitud total estimada <=12 en algún momento de
esa ventana. No es un catálogo exhaustivo: depende de los parámetros publicados.

Horizons aporta vectores astrométricos geocéntricos ICRF en AU, con tiempo de luz
incluido, construidos a partir de sus RA/Dec y distancia. Se consulta cada 12 h;
se conservan nodos diarios y se verifica interpolación cartesiana de Lagrange de
cuatro puntos contra los puntos intermedios. Se descarta una serie si el error
angular medido supera 5 segundos de arco. Esta comprobación de puntos medios no
constituye una cota matemática entre todas las muestras ni una garantía física.
Las horas son UT/UTC para el uso de esta versión, no JD TDB de los elementos.

Una muestra sin magnitud total/covarianza, con incertidumbre POS_3sigma >60
segundos de arco o distancia <0,01 AU se conserva como hueco (`null`). No se
interpolan huecos: se requieren cuatro nodos utilizables y se invalidan también
los intervalos cuyos puntos de control intermedios no son utilizables.
No se garantiza la exactitud de la órbita por su fecha de descarga. La ventana
de siete días limita la edad de la instantánea; la cobertura y la incertidumbre
de cada fecha son comprobaciones adicionales. Las covarianzas formales pueden
subestimar incertidumbres sistemáticas y actividad no gravitatoria.

Se conservan identidad SPK-ID, designación, procedencia, elementos SBDB usados
para preselección (no confundir con el modelo integrado final de Horizons),
versión del contrato y hashes de las respuestas de origen. La publicación es
atómica y sólo después de validar el documento completo. Un fallo de red o de
formato aborta la actualización; las omisiones científicas por calidad se
distinguen de esos fallos. Una selección vacía comprobada es un catálogo válido.

`content-data/comet-featured.json` admite una lista controlada de hasta 20 SPK-ID
como cadenas para futuras excepciones de magnitud. No evita las comprobaciones
de precisión, vigencia ni cobertura. Inicialmente no existe ninguna excepción.
No se añade un panel administrativo ni eventos o notificaciones de cometas.

## Contrato y Android

El JSON usa esquema 1, revisión, `issued_at`, `expires_at`, `frame` y `comets`.
Cada serie tiene `id`, `designation`, `name`, `featured`, `start_utc`,
`step_seconds`, muestras `[x_AU,y_AU,z_AU,magnitud_total,POS_3sigma_arcsec]` o null,
metadatos orbitales de preselección y error de interpolación medido.
Se mantiene el límite de 512 KiB de los servicios públicos. Si no hay una copia
vigente, el endpoint devuelve 503 y Retry-After, que Android trata internamente.
La caché está en `storage/comets/catalog-v1.json`, protegida de acceso directo
por la regla existente de `storage`. No se aceptan parámetros de actualización
en el endpoint público.

`SkyCometStore` reutiliza `PublicDocument`/`PublicHttp`: single-flight, espera
persistida tras errores y escritura atómica con fsync. El callback diagnóstico
opcional añadido a `PublicDocument` no cambia la política de sus otros usuarios.
Se rechazan también las respuestas que ya llegan vencidas, aunque tengan una
revisión superior. Ningún fallo reemplaza una copia local todavía válida.

La carga y evaluación tienen supervisor/flujo independientes del catálogo,
buscador estelar y frame principal. No hay mensajes ni indicadores de carga
de cometas. No se espera red ni disco de cometas para mostrar el mapa. Se
reutiliza la copia local sin conexión mientras siga vigente y cubra la fecha
simulada. Caducidad se evalúa con el reloj real, no con el reloj simulado.
Se comprueba la vigencia al reanudar, cada minuto y en cada cálculo temporal.

`CometEphemeris` reutiliza Astronomy Engine: vector del observador J2000,
paralaje topocéntrica, aberración anual de primer orden, giro EQJ->EQD y horizonte
sin refracción. No utiliza el giro literal del catálogo estelar para posiciones
ICRF. No incluye deflexión gravitatoria ni aberración diurna. La primera versión
interpola las magnitudes geocéntricas publicadas; la pequeña corrección fotométrica
por paralaje no se aplica. No calcula longitudes físicas de colas.

Los límites por objeto son 8 (Simple vista) y 12 (Con instrumentos), aplicados
a su magnitud estimada de la fecha seleccionada; una excepción editorial puede
superarlos. Nunca se usan la magnitud límite ni la atenuación estelar del lugar.
La copia del servidor puede retener objetos de interés futuro/pasado que no se
dibujan en ese instante por superar el límite del modo actual.

La capa «Cometas» está activada inicialmente y usa la clave DataStore `comets`:
su ausencia aporta el valor predeterminado, sin sobrescribir elecciones previas.
La coma y cola difusas son símbolos discretos de tamaño constante en pantalla.
Se proyectan y seleccionan en ambas vistas; Localizar acepta nombre/designación.
La ficha permite centrar y usar el ocultamiento temporal del suelo bajo el
horizonte. No cambia el reloj ni activa seguimiento. La ficha distingue posición
geométrica de observación desfavorable por Sol, cielo iluminado o baja altura.
La atribución NASA/JPL es accesible en Fuentes y créditos; no se asigna una
licencia CC ficticia a los datos ni se usan logos o respaldo institucional.

## Validación y estado inicial

- Siete pruebas JVM relacionadas: tres de cometas (incluida una única prueba
  específica de fallos) y cuatro de las preferencias visuales existentes.
- Referencia independiente Horizons C/2025 A6 (Lemmon), 01/11/2025 06:00 UTC,
  Buenos Aires (-58,4°, -34,6°, 20 m): diferencia de altura 0,25 segundos de arco,
  acimut 2,94 segundos de arco y magnitud 0,0005. Cobertura, huecos, cambios de
  tiempo/ubicación, proyección, filtros, excepciones y búsqueda se comprueban
  con esta referencia histórica, no con datos históricos publicados como vigentes.
- La prueba de fallos suspende la descarga mientras publica estrellas; inyecta
  error de transporte, formato inválido, respuesta vencida, lectura corrupta,
  ausencia y error de cálculo. Verifica conservación de los bytes locales y
  vaciado de objetos/búsqueda sin estados de error de interfaz.
- Prueba PHP sin extensiones opcionales: parser de respuesta oficial guardada,
  validación, caducidad, rechazo atómico y conservación ante formato cambiado.
  No escribe en WEB_DB ni ejecuta el scheduler general durante las pruebas.
- Despliegue FTPS selectivo con respaldo del scheduler y comparación SHA-256;
  endpoint público comprobado con el User-Agent real de Android: 200 JSON
  (432 bytes, 140 ms en una lectura) y 304 condicional.

La primera instantánea de 09/11/2026 contiene **0 cometas** que cumplan los
criterios de fuente, fotometría, magnitud y calidad en la ventana evaluada. La
consulta independiente SB Observability también devuelve cero para la noche
actual en Buenos Aires; no valida por sí sola todo el trimestre ni otros lugares.
No se ampliaron límites ni se agregaron excepciones para poblar artificialmente
el mapa. El servicio está preparado para publicar los que cumplan los criterios
en sucesivas actualizaciones. La interfaz y el mapa continúan sin contenido de
cometas en este caso; la revisión visual con un cometa vigente queda pendiente.

La receta PHP y los tests del servicio están reflejados bajo
`tools/comets/hosting/`; la fuente web operativa reside en la mini PC y se publica
al hosting. El cron usa PHP del hosting, nunca un proceso de la mini PC.
La creación del lock propio en el hosting a las 14:12 UTC confirmó la invocación
del hook por su cron; no se ejecutó manualmente el scheduler general para probarlo.
La próxima regeneración completa al cumplirse el plazo diario queda por observar.
En el emulador se comprobó acceso a la opción, cambio de preferencia, reapertura,
recepción de la caché pública y cambio a vista direccional/inmersiva con retorno.
No se generaron capturas y se dejó abierto para revisión manual. La ausencia de
cometas vigentes impide cerrar una comparación visual de su símbolo en el mapa.
