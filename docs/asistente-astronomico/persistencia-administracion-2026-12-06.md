# Persistencia, cuotas y administración del piloto privado

Entrega del 06/12/2026 en `experiment/asistente-astronomico`, desde `7519610`.
Contrato prioritario para Android: [registro-cuotas-android-v1.md](registro-cuotas-android-v1.md).
No cambia modelo, instrucciones, tratamiento de astrología, catálogo de cálculo,
motores, presupuesto, autenticación ni vencimiento. No se modifica Android.

## Auditoría previa

El ledger privado existente conserva ID/hash, reserva económica, modelo,
versión de prompt, tokens y costos. No contenía preguntas ni respuestas completas.
El almacén privado de continuaciones conserva temporalmente plan, contexto y
respuesta para recuperar cálculos locales; no conoce el texto que materializa el
teléfono. El historial del prompt tiene su propio almacén versionado y se preserva.
Las campañas y fixtures anteriores no son un registro operativo de usuarios.

Se verificó mediante lectura la identidad del WEB_DB: host lógico 167.250.5.107,
servidor `roma.mariadb`, base `aquellaslunascom_web`, sesión SYSTEM y conexión
local de sólo lectura. No existían tablas específicas del asistente. Las tablas
de administración/Comentarios/traza científica usan InnoDB, pero tienen otras
finalidades; no se reutilizan sus mensajes, identidad ni coordenadas para análisis.
La configuración general tampoco contiene filas de consultas o reservas diarias.

## Implementación y responsabilidades

| Componente | Función |
| --- | --- |
| `assistant_service_state` | Revisión optimista, límite nullable, borrador cinco y zona de renovación nullable. |
| `assistant_daily_quotas` | Contadores usados/reservados por hash de instalación y período UTC calculado por el servidor. |
| `assistant_queries` | Una fila por request_id: pregunta, textos servidor/final, clasificación, estado, referencias, tareas/proveedores, versión Android/modelo/prompt, uso/costo y latencias. |
| `assistant_materializations` | Informes Android por report_id y revisión, texto presentado, referencias efectivas, ejecución declarada y acuse idempotente. |

Las cuatro tablas son InnoDB. La migración es aditiva, repetible y **manual**:
`scripts/migrations/create-assistant-registry.php`, SQL asociado y entrada
`20261206_assistant_registry`. Nunca se ejecuta automáticamente desde una consulta
o desde el scheduler. No reescribe tablas ni datos anteriores. Se incorpora un
índice único de período y otro de revisión para evitar duplicados concurrentes.

`registry-service.php` envuelve el flujo móvil existente. Sólo con la opción
privada `registry_enabled=true` utiliza SQL. Su ausencia conserva el flujo
anterior. El administrador de pruebas pasa por el mismo registro con canal
`admin`, ejecuta los servicios del hosting y queda fuera de la cuota por instalación.
La administración del prompt y su historial siguen en `index.php`.

`registry-summary.php` selecciona metadatos permitidos, sin copiar la respuesta
HTTP íntegra, el historial, el observador, el token de continuación ni los valores
astronómicos brutos. Conserva sólo instante de referencia y zona IANA del contexto
para interpretar las fechas, sin latitud, longitud ni elevación. Las tareas conservan fecha/instante/campos y proveedor
previsto. Las ejecuciones efectivas del teléfono provienen de los informes
posteriores. Las continuaciones agregan prueba de ejecución del servidor por tarea;
el texto final fusionado sigue siendo `android_reported`.

`final_source=server` identifica el texto completo preparado por el servidor;
no acredita entrega, lectura ni que un cliente antiguo lo haya presentado sin
cambios. Sólo outcome permite registrar la presentación declarada por Android.

El diagnóstico añade intención/motivo a partir de la interpretación existente.
La clasificación temática usa reglas deterministas, sin otro modelo ni nuevas
llamadas. No se atribuyen resultados del motor a OpenAI. No se crea memoria
conversacional central ni se usa este registro como contexto de preguntas futuras.

## Cuota y recuperación

Se mantienen **consultas ilimitadas**. El usuario dejó pendiente cuándo renovar:
SQL inicia con límite y zona nulos; administración sólo permite mantener ilimitado
y editar el valor preparado. El repositorio también bloquea un límite finito sin
una futura aprobación privada `quota_renewal_zone`. No configurar esa opción
durante este experimento. La zona UTC de las pruebas es una fixture, no una
decisión de producto ni la zona del observador.

Cuando se autorice una cuota finita, cada nueva pregunta/seguimiento reserva una
plaza en una transacción corta. La configuración se bloquea, después la consulta
y el contador; la ejecución externa sucede fuera de la transacción. El contador
no puede superar límite con usados+reservados. Consulta y outcome tienen claves
idempotentes independientes. La renovación usa el reloj real del servidor y una
frontera civil de la política acordada, nunca el reloj astronómico explorado.

