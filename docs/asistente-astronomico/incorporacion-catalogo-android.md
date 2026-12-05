# Incorporación del catálogo funcional propiedad de Android

La fuente consumida directamente por PHP es
`docs/asistente-astronomico/catalogo-funcional-android.json`; el Markdown homónimo
es la referencia humana transferida por Android. **No editar ninguno desde web**,
no crear una segunda lista de instrucciones y no completar datos mediante
suposiciones sobre pantallas, versiones o niveles.

La revisión recibida es **2026-12-05.1**, esquema 1, 75 fichas, Aquellas Lunas
**1.1.2 / 25**. Declara revisión Android
`7c577528474be5c36df4970d89f0c3839bde3049`, base
`3bc355b479b361971012e8706ef59d2751f8874b` y Wear
`0.26-watchface-push / 26`. Es evidencia estática; no certifica política remota
actual, dispositivos físicos ni compilación compatible con el asistente.

## Lectura y selección

`assistantAndroidCatalogSnapshot()` lee y valida el JSON original; el índice por
ID sólo vive en memoria de la petición. Si falta, es inválido, usa esquema
incompatible, otro producto o IDs duplicados, falla de forma cerrada, sin recurrir
a una copia de conocimiento anterior. Se conservan campos opcionales compatibles.
No existe descarga remota automática ni sincronización nueva.

`assistantRetrieveFeatures()` busca en nombre, aliases y preguntas de ejemplo,
con apoyo de ruta, controles e información. No envía el catálogo entero:
recupera hasta tres fichas principales y, si hace falta por nivel, una cuarta
con Nivel de uso. Las consultas claras de avisos, ubicación y eclipses priorizan
su ficha. La asociación de las dos operaciones ejecutables a Hoy se comprueba
contra la ficha propietaria. Se desambiguan mapa/trayectorias y widgets/calendarios.

El modelo recibe sólo las fichas seleccionadas, con disponibilidad y restricciones
completas, sin `evidence`, `sources` o rutas técnicas `navigation.existing`.
Su schema sólo permite sus IDs. Un nombre o alias puede ser ambiguo; la selección
léxica no garantiza comprender toda paráfrasis. Es preferible no recomendar
antes que inventar una ficha. Ajustes de búsqueda pertenecen al backend; corregir
contenido de una ficha requiere una revisión del propietario.

## Versión, nivel y acceso

Las fichas describen la compilación auditada, no la primera APK que incorporó
cada función. Un cliente diferente se marca `different_build_unverified`, sin
inventar una versión mínima. Móvil y Wear no se equiparan por código de versión.
El nivel puede ser desconocido; los mínimos `basic`, `photography`, `complete`
son acumulativos **predeterminados**. Las opciones ocultas y los controles por
nivel se conservan. La política y los permisos efectivos los confirma Android.

El contexto opcional de pruebas (`product`, `module`, `version_code`, `level`,
`policy`, `comments_enabled`) sólo describe condiciones; no autentica una APK ni
habilita navegación. Las claves de política no se convierten en permisos. Se
respeta la distinción del catálogo: `screen.trajectories` es local y la bandera
de Comentarios es independiente. Las limitaciones de datos, TLE, meteorología,
gráficos, reloj y permisos siguen junto a cada ficha.

`navigation.common_action_ids` es un borrador informativo. No se despachan rutas,
intents, callbacks ni efectos desde esos datos. El registro nativo del asistente
sigue sin existir en la compilación 25. Los enlaces web del laboratorio llevan
`platform:web_prototype`; no acreditan acción Android. El catálogo tampoco
habilita sus `assistant.operation_candidates`: el registro ejecutable conserva
exactamente **dos** operaciones.

## Procedimiento para una revisión futura

1. Recibir JSON y Markdown juntos desde un commit Android identificado, con
   revisión nueva. Mantener intactos bytes, IDs y contenido del propietario.
   Pedir a Android cualquier corrección editorial o de funcionamiento.
2. Verificar hashes de origen/destino, revisión, producto, esquema, build y
   cantidad de fichas. Validar JSON, IDs únicos, campos requeridos y coherencia
   de fichas Markdown. No reescribir rutas de evidencia para adaptarlas a web.
3. Revisar la diferencia: IDs retirados, aliases, pasos, cambios de nivel,
   controles ocultos, condiciones, acciones y candidatos. No interpretar un
   candidato como registro aprobado. Un cambio incompatible requiere adaptar
   el lector antes de activar el nuevo esquema.
4. Sustituir el par de archivos de forma revisable; en un entorno operativo
   autorizado, prepararlos con hashes verificados y activar el JSON mediante
   reemplazo atómico, después de validar ambos. No publicar un archivo parcial.
5. Ejecutar `tests/assistant-android-catalog.php`, `tests/assistant-corrections.php`
   y las regresiones del prototipo en Docker. Actualizar el schema documental
   v2 exportado desde PHP si cambia su enum global; los pedidos reales seguirán
   usando sólo IDs seleccionados. Revisar las asociaciones semánticas del
   backend si se retira o cambia una ficha usada por una operación.
6. Registrar commit origen, revisión, hashes, cantidad, pruebas y discrepancias.
   Ninguna renovación autoriza llamadas a OpenAI ni despliegue. No tocar la
   campaña histórica ni sus calificaciones.

En esta incorporación sólo se verificó la identidad de los archivos recibidos
y su estabilidad local; no se leyó otro checkout Android para certificar por
separado sus hashes de origen. El recibo de incorporación conserva los hashes
locales y la procedencia declarada, sin afirmar una certificación de dispositivo.

**Discrepancia conservada:** `common_contract.version` del JSON propietario dice
`0.1.0`; el contrato web conciliado vigente pasa a 0.3.0. No se corrige el archivo
Android manualmente. Ese metadato documenta el contexto de origen y no gobierna
el protocolo ni autoriza acciones/operaciones. Sus referencias se concilian por
IDs y deben revisarse con el propietario en una transferencia posterior.

## Empaquetado y privacidad

No se despliega nada en esta tarea. `docs/` ya está excluido del despliegue normal;
el lector funciona en el prototipo privado local. Antes de un despliegue futuro
habrá que acordar una inclusión explícita del **mismo artefacto propietario** en
almacenamiento privado y adaptar su ubicación de lectura, sin publicar rutas ni
mantener otra versión editable. No habilitar el asistente si falta el catálogo.
Se requiere autorización posterior; no se cambia hoy el script de despliegue.
