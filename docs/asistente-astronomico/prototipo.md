# Prototipo privado — estado posterior a las correcciones 0.3

Rama `experiment/asistente-astronomico`. Acceso local:
`http://127.0.0.1:18080/astro/local-tools/asistente-astronomico/`.
Exige APP_ENV local, sesión administrativa y CSRF; fuera de local responde 404.
No está desplegado, no hay endpoint Android ni acceso público. La generación
permanece deshabilitada por defecto. No se modifica su interfaz visual.

La primera campaña está archivada en
[evaluacion-2026-12-05/](evaluacion-2026-12-05/informe.md), sin alterar respuestas
o notas. Las [correcciones 0.3](cambios-0.3.md) y su
[reproducción determinista](correcciones-0.3/README.md) describen el estado actual.

## Modelo y configuración

**GPT-6 Luna (`gpt-6-luna`) es el predeterminado provisional**, configurable con
`model` en la configuración privada. No se sigue comparando modelos.
`openai_api_key` se mantiene exclusivamente en el hosting, en la configuración
privada existente. No se copia localmente, registra, muestra ni agrega a Git.

Generar requiere `enabled:true`, `generation_enabled:true`, tarifa privada de
las cinco categorías, revisión, caducidad y aprobación de Responses estructuradas.
Los valores faltantes deshabilitan; ni el formulario ni una ficha pueden aprobar
precios, cambiar flags o crear herramientas. No se cambió esa configuración.
Esta instalación local no dispone de la clave del hosting.

La referencia de tarifas de Luna se encuentra en
`includes/assistant/model-prices.json`; no constituye aprobación para gastar.
El diagnóstico histórico de modelos sólo confirma la visibilidad de aquella
fecha. No verifica saldo ni límite estricto de OpenAI. No se hizo un diagnóstico
nuevo ni se transfirió otro ejecutor al hosting en esta corrección.

## Flujo y contrato

Se pueden preparar pedidos sin enviar, cargar JSON sintético, inspeccionar planes
y evaluar tareas de forma separada. La pregunta se limita a 2000 caracteres;
el contexto inicial reutiliza ubicación/reloj del sitio y las ediciones sólo
afectan la prueba. No se persiste un nuevo lugar ni se cambian preferencias.

Responses usa `json_schema`, `strict:true`, `store:false`, tier default,
sin herramientas, historial, streaming, retries o segunda redacción. Máximo
una generación por envío. El schema actual es **intención privada v2**; se
mantiene lectura explícita de las interpretaciones v1 grabadas. El contexto
astronómico v1 no cambia. Nuevo texto del modelo aún no probado en vivo.

Las instrucciones están en `includes/assistant/instructions-v2.txt`. Reciben
restricciones de operaciones y fichas de la app seleccionadas desde el
[JSON oficial Android](catalogo-funcional-android.json), nunca las 75 completas.
El backend lee ese archivo directamente, sin catálogo paralelo; recupera hasta
cuatro fichas con disponibilidad y restricciones. Los IDs que puede devolver
el modelo se limitan a ellas. Se excluyen fuentes/rutas de código del contexto.
Ver [incorporación de futuras revisiones](incorporacion-catalogo-android.md).

Hay exactamente **dos operaciones**: fase instantánea y cruces diarios de
Sol/Luna. Los candidatos del catálogo funcional no se habilitan como herramientas.
La compilación 25 no tiene registro del asistente; las fichas informativas y
los cinco proxies web del laboratorio no autorizan navegación nativa.

`requested_fields` controla los datos presentados, incluida selección distinta
por cuerpo. Fechas fuera de cobertura, días omitidos y errores se explican por
código, sin nueva generación. Datos calculados orientan a Hoy; eclipses no
calculables orientan a Eclipses. Los pasos de notificaciones y ubicación se
obtienen de las fichas del propietario, sin activar ni guardar nada.

El plan es hipotético: `prototype_only:true`, registro Android no verificado,
executor previsto Android, `fallback_allowed:false`. El diagnóstico hosting usa
AC con origen fijo y hasta dos llamadas de 8 s, sin FastAPI/mini PC. No certifica
paridad numérica ni implementa la continuación pública del contrato móvil.

