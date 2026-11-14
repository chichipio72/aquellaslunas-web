# Resolución horaria sin polígonos Android

Implementación y medición: 02/11/2026. No publicada en Google Play.

## Arquitectura vigente

`CoordinateTimeZoneResolver` usa OkHttp ya existente para consultar
`https://aquellaslunas.com.ar/astro/android/v1/timezone` con `latitude` y `longitude`
sin redondear. Es asíncrono, cancelable, sin caché geográfica, con plazo total de
10 s y cuerpo limitado a 16 KiB. No sigue redirecciones ni incorpora credenciales.
Valida esquema 1, estado, candidatos únicos y zonas reconocidas por `ZoneId`.
Errores HTTP o documentos inválidos dejan disponible la selección manual.

El hosting reutiliza el Finder PHP y `timezones-1970` existentes. Se comprobó por
hash que los datos y archivos geográficos de producción coincidían con desarrollo.
No usa MariaDB, FastAPI, servicios externos ni la mini PC durante la operación.
El contrato está documentado en `docs/android-timezone.md` del repositorio web.

Respuesta resuelta: `status:resolved`, `zone_id` IANA y un candidato.
Ambigüedad: `status:ambiguous`, `zone_id:null` y todos los candidatos únicos.
Sin zona geográfica regional: `status:unresolved`, `zone_id:null`, candidatos vacíos.
Polos y offsets oceánicos `Etc/*` no se asignan automáticamente.
Todas las respuestas usan `Cache-Control:no-store`. Límites comunes: 30/minuto
por ruta/cliente, 60 por cliente y 600 globales; errores 400/405/429/503 documentados.

## Flujos y conservación de datos

- Ajustes consulta puntos nuevos y permite elegir manualmente mientras consulta,
  ante ambigüedad o sin conexión. La zona del dispositivo sólo se propone para
  confirmación explícita al adquirir ubicación automática; nunca para puntos manuales.
- El mapa incluye el mismo selector IANA y permite confirmar puntos sin resolución web.
  Una zona heredada sólo corresponde a las coordenadas originales del diálogo.
- El Planificador resuelve marcadores temporales y ofrece selección manual. Mantiene
  elevación 0 m para puntos temporales y no modifica el observador global.
- Cambiar coordenadas o elegir zona manual cancela la consulta anterior. El formulario
  y mapa también comprueban el punto/elección actuales antes de aplicar una respuesta.
- ObserverCodec, IDs de lugares, precisión de coordenadas y perfiles automáticos se
  conservan. Los lugares existentes no necesitan red ni vuelven a resolverse al abrirlos.
- La zona guardada sigue siendo IANA. DST, días civiles, cálculos y horarios permanecen
  locales, con las reglas de `ZoneId` del dispositivo. Los polígonos vigentes no
  reconstruyen fronteras históricas; esta limitación también existía en el dataset anterior.

Se elimina únicamente `assets/timezones/boundaries.zip`. Las pequeñas licencias y
procedencia se conservan. `LegacyTimeZoneCache.remove` elimina exclusivamente
`timezones-ed663141-v1.zip`, desde Application, incluyendo entradas por widget/worker.
No se vacían cachés, directorios, bases ni preferencias. No se cambian resoluciones,
materiales lunares, mapas de eclipses, datos astronómicos, ABI, R8 ni versiones.

## Validación realizada

- 30 pruebas JVM Debug: resolver (4), ObserverSettings (10), Planner (6) y
  NotificationPlanner (10). Contrato, coordenadas exactas, errores, cancelación de
  socket real, compatibilidad de lugares y reglas de hora local/DST.
- `timezone-flow`, PASS en `Medium_Phone_API_36_1_16GB`, con el APK sin ZIP.
  Cliente real contra el hosting; lugares previos; ausencia de red confirmada;
  selector manual y guardado por ViewModel con preferencias aisladas; mapa ambiguo;
  selector del Planificador, cambios de marcador y solicitudes obsoletas; cruces
  solares contrastados con el motor; GPS simulado de Android, propuesta del teléfono
  visible y persistencia automática por ViewModel. Preferencias reales intactas.
  El selector compartido se ejercitó por UI; la persistencia GPS se comprobó por
  ViewModel, sin afirmar un recorrido táctil completo de todos los controles de Ajustes.
- Limpieza acotada de ZIP verificada con archivo testigo ajeno que permaneció intacto.
  La sonda restaura redes y proveedor temporal. Sin capturas ni reinicios de datos.
