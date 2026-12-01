# Importador JSON del CMS centralizado

Revisión: 22/11/2026. Implementación vigente: Aquellas Lunas,
`web/admin/contenidos/index.php` → `contentEditorValidatePackageJson()` →
`contentEditorDbImportPackage()` → guardado transaccional existente.
Las copias históricas bajo `contenidos/` y `local-tools/` no son este CMS.

## Diagnóstico y ampliación

El importador ya soportaba artículos, trivias, opciones, curiosidades, temas
`moon.*`/`astronomy.*`, publicación por producto y directivas embed en Markdown.
Faltaban entrada estructurada de widgets y una previsualización de publicación,
temas, widgets y advertencias. Se añadió `articulo.widgets`, opcional, sin cambiar
`version: 1`, los JSON anteriores ni los exportadores/lector Android.

Importación de **un artículo nuevo** por paquete. Nunca sobrescribe un slug ni
asigna/reutiliza IDs numéricos desde JSON. El ejemplo no se importa automáticamente.
Editar artículos existentes continúa siendo responsabilidad del editor normal.
La comprobación inicial valida formato; la importación verifica además existencia
de relaciones, unicidad del slug y restricciones de base de datos. Todo el guardado
es atómico: una falla no deja artículo, publicación o bloques parciales.

## Formato completo

UTF-8, objeto JSON, sin comentarios ni claves desconocidas. No es el JSON base64
de sincronización Android ni una exportación de tablas. Las dos propiedades
`version` tienen funciones distintas: raíz = formato del paquete, artículo =
versión editorial. Enteros/booleanos reales: no strings `"1"`/`"true"`.

### Raíz

| Campo | Tipo | Obligatorio | Valor por omisión |
|---|---|---|---|
| `version` | entero, exactamente `1` | Sí | Ninguno; omisión/error se rechaza |
| `articulo` | objeto | Sí | Ninguno |
| `trivias` | lista de objetos | Sí | Ninguno; usar `[]` si no hay |
| `sabias_que` | lista de objetos | Sí | Ninguno; usar `[]` si no hay |

### `articulo`

| Campo | Tipo/regla | Obligatorio | Valor por omisión |
|---|---|---|---|
| `slug` | texto `a-z`, `0-9`, palabras separadas por guiones; nuevo y único | Sí | Ninguno |
| `version` | entero ≥1 | Sí | Ninguno |
| `visible` | booleano | Sí | Ninguno |
| `titulo` | texto no vacío | Sí | Ninguno |
| `resumen` | texto no vacío | Sí | Ninguno |
| `markdown` | texto; el cuerpo final no puede estar vacío | Sí | Ninguno |
| `palabras_clave` | lista de textos | Sí | Ninguno; admite `[]` |
| `relaciones` | lista de slugs existentes, sin repetidos ni autorrelaciones al guardar | Sí | Ninguno; admite `[]` |
| `imagen_principal` | nombre de archivo de la galería o `null` | No | `null` |
| `topics` | lista de IDs únicos del catálogo controlado | No | `[]` para un artículo nuevo |
| `products` | lista de productos únicos admitidos | No | `["aquellas-lunas","aquellos-cielos"]` |
| `widgets` | lista estructurada descrita más abajo | No | `[]`; no agrega nada al cuerpo |

Se recortan espacios exteriores de textos; el Markdown final termina en salto de
línea. Las palabras clave/relaciones se normalizan como listas de texto, descartando
entradas vacías, conservando el comportamiento anterior. Imágenes no suben archivos:
deben existir en la galería del CMS, sin URLs externas ni rutas arbitrarias. La
posición de recorte inicial sigue siendo 50/50; el paquete no admite editarla.

`visible` global y `products` son capas separadas. Publicación efectiva requiere
artículo visible, válido, producto seleccionado y sección global habilitada.
Los bloques respetan además su propia visibilidad y heredan los productos del artículo; no admiten un campo products propio. Selecciones permitidas:

- `["aquellas-lunas"]`: sólo Aquellas Lunas.
- `["aquellos-cielos"]`: sólo Aquellos Cielos.
- Ambos IDs: compartido; se acepta cualquier orden de entrada.
- `[]`: ningún producto, sin cambiar `visible`.
- Omisión: compartido, como los paquetes heredados nuevos.

