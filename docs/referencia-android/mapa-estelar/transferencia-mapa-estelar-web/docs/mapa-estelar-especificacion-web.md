# Mapa estelar de Aquellas Lunas Android: especificación para equivalencia web

Estado inspeccionado: **08/11/2026**, árbol de trabajo local de
`G:\Programacion\AquellasLunasApp`, incluidos los archivos del mapa aún no
versionados. No representa exclusivamente el último commit ni una release.

Referencia normativa consultada: `AGENTS.md` y `README.md`, en particular
«Público y filosofía», «Exactitud científica», «Interfaz y experiencia de usuario»,
«Alcance y validación proporcional» y las reglas de zona IANA. La aplicación
Android es aquí el objeto que se describe, no una nueva autoridad científica.
Antes de implementar en la web, el agente receptor deberá consultar las reglas
del repositorio web. Esta entrega no prescribe tecnologías o bibliotecas web.

Convención numérica: el texto utiliza coma decimal española; los bloques de
ecuaciones reproducibles emplean punto decimal y coma entre argumentos. Las
tablas de ángulos usan grados salvo indicación contraria.

La especificación se contrastó con el código, SQLite en modo sólo lectura,
JSON, avisos de licencias, generadores y pruebas indicados en §7. No se compiló,
ejecutó instrumentación ni manipuló el emulador: la tarea es documental. Las
validaciones anteriores se identifican como históricas, no como pruebas repetidas
para este documento. No se generaron capturas.

**Cómo usar este documento.** §§1–2 definen el comportamiento; §3 proporciona
los algoritmos de mapa y el contrato de efemérides; §4 separa comportamientos
portables de mecanismos Android; §5 establece casos de equivalencia; §6 distingue
estado, restricciones y pendientes; §7 identifica los recursos que es necesario
entregar. Las coordenadas de las 8406 estrellas, los 695 segmentos y los píxeles
de la textura son datos de entrada: deben acompañar este documento, no pueden
reconstruirse a partir de una descripción en prosa. Tampoco se reproduce aquí
la totalidad de las series numéricas del proveedor de efemérides.

## 1. Funcionalidades

### 1.1 Alcance y objetos

Mapa local del cielo del observador con dos vistas de una misma escena:
«Mapa circular» cenital y «Vista direccional» en perspectiva. Fecha, lugar,
selección, capas, fondo y filtro se comparten. El horizonte es geométrico,
ideal y plano: no relieve, edificios, horizonte fotográfico ni refracción.
El mapa funciona sin conexión, excepto abrir enlaces externos de atribución.

| Elemento | Implementación y datos disponibles | Presentación al seleccionar |
|---|---|---|
| Estrellas | 8406 identidades en SQLite; 8405 ordinarias, 8387 puntos ordinarios tras agrupar colisiones; posición fija RA/Dec, magnitud V adoptada, B−V opcional, nombre y constelación española | Nombre o designación; «Magnitud del punto X,XX · constelación»; Centrar; ×. Si proviene del buscador: estado de horizonte y, cuando procede, aviso de excepción al límite. Para componentes agrupados puede aparecer «Punto representado: …». |
| Sol y Luna | Coordenadas topocéntricas, altura/acimut geométricos, distancia km, diámetro angular grados, magnitud visual aproximada geocéntrica. Luna además fracción iluminada y orientación del limbo | Nombre; dirección cardinal y altura cotidiana o «Bajo el horizonte»; magnitud con un decimal; Luna añade porcentaje entero «% iluminada»; Centrar; ×. Distancia y diámetro calculados no se muestran en la ficha. |
| Planetas | Mercurio, Venus, Marte, Júpiter, Saturno, Urano y Neptuno, mismas magnitudes y geometría topocéntrica | Nombre, dirección/altura o bajo horizonte, magnitud con un decimal; Centrar; ×. Sin anillos, textura, fase planetaria ni escala angular real en el dibujo. |
| Constelaciones | 88 figuras modernas, 695 segmentos, 710 anclas y centros fijos de etiqueta, separados del catálogo dibujable | Localizar muestra nombre latino y «Constelación · estado de horizonte», Centrar y ×. No hay selección de figuras por toque ni ficha enciclopédica. |
| Referencias | Cuadrículas horizontal y ecuatorial, ecuador celeste, eclíptica, meridiano local, figuras y nombres de constelaciones | Capas independientes; no seleccionables por toque. |
| Fondo y Vía Láctea | Negro o cielo despejado ilustrativo; textura difusa registrada de ESO/S. Brunier | Opciones y diálogo de atribución, sin rótulos permanentes sobre la imagen. |

El modo global «Simple vista» excluye **sólo Urano y Neptuno** de los cuerpos
del mapa y del buscador. «Con instrumentos» admite los nueve cuerpos, aunque
Neptuno supere magnitud 6,5. Esto no constituye un modelo de detectabilidad.
No limita el catálogo estelar de 6,5 ni cambia el filtro manual. No se representan
Plutón, Tierra, cometas, asteroides, satélites, objetos de cielo profundo,
límites oficiales de constelaciones, ilustraciones ni asterismos adicionales.

Las estrellas carecen de rótulos individuales permanentes. No hay animación
automática, pausa, seguimiento de un astro, sensores de orientación o realidad
aumentada. La cámara se maneja manualmente.

### 1.2 Configuración inicial y alcance de persistencia

| Estado | Valor inicial sin estado anterior | Conservación |
|---|---|---|
| Instante | Reloj actual; entrada contextual nueva: instante del evento | Estado guardado de pantalla, compartido entre vistas y al volver de otras secciones; no es una preferencia permanente de fecha |
| Vista | Circular | Estado guardado de pantalla |
| Cámara circular | zoom 1; pan (0,0) | Estado guardado de pantalla |
| Cámara direccional | acimut 0°, altura 30°, campo vertical 60° | Estado guardado de pantalla; se orienta al cambiar desde circular ampliado |
| Capas | Todas apagadas, máscara 0 | Estado guardado de pantalla |
| Fondo | Negro | Estado guardado de pantalla |
| Vía Láctea | Oculta, intensidad 0,55 | Estado guardado de pantalla |
| Magnitud límite | 6,5 si no hay ajuste manual | Ajuste manual persistente entre sesiones, global para el mapa y todos los lugares |
| Selección | Ninguna | IDs y clave localizada guardados con pantalla; algunos cambios temporales limpian la selección estelar (§2.7) |
| Opciones/diálogos abiertos | Cerrados | Apertura de menú, buscador e información es transitoria; pestaña de opciones guardada, inicial Referencias |

El estado Android guardado resiste navegación y recreación de Activity dentro
del contrato de restauración del sistema; **no equivale a guardar cada opción en
disco como preferencia indefinida**. Sólo la magnitud manual tiene persistencia
explícita propia. El lugar y las preferencias globales se guardan fuera del mapa.

### 1.3 Tiempo y ubicación

La ubicación entra desde el observador seleccionado: latitud geodésica norte
positiva, longitud este positiva, elevación en metros y zona **IANA del lugar**.
El encabezado global permite «Cambiar» y conduce a Ajustes; no hay buscador
geográfico ni selector de zona dentro del mapa. Sin observador: «Elegí un lugar
para ver su cielo.» y «Configurar lugar»; no se inventa un cielo por defecto.

Cambiar de lugar conserva el instante absoluto y las opciones; cambia la hora
civil mostrada, el horizonte y la escena. Mientras se recalcula no se debe usar
una escena de otro lugar. No sustituir la zona por la del dispositivo ni por un
offset fijo. La adquisición/resolución de zonas pertenece al módulo de lugares,
con hosting público y alternativa manual offline, no a los cálculos del mapa.

El reloj vivo se actualiza cada **30 segundos** mientras la pantalla está
RESUMED. Un tiempo elegido es fijo. Minutos y horas son tiempo transcurrido;
días y meses son calendario de la zona del lugar. El dominio civil aceptado es
**1900-01-02 a 2100-12-30 inclusive**. La hora mostrada tiene precisión de minuto,
pero los pasos preservan segundos/nanosegundos del instante original. Aplicar
el selector arbitrario fija segundos y nanosegundos en cero.

### 1.4 Magnitud y recomendación preparada

Deslizador −1,5..6,5 inclusive, pasos de 0,1. Se muestra un decimal con coma.
Se filtran puntos ordinarios por `magnitud <= límite`, sin redondear antes de
comparar. A −1,5 no pasa siquiera Sirius (−1,46). No se modifica la SQLite ni el
tamaño, color y brillo intrínsecos de los puntos que pasan. El filtro no afecta
a cuerpos del sistema solar ni a geometría/etiquetas de constelaciones.

Una estrella buscada y seleccionada sobre el horizonte se añade como una única
excepción identificable aun si no pasa el límite, sin mover el deslizador.
Incluye la estrella especial Próxima; no se incorpora a la vista ordinaria.
La excepción sigue sujeta al horizonte y a la atenuación gráfica realista.
Los componentes de un grupo localizan el mismo proxy de dibujo, no puntos nuevos.

Precedencia: ajuste manual persistente > recomendación del lugar actual > 6,5
sin datos/error. Un cambio de lugar puede actualizar la recomendación pero nunca
sobrescribir un manual activo. «Usar valor predeterminado» borra el manual;
si hubiese una estimación válida la acción sería «Recuperar recomendado».

**En la composición actual no hay proveedor geográfico activo.** La fuente
`UnconfiguredSkyBrightnessSource` devuelve null. Están implementados interfaz,
conversión SQM y política de preferencia, no consultas a Light Pollution Map ni
un mapa mundial de contaminación. La interfaz dice «Valor predeterminado · sin
estimación local» o «Ajuste manual»; «Estimación orientativa del lugar» sólo
corresponde a una fuente inyectada válida. No existe corrección por meteorología
ni contaminación lunar en esta recomendación. No confundir esto con el aporte
lunar gráfico del fondo, que sí existe. La estimación se mantiene separada del
manual para un uso futuro en la textura, sin conectarla actualmente.

### 1.5 Búsqueda y navegación contextual

«Localizar» es un diálogo único para las dos vistas. Busca títulos y todos los
alias realmente disponibles en SQLite, independientemente de horizonte y filtro.
Con consulta normalizada vacía enumera los cuerpos permitidos en orden Sol,
Luna, Mercurio, Venus, Marte, Júpiter, Saturno, Urano, Neptuno. Las últimas dos
entradas dependen del modo global. No lista inicialmente miles de estrellas.

Resultados mientras se escribe, máximo 40 para consulta no vacía: nombre,
tipo «Estrella», «Constelación», «Sol», «Luna» o «Planeta», y avisos «Bajo el
horizonte», «Parcialmente sobre el horizonte» y/o «Fuera del límite de magnitud»
cuando corresponde. No exige pulsar buscar. Seleccionar cierra el diálogo y
centra/encuadra una vez; no cambia el instante ni activa seguimiento continuo.

Constelaciones: se aceptan latín, español almacenado y código IAU. Ejemplos:
Orion/Orión/Ori; Ursa Major/Osa Mayor/UMa; Crux/Cruz del Sur/Cru. Al seleccionarlas
se activa la capa de figuras, sin activar automáticamente sus nombres ni apagar
otras capas. La ficha y las etiquetas conservan el nombre latino.

El acceso desde una **conjunción** lleva el instante original del evento, no una
oportunidad fotográfica alternativa. Requiere el mismo observador vigente; se
ofrece independientemente del éxito del resolvedor de Planificador/Fotografía.
Al recibir un token nuevo fija el instante, limpia selección y encuadra la Luna
una sola vez cuando termina ese cálculo. Un mismo token no se reaplica al volver
de Ajustes o cambiar de vista. Atrás retorna al origen guardado. Desde Explorar,
en navegación por índices, el retorno es al índice; en pestañas se conserva el
sistema global. No aparece una barra principal adicional creada por el mapa.