- Web: pruebas PHP normales y `php -n`, siete casos HTTP y cuota aislada 31/30,
  64 comprobaciones de servicios existentes, y comprobaciones HTTPS de producción.
- Frontera real en producción: `38.8542,-7.068607` devuelve Lisboa/Madrid sin elegir;
  longitudes `-7.068707` y `-7.068507`, aproximadamente 9 m a cada lado, devuelven
  Lisboa y Madrid respectivamente. También se probaron regiones, océano y polos.
- Debug y Release compilan. `bundleRelease`, Lint vital, bundletool validate y
  verificación criptográfica de las 1403 entradas con el certificado existente: PASS.

Límites de validación ajenos a esta optimización:

- `lintDebug`: siete errores preexistentes en manifiesto Firebase Debug,
  CommentsRuntime, widgets y una sonda de navegación. Ninguno está en los archivos
  de implementación horaria modificados. No se añadieron supresiones ni baseline.
- La compilación de tests Release compartidos falla en CalculationDiagnosticsTest,
  que referencia tipos disponibles sólo en Debug. No se cambió ese componente.
- La suite HTTP web general falla en su comprobación administrativa CSRF, línea 63;
  los tests específicos de la ruta nueva pasan. No se alteró la administración.
- El AVD pequeño no tenía espacio para actualizar el APK; se conservaron sus datos
  y se utilizó el AVD de 16 GB. La prueba offline final desactiva Wi-Fi/datos sin
  alternar modo avión, que había provocado diálogos de Bluetooth del emulador.
- No se realizó una matriz de dispositivos físicos ni una medición en Play Console.

## Tamaño medido

MB decimales. Bundletool 1.18.1, API 35, densidad 420, idioma es-AR,
ABI preferida arm64-v8a (perfil idéntico antes/después). Los splits de medición
usan la misma firma de prueba; el AAB conserva su certificado Release definitivo.

| Componente | Antes, bytes | Después, bytes | Ahorro |
|---|---:|---:|---:|
| AAB | 149339595 | 108218754 | 41120841; 27,5351 % |
| Descarga ARM64, bundletool min=max | 135478552 | 94346280 | 41132272; 30,3607 % |
| Suma de APKs ARM64 instalables | 167308203 | 126200670 | 41107533 |
| Copia geográfica de caché, si existía | 43022682 | 0 | 43022682 |

Se recuperan aproximadamente 84,13 MB entre los archivos APK medidos y la copia
conocida de caché cuando ésta existe. No incluye ART, firmas finales de Play ni
otros datos privados. No equivale a una lectura de almacenamiento de un teléfono.
La descarga es una estimación reproducible de bundletool, no una medición de Play.

El asset retirado ocupaba 41134912 bytes comprimidos. El ahorro neto difiere
ligeramente por código/metadatos y por los cambios anteriores respaldados que
el AAB previo de distribución aún no contenía. No se atribuyen todos esos bytes
adicionales a esta optimización. Todos los assets comunes permanecen idénticos,
salvo el aviso de procedencia horaria actualizado. Se conservan las cuatro ABI.

Versión conservada: **0.2.1, código 3**.
SHA-256 AAB anterior: `3fa087d36136c3e51b84fd690d72cf892e37a249d7ee1d1589ce7b528a21f0b3`.
SHA-256 AAB nuevo: `0b7459d6453e7af5e09675723137717db65a8442f1fee8e741e48d325f9f7745`.
AAB local: `app/build/outputs/bundle/release/app-release.aab`.
Perfil, APK sets, recibo JSON y copia del AAB anterior: `.local-tools/timezone-optimization/`,
excluidos de Git. No se publicó ni se cargó ningún AAB en Google Play.

## Respaldos y reversión

Antes de editar código se crearon y verificaron por hash remoto los respaldos:

- Android: `3747269c7885ee6809c426139059770f0b1faa21`, remoto privado origin.
- Web: `bb2dbda8314f1268340068acaa4098a5881758ec`, remoto privado backup-private,
  `aquellaslunas-web-respaldo`. El origin web es público y no recibió este trabajo.

El endpoint se desplegó por FTPS con TLS verificado y pruebas posteriores, actualizando
únicamente sus archivos/rama HTTP, reescritura y el párrafo pertinente de privacidad.
La web conserva su política de resolución anterior. No se desplegó un mirror general.
Commits web: implementación `ee62b4f`, pruebas fronterizas `fd65986`.
Una reversión Android puede recuperar el asset y lector desde el respaldo; el formato
de lugares no cambió. Mantener la ruta pública mientras existan clientes que la usen;
no retirar el endpoint como parte de una reversión del cliente.