No se infieren productos de temas, título o widgets. Un tema general por sí solo
no impide publicar en AL: si el artículo es exclusivo AC hay que declararlo.

### Temas admitidos

Lunares: `moon.phases`, `moon.supermoon`, `moon.apsis`, `moon.nodes`,
`moon.libration`, `moon.encounter`, `moon.earthshine`, `moon.horizon`,
`moon.eclipse.lunar`, `moon.eclipse.solar`.

Generales: `astronomy.observation`, `astronomy.solar-system`, `astronomy.sun`,
`astronomy.stars`, `astronomy.double-stars`, `astronomy.clusters`,
`astronomy.nebulae`, `astronomy.galaxies`, `astronomy.cosmology`,
`astronomy.meteors`.

No crea temas nuevos desde JSON. Fuente autoritativa: `includes/content-topics.php`.
No cambia reglas de asociación con eventos lunares.

### `trivias[]`

| Campo | Tipo/regla | Obligatorio | Omisión |
|---|---|---|---|
| `codigo` | texto no vacío, único entre trivias del paquete | Sí | Rechazo |
| `visible` | booleano | Sí | Rechazo |
| `pregunta` | texto no vacío | Sí | Rechazo |
| `imagen` | archivo de galería o `null` | No | `null` |
| `opciones` | lista con al menos dos opciones | Sí | Rechazo |

### `trivias[].opciones[]`

| Campo | Tipo/regla | Obligatorio | Omisión |
|---|---|---|---|
| `texto` | texto no vacío | Sí | Rechazo |
| `correcta` | booleano | Sí | Rechazo |
| `explicacion` | texto no vacío para la correcta; texto o `null` en las otras | Sólo en la correcta | `null` en las incorrectas |

Exactamente una correcta por trivia. Se preserva el orden de las listas de trivias,
opciones y curiosidades. Para conservar el contrato histórico, la explicación de
una opción incorrecta, si se envía como texto, se valida pero no se almacena; usar
`null` u omitirla. El importador no admite IDs numéricos internos ni campos de orden:
los IDs se asignan al crear y el orden procede de la lista.

### `sabias_que[]`

| Campo | Tipo/regla | Obligatorio | Omisión |
|---|---|---|---|
| `codigo` | texto no vacío, único entre curiosidades del paquete | Sí | Rechazo |
| `visible` | booleano | Sí | Rechazo |
| `frase` | texto no vacío | Sí | Rechazo |
| `detalle` | texto no vacío | Sí | Rechazo |
| `imagen` | archivo de galería o `null` | No | `null` |

Los códigos editoriales de bloques son independientes de los IDs numéricos SQL.

## Widgets: dos formas equivalentes

### Directiva existente, en la posición elegida

Dentro de `markdown`, usar la sintaxis ya soportada:

```
[[embed url="https://aquelloscielos.com.ar/widgets/hr-diagram/?v=1&hr=2491"]]
```

Las comillas y saltos del Markdown se escapan conforme a JSON. Continúan admitidas
las directivas históricas de imagen, esquema, trivia y embeds de proveedores
permitidos. Nunca se habilita HTML/JavaScript arbitrario.

La política heredada de embeds inválidos no cambia: validación con advertencia y
omisión en la presentación pública. Ahora el importador muestra esa advertencia;
no se convierte en un rechazo nuevo de un paquete antiguo.

### Nueva lista `articulo.widgets`

```json
"widgets": [
  {"id": "hr-diagram", "version": 1, "parameters": {"hr": 2491}}
]
```

| Campo | Obligatorio | Valores/default |
|---|---|---|
| `id` | Sí | Uno de los cuatro IDs estables siguientes |
| `version` | No | Entero `1` |
| `parameters` | No | Objeto `{}`, con defaults del contrato del widget |

La lista debe ser array; cada entrada y sus parámetros deben ser objetos JSON.
`[]` es válido como lista vacía; **no** es un objeto de parámetros. No se admiten
`url`, `script`, `html`, `sandbox`, título ni rutas en cada descriptor. La versión
se declara en `version`, no mediante `parameters.v`.

Los descriptores estructurados inválidos se rechazan con su ruta de campo. El
importador usa el contrato común, sin consultas de red, para generar URLs y
**agregar las directivas al final del Markdown en el orden de la lista**. Para
ubicarlas entre párrafos, usar directamente la forma Markdown. No declarar dos
veces el mismo embed en ambos lugares salvo que se quieran dos inserciones.