## 2. Interfaz y experiencia de usuario

### 2.1 Estructura y jerarquía

Modo normal, de arriba abajo:

1. Encabezado global: marca «AQUELLAS LUNAS», lema «Una Luna diferente cada
   noche», lugar «nombre · Cambiar». No duplicar lugar/título en una tarjeta del
   mapa. Barra de pantalla compartida con flecha Atrás y «Mapa del cielo».
2. Fecha/hora pequeña y fila temporal compacta (§2.2).
3. Chips excluyentes «Mapa circular» y «Vista direccional», en ese orden, con
   separación 8 dp, fila con padding horizontal 4 dp.
4. Mensajes reales de error de capas si existen, con Reintentar.
5. Cielo ocupando todo el alto restante, negro base. En circular normal margen
   lateral de pantalla 16 dp y superficie científica de radio 16 dp, borde 1 dp
   #253348. En direccional o inmersivo el cielo usa el ancho completo sin ese
   marco. Separación normal de elementos y padding vertical: 2 dp.
6. Circular: ficha seleccionada debajo del cielo. Direccional: ficha superpuesta
   abajo dentro del visor, ancho máximo 560 dp, padding 8 dp e insets seguros.
7. Ayuda de una línea pequeña en modo normal. Circular: «Mirá hacia arriba ·
   Tocá un astro». Direccional: «cardinal · descripción de altura · Arrastrá
   para mirar». No se muestran ángulos numéricos permanentes.
8. Navegación global inferior, o rail a partir de 720 dp de ancho de ventana.
   El mapa no tiene el límite global de contenido de 1040 dp de otras páginas.

La fecha, controles temporales y chips quedan fuera del tema científico y
siguen el tema general claro/oscuro. El cielo, sus opciones y diálogos internos
usan siempre el esquema oscuro científico (§2.5). Las fichas circular/direccional
se componen fuera de esa isla y heredan el tema global.

Texto de dirección: índice cardinal `floor(((A+22.5) mod 360)/45)` sobre
N,NE,E,SE,S,SO,O,NO. En ficha de cuerpo, altura>60° «Muy alto», >30° «Alto»,
>10° «A media altura», resto sobre horizonte «Bajo». La ayuda direccional añade
altura de cámara>85° «Prácticamente encima nuestro», luego los mismos umbrales.
Son condiciones de código para reproducir el texto, no categorías científicas
que deban explicarse al público. La ficha de estrella tocada no muestra grados
ni esa clasificación de altura; la estrella buscada sí muestra estado de horizonte.

### 2.2 Barra temporal, selector y pulsación mantenida

Una sola fila, sin tarjetas ni bordes individuales, círculos, scroll horizontal
ni segunda línea de botones:

```text
                    dd/MM/yyyy · HH:mm
        −M  −D  −H  −m  Ahora  +m  +H  +D  +M
```

M=mes, D=día, H=hora, m=minuto. Fila de 38 dp de alto. Ocho celdas de peso 1;
Ahora peso 1,6: su centro coincide con el centro horizontal del conjunto.
Fecha `labelSmall`, una línea inmediatamente encima, sin identificador IANA.
Altura total habitual aproximadamente 54 dp. Letras `labelMedium`, Ahora en
negrita con fondo primaryContainer y esquinas extraSmall. Los incrementos son
transparentes; al presionar usan secondaryContainer. Deshabilitados, alpha 0,38.

Toque corto ejecuta un paso **al soltar**. Mantener: primera repetición a 450 ms;
tras cada repetición espera 240 ms para contadores 0..4, 120 ms para 5..14 y
60 ms desde 15. No hay paso inicial adicional al apoyar ni paso al soltar si ya
repitió. Cancelar/soltar/salir de composición detiene la tarea. Cada repetición
lee el instante más reciente. La primera abandona reloj vivo. Deshabilitar si
el destino sale del dominio. Accesibilidad y Enter/Espacio/centro ejecutan una
unidad, sin convertir la repetición en saltos de varias unidades.

Ahora corto retorna al instante actual y al reloj vivo; Ahora prolongado abre
«Fecha y hora». Diálogo con fecha y hora, «Aplicar» y «Cancelar». La fecha abre
el calendario compartido (con entrada manual disponible); la hora, selector
nativo 24 h. No hay un botón separado permanente para fecha ni slider temporal.
Hora arbitraria inexistente o ambigua por DST: rechazar y mantener el diálogo
con «La hora es inexistente o ambigua por cambio horario. Elegí otra.» Fuera del
dominio: «Usá una fecha entre 1900 y 2100.». Esto difiere deliberadamente de los
pasos de calendario, que resuelven huecos/solapamientos como se precisa en §3.2.

En anchos pequeños se reparten las mismas nueve celdas. A 328 dp de contenido,
cada incremento tiene unos 34 dp de ancho; layout 38 dp de alto. Hay expansión
táctil de plataforma donde sea posible, pero no una garantía de nueve áreas
independientes de 48 dp. Es un compromiso implementado, no un diseño de varias
filas pendiente de traducir.

### 2.3 Opciones y búsqueda

Botón «Opciones» arriba a la izquierda, negro alpha 0,85, esquina pequeña,
padding 4 dp e insets superiores/laterales seguros. Alterna un menú flotante;
toque exterior lo cierra. Cabecera horizontal «Referencias / Localizar /
Visualización». Referencias y Visualización cambian el contenido sin cerrar.
Localizar cierra opciones y abre el diálogo, no un segundo panel permanente.
La pestaña de contenido se conserva mientras exista su estado guardado.

Referencias contiene siete casillas en el orden de §3.6. Cada toque alterna la
casilla y conserva abierto el menú. Visualización contiene, en este orden:

- «Magnitud límite: X,X», slider de ancho nominal 280 dp con padding horizontal
  16 dp; rango y precedencia de §1.4. Cambio inmediato y persistencia por cambio.
- Texto de estado de magnitud y acción predeterminado/recomendado.
- «Fondo», chips Negro / Realista (separación 8 dp).
- Casilla «Vía Láctea».
- «Intensidad de la Vía Láctea», slider continuo 0..1, ancho nominal 260 dp,
  padding horizontal 16 dp. Disponible aunque esté oculta; no muestra porcentaje.
- «Información del fondo», que cierra el menú y abre diálogo.

El menú conserva el comportamiento de scroll/medición de DropdownMenu cuando
no entra en el alto; no hay layout web específico resuelto por el código.

Buscador: título «Localizar»; campo de una línea «Nombre o identificador»,
placeholder «Estrella, constelación o planeta», descripción accesible «Buscar
objetos del cielo». Lista desplazable de hasta 320 dp de alto. Cada resultado
es una fila completa pulsable, padding vertical 10 dp y horizontal 4 dp;
nombre `titleSmall`, tipo/estado `bodySmall` atenuado. Botón «Cerrar». Sin
coincidencias muestra «Sin coincidencias»; al alcanzar 40: «Primeras 40
coincidencias. Afiná la búsqueda.». Consulta vacía: cuerpos permitidos; no se
guardan historial ni favoritos. La consulta puede sobrevivir a recreación del
diálogo activo, no se promete conservarla después de cerrarlo y abrirlo de nuevo.

Información: título «Fondo del cielo», contenido desplazable de máximo 360 dp,
«Cerrar». Texto literal principal: «El fondo realista es una representación
aproximada de un cielo despejado. Su luminosidad también atenúa las estrellas y
la Vía Láctea.». Luego «Vía Láctea: ESO/S. Brunier», autoría Serge Brunier –
Frédéric Tapissier, CC BY 4.0 y adaptación: reducción 2048×1024, registro esférico,
reducción de estrellas puntuales y suavizado, sin IA. Botones externos «Imagen
original y autoría», «Licencia CC BY 4.0», «Condiciones de ESO» con las URL de
los avisos distribuidos (§7). No atribución permanentemente sobre el cielo.

### 2.4 Gestos, selección y cámara

**Circular:** norte arriba, este a la izquierda, sur abajo, oeste a la derecha,
como mirar hacia arriba. Arrastrar mueve el disco; pellizco escala alrededor
del foco; doble toque duplica zoom alrededor del punto tocado. Zoom 1..12,
sin rotación por gestos. A zoom 1, pan forzado a cero. Pan limitado para que
el centro del viewport no salga del disco original, aunque al ampliar el
horizonte puede quedar fuera de pantalla. «Vista completa» aparece arriba a
la derecha sólo si zoom>1 y restablece zoom1/pan0. Radio base = mínimo de ancho
y alto /2 −28 dp (mínimo 1 px); borde #778696 de 1 dp. Cardinales #BFCBD7, 14 sp,
centrados, desplazados 12 dp en N/S y 14 dp en E/O respecto del radio ampliado;
pueden desaparecer del viewport al ampliar. Tamaños estelares no escalan.

**Direccional:** vista rectilínea, sin inversión especular; acimut creciente
hacia la derecha y altura creciente hacia arriba. Arrastrar hace que el cielo
siga el dedo, con límites de cámara altura0..90°, acimut envuelto a360°,
campo vertical15..100°. Pellizco cambia campo vertical, **no conserva un foco
fuera del centro**. No hay handler propio de doble toque direccional ni roll.
«Vista inicial» arriba a la derecha devuelve 0°/30°/60°, no cambia tiempo ni
selección. Horizonte poligonal recortado, línea1 dp #778696 y ocho rumbos
N,NE,E,SE,S,SO,O,NO de14 sp; no dibujar astros debajo del horizonte.

Cambiar circular→direccional conserva la dirección central si circular estaba
ampliado; a zoom1 conserva la cámara direccional anterior. Conserva su campo.
Direccional→circular centra su dirección actual con zoom `max(2,zoomAnterior)`.
No vuelve necesariamente al disco completo ni iguala campo angular de ambas.

Toque de selección: cuerpos del sistema solar tienen prioridad sobre estrellas;
se elige el cuerpo más cercano dentro de `max(18 dp,radioCuerpo)` o la estrella
más cercana dentro de18 dp. Sólo candidatos cuyo centro está en viewport
(cuerpos admiten intersección por su radio), y sólo cielo sobre horizonte.
Un toque sin candidato limpia estrella, cuerpo y clave localizada mediante el
callback compartido. No se utiliza alpha gráfica para excluir candidatos: una
estrella totalmente atenuada por fondo diurno puede seguir siendo seleccionable.
Las referencias no interceptan toques. Anillo de estrella seleccionada: radio
6 dp, trazo1 dp #B8CBDC; cuerpo: radio propio+4 dp, mismo trazo/color.

Localizar estrella: circular centra su proyección con zoom `max(2,zoomActual)`;
direccional apunta conservando campo. Localizar cuerpo hace lo mismo mediante
su punto horizontal. Bajo horizonte: centra el horizonte en su acimut y conserva
la ficha explicativa; no desplaza fecha ni falsea altura/dibujo. Constelación:
algoritmo de encuadre §3.7. El botón Centrar reejecuta encuadre, no seguimiento.

### 2.5 Colores, texto y símbolos

Fondo base puro #000000 en ambos visores. La superficie externa circular es
#060C16. Las opciones internas y diálogos científicos permanecen oscuros incluso
si la aplicación general está clara. Principales tokens del tema científico:

| Rol | Color |
|---|---|
| primary / onPrimary | #D0B98C / #30270F |
| primaryContainer / texto | #30291D / #E0CDA7 |
| secondary / onSecondary | #A5BBD8 / #102343 |
| secondaryContainer / texto | #182638 / #CFDBEB |
| surface / onSurface | #0D1726 / #F2F4F8 |
| surfaceContainer / low / high / highest | #101B2B / #0D1726 / #182638 / #202E42 |
| onSurfaceVariant | #A3B0C3 |
| outline / outlineVariant | #687B95 / #253348 |

