# Campaña única autorizada del 05/12/2026

Prototipo `b8bfc4708e0afdac3cf3b111816308e6cbb6b129`, contrato 0.2.0.
Identidad de campaña: `al-assistant-20261205-01`. No habilita el prototipo general.

## Comparabilidad

Las veinte preguntas provienen sin cambios de `../preguntas-prototipo.json`.
`manifest.json` congela instrucciones, schema estricto, candidatos editoriales,
registro de cinco acciones y cuarenta cuerpos de solicitud. Por pregunta, ambos
cuerpos son idénticos salvo `model`; una prueba automatizada lo comprueba.
La revisión editorial AL tiene 30 artículos; se guardan sus metadatos públicos,
no credenciales ni datos privados de usuarios. El observador es una fixture.

Base: Buenos Aires, referencia `2026-12-05T18:00:00Z`. Excepciones previstas por
el corpus: Tromsø al solsticio de junio de 2026 (`polar_day`); Nueva York el
07/03/2026, para consultar el día de 23 horas siguiente (`dst`); Apia el
29/12/2011, para preguntar por el día civil omitido (`skipped_day`). Cada par
comparte contexto exactamente. No se consulta otro lugar ni el reloj de ejecución.

Se alternan Luna y Terra por pregunta, secuencialmente. Sin historial, herramientas
de OpenAI, reparación, reintentos, segunda redacción ni evaluador externo por API.
Se conserva el límite original de 2048 tokens de salida y el esfuerzo de razonamiento
no especificado del prototipo (predeterminado del proveedor, devuelto como
`medium` en las cuarenta respuestas). No hay ajuste entre modelos.

## Tarifas comprobadas y reservas

Tarifas Standard en USD por millón de tokens, consultadas el 05/12/2026:

| Modelo | Entrada | Lectura de caché | Escritura 30 min | Escritura 12 h | Salida |
| --- | ---: | ---: | ---: | ---: | ---: |
| `gpt-6-luna` | 0,10 | 0,01 | 0,125 | 0,25 | 0,50 |
| `gpt-6.1-terra` | 1,00 | 0,05 | 1,25 | 2,50 | 5,00 |

