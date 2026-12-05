# Prototipo privado — 05/12/2026

Implementación de laboratorio en la rama `experiment/asistente-astronomico`.
No es un endpoint Android, no está desplegado ni se publica en menú/sitemap.
Acceso local: `http://127.0.0.1:18080/astro/local-tools/asistente-astronomico/`.
Requiere sesión administrativa existente. Sin sesión redirige al login; fuera
de APP_ENV=local responde 404 antes de cargar credenciales, contenido o motores.
Cada POST exige CSRF. Respuestas privadas no-store, sin caché intermedia.

## Qué se puede revisar ahora

- Cargar una de las veinte [preguntas representativas](preguntas-prototipo.json),
  editar la pregunta y configurar instante/observador de prueba. El estado
  inicial reutiliza ubicación/reloj centralizados; las ediciones no los guardan.
- Seleccionar un modelo del listado real, preparar la solicitud completa sin
  credenciales y revisar prompt/schema. **Preparar no envía nada a OpenAI**.
- Cargar JSON de intención sintético/manual para comprobar validación, plan,
  artículos, acciones y plantillas. No se presenta como respuesta de un modelo.
- Inspeccionar el plan previsto para Android y solicitar aparte su evaluación
  en hosting. Sin fallback Python, algoritmos nuevos o alteraciones del motor.
- Revisar tokens, costo estimado y duración cuando se autorice generación;
  distinguir refusal, incomplete, JSON inválido, intención rechazada, error
  HTTP/transporte e incertidumbre contable. No hay campañas automáticas.

Responses está preparado con `text.format=json_schema`, `strict:true`,
`store:false`, sin streaming, herramientas, web search, previous_response_id ni
historial. Una llamada máxima de generación por envío, sin reintento, repair
loop o segunda redacción. El texto de cálculos proviene de formateadores PHP
deterministas; el modelo no puede suministrar ese texto en el tipo calculation.
Las preguntas conceptuales y de uso permiten texto breve con referencias
validadas. Aclaraciones se muestran sin ejecución; una reformulación sería
otra consulta independiente. Rechazo de astrología/fuera de ámbito es parte
del prompt y del contrato; su eficacia lingüística aún no se midió con modelos.

`includes/assistant/` contiene configuración privada, transporte OpenAI,
contratos/normalización, ledger, proveedores y coordinación. La UI sólo es
`local-tools/asistente-astronomico/index.php`, con estilos que extienden los
administrativos actuales. No se modificaron Docker, servicios públicos,
Android, motor AC, copias numéricas de transición ni tablas.

## Clave y conectividad

La configuración se carga con el mecanismo PHP existente desde
`/home/aquellaslunascom/config/asistente-astronomico.php`. Sólo el servidor usa
`openai_api_key`. Un override de ruta por variable de proceso
`ASSISTANT_PRIVATE_CONFIG_FILE` debe apuntar fuera del árbol web; no se acepta
por HTTP. No se copió la clave al equipo local, `.env`, sesión, logs o Git.

Como la clave permanece sólo en hosting y la UI es local, esta instalación no
puede generar con esa clave. El cliente está preparado, pero la primera prueba
facturable requerirá acordar una ejecución privada junto a la configuración,
sin copiar la clave ni cambiar APP_ENV del sitio productivo. El permiso puntual
para el diagnóstico no autoriza desplegar o habilitar ese puente.

El 05/12 se ejecutó el diagnóstico puntual autorizado por el usuario con la
herramienta remota existente y un PHP temporal autenticado. La clave se leyó
directamente en hosting y sólo viajó como Authorization a OpenAI. Se eliminó
el temporal en finally y se comprobó su ausencia mediante FTPS. Resultado:
HTTP 200, verificación TLS 0, 871,4 ms, **100 modelos** visibles y **cero**
solicitudes de generación. [Informe completo saneado](openai-models-2026-12-05.json).
El permiso excepcional fue para este diagnóstico, no para desplegar la UI.

El diagnóstico reutilizable está en `scripts/diagnose-assistant-openai.php`:
CLI por defecto; uso web únicamente bajo el wrapper temporal autenticado de
la herramienta y la constante interna de diagnóstico. Nunca publicarlo como
endpoint. No imprime errores crudos, headers, clave o cuerpo completo remoto.

List models confirma visibilidad, **no** compatibilidad Responses/Structured
Outputs por modelo, capacidad efectiva de generar, tarifas particulares,
crédito disponible ni un límite estricto configurado en el proyecto. La clave
restringida no permite inspeccionar la administración de facturación; el límite
de cuenta continúa sin verificar.

## Modelos y precios para revisión

Visibles en el diagnóstico, sin modelo seleccionado definitivamente:

| Modelo candidato | Entrada USD/1M tokens | Salida USD/1M tokens | Estado |
| --- | ---: | ---: | --- |
| `gpt-6-luna` | 0,10 | 0,50 | Precio de referencia; generación no probada |
| `gpt-6.1-terra` | 1,00 | 5,00 | Precio de referencia; generación no probada |
| `gpt-6.2-sol` | 2,00 | 10,00 | Precio de referencia; generación no probada |
| `gpt-6.2-astra` | 8,00 | 40,00 | Precio de referencia; generación no probada |

Tarifas Standard de contexto corto consultadas el 05/12 en la
[página oficial](https://developers.openai.com/api/docs/pricing),
[Luna](https://developers.openai.com/api/docs/models/gpt-6-luna) y
[Terra](https://developers.openai.com/api/docs/models/gpt-6.1-terra).
Instantánea machine-readable en `includes/assistant/model-prices.json`.
El listado completo incluye modelos de imagen/audio/transcripción/embeddings
y aliases anteriores; no todos sirven para esta tarea. Los demás se muestran
con precio/capacidad por revisar, sin autorización de gasto.

No se aplican descuentos de caché, Batch/Flex o supuestos de razonamiento en
la estimación. Se solicita tier default, sin herramientas. Tarifas/región,
cache writes o condiciones particulares requieren revisión antes de aprobar
precios: la estimación local no sustituye la facturación del proveedor.

## Cortes de gasto y reservas

La configuración actual que sólo contiene clave equivale a **disabled**.
Generar requiere ambas banderas privadas `enabled:true` y
`generation_enabled:true`, más una tarifa explícitamente aprobada para el
modelo, con revisión, caducidad y
`responses_structured_output_reviewed:true`. Nada del formulario puede activar
esas banderas o aprobar precios. No se modificó esa configuración privada.

Límites del corte:

- Presupuesto local fijo USD 5 = 5.000.000 micro-USD, guardado en ledger privado.
- 2000 caracteres de pregunta, solicitud serializada máximo 16 KiB, dos tareas
  independientes, una de fase y otra diaria, seis términos, dos artículos y
  tres acciones de registro cerrado.
- `max_output_tokens=2048`, que incluye razonamiento cuando corresponda.
  Reserva de entrada conservadora de 32768 tokens frente al payload acotado;
  no se hizo tokenización ni una consulta de conteo al proveedor. Contrastar
  esa cota y el costo real en la primera prueba autorizada.
- Una sola llamada Responses, concurrencia de generación uno. No retries
  automáticos, ni al fallar el transporte ni para reparar un JSON.
- cURL OpenAI 4 s de conexión/18 s totales y cuerpo máximo 1 MiB, TLS validado,
  sin redirects ni URL remota configurable desde pregunta/HTTP.
- Evaluación AC en otro POST: hasta dos llamadas de 8 s. No suma una búsqueda
  larga al mismo ciclo de generación de 18 s ni hereda timeouts de 90/180 s.

Ledger del prototipo: `storage/assistant-prototype/ledger.json`, excluido de
Git/despliegue y bloqueado para HTTP por reglas existentes. Directorio 0700,
archivos 0600, lock de filesystem y reemplazo atómico. No se eligió otra base
productiva ni creó una tabla para este laboratorio. Para el piloto público
multiworker se mantiene el diseño InnoDB del contrato, todavía pendiente.
No borrar el ledger para «restablecer» gasto: la suma comprometida se conserva.
En local se provisionó exclusivamente ese directorio para www-data mediante
`docker exec web-astro install -d -o www-data -g www-data -m 0700 /var/www/html/storage/assistant-prototype`.
Si falta permiso, la UI informa la indisponibilidad y el servidor no genera.
El ledger se administra con el mismo usuario PHP: usar `docker exec -u www-data`
en cualquier comprobación CLI de ese estado compartido local. Sus lecturas y
replays sin cambios no reescriben el archivo. Los tests unitarios usan otro
directorio temporal aislado, nunca ese ledger.

Se reserva antes de despachar y se suelta el lock antes de HTTP. Uso válido
cierra con costo estimado entero redondeado hacia arriba; rechazo/incomplete
también consumen lo reportado. Si faltan tokens o hay timeout/crash, la reserva
queda incierta y no se libera por reloj. El mismo ID/hash no vuelve a generar;
otro contenido con ese ID se rechaza. Replay devuelve recibo, no otra llamada
ni un resultado perdido que ya no se conserva. El formulario crea nuevo ID
por envío deliberado; reenviar el POST original conserva el ID.

No es una garantía de un tope físico exacto en el proveedor: el precio debe
ser correcto, la reserva debe cubrir la entrada real y otros consumidores de
esa clave no están en este ledger. No se verificó ningún hard limit OpenAI.
Un request incierto o ejecución que exceda la reserva requiere conciliación;
no hay interfaz para liberar reservas arbitrariamente.

## Hosting, plan Android y contenido

El plan es hipotético: `prototype_only:true`, registro Android no verificado,
executor previsto Android, `fallback_allowed:false`. Se usa la misma intención
normalizada para la evaluación del hosting, identificada aparte como diagnóstico.
No se hace pasar esa prueba por cálculo local ni por continuación aprobada.

Fase: AC `moon-instant`, valida fracción y nombre, usa instante congelado y
formatea porcentaje/fecha/hora sin pedir otra redacción. No utiliza edad media
o elongación eclíptica plegada para completar otra magnitud.

Horarios: AC `daily`, datos de primeras salidas/puestas por cuerpo y fecha;
salida etiquetada como **partial**, perfil diagnóstico propio y advertencia.
No acredita lista completa, estado de limbo superior, refracción Android por
densidad ni paridad numérica. Un nulo se presenta como «sin primera salida/puesta
informada en este resumen», no medianoche, «no hay cruce» o noche polar.
No se usa `daily-events` genérico como si fuera ese contrato completo.

El contenido usa snapshot consistente v2 AL del exportador existente, que
falla ante lectura inválida en vez de aparentar catálogo vacío. Reutiliza la
búsqueda por términos limitada y puede hacer una búsqueda determinista posterior
con términos propuestos por la interpretación. Los IDs del modelo deben estar
entre los candidatos; títulos/slug/canonical se reconstruyen desde el snapshot,
sin enlaces del modelo. Las referencias no se duplican en acciones. El
prototipo no prueba la navegación nativa, el lookup Android ni una retirada.

## Privacidad, verificación y trabajo pendiente

Sesión de laboratorio: contexto e intención temporales, diez minutos, borrado
al consultar tras vencimiento o mediante botón. No se persisten preguntas en
el ledger ni se conectan Analytics, Comentarios o IDs de dispositivo. No se
habilitó el registro editorial permanente del futuro asistente. Preguntas y
texto generado podrían contener datos personales: usar casos controlados.
`store:false` no es una promesa de retención cero por OpenAI.

Verificación realizada:

- `tests/assistant-prototype.php`: **63 comprobaciones** correctas en Docker
  PHP normal y otras 63 con `php -n`. OpenAI y ciencia simulados, ledger temporal:
  esquema, UTC/IANA/DST/día omitido, referencias, separación de instrucciones,
  flags, una llamada, replay/conflicto, refusal/incomplete/JSON inválido,
  uso faltante, reservas inciertas, concurrencia, corrupción y ausencia de PII
  o credenciales en ledger. El schema documental coincide con el enviado.
- `tests/assistant-prototype-http.py`: guardas locales/admin/CSRF, 404 producción,
  no-store, preparación sin envío, escape y bloqueo de banderas falsificadas.
  Sesión sintética eliminada, exportador editorial sólo de lectura.
- `tests/assistant-prototype-browser.py`: Chromium en contenedor temporal ya
  disponible, cuatro anchos 1440/768/390/320 sin overflow ni errores JS;
  preparación, JSON manual, enlace registrado, escape XSS y botón de generación
  bloqueado. Se corrigió el desbordamiento del texto de fuente en móvil.
  Evidencia visual local en `/tmp/assistant-prototype-browser/`, fuera de Git.
- Lint PHP de los módulos, UI, diagnóstico y prueba. JSON y referencias locales
  del paquete revisados. No se ejecutaron suites históricas que escriben WEB_DB.
- Lectura real local del snapshot AL v2: 30 artículos válidos. Evaluación real
  contra AC: fase `complete`, modelo `Meeus47-60/TT/compact-apparent`; resumen
  diario `partial`, modelo `AL-specialized-preserved-v1`, en 654,2 ms para las
  dos operaciones de esa muestra. Son pruebas de integración, **no** contraste
  científico Android/AC ni garantía de latencia.
- Diagnóstico OpenAI desde hosting: HTTP 200/TLS validado, 100 modelos, archivo
  temporal eliminado. No hubo generación ni campaña facturable. No se desplegó
  el prototipo, modificó Android, motores, tablas, cron o servicios existentes.

La validación anterior describe el estado del commit `b8bfc47`, antes de generar.
La [primera campaña autorizada del 05/12/2026](evaluacion-2026-12-05/informe.md)
completó después veinte casos por modelo, con tarifas verificadas y control
privado de USD 0,50. No se cambió la implementación ni se habilitó la generación
general. La campaña señaló una corrección pendiente de contabilidad de caché.

Quedan pendientes la selección del modelo, posibles ajustes de instrucciones y
catálogos, refusals de seguridad en vivo (las negativas temáticas observadas
fueron JSON válidos), concurrencia productiva, paridad científica Android/AC,
protocolo móvil completo, crédito/recargas, atestación/seguridad APK, políticas
de privacidad y la UI Android definitiva.