Controles temporales fuera de la isla usan esos tokens en oscuro; en claro:
primary #725914, primaryContainer #F4E6BE, onPrimaryContainer #33280D,
onSurface #172035, secondaryContainer #F4E6BE. No forzar sobre ellos la paleta
científica si el tema general es claro. Forma media global20 dp; superficie
circular16 dp; formas pequeña/extraSmall heredan Material3 (8/4 dp por defecto).

Tipografía sans serif de sistema, sin fuentes descargadas. Tokens personalizados:
labelSmall11 sp/interlínea15, peso Medium; bodyMedium14/21; titleMedium17/24
Medium; titleLarge21/28 Medium. Tokens no sobrescritos conservan Material3:
labelMedium12/16 Medium, bodySmall12/16, titleSmall14/20 Medium. Los textos de
Canvas usan Paint antialias: cardinales14 sp, etiquetas10 sp; constelaciones
11,5 sp por factor1,15. No crecen con zoom; sí con escala de fuente del sistema.
Esas unidades expresan densidad y jerarquía Android, no píxeles web obligatorios.
Ningún nuevo icono pictórico es necesario: controles usan texto, casillas,
chips, × y flecha Atrás de la aplicación.

Etiquetas de constelaciones sólo latinas; no «latín + español + IAU». Texto
centrado con sombra negra2 dp. Se omiten si colisionan o se recortan; no se
mueve su ancla para hacerlas entrar (§3.6). No existe una garantía de que todos
los nombres visibles astronómicamente quepan simultáneamente en pantalla.

### 2.6 Inmersión y orientación

En la **interfaz actual el botón «Pantalla completa» sólo está en direccional**.
Al activarlo se ocultan encabezado, título, navegación inferior/rail y pestañas
globales. Arriba a la derecha «Salir» y «Vista inicial»; Opciones sigue arriba
a la izquierda. Atrás sale primero de inmersión, no retorna inmediatamente al
evento. La barra temporal se superpone abajo, ancho máximo900 dp, padding
horizontal4/vertical2 dp e insets seguros. La ficha direccional se eleva por el
alto realmente medido de esa barra más8 dp. Chips de cambio de vista y ayuda
inferior se ocultan: no se cambia de vista desde la propia pantalla inmersiva.

La composición sabe renderizar circular si se recibe estado inmersivo circular,
pero no hay control normal para entrar directamente a esa combinación. Su
ficha se mantiene fuera del Canvas y su salida depende de Atrás, no del botón
direccional. No presentar soporte simétrico de entrada como funcionalidad ya
expuesta. En web cualquier decisión distinta deberá acordarse como adaptación.

Android activa orientación FULL_USER durante inmersión, permite vertical y
horizontal, oculta barras del sistema con aparición transitoria por deslizamiento
y reaplica al reanudar. Al salir restaura orientación previa y barras. Cámara,
tiempo y opciones sobreviven a recreación por rotación. No hay un diseño de dos
columnas especial para paisaje: la misma columna y superposiciones se miden
según espacio. En modo normal rige la política global de orientación de la app.

### 2.7 Estados especiales y detalle de cambios

- Primera carga/calculando sin escena: indicador circular. Error de catálogo:
  «No se pudo abrir el catálogo de estrellas.»; cálculo: «No se pudo calcular
  el cielo para ese instante.»; ambos con Reintentar.
- Constelaciones: «No se pudieron cargar las constelaciones.» con Reintentar,
  visible si alguna de sus capas está activa. Textura: «No se pudo cargar la
  Vía Láctea.» con Reintentar, sólo si la opción está activa. No bloquear cielo.
- Buscador: «Cargando catálogo…» o «No se pudo abrir el buscador.» y Reintentar.
  No confundir fallo con cero resultados. Una búsqueda de constelación requiere
  que también esté disponible su geometría; el índice textual por sí solo no
  garantiza el encuadre si falló ese recurso.
- Durante un recálculo del mismo lugar se mantiene la última escena hasta
  completar la nueva. La fecha de controles puede adelantarse respecto de la
  escena por esa latencia; no interpolación animada. Nunca mostrar la escena
  anterior como si correspondiese a un lugar distinto.
- Paso temporal, Ahora y aplicar selector limpian `selectedId` estelar; no
  limpian explícitamente cuerpo ni clave localizada. Constelación localizada
  conserva ficha con geometría actualizada, pero no recentra automáticamente.
  Cuerpo seleccionado conserva ficha mientras esté permitido. Estrella
  localizada queda inactiva si su ID ya no coincide con `selectedId`.
- Buscar o tocar otro objeto excluye las selecciones anteriores. × de estrella
  limpia su ID y clave localizada; × de constelación limpia clave pero **no**
  apaga la capa que activó; × de cuerpo limpia su selección.
- El toque sobre una estrella que era excepción del buscador limpia la clave
  localizada por el callback genérico: si no pasa el filtro, la excepción deja
  de dibujarse. Es una particularidad actual pendiente de decidir, no un modo
  de excepción permanente. Al bajar el límite sobre una estrella seleccionada
  por toque, la ficha puede permanecer aunque el punto deje de dibujarse.

## 3. Motor astronómico

### 3.1 Unidades, marcos y contrato de efemérides

Usar doble precisión para astronomía/geométrica; convertir a float sólo al
dibujar. Grados en datos RA/Dec de estrellas, altitud, acimut, campos y posiciones
de eclíptica; RA del proveedor de efemérides en **horas**, convertir por15.
Funciones trigonométricas en radianes. Distancias de proveedor en AU y km según
campo; `KM_PER_AU = 149597870.7`. Acimut desde norte hacia este, [0,360), altura
[-90,90]. Elevación en metros. Un rayo horizontal unitario local ENU es:

```text
E = cos(h) sin(A); N = cos(h) cos(A); U = sin(h)
A = wrap360(deg(atan2(E,N)))
h = deg(atan2(U,hypot(E,N)))
```

Proveedor actual: **Astronomy Engine 2.1.19**, código fijado y MIT en
`astronomy-vendor`. Las llamadas se realizan localmente. Para igualar el mapa,
el motor receptor debe proporcionar estas operaciones y convenciones, no una
consulta de salida/puesta ni coordenadas refractadas de otra pantalla:

| Operación requerida | Contrato numérico |
|---|---|
| Tiempo | `ut=(epochSecond−946728000+nano/1e9)/86400`, días desde 2000-01-01 12:00 UTC. Proveedor calcula TT/ΔT y tiempo sidéreo aparente con su modelo fijado. Zona IANA no cambia el instante astronómico. |
| Giro horizontal | Conversión RA/Dec suministradas literalmente + GAST del instante + latitud/longitud geodésicas, sin refracción. No agregar precesión a esas entradas. |
| Vector geocéntrico aparente de cuerpo | J2000 ecuatorial, AU, con corrección de tiempo de luz/aberración de `geoVector(..., Corrected)` del proveedor. |
| Observador | Vector geocéntrico del observador J2000 al instante, incluyendo rotación terrestre, geometría elipsoidal, altura y transformación de época del proveedor. |
| Rotación J2000→fecha | Precesión/nutación del proveedor; inversa y rotación eclíptica verdadera de fecha→ecuatorial verdadera de fecha. |
| Fotometría | Magnitudes visuales geocéntricas aproximadas del modelo `illumination` para Sol, Luna y siete planetas; no sumar una corrección topocéntrica propia. |
| Luna | Vector lunar y solar, orientación ecuatorial necesaria para ángulo de limbo y fracción topocéntrica especificada abajo. No se requiere la textura lunar 3D de otras pantallas. |

No es autosuficiente sustituir este contrato por el nombre de una función
Kotlin: para equivalencia de las efemérides deben entregarse también el proveedor
fijado/licencia o una implementación existente validada de esas operaciones.
Las series planetarias, modelo lunar, tablas de nutación, ΔT y fotometría no se
reimprimen en este documento; son dependencia técnica explícita, no decisiones
por deducir. Cambiar esos modelos puede producir diferencias aunque el mapa
geométrico esté bien. No hacer que decisiones Android de inyección/caché sean
obligaciones arquitectónicas web.

### 3.2 Fecha civil y pasos

Para instante `t` y zona IANA `Z`, obtener fecha/hora civil y offset de `Z`:

- ±minuto = `t ±60 s`; ±hora = `t ±3600 s`. Conservan fracciones de segundo;
  pueden recorrer dos horas civiles iguales en solapamiento DST.
- ±día = sumar un día a la fecha local conservando hora. ±mes = sumar mes
  calendario y recortar día al último válido. No «mes=30 días» ni día=86400 s.
- Operaciones de calendario: si la hora destino cae en un hueco, avanzar por
  duración del salto; en solapamiento mantener offset previo si es válido,
  en otro caso resolver con el offset anterior/más temprano de la zona, como
  `ZonedDateTime`. Una fecha omitida completa se desplaza tras el salto.
- Cada paso parte del resultado anterior: 31/01→28/02→28/03 en año común;
  no hay memoria de un día31 ancla. Verificar dominio sobre **fecha local
  resultante**. Si sale, no producir instante y deshabilitar botón.
- Selector manual: consultar offsets válidos para fecha/hora local; aceptar
  únicamente si hay uno. Cero o dos offsets: rechazar, sin elección silenciosa.

No redondear instantes a minutos para calcular. El formato de la barra oculta
segundos; no los elimina de un evento ni de un paso normal. Las funciones
históricas `dayInstant/dayFraction` permanecen y tienen pruebas, pero **el slider
de día civil ya no forma parte de la interfaz**.

### 3.3 Estrellas fijas y referencias ecuatoriales

Las RA/Dec del catálogo se usan **literalmente**, con épocas mezcladas de sus
fuentes (BSC FK5/J2000, Gaia J2016.0). Sin precesión de catálogo, movimiento propio,
paralaje estelar, aberración estelar ni refracción. No se usa la rama de estrellas
propagadas de `ObjectAstronomyEngine`; incorporarla sólo a una capa rompería
la alineación actual de puntos, figuras y textura. No afirmar precisión aparente
de segundos de arco de este catálogo en fechas arbitrarias.

Fórmula equivalente a la rotación horizontal, con `φ` latitud, `λ` longitud
este, `α` RA en grados, `δ` declinación, y `GAST` en grados:

```text
H = GAST + λ − α
U = sinφ sinδ + cosφ cosδ cosH
N = cosφ sinδ − sinφ cosδ cosH
E = −cosδ sinH
h = atan2(U,hypot(N,E)); A = wrap360(atan2(E,N))
```

En el giro fijo, el proveedor no utiliza elevación para modificar ese horizonte
ideal de estrellas. En cuerpos cercanos sí afecta el vector topocéntrico. En
cenit/nadir el acimut es indeterminado: el giro fijo devuelve convencionalmente0;
el adaptador planetario puede devolver null si `abs(cos(h))<=1e−12`, y el mapa
usa0 cuando necesita un acimut escalar.

Para reproducir GAST exactamente se usa el proveedor fijado. Su estructura es
`wrap360(ERA+(15*ee+P(T))/3600)/15` en horas, `ee` ecuación de equinoccios en
segundos de tiempo, `T` siglos TT desde J2000, y:

```text
P(T)=0.014506 + 4612.156534 T + 1.3915817 T²
     −0.00000044 T³ −0.000029956 T⁴ −0.0000000368 T⁵
```