Fase: se conserva el instante, modelo y fracción del propietario; se formatea
sólo fase/iluminación solicitadas. Para fecha sin hora, la propuesta representativa
sigue pendiente y no se elige mediodía silenciosamente.

Cruces: `daily` ya ofrece intervalos. Se validan y aprovechan los lunares para
múltiples eventos y ausencia confirmada dentro del perfil conocido; los solares
permiten explicar continuidad pero no aportan lista completa. El diagnóstico
continúa **partial**, sin equivalencia Android. Un nulo sin evidencia se expresa
como desconocido. Las diferencias de duración del día se obtienen con IANA.

## Artículos

Se reutiliza el snapshot v2 publicado para AL; un error de lectura no simula
catálogo vacío. La búsqueda pondera título, tema asignado, resumen y palabras
clave, con distinción directa/complementaria. No llena cupos con lecturas débiles.
La búsqueda posterior se ancla a la pregunta original, no a instrucciones de un
ataque. IDs explícitos se resuelven por ID publicado. No hay embeddings ni otra
llamada de IA.

Referencias reconstruidas por ID, slug y canonical propios; se registra selección
`model` o `backend_post_search`. Las referencias descartadas quedan en diagnóstico.
No se prueba con esto una retirada ni el lector/navegación nativos.

## Presupuesto y conservación histórica

Presupuesto experimental USD 5. El ledger existente conserva su formato v1,
40 recibos e importes históricos. Nuevos recibos usan nano-USD exactos y conservan
el redondeo preventivo a micro-USD. PHP requiere enteros de 64 bits; las tarifas
no representables se rechazan en vez de redondearse a la baja.

La contabilidad separa entrada ordinaria, lectura de caché, escritura 30 min,
escritura 12 h y salida. Razonamiento ya está incluido en salida. Límites actuales:
petición máxima **32 KiB**, entrada reservada conservadora **65536 tokens**,
salida **2048 tokens**, dos tareas, dos artículos y tres referencias de función.
Las fichas adicionales no habilitan operaciones. La reserva usa la tarifa de
entrada máxima aprobada y toda la salida máxima; para las referencias de Luna
actuales equivale a USD 0,017408 por pedido.

Se reserva con lock antes de HTTP, se libera el lock durante la red y se cierra
con uso validado. Refusal/incomplete también consumen los tokens reportados.
Uso faltante, categorías incoherentes, TTL desconocido, timeout/crash o exceso
de límites mantienen la reserva y bloquean nuevos gastos hasta conciliación.
Repetir ID/hash no genera ni suma costos; un hash distinto con ese ID se rechaza.
No hay liberación automática por tiempo ni interfaz para resetear presupuesto.

El archivo permanece en `storage/assistant-prototype/ledger.json`, 0700/0600,
fuera de Git/despliegue y de HTTP. Reemplazo atómico con flush/sync; lectura y
replay sin cambios no reescriben recibos. Usar `docker exec -u www-data` para
leer ese estado local; los tests trabajan en temporales propios y no lo migran.
No se introduce base nueva, cola ni infraestructura. InnoDB del piloto futuro
sigue pendiente. No se presume límite estricto de la cuenta OpenAI.

## Privacidad y límites de validación

La sesión conserva contexto, intención y procedencia de referencias por diez
minutos; no guarda la pregunta nueva en el ledger ni agrega Analytics. No envía
coordenadas precisas al modelo; el contexto sólo declara que hay observador
confirmado y su zona. Las respuestas se muestran escapadas como texto, sin HTML
ni URLs ejecutables del modelo. `store:false` no equivale a retención cero.

Las regresiones, la reproducción de las veinte salidas de Luna y las pruebas
selectivas del catálogo oficial no hacen llamadas a OpenAI. El ledger real y
los 95 archivos de la campaña se verifican por huellas. Los pasos de ayuda,
selección de cantidades, plantillas y contabilidad se validan determinísticamente.
La comprensión de las nuevas instrucciones, elección de fichas por el modelo,
consumo/latencia del contexto selectivo y schema en Responses necesitan una
futura generación autorizada. No se inicia esa etapa ahora.

Siguen pendientes fase representativa definitiva, paridad científica Android/AC,
DTO móvil completo, registro de acciones, atestación, crédito/recargas,
privacidad productiva e interfaz Android. No se modifica Android ni los motores.