No se crean tablas de widgets ni se guardan descriptores paralelos. Al copiar JSON
posteriormente desde el editor, los widgets aparecen como directivas normalizadas
en `markdown`; pueden reimportarse con otro slug sin perderlos. Ocultar un widget
del selector AC no invalida sus URLs ni impide importar una referencia publicada.

| ID | Parámetros admitidos | Defaults cuando se omiten |
|---|---|---|
| `hr-diagram` | `hr`: entero positivo; `star`: entero positivo o `sun`/`sun-search` | Vista general sin selección |
| `constellations-time` | `figure`, `years`: entero entre −500000 y500000 | `figure=orion`, `years=0` |
| `sun-earth-moon` | `fecha`, `datetime`, `t0`, `modo`, `velocidad`, `zoom`, `vistaTierra`, `refs`, `view` | `velocidad=4` (pausa); fecha/modo y referencias del simulador existente |
| `galaxy-collision-3d` | `simulation`, `quality`, `view`, `speed`, `visual_debug`, `vi`, `vg`, `vs`, `vd`, `vh`, `dd`, `db`, `dh` | `quality=auto`; escena inicial, cámara y aspecto del visor existente |

`figure`: `orion`, `cassiopeia`, `carro-mayor`, `bootes`, `can-mayor`, `centauro`,
`lira`, `aguila`. El control temporal utiliza pasos de500 años.

Sistema lunar: `fecha` YYYY-MM-DD de1980 a2070; `datetime`/`t0` ISO8601 con zona,
años1980..2070; `modo`: `meses|anom|draconico|eclipses`; `velocidad`: entero0..8;
`zoom`:1..6; `vistaTierra`: `0.07|0.75|1`; `refs`: conjunto separado por comas sin
repeticiones de `sunline,stars,initialMoon,initialEarth,nodes,apsides,rays`;
`view`: `full|eclipse`.

Galaxias: `simulation`: `merger-1to1`, `grazing-1to1`,
`coplanar-near-head-on-1to1`, `near-head-on-1to1`, `polar-1to1`,
`prograde-retrograde-1to1`; `quality`: `auto|25k|50k|100k` (según disponibilidad);
`view`: `perspective|face|edge|wide`; `speed`: `0.25|0.5|1|2|4`;
`visual_debug`: `0|1`; `vi`:0.5..1.7, `vg`:0..2, `vs`:0.6..1.6,
`vd`:0..1, `vh`:0..2, `dd/db/dh`:0.05..1.

Se aceptan números JSON o sus representaciones textuales admitidas por el contrato;
los enums son exactos y los parámetros canónicos se serializan como texto en URL.
Fuente de todos los rangos/defaults: `includes/shared-widgets/widget-contract.php`,
copia generada del paquete canónico de AC. No redefinirlos en el importador.

La web usa iframe controlado y carga diferida. En el contrato heredado Android,
los widgets nuevos siguen siendo enlaces seguros. Los embeds históricos conservan
su representación anterior. No hay cambios de schema1/schema2 ni del lector.

## Ejemplo completo y pruebas

[Paquete exclusivo de Aquellos Cielos con widget, trivia y curiosidad](examples/content-cielos-widget.json).

El administrador ofrece copiar este ejemplo además del ejemplo lunar anterior. El contador de widgets identifica los cuatro widgets AC del contrato; otros embeds heredados conservan su validación y su representación.
Ninguno se importa al copiar o validar. Antes de importar hay que revisar el resumen
de productos, temas, widgets y advertencias, y confirmar mediante la acción normal
autenticada con CSRF. No usar una revisión masiva para dar de alta artículos.

`tests/content-import-central.php` usa SQLite en memoria: valida los cuatro widgets,
errores de parámetros, todos los productos, defaults heredados, persistencia de
bloques/orden, protección contra sobrescritura, exportaciones Android invariantes,
roundtrip y fallas de guardado. `content-import-legacy-probe.php` permite comparar
normalización de paquetes antiguos contra el core anterior. No ejecutar la prueba
histórica `content-package-import.php` sobre WEB_DB compartida: escribe en ella.