En ese proveedor `ERA=wrap360(360*frac(0.7790572732640+
0.00273781191135448*ut+frac(ut)))`; usar fracciones/módulo normalizados para
fechas negativas. Nutación IAU2000B proporciona Δψ y Δε en segundos de arco;
`ee=Δψ*cos(oblicuidadMedia)/15`. ERA, nutación y TT deben venir del mismo modelo.
Para **contraste aproximado**,
las pruebas usan Meeus GMST con `d=ut` y `T=d/36525`:
`GMST=280.46061837+360.98564736629*d+0.000387933*T²−T³/38710000` grados.
No sustituir GAST por GMST si se busca igualdad estrecha: las tolerancias de
ese contraste son0,01° altura y0,02° acimut fuera del cenit.

### 3.4 Cuerpos cercanos y Luna

Planetas y Sol: obtener vector geocéntrico corregido J2000 `g`; vector observador
J2000 `o`; `topoJ=g−o`; rotar a ecuatorial de fecha; extraer RA/Dec/distancia y
aplicar giro horizontal **sin refracción**. La Luna usa la operación topocéntrica
de fecha del proveedor con aberración corregida, equivalente a su ruta estándar
`equator(Moon, OfDate, Corrected)`. No usar la posición geocéntrica para dibujar.

Diámetro angular calculado `2 asin(R/distanciaTopocéntrica)` en grados. Radios km:
Sol695700; Luna1737,4; Mercurio2440,53; Venus6051,8; Marte3396,19;
Júpiter71492; Saturno60268 (sin anillos); Urano25559; Neptuno24764.
El **dibujo no utiliza ese diámetro como tamaño de pantalla** (§3.8).

Iluminación lunar del mapa, topocéntrica: en J2000 `m=geoMoon(t)`, `o=observador`,
`s=vectorSolarCorregido`; dirección de la Luna al observador `a=unit(o−m)` y al
Sol `b=unit(s−m)`. Ángulo de incidencia `i=acos(clamp(a·b,−1,1))`;
fracción `f=(1+cos(i))/2`. El norte celeste **de fecha** transformado a J2000
se proyecta perpendicular a `sight=unit(m−o)` para obtener norte tangente; el
este tangente es `norteTangente × sight`. PA del limbo luminoso =
`atan2(b·esteTangente,b·norteTangente)`. Si degeneran los ejes, PA puede ser null;
para el dibujo se usa ángulo0 en ausencia de orientación. No usar el porcentaje
geocéntrico de fases como reemplazo silencioso.

Para orientarlo en la proyección circular, construir vector ecuatorial unitario
`u=(cosδ cosα,cosδ sinα,sinδ)`, norte `n=(−sinδ cosα,−sinδ sinα,cosδ)` y este
`e=(−sinα,cosα,0)`. Con PA en radianes y ε=1e−5 rad:
`q=u cosε+(n cosPA+e sinPA) sinε`. Convertir u y q al horizonte con el mismo
marco fijo y proyección circular **extendida** bajo horizonte. Ángulo de pantalla
`θ=atan2(yq−yu,xq−xu)`. No confundir PA ecuatorial con ángulo del Canvas.

Disco lunar unitario: para `y=−1+2i/96`, `L=sqrt(max(0,1−y²))`;
limbo derecho `(L,y)` para i0..96, luego terminador `((1−2f)L,y)` para i96..0.
Rotar puntos por θ y cerrar polígono. Dibujar sobre disco oscuro #15181D,
parte iluminada #E5E7EA, contorno #737B85 de0,5 dp. Direccional: tomar tangente
en punto circular `p+1e−5(cosθ,sinθ)`, invertir ambos a rayos, reproyectar en
perspectiva y medir `atan2(Δy,aspect*Δx)`; aplicar diferencia con θ al polígono
ya rotado. Es una Luna de fase plana pequeña, sin libración texturizada, aunque
el servicio de apariencia calcule datos adicionales que el mapa no dibuja.

### 3.5 Proyecciones, cámaras y recortes

**Circular azimutal equidistante cenital**, sólo h>=0:

```text
r=(90−h)/90; p=(−r sinA,−r cosA)
inversa: h=90−90*hypot(px,py); A=atan2(−px,−py)
vista: p'=zoom*p+pan; inversaVista=(p'−pan)/zoom
pantalla: centroViewport + radioBase*p'
```

Gesto con foco y desplazamiento normalizados en radioBase y factor k:
`z'=clamp(z*k,1,12)`. Si z'=1 devolver cámara inicial. En otro caso
`pan'=foco−(foco−pan)*(z'/z)+desplazamiento`; si `|pan'|>z'`, multiplicar por
`z'/|pan'|`. El clipping es al disco transformado y a límites de Canvas.

**Perspectiva direccional.** Para acimut a, altura h de cámara:

```text
F=(cosh sina,cosh cosa,sinh)
R=(cosa,−sina,0)
V=(−sinh sina,−sinh cosa,cosh)
ty=tan(FOVvertical/2); tx=ty*aspect; aspect=ancho/alto
X=v·R; Y=v·V; Z=v·F
px=X/(Z*tx); py=−Y/(Z*ty), sólo Z>1e−6
pantalla=((px+1)*ancho/2,(py+1)*alto/2)
rayo=unit(F+R*px*tx−V*py*ty)
```

Proyectar punto delante no implica que esté dentro de [-1,1]; recortar al
viewport aparte. Para segmentos, recorte paramétrico antes de dividir contra
los cinco semiespacios: `Z−1e−6>=0`, `Z*tx±X>=0`, `Z*ty±Y>=0`.
Interpolar endpoints en 3D, no unir puntos traseros a través de la pantalla.
El polígono del cielo es el rectángulo [-1,1]² recortado por componente U>=0
del rayo sin normalizar: intersección sobre cada borde con `t=Ua/(Ua−Ub)`.
Recortar fondo, referencias, estrellas y cuerpos a ese polígono. El terreno
que queda fuera conserva negro; no hay capa de suelo simulada.

Gesto direccional dx,dy en píxeles, alto H y zoom k:
`q=tan(FOV/2)`; `giro=deg(atan(2 dx q/H))`, `inclinación=deg(atan(2 dy q/H))`;
`a'=wrap360(a−giro)`, `h'=clamp(h+inclinación,0,90)`,
`FOV'=clamp(deg(2 atan(q/k)),15,100)`. El ancho no entra en esa sensibilidad.

### 3.6 Capas, figuras y nombres

Capas en orden de máscara y dibujo:

| Índice | Etiqueta | RGB | Muestreo y etiquetas |
|---:|---|---|---|
| 0 | Cuadrícula horizontal | #718B92 | Alturas15,30,45,60,75°, acimut0..360° paso1°; radios acimut0..330° paso30°, alturas0..90 paso1°. Etiquetas de altura en acimut45°; acimuts30°,120°,210°,300° a altura4°. |
| 1 | Cuadrícula ecuatorial | #8C849D | Paralelos δ=−60,−30,0,30,60°, RA0..360 paso1°; meridianos RA0..330 paso30°, δ−90..90 paso1°. RA0,60,..300 etiquetadas 0h,4h,..20h sobre ecuador; δ−60,−30,+30,+60 en RA0°. |
| 2 | Ecuador celeste | #6CADA5 | RA0..360 paso1°, δ0°. |
| 3 | Eclíptica | #B59C69 | Longitud eclíptica verdadera de fecha0..360 paso1°, latitud0°, rotación a ecuatorial de fecha. No eclíptica J2000 constante. |
| 4 | Meridiano local | #A17E83 | Acimut0°, altura0..90; luego acimut180°, altura90..0, paso1°. |
| 5 | Figuras de constelaciones | #8197AC | Arcos menores de círculo máximo entre HIP de JSON, máximo0,5° por tramo. |
| 6 | Nombres de constelaciones | #A2B4C6 | Centros RA/Dec fijos del JSON, sólo latín. |

RA360 se normaliza a0 al transformar. Primeras cinco capas: terminar una
polilínea al encontrar muestra bajo horizonte; conservar corridas de al menos
dos puntos. No interpolar la intersección exacta entre una muestra positiva y
negativa para esas cuadrículas: la discretización1° puede dejar pequeños huecos.

Figuras: para vectores unitarios a,b, si ambos U<0 descartar; si uno está bajo,
`t=Ua/(Ua−Ub)`, `c=unit((a+(b−a)t).E,(...).N,0)` y reemplazar extremo bajo por c.
Con `ω=acos(clamp(a·b,−1,1))`, `n=max(1,ceil(deg(ω)/0.5))`;
interpolar `unit(a*sin((1−t)ω)/sinω+b*sin(tω)/sinω)` para t=i/n.
Si ω<1e−9 usar a. Altura negativa mínima de redondeo se fija en0 al proyectar.
No filtrar anclas por magnitud ni crear estrellas para anclas sólo geométricas.

708 anclas tienen identidad canónica y proxy; tres sustituciones de posición:
HIP9487:33571→33572, HIP71795:38072→38073, HIP72105:38100→38101.
HIP30665 y HIP33165 sólo completan geometría, IDs null; no son puntos
seleccionables ni se les inventa magnitud. Centros de nombre son centroides
esféricos fijos calculados offline sobre anclas únicas. No recalcularlos
como centro de sólo la fracción actualmente visible.

Trazos alpha0,48; ancho0,55 dp para cuadrículas y figuras,0,8 dp para las otras
líneas. Etiquetas toman RGB de la capa opaco, centradas, sin escalar con zoom.
Política estable de colisiones: recorrer referencias/etiquetas en orden; caja
de texto con margen4 dp; rechazar si sale de Canvas o intersecta una aceptada.
Para nombres de constelaciones, además excluir cajas reservadas arriba izquierda
(0,0)–(110,56) dp, arriba derecha (ancho−220,0)–(ancho,104) dp y, en direccional
con estrella/cuerpo seleccionado, últimos110 dp de alto. Verificar las cuatro
esquinas dentro del cielo. No mover texto ni modificar ancla. La reserva inferior
actual no detecta selección de constelación por sí sola: posible solapamiento
con su ficha, señalado como limitación.

### 3.7 Índice y encuadre de búsqueda

Normalización exacta: Unicode NFD, eliminar marcas combinantes, minúsculas
independientes de idioma, conservar sólo letras/dígitos. Así HIP-32349 y
HIP 32349 son iguales; no hay transliteración de α→Alpha ni traducciones de
Sirius→Sirio inventadas. Cada entrada conserva título y alias normalizados
únicos. Coincidencia por subcadena; ordenar por alias exacto (0), prefijo(1),
subcadena(2), luego título y clave en orden de cadenas estable, no colación
española especial; tomar40. Una misma identidad no aparece varias veces por
sus alias, pero componentes distintos sí pueden compartir un punto de dibujo.

Índice estelar: leer todas las filas de `labels` ordenadas por star_id,kind,value.
Agregar cada valor crudo. Para HIP, HD, HR, SAO, FK5 y Gaia DR3 agregar también
`tipo + espacio + valor`; para «WGSN source HIP», agregar «HIP valor». Añadir
«ID id» y «Estrella id». Título: `stars.name` no vacío; si falta, primer alias
que contenga alguna letra; si falta, «Estrella id». No es necesariamente idéntico
al fallback del punto ordinario. Por eso pueden diferir ficha buscada/proxy.

Punto ordinario sin nombre: primer alias entre Bayer, Flamsteed, HR, HD, HIP,
en esa prioridad y luego valor. Prefijar tipo a HR/HD/HIP; en otro caso conservar
designación. Por último «Estrella id». Grupo: usar el `MapStar` de `render_id`;
para especial sin proxy ordinario usar su propia posición, V y B−V.