El contrato Android describe los casos de consumo y devolución. Un plan válido
consume una unidad al aceptarse; una materialización no suma otra. Fallos técnicos
devuelven como máximo una unidad. Un rechazo previo a generar puede recuperarse
con el mismo ID si no hay recibo económico; las llamadas enviadas o inciertas no
se repiten. La reserva operativa de un proceso abandonado vence a los 120 segundos,
sin borrar la pregunta ni tocar la reserva monetaria del ledger. Una continuación
ya calculada se puede reintentar para conciliar su prueba de procedencia.

SQL y ledger son almacenes separados; no hay transacción distribuida con OpenAI.
Si SQL falla después de una generación, el gasto se conserva en el ledger aunque
falte el texto final. No se regenera para completar el registro. La administración
permite conciliar un recibo existente: copia sólo modelo/prompt/tokens/costo,
sin llamar al proveedor, modificar cuota o inventar mensajes. Costo nulo significa
desconocido, no gratuito. No se reconstruyen preguntas de recibos históricos.

## Administración

`admin/asistente-astronomico/registro.php`, con la sesión/CSRF/headers existentes:

- Cuota ilimitada y borrador del futuro límite; cambio con revisión optimista.
- Búsqueda literal preparada sobre pregunta y textos; filtros por fechas UTC,
  categoría, materialización, canal y costo en USD. Páginas de 25 resultados.
- Detalle completo de textos, procedencia, selección inicial, materializaciones,
  versión Android, modelo/prompt, tokens, costo, tiempos, errores y limitaciones.
- Cantidades y costos conocidos/acumulados/promedios, estados y categorías.
  El ledger global se muestra por separado, también con recibos anteriores.
- Preguntas frecuentes por texto normalizado idéntico. Pendientes/parciales/fallos
  para revisar. Señales editoriales sin artículo, ayuda sin referencia y limitaciones;
  no certifican contenido faltante ni equivalen a una evaluación científica.
- Conciliación contable explícita y supresión manual confirmada del contenido.

Textos y JSON se escapan. No se interpreta HTML del usuario/Android. Se reutilizan
tarjetas, formularios, foco y grilla responsive de administración, sin nuevas
dependencias de JS/CSS. Los rechazos de acceso/contrato/cuota no se guardan como
preguntas procesadas. Las estadísticas describen registros nuevos, no todo intento
de HTTP ni toda la historia del piloto.

## Privacidad y conservación

Finalidad: analizar demanda, referencias, fallas y mejoras del asistente privado.
Sólo administradores autenticados acceden al registro. No se guardan Bearer,
claves, IP, identificadores de hardware, ID de instalación en claro ni coordenadas
del contexto. El ID aleatorio se transforma mediante SHA-256 con propósito propio;
no autentica a una persona ni reemplaza Play Integrity. No se correlaciona con
Comentarios, FCM, Analytics o suscripciones.

Las preguntas y respuestas se conservan con su redacción original normalizada
por el contrato, salvo claves/Bearer reconocibles que se omiten. La redacción
automática no detecta todo dato personal introducido voluntariamente en texto
libre. Retención definitiva, derechos de acceso y efecto de borrar el chat local
continúan pendientes. **No se implementa borrado automático de mensajes.**

La supresión administrativa elimina pregunta, textos servidor/final, referencias,
metadatos, materializaciones e instalación vinculada de esa fila. Conserva ID/hash,
marca de supresión y comprobante económico mínimo para impedir cobros duplicados.
No reinicia cuotas ya usadas ni borra los contadores seudónimos de cuota. El ledger
contable separado no contiene esos textos. Query/outcome/continue posteriores
para esa fila no vuelven a poblarla. La caché técnica privada ya existente conserva
su caducidad corta independiente; no es historial analítico y se purga por su
política actual. No se borra el teléfono ni se reescriben respaldos históricos.

Antes de acceso público deben acordarse y comunicarse: finalidad y campos de este
registro, envío a OpenAI/terceros y condiciones de transferencia, retención y copias
de respaldo, acceso/supresión y contacto, efecto del borrado local, información o
consentimiento aplicable, seguridad y minimización adicional de texto libre.
No se publica un endpoint general de descarga o borrado de historial central.

## Incorporación y reversión privadas

1. Validar las pruebas y preservar el estado anterior de archivos/configuración.
2. Publicar sólo `REGISTRY_DEPLOY_FILES` con
   `python3 scripts/experiments/assistant-mobile.py registry-upgrade COMMIT`.
   Compara contra `7519610` o los mismos bytes destino; aborta ante cambios ajenos.