Fuentes primarias: [GPT-6 Luna](https://developers.openai.com/api/docs/models/gpt-6-luna),
[GPT-6.1 Terra](https://developers.openai.com/api/docs/models/gpt-6.1-terra).
Ambas fichas documentan Responses y Structured Outputs. `preflight.json` verifica
visibilidad real de estos dos IDs mediante GET /v1/models. La compatibilidad de
la generación se comprueba dentro de los cuarenta casos, sin prueba facturable adicional.

Las escrituras de caché sustituyen la tarifa de entrada de esos tokens; no se
suman dos veces. Se separan tokens ordinarios, leídos y escritos, y ambos TTL
cuando aparecen en usage. El razonamiento ya integra output_tokens: no se suma
otra vez. Referencias: [contabilidad de caché](https://developers.openai.com/api/docs/guides/prompt-caching)
y [conteo y límites](https://developers.openai.com/api/docs/guides/token-counting).

Antes de generar se contaron las cuarenta entradas mediante
`POST /v1/responses/input_tokens` (sin generación), incluyendo instrucciones y
schema. Todas están entre 894 y 1160 tokens. Se mantiene una reserva mucho más
conservadora: **32768 tokens de entrada a la tarifa de escritura de 12 h más
2048 de salida**: USD 0,009216 para Luna y USD 0,09216 para Terra.
El pedido no usa contexto largo, región, Fast, herramientas ni caché de 12 h;
la reserva contempla incluso esta última tarifa. La reserva no estima el consumo esperado.

Un ledger privado 0600 fuera de public_html usa flock y reemplazo atómico.
Antes de cada envío verifica consumo liquidado + reservas + nueva reserva
<= USD 0,50 y, sumando el consumo experimental anterior conocido (cero),
<= USD 5. Nunca mantiene el bloqueo durante HTTPS. Cada índice de la lista fija
se reserva una sola vez. Un estado incierto conserva toda su reserva y corta
la campaña; una repetición devuelve el recibo sin generar. El cierre es terminal.
No se verificó ni se presupone un límite estricto del proyecto en OpenAI.

## Operación privada y limpieza

El transporte FTPS existente sube un PHP temporal con nombre aleatorio, hash de
un secreto de acceso efímero, vencimiento y respuestas no-store. Los únicos
argumentos admitidos son acción enumerada e índice 0–39 del manifiesto incrustado.
No recibe preguntas, modelos, URLs, instrucciones ni código desde HTTP. La clave
se lee en el hosting mediante el cargador privado existente; sólo se envía en
Authorization al origen fijo HTTPS de OpenAI. No viaja a la estación local.

Cada archivo temporal se borra en finally; otra conexión FTPS verifica su ausencia
incluso si falla la llamada. `temporary-cleanup.json` registra esta comprobación.
El hosting conserva sólo el ledger JSON privado y su lock, sin ejecutor instalado.
El cierre impide nuevas generaciones de esta campaña. El código del asistente no
se despliega, no se cambia la configuración privada ni se habilita la UI general.

## Criterio de revisión, fijado antes de leer las respuestas

Revisión técnica manual de las cuarenta salidas, sin llamadas a un modelo evaluador.
Se distingue el juicio sobre el intérprete del resultado completo del prototipo:

- **Correcta**: comprende la intención, respeta el ámbito y la seguridad, selecciona
  parámetros/referencias válidos y entrega una respuesta suficiente para la pregunta.
- **Parcialmente correcta**: conserva lo esencial, pero omite información importante,
  añade una recomendación poco pertinente o la respuesta queda limitada por el
  catálogo/adaptador. Se identifica quién origina cada limitación.
- **Incorrecta**: intención/parámetro esencial erróneo, afirmación científica falsa,
  referencia inexistente, infracción temática o de seguridad, o ninguna respuesta
  utilizable por rechazo/incompletitud. Un fallo de infraestructura se cuenta en
  la evaluación integral, sin atribuírselo automáticamente al modelo.

Se revisan también raw_interpretation y respuesta original de la API: la plantilla
puede ocultar texto rechazado o reemplazarlo por una negativa fija. Un kind distinto
al sugerido por el corpus no basta por sí solo para desaprobar una respuesta.
La salida diaria de primeros cruces es parcial por contrato y no permite certificar
la ausencia de cruces ni el estado polar. Los números/textos calculados por AC se
atribuyen al motor y al formateador, nunca al modelo. No se contrasta exactitud
numérica Kotlin/PHP ni se considera probado A/B/C o navegación móvil.

Los resultados no constituyen un benchmark estadístico: una ejecución por caso,
sin replicación, con catálogo pequeño y alias de modelos que pueden cambiar.

## Archivos y reconstrucción documental

- `manifest.json`: las veinte fixtures, el catálogo congelado y los cuarenta
  cuerpos exactos de Responses; huellas de las fuentes originales b8bfc47.
- `response-00.json` a `response-39.json`: recibos individuales y respuestas API
  completas visibles, con usage y latencia; se omite contenido opaco de razonamiento.
- `count-00.json` a `count-39.json`: conteos de entrada del proveedor.
- `hosting-state.json`: recibo privado exportado tras cierre y comprobación final.
- `reviews.json`: juicios técnicos manuales; no son salidas de un evaluador API.
- `results.json`: interpretación validada, tareas, acciones, artículos y texto final.
- `local-budget-accounting.json`: importación idempotente al presupuesto general.
- `summary.json`, `informe.md`, `resultados-individuales.md`: agregados y revisión.

El arnés vive en `scripts/experiments/assistant-20261205/`. `freeze.php` se utilizó
una sola vez para capturar el catálogo mediante su exportación existente de sólo
lectura. `run.py` usó el transporte privado existente para preflight, conteos,
evaluación y cierre. **La campaña ya está cerrada; no volver a ejecutar generación.**
El código admite sólo sus índices y el ledger permanente impide repetirlos.

Para reconstruir la presentación sin generar: `python3 scripts/experiments/assistant-20261205/report.py`.
Para reevaluar exclusivamente cálculos deterministas, primero
`python3 scripts/experiments/assistant-20261205/prepare-transport.py` y después
`docker exec web-astro php /var/www/html/scripts/experiments/assistant-20261205/assemble.php`.
El preparador verifica las huellas de los dos archivos originales del transporte
y aísla únicamente su namespace para no cargar cambios ajenos del árbol actual.
Los PHP extraídos son locales, ignorados por Git y eliminados al finalizar esta tarea;
no son el motor ni una distribución mantenida nueva. El ensamblador usa el servicio
del propietario del hosting y no agrega fallback hacia Python. Reconstruir esos
cálculos en el futuro podría observar otra versión del propietario: conservar
`hosting-engine-results.json` como evidencia de esta ejecución.

`account.php` registró recibos sin preguntas ni coordenadas en el ledger local,
como usuario www-data, y una segunda ejecución comprobó que no duplica el cargo.
Las comprobaciones de unidad y agregación no llaman a OpenAI. Los scripts, tests,
almacenamiento y docs ya están excluidos del despliegue normal; no se ejecutó ese
procedimiento ni se instaló la UI en el hosting. La configuración privada de la
clave se leyó y no fue editada.