Encuadre de constelación: obtener rayos de anclas HIP únicas de todos sus
segmentos. Sumar y normalizar; si cuadrado de norma<1e−10 elegir primer rayo.
Dirección c; radio angular `r=max acos(clamp(c·v,−1,1))` en grados. Contar
U>=0: cero→Bajo el horizonte; algunos→Parcialmente sobre el horizonte;
todos→Sobre el horizonte. Se trata de **anclas**, no análisis completo de arcos.
Proyectar c con altura `max(0,hc)`. Radio disco d=max distancia entre ese centro
y puntos de anclas sobre horizonte; si ninguna, d=1.

- Circular: `z=clamp(0.82/max(d,0.06),1,12)`; si z<=1, disco inicial completo;
  si no, pan=−z*centro. En el primer caso no se fuerza centrado de la figura.
- Direccional: apuntar a c con altura limitada0..90; `r'=min(r,89°)`;
  `FOV=clamp(deg(2 atan(tan(r')/min(1,aspect)))*1.12+4,15,100)`.

Es un encuadre conservador limitado por cámara, no garantía de que una figura
muy extensa o bajo horizonte entre completa. No cambia etiquetas ni catálogo.

### 3.8 Fotometría visual y tamaños de pantalla

Para estrella de magnitud m, definir `q=clamp((6.5−m)/8,0,1)`:

```text
radio_dp = 0.62 + 1.14*q^1.45
alpha = 0.46 + 0.54*q^0.65
haloAlpha = 0.12*clamp((1.5−m)/3,0,1)
haloRadio = 2.4*radio_dp
```

Halo radial del mismo RGB: alpha central haloAlpha, a0,45 del radio el45% de
ella, borde0. Sólo m<1,5. Punto central no se blanquea; alpha y halo multiplican
atenuación del fondo realista. El zoom no cambia radios; no sumar flujo de grupos.
Se recorren puntos ordinarios por magnitud **descendente** y luego ID, de modo
que los brillantes se dibujan después. Una excepción especial se añade al final.

Color B−V: clamp[-0,4,2,0], interpolación lineal por canal entre estos anclajes:

| B−V | RGB base |
|---:|---|
| −0,4 | #8EB1FF |
| 0 | #D2E4FF |
| 0,4 | #FFFAEE |
| 0,65 | #FFEB9E |
| 1 | #FFB867 |
| 1,5 | #FF7443 |
| 2 | #E14430 |

Cada canal final `round(235*0.60+interpolado*0.40)`, limitado0..255. B−V null:
**#E8EBEF**, no aplicar esa mezcla a null. No transformar BP−RP, espectro ni
bandas heterogéneas a B−V. No asumir que esta codificación es radiometría física.

Cuerpos: Sol radio7 dp RGB#FFE09A; Luna7,5 dp con fase; planetas
`radio=1.25+1.75*clamp((7−m)/12,0,1)` dp,
`alpha=0.5+0.5*clamp((8−m)/13,0,1)`. RGB: Mercurio#D0C4B4,
Venus#F5E8C8, Marte#E2AC90, Júpiter#E0CFB3, Saturno#DBCCAB,
Urano#B5D4D7, Neptuno#AEBFDC. No se atenúan por el modelo de fondo como las
estrellas, ni se escalan con zoom. Orden de composición: negro base, fondo
realista, textura, referencias/nombres, estrellas, cuerpos, borde/cardinales,
controles y fichas. No hay blending aditivo de la textura: composición alpha
normal sobre el fondo.

### 3.9 Fondo realista: todas las constantes

Modelo ilustrativo de RGB lineal, no Preetham, dispersión física ni predicción
de detectabilidad. Unidad de alturas: grados. Para rampas:
`S(a,b,x)=t²(3−2t)` con `t=clamp((x−a)/(b−a),0,1)`.
Rayos unitarios locales del Sol s, Luna l y observación v; fracción lunar f.

```text
D = S(−6,10,alturaSol)
T = S(−18,−3,alturaSol) * (1−S(−2,12,alturaSol))
L = 0.012*f²*S(0,20,alturaLuna)*(1−D)
H = (1−clamp(v.U,0,1))³
P = clamp((v·s+1)/2,0,1)^4
W = T*H*P
Q = L*(0.15+0.85*max(0,v·l)^8)
R = 0.00015 + D*(0.018+0.32*H+0.08*P) + 0.38*W + 0.025*Q
G = 0.00025 + D*(0.12 +0.32*H+0.08*P) + 0.08*W + 0.012*T + 0.035*Q
B = 0.0006  + D*(0.38 +0.20*H+0.06*P) + 0.025*W+ 0.045*T + 0.055*Q
Y = 0.2126*R + 0.7152*G + 0.0722*B
E = max(0,Y−0.000254)
limiteGrafico = 6.9−20*E^0.35
atenuacionEstrella = 1−S(limiteGrafico−0.7,limiteGrafico+0.7,m)
atenuacionViaLactea = exp(−100*E)
```

El aporte solar depende de altura y dirección; el lunar también de fase,
altura y dirección. El Sol bajo horizonte sigue aportando crepúsculo. RGB base
de noche no es negro absoluto en modo Realista. Convertir cada canal lineal c
a sRGB: `12,92c` si c<=0,0031308; si no `1,055*c^(1/2,4)−0,055`;
redondear255*resultado y limitar0..255. No usar gamma2,2 en runtime (esa
aproximación se usa sólo en procesado offline de textura).

Negro: omitir por completo ese RGB y usar atenuación estelar1. Si textura
visible, alpha=intensidad manual, sin efecto solar/lunar. Realista: alpha de
textura=intensidadManual*atenuacionViaLactea. El filtro global por magnitud se
aplica antes, independientemente de esta atenuación local. Los cuerpos usados
para iluminación son todos los calculados, no sólo los que la preferencia
global permite seleccionar; Sol y Luna siempre están calculados.

Redondeo de dibujo: las llamadas Android `roundToInt` usadas en canales,
alpha de textura y cantidad de filas redondean al entero más cercano, con
empates hacia +infinito; para esos valores no negativos equivale a
`floor(x+0.5)`. El ajuste del deslizador aplica `round(x*10)/10` de Kotlin
(empates al par), después de discretizar sus pasos. No redondear magnitudes
de catálogo ni coordenadas antes de cálculos, filtros o claves de caché.

### 3.10 Textura de Vía Láctea y correspondencia celeste

Imagen distribuida 2048×1024 WebP sin pérdida, derivada de JPEG público ESO
6000×3000. No utilizar el original restringido de800 millones de píxeles.
La textura es un resplandor difuso con polvo, no una segunda capa puntual de
estrellas ni una imagen calibrada de brillo. Receta offline fijada en
`tools/milky-way/build.py`: reducción Lanczos; máscara de residuo respecto de
mediana5 más núcleos brillantes registrados; dilatación, reconstrucción Telea,
mediana3 y gaussiana sigma1,2 px en luz lineal aproximada gamma2,2 con longitud
periódica. Máscara51,83%; no separación física perfecta ni IA generativa.
Para equivalencia visual **usar los bytes entregados**, no repetir procesado
con parámetros deducidos de esta descripción abreviada.

Proyección equirectangular de un marco esférico **rotado empíricamente**, no
coordenadas galácticas IAU. En la fuente x derecha/y abajo:
longitud=180−360*x/6000; latitud=90−180*y/3000. Del vector ecuatorial fijo
`u=(cosδ cosα,cosδ sinα,sinδ)` obtener `(a,b,c)=M*u`:

```text
M = [−0.0019456876302114678, −0.8906788429595257,  −0.4546288739223743;
      0.4795513035696569,    −0.39977471789331054,  0.7811598569934111;
     −0.8775116874117908,    −0.21649797605891002,  0.42790403692663065]
U = wrap01(0.5−atan2(b,a)/(2π))
V = acos(clamp(c,−1,1))/π
```

Inversa de giro local: calcular en el mismo marco fijo los rayos horizontales
X de RA0/δ0, Y de RA90/δ0, Z de RA0/δ90. Para cualquier rayo local v,
vector ecuatorial `(v·X,v·Y,v·Z)`, después aplicar M. Así responde a instante,
lugar, dirección, zoom y pan exactamente como estrellas/figuras. No usar
precesión sólo para textura ni pegar el panorama al viewport.

Runtime Android: malla de40 columnas, `filas=min(64,max(24,round(40*alto/ancho)))`;
dos triángulos por celda (a,b,c) y (b,d,c). Evaluar rayo/color/UV/alpha por
vértice, no cada píxel. Convertir UV a unidades del bitmap. Si maxU−minU>0,5
en un triángulo, sumar1 a sus U<0,5 antes de interpolar. Shader repite U,
limita V, filtra bitmap. Se usan coordenadas continuas y centros de texel.
Colores de iluminación se interpolan tras conversión sRGB; alpha de textura
cuantizada por vértice a round(255*alpha). Esto y la malla son aproximaciones de
pantalla: un muestreo continuo distinto puede variar ligeramente la imagen.
No asumir un WCS oficial; el registro tiene precisión angular aproximada (§5).

### 3.11 SQM y fuente geográfica no conectada

Contrato preparado `SkyBrightnessEstimate(sqm,source,epoch)`: SQM finito0..30,
fuente y época no vacías. SQM debe representar brillo cenital total en
mag/arcsec², no radiancia ascendente satelital ni sólo brillo artificial. Relación
orientativa utilizada, documentada en el manual Unihedron ecuación2.3:

```text
NELM = 7.93 −5*log10(10^(4.316−SQM/5)+1)
recomendado=clamp(NELM,−1.5,6.5)
```

Sin estimación/error:6,5 con estimate=null, jamás un SQM inventado. El manual
y las alternativas están referenciados en `mapa-cielo-contaminacion-luminica.md`.
Los parámetros no dependen del filtro manual ni de la textura. Para habilitar
una fuente futura faltan acceso/credencial, condiciones de uso/caché, cobertura
y transformación correcta de su capa a SQM total. Son trabajo pendiente.

## 4. Arquitectura y rendimiento

### 4.1 Flujo y responsabilidades

```text
Observador seleccionado + instante vivo/fijo + máscara de capas
            ↓
SQLite validada → lista inmutable de puntos ordinarios ─┐
JSON figuras validado → anclas/segmentos/etiquetas ──────┤
Motor local → cuerpos y referencias de fecha ───────────┤
            ↓ lote asíncrono cancelable                │
Escena: instante, ubicación, estrellas sobre horizonte, overlay
            ↓
Preferencia de magnitud + selección buscada → lista dibujable
Estilo + Sol/Luna + instante/lugar → fondo y marco de textura
Cámara circular/direccional → proyección, recorte y Canvas
            ↓
Opciones, búsqueda y gestos actualizan sólo el estado correspondiente
```

`StarMapScreen` orquesta estado, cálculos, navegación local, controles y fichas.
`StarMapCatalog` carga/valida datos e índice. `SkyMapObjects` produce cuerpos y
referencias. `ConstellationGeometry` mantiene geometría independiente de estrellas
filtradas. Cámaras/proyecciones son funciones puras; dibujo estelar común a ambas
vistas. `SkyBackgroundModel` no modifica astronomía; su marco UV utiliza la
rotación fija compartida. El índice consulta fuera del hilo UI y muestra
geometría/estado del último cielo del observador actual.

### 4.2 Catálogo y recursos

SQLite `user_version=1`, metadata.version JSON `"android-stars-test-v1"`.
Se instala sólo la copia de nombre conocido `noBackupFilesDir/star-map/stars-test-v1.sqlite`:
si falta o hash no coincide se copia asset a temporal, comprueba SHA y renombra;
limpia sólo ese temporal. Se abre READONLY, sin collation localizada, comprueba
quick_check y versión; no toca SQLite de eventos ni bases desconocidas.
Ese mecanismo es Android; el comportamiento portable es integridad, lectura
inmutable y separación del catálogo de eventos.