3. Pausar temporalmente el acceso, verificar ausencia de llamadas/continuaciones
   en curso y transferir por FTPS con respaldo dirigido y verificación de bytes.
4. El ejecutor temporal autenticado comprueba identidad del hosting y permiso de
   escritura, aplica únicamente el SQL aditivo y verifica cuatro tablas InnoDB,
   límite nulo y renovación pendiente. Activa sólo `registry_enabled`.
5. Recuperar exactamente las banderas anteriores. No cambiar auth, precio/modelo,
   prompt, presupuesto ni fecha de vencimiento. Verificar rechazo anónimo y estado.
   Cada helper temporal se elimina y se comprueba su ausencia, también ante error.

La reversión desactiva únicamente `registry_enabled` y restaura los archivos
respaldados de esta entrega. No usar el espejo general, DROP TABLE ni eliminar
registros para revertir. SQL/ledger y el historial del prompt deben conservarse.
Ninguna pieza productiva depende de la Mini PC; el Docker local sólo se usa para
desarrollo y pruebas. Las extensiones no se vuelven obligatorias para `.1/.2/.3`.

## Validación

- Nueve suites deterministas con PHP normal y `php -n`: prototipo, correcciones,
  catálogo Android, móvil, niveles, capacidades, observación, prompt temporal y
  contratos de registro. Sin generación real ni cambios en los motores.
- Contratos nuevos: 36 comprobaciones con PHP base.
- MariaDB 11.4 aislada: 64 comprobaciones, migración repetida, cuatro InnoDB,
  persistencia/orígenes, outcome/revisiones, continuación, privacidad/supresión,
  ilimitado, cinco preguntas, renovación, fallos y siete procesos simultáneos.
  Se aceptan cinco reservas y se rechazan dos, sin sobreasignación.
- Estadísticas SQL, búsqueda literal/inyección, filtro de costo/estado/canal,
  bloqueo de cuota finita, conciliación y render real del detalle con texto hostil.
- HTTP local: autenticación, CSRF, no-store/noindex, gates de generación,
  administración anterior y nuevos endpoints privados. Ledger previo preservado.
- Sintaxis PHP y Python; comprobación de archivos protegidos y etiquetas previas.

Las pruebas SQL usan exclusivamente `assistant_registry_test` en MariaDB efímera
en loopback del contenedor, puerto 13380. No escriben en WEB_DB. El contenedor se
elimina al cerrar las pruebas. No se implementa ni se prueba aquí la interfaz del
teléfono o su envío real de outcome: requiere incorporar el contrato desde Android.
Las pruebas no certifican atestación, política definitiva de privacidad ni límites
de concurrencia del plan del hosting. No hubo llamadas facturables: costo USD 0.

## Archivos para Android y pendientes

Trasladar **`docs/asistente-astronomico/registro-cuotas-android-v1.md`**; este informe
es contexto adicional. Las validaciones de referencia están en los dos tests
`assistant-registry-*`. No trasladar PHP, SQL, datos, secretos ni el ledger. No
modificar desde web el catálogo funcional propiedad de Android.

Pendientes: implementación/anuncio de extensiones por Android, prueba real del
texto mostrado en el Moto G52, renovación finita y migración de clientes sin ID,
tratamiento de cancelaciones/reintegros ante abuso, retención y borrado local versus
central, privacidad pública, reconciliación automática de costos inciertos y
protección futura con Play Integrity. El piloto permanece privado e ilimitado.

## Estado de entrega y autorización de despliegue

Implementación comprometida en `ba3882a`. La actualización privada y la migración
están preparadas, pero **no fueron ejecutadas**: la revisión automática de permisos
rechazó `registry-upgrade ba3882a` por considerar necesaria autorización explícita
para modificar el backend y crear tablas en la base compartida de producción.
Se solicitó esa autorización; no se intentó eludir el rechazo.

El último diagnóstico remoto de lectura confirmó: piloto privado activo, modelo
`gpt-6-luna`, presupuesto USD 5, vencimiento Unix `1797116918`, registro desactivado,
22 recibos del piloto, ninguna solicitud incierta/en curso ni continuación en curso.
El costo histórico acumulado registrado era USD 0,051537660; esta tarea no agregó
generaciones ni costo. Las dos consultas remotas de estado usaron el ejecutor fijo
existente, con eliminación y comprobación de ausencia de sus archivos temporales.

No se crearon tablas, no se activó la persistencia ni se cambiaron configuración,
autenticación o prompt del hosting. El entorno de pruebas MariaDB fue detenido
y eliminado al cerrar las verificaciones. Se preservaron 112 archivos protegidos
(campañas, contratos Android, instrucciones, configuración, precios y ledger de
código) y la etiqueta de respaldo anterior. La incorporación desde Android y la
validación real en el dispositivo siguen pendientes, incluso después de autorizar
el despliegue.
