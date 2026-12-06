# Integración Android privada · 0.3

La actualización de [instrucciones y referencias temporales](prompt-y-tiempo-piloto.md)
mantiene este sobre móvil y agrega interpretación temporal v3 en el servidor.

La variante móvil de prueba usa el backend de `77f66e3`, la intención privada v2,
el catálogo Android 2026-12-05.1 y el ledger existente. La ruta es
`POST /astro/android/assistant-experiment/v1/query.php` por HTTPS. Queda cerrada
sin una configuración privada habilitada y un código de acceso temporal válido.
La identidad anunciada por la APK filtra la compatibilidad; el código temporal
autoriza el acceso. Esta etapa no incorpora atestación de APK.

## Entrada y salida

El sobre JSON 1 declara `request_id` hexadecimal de 32 caracteres, `question`,
`context` del prototipo, `history` con hasta tres pares de pregunta/respuesta y
`client`. El reloj es UTC real con segundos. El observador incluye coordenadas,
elevación y zona IANA confirmadas, sin enviar nombres. Sólo se comunica al
modelo la fecha/hora local, zona, configuración de observación y el contexto de
turnos acotado que aporta el cliente. El backend no agrega coordenadas precisas
al contexto del modelo. La ubicación explícita que escriba la persona en el
texto sigue formando parte de la pregunta.

El registro experimental admite `com.aquellaslunas.app.debug`, compilación 27,
revisión `android-debug.1`. Incluye nivel, modo de visibilidad y revisión de
política; el cliente reduce el conjunto de destinos. Los resultados pueden
contener texto, aclaración con opciones o plan local. Las tareas de versión 2
normalizan `requested_fields`, `instant` o `date` y carecen de fallback. Se
ejecutan `moon.phase_at` y `sun_moon.daily_events` en el dispositivo con sus
mismas convenciones. No se llama al propietario AC en este flujo. Las acciones
nativas admitidas son Hoy (fecha opcional), Eclipses, Luna interactiva, Contenidos,
Ajustes y Notificaciones; las referencias editoriales se abren por ID.
Un cliente debe revalidar acceso y ubicación antes de usar el vínculo.

Un turno envía una interpretación con Responses estructuradas. Las réplicas
envían una consulta nueva con contexto acotado y su propia reserva. La respuesta
incluye modelo, uso, costo, tiempo del proveedor, fichas recuperadas y operaciones
propuestas. Android mide el tiempo total y registra los resultados locales sólo
en su panel. El mismo ID y cuerpo no genera dos veces y devuelve el recibo,
sin reconstruir texto. No hay servidor de historial ni continuación automática.

## Operación privada

El módulo reutiliza `assistantPrivateConfig()` para leer la clave en el hosting.
La configuración móvil separada `assistant-mobile.json` vive en el mismo directorio
privado que la configuración del asistente. El operador usa
`scripts/experiments/assistant-mobile.py` en el servidor de desarrollo con el
entorno FTPS existente. La transferencia dirigida instala módulos de este commit,
copia el catálogo oficial a la ubicación protegida de hosting, verifica hashes y
comprueba el rechazo HTTP anónimo. No usar el mirror general para activar este piloto.

- `deploy <commit>` transfiere únicamente los archivos del experimento. Si el
  piloto está activo, deshabilitar antes de actualizar.
- `enable <SHA-256 del código>` configura acceso temporal, modelo, tarifas
  aprobadas y presupuesto. La opción `--approve-reviewed-luna-prices` se usa
  sólo tras cotejar la tarifa vigente de Luna con la referencia versionada y comprobar
  el soporte de Responses estructuradas. Para otro modelo se reutiliza la aprobación
  vigente del servidor. Ver [tarifa Luna](https://developers.openai.com/api/docs/models/gpt-6-luna) y [caché](https://developers.openai.com/api/docs/guides/prompt-caching).
- `status` devuelve indicadores y contabilidad, sin credenciales ni contenido.
- `disable` corta acceso y generación móvil. Conserva el ledger. La expiración
  del código cierra acceso aunque el teléfono conserve su copia.

La clave API y el código en claro se excluyen del código, del APK y del servidor
de desarrollo. Se genera el código con 32 bytes al azar y se instala como
credencial temporal de la APK Debug por un canal local. El servidor recibe el
hash. Las banderas del laboratorio web y del flujo público conservan su política.

## Contabilidad

El límite configurable se expresa en micro-USD y el máximo de este experimento
es 5 000 000. El total comienza con los 40 recibos cerrados de la campaña anterior
(USD 0,040977775), que el operador valida antes de habilitar. La reserva para Luna
con las tarifas revisadas es USD 0,017408 por consulta. El ledger valida costo y
reservas bajo lock antes de una generación y excluye otros envíos mientras
alguna reserva siga en curso o incierta. No mantiene el lock durante la llamada.
Las reservas inciertas requieren conciliación; deshabilitar, reinstalar o rotar
el código no las elimina. Se persisten recibos y huellas, sin conversaciones
ni ubicación. Los costos se estiman con el uso y las tarifas versionadas.