Esquema mínimo necesario de datos:

| Tabla/vista | Campos y función |
|---|---|
| stars | id canónico; name nullable; ra_deg [0,360); dec_deg [−90,90]; position_source; constellation_id; catalog_v, visual_magnitude, magnitude_source/kind; bv nullable, bp_rp, color_source, spectral_type; is_special, ordinary_visible; render_id; warnings JSON. No confundir V de origen con V adoptada. |
| ordinary_points | Vista `SELECT * FROM stars WHERE ordinary_visible=1 AND render_id=id`; **entrada ordinaria de dibujo**. |
| constellations | id, iau_code único, name_es y name_latin. |
| labels | star_id, kind, value; PK tripleta. Identificadores grandes Gaia se conservan como texto exacto, no como número flotante. |
| metadata y tablas de procedencia | Auditoría, excepciones, fotometría/variables/múltiples y fuentes: conservar si se entrega catálogo completo; no se muestran íntegramente en la ficha del mapa. |

Grupos:18 pares a separación<=1″, proxy componente más brillante, desempate ID,
sin sumar flujos ni cambiar coordenadas/color. 36 identidades→18 marcadores;
8405→8387. No afirmar que toda agrupación sea sistema físico. V de variables
es estática;785 variables con representatividad no verificada. T CrB ID38528
excluida por V quiescente9,8, no reintroducir V máxima BSC2. Próxima49473,
V11,01, especial no ordinaria. Chechia49447 V6,45591 y Uñallamacha49475 V6,487
entran sin redondear. 247 identidades sin B−V mantienen neutral. Épocas mezcladas
y proxies son limitaciones de datos, no errores de la proyección.

Cobertura de labels inspeccionada: nombre449 registros/448 estrellas;
Bayer1894, Flamsteed2497, BSC designation3079, FK53000, Gaia DR36498,
HD8403, HIP8321, HR8403, SAO8386, WGSN source HIP448,
WGSN source designation449, variable designation785. Son **registros**, no
sumarlos para obtener estrellas únicas. No todos los objetos tienen todos los
identificadores. El índice contiene8406 entradas estelares +88 constelaciones
además de los cuerpos permitidos.

### 4.3 Trabajo asíncrono, estado y cachés

Android usa corrutinas: IO para SQLite/JSON/bitmap/proveedor de recomendación;
Default para proyección, referencias y búsqueda; Canvas no consulta bases ni
efemérides. Un marco fijo por lote para todas las estrellas, sin slots globales
mutables. Comprobar cancelación cada128 estrellas y entre cuerpos/capas/anclas.
Cancelar lotes anteriores al cambiar entradas; no confundir cancelación con
error. El cálculo de cuerpos usa scope `forEvaluation()` con caché terrestre
acotada a la evaluación; no una caché global por coordenadas redondeadas.

Cambiar tiempo/lugar/lista fuente/capas reevalúa el lote. Mover cámara no cambia
posiciones astronómicas. Mover magnitud sólo filtra escena; no consulta catálogo
ni efemérides. Realista/Negro/intensidad no modifican escena astronómica. Se
retiene último resultado del mismo lugar mientras llega el nuevo. Estimación
geográfica asíncrona se liga al lugar exacto; se acepta resultado sólo si su
ubicación coincide con la actual. Manual activo prevalece incluso al completarse.

Cachés concretas:

- Lista MapStar e índice de búsquedas sincronizados, una carga por proceso.
  MapStar precalcula RGB, radio y alpha. El índice conserva términos normalizados.
- JSON de constelaciones validado por hash y cached una vez. Se carga incluso
  con capas apagadas para encuadre del buscador. La clave de productor contiene
  estado de capas; el singleton evita releer bytes al alternarlas.
- Bitmap único2048×1024 ARGB_8888, `inScaled=false`; carga sólo cuando se activa
  textura. Una vez cargado permanece en caché al ocultarla; no se recicla entonces.
- Malla de fondo por tamaño/cámara/estado de cielo/estilo. Arrays reutilizados
  mientras esas claves no cambian; reconstruida durante cambios de cámara.
  No reprocesado fotográfico ni decodificación por cuadro.
- Atenuación estelar memorizada por lista, modelo de fondo y modo realista.
  Vectores de referencias direccionales por geometría y horizonte1° preconstruido.
- Paint, estado de gestos y layout de etiquetas reutilizan donde el código lo
  indica, pero se crean Paths/listas y gradientes de halo durante dibujo. No
  afirmar «cero asignaciones por frame» ni GPU3D: Canvas2D usa backend Android.

Estados de pantalla usan SaveableStateHolder por ruta y rememberSaveable; estado
efímero usa remember. Ciclo RESUMED controla reloj. La preferencia manual usa
SharedPreferences `sky_map_magnitude_v1`, string `manual`, validada finita y en
rango; ausencia/valor inválido=sin manual. La web debe conservar la semántica de
preferencia y restauración pertinente, no copiar nombres de clases/threads/APIs.

### 4.4 Memoria y evidencia de rendimiento

SQLite3.682.304 bytes; figuras216.276 bytes; textura comprimida595.310 bytes.
Bitmap decodificado8.388.608 bytes=8 MiB, más eventual copia gráfica. Malla
`n=columnas*filas*6` vértices; xy2float + uv2float + dos colores int por vértice:
24*n bytes; máximo368.640 bytes de arrays persistentes, además de objetos
temporales en construcción. Hay memoria adicional de catálogo, índice de alias,
escena y referencias; **no hay medición aislada actual de esas estructuras**.

Mediciones históricas consignadas en `mapa-cielo-android.md`, Debug,
1080×2400,10 calentamientos y70 muestras: construcción de malla p50/p95
7,46/10,63 ms en emulador API35 y6,21/12,04 ms en Moto g85 API36.
Decodificación34,43/105,64 ms respectivamente. PSS del benchmark
104192→119192 KiB /100018→121773 KiB. No son tiempo total de cuadro,
garantía de FPS ni mediciones de una futura implementación web. El benchmark
aislado hace muestreos sintéticos, no capturas de la interfaz.

### 4.5 Integración y límites de plataforma

Se conserva observador global, modo Simple vista/Con instrumentos, tema general,
preferencia de navegación, rutas de origen y entrada desde conjunción. La ruta
es Explorar / `sky-map`; otras secciones no comparten sus ajustes visuales.
No conectar este mapa automáticamente con la visibilidad lunar científica de
Inicio: su atenuación es gráfica y distinta de ese modelo.

Portables: catálogo, identidades, fórmulas, marcos, horizonte, reglas temporales,
selección, prioridad manual, UX, datos/licencias, equivalencia de resultados.
Específicos Android: Activity/WindowInsets, FULL_USER, unidades dp/sp y expansión
táctil, Material3, Canvas/BitmapShader/drawVertices, corrutinas y preferencias.
Son evidencia de cómo se logra el comportamiento, no tecnologías exigidas a web.

## 5. Casos de prueba y equivalencia

### 5.1 Criterios y datos de partida

Usar los hashes de §7 y doble precisión. Comparar ángulos por diferencia circular
mínima, no resta directa cerca0/360°. Para geometría pura tolerancia1e−10..1e−12
en coordenadas normalizadas; para marcos astronómicos con mismo proveedor,
tolerancia de redondeo1e−8° es razonable. Con proveedor distinto se requiere
contraste independiente:0,01° altura/0,02° acimut es la tolerancia **del giro
fijo aproximado** en pruebas, no certificado de exactitud aparente del catálogo.
Evitar decidir pertenencia por cifras redondeadas justo en horizonte o límite.
La igualdad visual por píxel entre tipografías/Canvas de plataformas no está
especificada; evaluar geometría, jerarquía, recorte, tonos y comportamiento.

Entradas geográficas usuales: BA lat−34,6 lon−58,4 elev0,
zona America/Argentina/Buenos_Aires; Greenwich51,48/0/elev0/Europe/London;
Tokio35,68/139,65/elev0/Asia/Tokyo; polos±90/0/elev0/UTC.

### 5.2 Casos astronómicos y geométricos

| Caso | Entrada concreta | Resultado esperado |
|---|---|---|
| Cardinales circular | h0°; A0,90,180,270° | (0,−1),(−1,0),(0,1),(1,0). h90°→(0,0); h45°,A0→(0,−0,5); h−0,00001°→no dibujar. Error<1e−12. |
| Zoom focal | Cámara1/0/0; foco(0,25,−0,3); factor3, pan0 | zoom3, pan(−0,5,+0,6); foco queda en pantalla normalizada(0,25,−0,3). Reducir a zoom1 restituye pan0. |
| Perspectiva | a0°,h30°,FOV60°,aspect0,5; mirar al rayo a0,h30 | Centro(0,0). Rayo a0,h60→y−1; aumentar acimut1° desplaza x positivo; aumentar altura1° desplaza y negativo. Rayo opuesto detrás→null. |
| Horizonte frontal | a0,h0,FOV60,aspect1; arco a340/h0 a20/h0 | Segmento horizontal y0 tras recorte; terreno bajo línea negro. |
| Referencias | 2026-11-08T03:00:00Z, cinco lugares anteriores | Meridiano x≈0 circular; ecuador coincide con RA0..359/δ0 del giro fijo; eclíptica λ0→δ0, λ90→+23,44°, λ270→−23,44° ±0,02°. Activar todo produce cinco referencias geométricas base más dos de constelaciones. |
| Cuerpos permitidos | Mismo instante, BA, Negro, magnitud−1,5 | Simple vista7 cuerpos, instrumentos9, independientemente de cuántos estén sobre horizonte. Neptuno sigue disponible con m>6,5. Ninguna estrella ordinaria dibujada a−1,5. |
| Luna fase | f=0;0,01;0,25;0,5;0,75;0,99;1 y θ0/1,3/−2,7rad | Área polígono/π igual f ±0,002. Orientación contra tangente topocéntrica hacia Sol ±0,003rad, también en perspectiva. |
| Figura Orion | 2026-11-10T06:00:00Z, BA, filtro−1,5, capas inicialmente off; localizar Orión | Figura activada, título Orion, todas sus anclas sobre horizonte; ninguna estrella ordinaria por filtro. Encadre de código mantiene anclas dentro de circular y delante de proyección direccional de aspect0,6. |
| Clip figuras | Rayos A0/h20 y A0/h−20 | Extremo recortado U0,N1,E0; ambos bajo→sin arco. Arco A0/h45 aA180/h45 pasa por cenit sin salto y paso<=0,500001°. |

Valores de control adicionales calculados documentalmente con la **fórmula
GMST independiente de §3.3** y RA/Dec reales de SQLite; son aproximaciones,
**no salidas exactas nuevas del ejecutable Android**. Tolerancias0,01° altura,
0,02° acimut. Elev0, lat−34,6/lon−58,4:

| Instante UTC / hora BA | Objeto y RA/Dec grados | Altura aprox. | Acimut aprox. |
|---|---|---:|---:|
| 2026-11-09 03:00 /09 nov00:00 | Sirius35310,101,287083/−16,716111 | 28,632110° | 91,231558° |
| mismo | Canopus35158,95,987917/−52,695833 | 43,860698° | 132,631250° |
| mismo | Betelgeuse34930,88,792917/+7,406944 | 24,072298° | 61,332906° |
| mismo | Polaris33409,37,952917/+89,264167 | −33,865198° | 0,047101° |
| 2026-11-10 06:00 /10 nov03:00 | Sirius, mismas coordenadas | 64,535000° | 50,514914° |
| mismo | Canopus | 69,003269° | 154,087888° |
| mismo | Betelgeuse | 47,354043° | 11,425885° |
| mismo | Polaris | −34,060886° | 359,393544° |

La sonda histórica de catálogo proyectó8387 puntos en diez cielos, sin filtro
manual ni pérdida por viewport: lugares BA, Greenwich, Tokio, poloN,poloS, en
ese orden; para cada uno instantes2026-11-08T03:00Z y2026-06-21T18:00Z.
Recuentos sobre horizonte: **4403,4337,4173,3989,4006,4013,4072,4072,4315,4315**.
No aplicar esos recuentos a otra ubicación BA más precisa ni a otra fecha.

### 5.3 Tiempo, ubicación e interacción

| Entrada/acción | Resultado esperado |
|---|---|
| UTC2026-12-31T23:59:27.123456789 +min | 2027-01-01T00:00:27.123456789Z; barra oculta segundos, cálculo los conserva. −min resta60s; ±hora±3600s. |
| UTC2024-01-31T14:23 +mes | 2024-02-29T14:23Z. Año2025→28feb; marzo31 de2024 −mes→29feb. Diciembre15+mes→15ene siguiente. |
| New York2026-03-07 12:15 +día | 08mar12:15,23h transcurridas. 31oct12:15+dia→01nov12:15,25h. |
| NY2026-11-01T05:30Z +hora | 06:30Z; ambas muestran01:30 con offsets distintos; −hora vuelve al primero. |
| NY07mar2026 02:30 +día | 08mar03:30 por hueco DST. Selector manual08mar02:30→rechazo. Selector01nov01:30→rechazo por ambigüedad. |
| Apia29dic2011 12:00 +día | 31dic12:00; selector30dic12:00→rechazo por fecha omitida. |
| Instante2026-11-08T03:30Z; cambiar de BA a Tokio | BA00:30, Tokio12:30 del08nov; mismo instante absoluto, posiciones locales diferentes. |
| Instante en extremo civil1900-01-02 00:00 UTC, −min | Sin resultado, botón deshabilitado. Máximo2100-12-30 23:59 +min→igual. |
| Toque/hold en+m | Toque al soltar una unidad. Hold inicia450ms, acelera por tabla§2.2, no añade unidad al soltar; cancelar detiene. |
| Ahora corto/largo | Corto reloj vivo; largo selector, sin cambiar previamente tiempo. Cancelar conserva instante; aplicar fija segundos0. |
| Evento Luna junto a Antares10/11/2026 | Evidencia contextual histórica: abre máximo original11nov2026 01:37 UTC−03 (04:37Z), no oportunidad fotográfica; +hora02:37, Ajustes/volver conserva02:37; Atrás vuelve tarjeta. Confirmar que la instancia de evento entregada usa ese mismo instante canónico. |
| Cambiar vistas, recrear por rotación, volver de Ajustes | Mismo instante/opciones/filtro; dirección conserva reglas§2.4, no reseteo a Ahora ni reaplicación de evento. |

### 5.4 Búsqueda, filtros y preferencia

SQLite real: buscar `Sirius`, `sir`, `HIP32349`, `HD-48915`, `HR 2491`,
`SAO151881`, `FK5 257`, `Alpha Canis`, `9 Canis`: Sirius ID35310 entre
coincidencias, con alias exacto antes de prefijos/subcadenas. No exigir resultado
único a consultas parciales: «ori» también coincide con «Majoris». Consultas
Orion/ORIÓN/Ori muestran Orion; español Cruz del Sur→Crux. Campo vacío lista
cuerpos; consulta imposible→Sin coincidencias; más de40 corta y muestra aviso.
No afirmar que «Sirio» o «α CMa» resuelven si no son alias presentes.

En BA09nov00:00, localizar Polaris: ficha bajo horizonte, cámara en su acimut
al horizonte, sin punto falso ni cambio temporal. Con límite1,0 localizar una
estrella de m>1: excepción única si está sobre horizonte y aviso correspondiente;
× la elimina. Próxima49473 no ordinaria debe poder encontrarse por
`Proxima Centauri`, manteniendo V11,01, sin inventar un brillo nuevo.

Filtro puro de fixture: puntos m−1,46;3,2;6,0, límite3,2→primeros dos inclusive;
pin del tercero→los tres sin duplicar; pin especial m11,01→primeros dos+especial.
Conservar las mismas instancias/datos RGB/radio, no modificar la fuente.
Mantener figuras/nombres disponibles con cero estrellas filtradas.

Preferencia: manual3,2; recomendaciones SQM18→3,9680555741943446,
SQM20→5,4942081460882894, SQM21,6→6,4348269959105515,
SQM22→6,5 tras clamp. Todas dejan efectivo3,2 mientras manual activo.
También sin datos sigue3,2. Borrar manual→recomendación actual; sin datos→6,5.
Guardar/salir/abrir conserva manual; cambiar lugar no lo sobrescribe. NaN/rango
inválido no deben persistirse ni presentarse como recomendación válida.

### 5.5 Fondos, textura y presentación

- Modelo sin Luna sobre horizonte: Sol A90/h−4 y rayo A90/h10 tiene mayor
  luminancia que rayo A270/h10. También con Sol h40; luminancia diurna>100×
  modelo Sol h−30. Estrella m3 hacia rayo diurno tiene opacity0;
  m5 de noche opacity>0,9. Con Luna llena A180/h70 el fondo hacia ella aumenta.
  Cambiar altura solar1e−5° entre−20 y30 no produce saltos de luminancia>1e−5.
- Negro sin textura→#000000 aunque Sol/Luna estén altos. Textura oculta o
  intensidad0 no ilumina fondo. Cambiar a Realista conserva intensidad manual
  máxima y aplica atenuación. Filtro manual no cambia la intensidad de textura.
- Rotación:29 estrellas de ajuste,28 reservadas; RMS reservado0,1402459103°,
  máximo0,2424687379°, criterio por referencia<0,35°. Canopus reservado
  RA95,987917/δ−52,695833 ↔ foto(4686,1908) sobre6000×3000,
  error0,0846866328°; Antares RA247,351667/δ−26,431944 ↔(3184,1214),
  error0,2424687379°. Ver JSON para las57 correspondencias, no ajustar a ojo.
- Consistencia UV:09nov2026 03:00Z, BA−34,6037/−58,3816; para Sirius,
  Vega RA279,234735/38,783689 y Antares247,351915/−26,432002, invertir giro local
  y comparar UV directo de RA/Dec: diferencia<1e−6 en cada coordenada.
  Barrer RA0..360 y δ−90..90 debe dar U,V finitos en0..1. Costura U no crea
  barrido por el medio del panorama. Ambas vistas y cambios de cámara mantienen
  alineación del rayo celeste, no de una posición de pantalla fija.
- Validación de presentación futura: nueve controles en una línea, Ahora
  centrado, fecha pequeña sin zona permanente, ningún texto truncado; cuerpos
  prioritarios al toque, opciones no permanentes, latín en constelaciones,
  cambio de vista/tiempo coherente, fondos independientes según modo, insets,
  inmersión con salida/retorno y atribución accesible. Esta tarea no ejecutó
  recorridos visuales ni certificó la apariencia en dispositivos nuevos.

## 6. Estado real de implementación

### 6.1 Implementado en el árbol inspeccionado

Dos proyecciones con gestos y recortes, catálogo offline inmutable y proxies,
cuerpos topocéntricos, fase/orientación lunar plana, referencias, figuras y nombres
latinos, búsqueda parcial de cuerpos/estrellas/constelaciones, fichas, encuadre,
barra temporal compacta con repetición y selector arbitrario, zonas IANA del
observador y navegación desde conjunciones. Filtro manual persistente,
prioridad de recomendación y conversión SQM preparadas. Fondo Negro y gradiente
realista direccional, aporte lunar aproximado, atenuación estelar y textura
difusa registrada con controles/créditos. Ventana inmersiva accesible por botón
direccional y salida Atrás, con restauración de estado.

«Implementado» no equivale a certificación visual exhaustiva. Las pruebas
existentes abarcan matemática y flujos; la última comprobación de búsqueda/filtro
en emulador quedó **parcial** por lecturas de accesibilidad inconsistentes,
como documenta la entrega anterior. No convertir esa limitación de validación
en un error astronómico demostrado, ni afirmar que se completó ahora.

### 6.2 Parcial y límites conocidos

- Catálogo de prueba con épocas mezcladas sin propagación, magnitudes estáticas
  de variables, colores ausentes neutrales y proxies sin flujo combinado.
- Posiciones de cuerpos dependen del proveedor fijado; la especificación no
  contiene sus extensas series numéricas. Entregar dependencia/datos o contrastar
  motor receptor. Tolerancias por proveedor no certificadas universalmente.
- Gradiente y atenuación son ilustrativos, sin radiometría, modelo atmosférico,
  transparencia, relieve ni predicción física de visibilidad.
- Textura2K y malla de resolución fija: precisión angular aproximada, limitación
  al zoom extremo, supresión puntual fuerte pero no perfecta; no WCS oficial.
- SQM geográfico automático **sin implementar** en la composición de producción;
  no API, credencial, caché de esa fuente ni descarga mundial. Resta resolver
  acceso/licencia y conversión de producto. Se conserva manual+6,5 offline.
- Encuadre de figuras limitado a FOV100°/zoom12; a zoom1 circular vuelve al disco
  completo. Sólo se encuadran una vez; no seguimiento automático ni garantía de
  figura entera cuando cruza horizonte o es muy extensa.
- Entrada a inmersión expuesta sólo en direccional; no selector de vistas dentro
  de inmersión. Layout único para paisaje/vertical, sin matriz visual completa
  validada para cualquier ancho y escala de fuente.
- Magnitud es la única opción visual con persistencia explícita entre sesiones;
  otras conservan estado de pantalla, no preferencia permanente contractual.

### 6.3 Particularidades y problemas pendientes de revisión

Detectables por lectura, sin corregirlos en esta tarea: reserva inferior de
etiquetas no contempla ficha de constelación sola; tocar una excepción de
búsqueda puede retirar su pin al limpiar clave; selección por toque no filtra
alpha0 del fondo; una ficha de estrella tocada puede permanecer al ocultar su
punto por magnitud. No hay manejo específico visible de «geometría de una
constelación no disponible» dentro de un resultado textual ya cargado.
Estos casos deben acordarse si se busca corregirlos en web, **no arreglarse
silenciosamente como si Android ya se comportara distinto**.

No existe un registro de incidencias del mapa con una lista exhaustiva de bugs
confirmados en todos los dispositivos. Las lecturas inconsistentes de la última
sonda no permiten atribuir aquí una causa ni prometer que la UI está libre de
errores. Aspectos visuales dependientes de Material/OS (fuente exacta, métricas
de controles nativos, teclado, animaciones del menú) no tienen especificación
pixel-perfect multiplataforma; conservar intención, textos y jerarquía indicadas.

### 6.4 Ideas que no son requisitos implementados

Preetham/Hosek u otros modelos de dispersión, contaminación geográfica activa,
atenuación de Vía Láctea por esa estimación, controles meteorológicos, sensores,
realidad aumentada, propagación de catálogo, datos variables en tiempo real,
ilustraciones/bordes oficiales de constelaciones, nuevas capas de objetos,
animación automática/pausa, semanas/años y panoramas de mayor resolución.
La investigación histórica discute alternativas: no confundirlas con estado
vigente. Las secciones antiguas que dicen «no se implementaron fondos» o
«textura pendiente» quedaron superadas por código y primeras secciones actuales.

## 7. Inventario de archivos

Todas las rutas siguientes son relativas a la raíz Android. El agente sin acceso
al repositorio debe recibir **copias** de los recursos y fuentes señalados,
además de este documento; sus nombres no permiten recuperar sus bytes.

### 7.1 Implementación del mapa

Prefijo `app/src/main/java/com/aquellaslunas/app/starmap/`:

| Archivo | Aporte |
|---|---|
| StarMapScreen.kt | Orquestación, escena, proyección fija de estrellas, estado compartido, fichas, opciones, integración de buscador/magnitud/fondo y Canvas circular. |
| StarMapCatalog.kt | MapStar, validación/carga de SQLite, SQL de puntos y construcción del índice real. |
| StarMapGeometry.kt | Disco/viewport, brillo/color/tamaño, dominio y resolución local de tiempo; conserva helpers del slider retirado. |
| StarMapStarDrawing.kt | Perfil común de puntos y halo coloreado en ambas vistas. |
| StarMapTimeNavigation.kt | Unidades, suma temporal/calendario y cadencias. |
| StarMapTimeBar.kt | Fila de nueve controles, fecha, pulsación/repetición/accesibilidad. |
| DirectionalSkyCamera.kt | ENU, pose, perspectiva, inversa, clipping, cambios entre vistas y tangente lunar. |
| DirectionalSkyCanvas.kt | Dibujo/gestos/selección direccional, horizonte/cardinales y caché geométrica. |
| SkyMapObjects.kt | Nueve cuerpos, capas, magnitudes, referencias, geometría del disco lunar. |
| SkyMapOverlayDrawing.kt | Dibujo común de referencias/cuerpos, etiquetas y fase. |
| SkyLabelLayout.kt | Cajas, límites y colisiones estables sin desplazar anclas. |
| ConstellationCatalog.kt | JSON validado, figuras/centros y arcos con clipping de horizonte. |
| SkyMapSearch.kt | Normalización, ranking, objetivos, horizonte y encuadre. |
| SkyMapSearchDialog.kt | UI del buscador, carga/error/lista de tipos y selección. |
| SkyMapMagnitude.kt | Fuente preparada, SQM→NELM, manual/recomendación, persistencia y filtro con pin. |
| SkyBackgroundModel.kt | Ecuaciones de RGB/atenuación y matriz celeste de textura. |
| SkyBackgroundDrawing.kt | Bitmap único, marco inverso, malla, costura UV, caches y composición. |
| SkyMapImmersiveWindow.kt | Política Android de barras/orientación/ciclo de vida. |

### 7.2 Recursos y datos a entregar

Prefijo `app/src/main/assets/star-map/`:

| Archivo | Tamaño y control de integridad |
|---|---|
| aquellas-lunas-stars-test-v1.sqlite | 3.682.304 bytes; SHA256 `afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072` |
| constellations-modern-v1.json | 216.276 bytes; SHA256 `d3adab6cd353a0cda6eb67eba0ea4708efa79a883244945da6d02a532d952405` |
| constellations-modern-v1.sha256 | Hash distribuido para validar JSON; conservar bytes del recurso, no cambiar finales de línea del JSON. |
| constellations-NOTICE.txt | Stellarium Modern26.3, equipo Stellarium, **CC BY-SA4.0** para recurso adaptado; fuentes/extra anclas SIMBAD y reconocimiento. No licencia general nueva del resto de la app. |
| milky-way-diffuse-v1.webp | 595.310 bytes; SHA256 `aaedaffd11adf4ef39a9aa5237f6938088d313bdf87cfc2a9cab0fad7ede18d5` |
| milky-way-registration-v1.json | 15.209 bytes; matriz,57 referencias, residuos, procedencia, licencias y receta resumida. |
| milky-way-NOTICE.txt | **CC BY4.0**, ESO/S. Brunier, autores embebidos Serge Brunier/Frédéric Tapissier, adaptaciones y ausencia de respaldo institucional. |

URL de atribución conservadas en el recurso, no investigadas nuevamente en
esta tarea documental: `https://www.eso.org/public/images/eso0932a/`,
`https://www.eso.org/public/outreach/copyright/`,
`https://creativecommons.org/licenses/by/4.0/`, y para figuras
`https://github.com/Stellarium/stellarium/tree/v26.3/skycultures/modern`,
`https://creativecommons.org/licenses/by-sa/4.0/legalcode.en`.
Mantener avisos, autorías, fuentes, identificación de adaptaciones y las
obligaciones de licencia del recurso que se distribuya. La procedencia del
catálogo y sus fuentes no otorga una licencia global nueva a todo el proyecto.

### 7.3 Motor, diseño e integraciones

| Ruta | Aporte a equivalencia |
|---|---|
| astronomy-core/src/main/kotlin/com/aquellaslunas/astronomy/Astronomy.kt y modelos de objetos | Unidades, observador, posiciones y contratos públicos. |
| astronomy-engine/src/main/kotlin/com/aquellaslunas/astronomy/engine/FixedEquatorialSkyFrame.kt | Giro literal del catálogo, sin propagación/refracción. |
| mismo prefijo: SkyMapReferenceFrame.kt | Eclíptica de fecha y magnitudes visuales del proveedor. |
| mismo prefijo: AstronomyEngine.kt | Sol/Luna topocéntricos y lunarAppearance. |
| mismo prefijo: ObjectAstronomyEngine.kt, EquatorialFromGeocentric.kt, EvaluationEarthStates.kt | Planetas aparentes, vector observador/paralaje y alcance de caché. La rama de catálogo propagado no se usa para estrellas del mapa. |
| astronomy-vendor/src/main/kotlin/io/github/cosinekitty/astronomy/astronomy.kt y avisos del módulo | Proveedor Astronomy Engine2.1.19 fijado, modelos/tablas/licencia MIT; dependencia numérica esencial. |
| app/.../moon/PhaseDiskGeometry.kt | Funciones de limbo/terminador unitarios. |
| app/.../design/Theme.kt, ScientificViewerSurface.kt | Tokens de color/tipo/espacio y aislamiento oscuro del cielo. |
| app/.../design/TemporalControls.kt, EventTemporalSelector.kt | Diálogo fecha/hora, calendario y validaciones compartidas de entrada. |
| app/.../design/NavigationHeader.kt, ScreenHeading.kt, SectionTabs.kt, CardActions.kt | Encabezado/retorno, pestañas y acceso contextual al mapa. |
| app/.../home/HomeData.kt | HomeFormat.compass y perfil del observador. |
| app/.../observer/ObserverSettings.kt, ObserverStore.kt | Lugar/zonas persistentes, modo de visibilidad, preferencias globales. |
| app/.../navigation/EventToolActions.kt, EventToolContext.kt, SectionIndex.kt, AppRoute.kt | Elegibilidad de conjunciones, petición con instante/lugar, rutas y retorno. |
| app/.../LunasApp.kt y MainActivity.kt | Composición real de pantalla, estado por ruta, inmersión, orientación y manejo Atrás. |
| app/src/main/assets/about/fuentes-y-creditos.json | Créditos generales y recursos de terceros distribuidos. |

En la tabla `app/...` abrevia `app/src/main/java/com/aquellaslunas/app`, no
una carpeta literal. Se pueden entregar extractos pertinentes de archivos
globales para no trasladar funcionalidades ajenas al mapa.

### 7.4 Pruebas, generadores y documentación

Prefijo de pruebas JVM de mapa:
`app/src/test/java/com/aquellaslunas/app/starmap/`:

| Archivo | Qué verifica / utilidad para agente receptor |
|---|---|
| StarMapGeometryTest.kt | Cardinales, cámara, apariencia/color, resolución IANA/DST y helpers históricos de slider. No reinstaurar slider por conservar esa prueba. |
| StarMapTimeNavigationTest.kt | Minutos/horas, calendario, bisiestos, límites, DST, Apia y aceleración. |
| DirectionalSkyCameraTest.kt | Orientación no especular, proyección/inversa, frustum/horizonte, gestos y tangente lunar. |
| SkyMapObjectsTest.kt | Cuerpos contra motores, preferencias, referencias de fecha, área y orientación de Luna. |
| ConstellationsTest.kt | Fuentes/hash,88 figuras/695 segmentos/710 anclas, proxies, latín, clipping, capas y colisiones. |
| SkyBackgroundTest.kt | Continuidad/dirección diurna y crepuscular, atenuación, costura/polos y28 referencias fotográficas reservadas. |
| SkyMapSearchTest.kt | Alias/parciales, ranking, bajo horizonte y encuadre real Orion. |
| SkyMapMagnitudeTest.kt | Conversión SQM, clamp/respaldo, precedencia manual y filtro/pin sin alterar datos. |

Adicionales: `astronomy-engine/src/test/kotlin/com/aquellaslunas/astronomy/engine/FixedEquatorialSkyFrameTest.kt`
(contraste esférico independiente108 combinaciones); pruebas de navegación
`app/src/test/java/com/aquellaslunas/app/navigation/SectionNavigationTest.kt`
y `EventToolContextTest.kt`; instrumentación
`app/src/androidTest/java/com/aquellaslunas/app/starmap/StarMapInstrumentation.kt`
y `SkyBackgroundBenchmark.kt`, despachadas desde
`app/src/androidTest/java/com/aquellaslunas/app/moon/MoonRendererInstrumentation.kt`.
La sonda extensa incluye flujos anteriores y no es requisito ejecutarla para
esta entrega documental. Los tests JVM definen invariantes; no todos son
referencias independientes del mismo proveedor.

Generadores/procedencia: `tools/star-catalog/build.py`,
`artifacts/star-catalog-test-v1/source-snapshot.json.gz`, `validation.json` e
`independent-validation.json`; `tools/constellations/build.py`, README y sources
(Stellarium index/description, extra anclas y extractos SIMBAD);
`tools/milky-way/build.py`, requirements.txt, README y
`sources/eso0932a.jpg` (6000×3000; SHA256
`60400c92c54b7c1bd12299c69e83b16e5b6256e7dabacc478c021758ecd28179`).
Son recomendables para auditoría/regeneración; no se necesita procesar fotografías
ni reconstruir el catálogo en runtime. No entregar APK, cachés, claves ni SDK.

Documentos: `README.md`, `AGENTS.md`, `docs/mapa-cielo-android.md`,
`docs/mapa-cielo-fondos-realistas-investigacion.md`,
`docs/mapa-cielo-contaminacion-luminica.md`, `docs/catalogo-estelar-prueba.md`,
`docs/astronomia.md`, `docs/catalogos-celestes.md`, `docs/navegacion-android.md`,
`docs/ubicacion-observador.md`, `docs/optimizacion-zonas-horarias.md`,
`docs/fotografia-planificador-android.md`. Sus relatos históricos no prevalecen
sobre el código actual ni convierten propuestas en requisitos implementados.

### 7.5 Entrega mínima al agente web y cierre de cobertura

Entregar este documento, SQLite, JSON de figuras con SHA/NOTICE, WebP con
registro/NOTICE, fuentes del mapa y pruebas de referencia. Añadir el proveedor
astronómico fijado con licencia y los adaptadores relevantes, o una confirmación
documentada de que el motor web satisface §3.1. Añadir tokens de diseño,
contratos de observador/tiempo y navegación contextual. Para reproducibilidad
de datos, agregar fuentes/generadores e informes anteriores; no son necesarios
para dibujar con los bytes ya procesados.

La cobertura documental comprende objetos, UI y estados, tiempo/geografía,
búsqueda/selección, filtros, efemérides y marcos, geometría, fondos, licencias,
arquitectura/estado/cachés, rendimiento histórico, casos numéricos e inventario.
Quedan explícitamente fuera de una reproducción sólo con este texto los datos
masivos de catálogo/textura/series de efemérides, las métricas nativas exactas
dependientes del sistema y la validación visual pendiente. La contaminación
geográfica no tiene proveedor ni licencia/acceso resueltos. No se implementó
ninguna funcionalidad web ni se modificaron fuentes o recursos Android para
producir esta especificación.
