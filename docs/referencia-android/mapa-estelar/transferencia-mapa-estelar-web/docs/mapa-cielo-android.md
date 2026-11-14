# Mapa del cielo — primera versión

## Búsqueda y magnitud límite — 08/11/2026

Opciones → Localizar abre un único buscador compartido por ambas vistas.
Consulta 8406 identidades estelares y 88 constelaciones de la SQLite real,
además de los cuerpos disponibles en el modo de visibilidad actual. Incluye los
449 registros de nombre propio (448 estrellas), Bayer, Flamsteed, BSC,
variables y los identificadores disponibles HIP, HD, HR, SAO, FK5 y Gaia DR3;
no se inventan identificadores ausentes. Las constelaciones aceptan nombre
latino, español del catálogo y abreviatura IAU; mantienen la etiqueta latina.
La búsqueda ignora mayúsculas, acentos, espacios y separadores; muestra
coincidencias parciales tipificadas, priorizando alias exactos y luego prefijos.
No se agregan traducciones de nombres estelares ni equivalencias ajenas al catálogo.

La selección centra una estrella o encuadra la figura completa usando sus
anclas celestes y la misma transformación astronómica del mapa. Seleccionar
una constelación activa la capa de figuras existente. El encuadre respeta los
límites actuales de zoom y FOV direccional (15°–100°): una figura muy extensa
puede quedar parcialmente fuera. Bajo el horizonte se indica la condición y
se apunta al horizonte en su acimut, sin dibujar el objeto en una posición falsa
ni cambiar el instante. Las figuras que cruzan el horizonte se indican como
parcialmente visibles. Los componentes agrupados se identifican por el nombre
buscado y se localiza el punto representado, conservando sus coordenadas y
magnitud agrupadas. Próxima puede localizarse explícitamente sin añadirla al
conjunto ordinario. Cerrar la selección elimina la excepción al filtro.

Opciones → Visualización incorpora magnitud límite −1.5..6.5, pasos de 0.1,
compartida y persistente. El filtro no afecta las figuras/nombres de
constelaciones ni los cuerpos del sistema solar. Una estrella localizada puede
identificarse como excepción sin cambiar el límite global; sigue respetando el
horizonte y la atenuación gráfica del fondo realista.

La prioridad manual, la recomendación preparada, el respaldo 6.5 y el bloqueo
de la integración geográfica están separados de la investigación en
[Contaminación lumínica](mapa-cielo-contaminacion-luminica.md). No cambian la
textura de Vía Láctea, las efemérides, la navegación temporal ni las entradas
desde eventos. La interacción nueva reside en las opciones existentes, sin
barras permanentes; el mismo Canvas las ofrece en normal e inmersivo.

## Barra temporal compacta — 08/11/2026

Esta sección sustituye los controles temporales descritos en las entregas
anteriores: se retiran el deslizador horario, flechas redundantes, botón de
fecha separado y paneles desplegables de tiempo. La misma `StarMapTimeBar`
aparece siempre en circular y direccional. En inmersión se superpone al pie,
respetando insets; la ficha de selección se sitúa por encima sin reducir
la superficie de proyección del cielo. No cambia el resto de la navegación.

Diseño corregido por indicación del titular: una única fila horizontal con
`−M −D −H −m Ahora +m +H +D +M` (mes, día, hora, minuto), sin tarjeta,
bordes individuales, círculos, filas adicionales ni desplazamiento horizontal.
Cada lateral tiene cuatro celdas iguales y Ahora una celda central de peso 1,6:
su centro coincide exactamente con el del conjunto. Todos miden 38 dp de alto;
la fecha/hora ocupa una única línea pequeña inmediatamente encima. Altura
habitual total: unos 54 dp. Las celdas se reparten proporcionalmente al ancho;
en teléfono de 328 dp de contenido cada incremento dispone de unos 34 dp de
ancho y 38 dp de alto. Se prioriza la fila única solicitada frente al objetivo
anterior de 48 dp por blanco táctil. La semántica conserva las unidades completas.
La zona IANA sigue utilizándose internamente, pero no se muestra de forma
permanente en este control. Misma presentación normal e inmersiva en ambas vistas.

Validación acotada de esta corrección visual: Debug compiló y pasaron las cinco
pruebas de `StarMapTimeNavigationTest`. Una única secuencia breve en el emulador
comprobó los nueve textos en la misma línea, separados, con Ahora centrado,
en circular/direccional y en inmersión vertical/horizontal; el alto visible fue
128 px con densidad 400 dpi (aproximadamente 51 dp, 54 dp de layout). Se probó
un incremento de minuto y la apertura/cancelación del selector por pulsación
prolongada. La comprobación de límites usó textos y geometría de accesibilidad,
sin capturas; los límites táctiles ampliados automáticamente no se confundieron
con los visuales. No se repitió la sonda extensa ni se modificó lógica temporal.
El emulador queda abierto para la revisión estética y validación manual del titular.

Toque breve: una unidad. Mantener presionado: primera repetición tras 450 ms,
cadencia inicial 240 ms, después de cinco repeticiones 120 ms y tras quince
60 ms. La aceleración cambia la frecuencia, nunca el tamaño del paso. Cada
repetición lee el instante seleccionado más reciente; soltar, cancelar o salir
de la composición cancela el trabajo asociado al gesto. Teclado y accesibilidad
mantienen acciones de un paso. No hay reproducción temporal automática ni pausa.

Ahora breve recupera el reloj actual; Ahora prolongado abre el selector nativo
compartido de fecha y hora, con entrada manual de fecha disponible en calendario.
La selección arbitraria conserva la validación existente: fechas fuera del
dominio y horas inexistentes/ambiguas por DST se rechazan para elegir otra.

`StarMapTimeNavigation` distingue minutos/horas transcurridos de días/meses
del calendario de la ubicación. Los meses usan `ZonedDateTime.plusMonths`:
conservan día/hora cuando existen y recortan al último día del mes si hace falta.
Cada paso parte del resultado anterior: 31/01 → 28/02 → 28/03 en año común;
no hay un día-ancla oculto que reaparezca después. Los días conservan hora local,
por lo que duran 23/25 horas al atravesar DST. Si el destino civil cae en un hueco,
la API lo desplaza por la duración del salto; en solapamiento conserva el offset
preferido cuando es válido. Minutos/horas recorren ambas ocurrencias de una hora
repetida en orden absoluto. El dominio
civil 1900-01-02..2100-12-30 no cambia; se deshabilita el paso que saldría de él.

La fecha elegida está en el mismo estado guardado de pantalla que antes: cambiar
de vista o recrear Activity no la reinicia. Se actualiza el tiempo solicitado al
motor local inmediatamente, conservando el cálculo asíncrono cancelable existente.
El primer incremento congela el reloj vivo. Los tokens de entrada/encuadre desde
conjunciones y el retorno al origen permanecen intactos: sólo una entrada nueva
establece el instante canónico del evento, nunca un cambio de vista o de unidad.

## Fondo realista experimental y Vía Láctea — 08/11/2026

Opciones → Visualización permite elegir Negro/Realista, mostrar/ocultar Vía
Láctea y regular intensidad. Estado compartido y guardado con la pantalla para
circular, direccional e inmersivo. Por defecto Negro, textura apagada e intensidad
55 %. El negro omite iluminación y atenuación estelar; admite la textura con la
intensidad manual. Realista añade gradientes direccionales solares y aporte lunar
aproximado, atenúa estrellas por brillo local y usa la intensidad de textura como
máximo. No cambia catálogo, posiciones, filtros, selección ni navegación.

`SkyBackgroundModel` trabaja con RGB lineal aproximado y rampas smoothstep:
día entre alturas solares −6°/+10°, crepúsculo entre −18°/−3° y desaparición
−2°/+12°. Usa altura del rayo, separación al Sol y separación/fase/altura lunar.
No es un modelo físico de transparencia ni detectabilidad; no incluye clima o
contaminación artificial. El resultado se convierte a sRGB por vértice; interpolación
y composición Canvas son aproximaciones de pantalla, no radiometría calibrada.

`SkyBackgroundMesh` consulta los mismos rayos de ambas proyecciones y recorta
con sus horizontes existentes. Es una malla Canvas nativa API 26+, 40 columnas,
24–64 filas según aspecto, con arrays primitivos cacheados por cámara, tamaño,
instante/lugar y estilo. Usa la inversa del mismo FixedEquatorialSkyFrame del
catálogo para UV, sin añadir precesión sólo a una capa. Desenvuelve la costura U
por triángulo. No decodifica ni procesa fotografías durante gestos o cuadros
sin cambios; una única textura decodificada se comparte entre vistas.

La copia pública ESO/S. Brunier fue registrada mediante 57 estrellas únicas:
29 ajuste y 28 reservadas. Equirectangular en un marco rotado empírico, **no**
los ejes galácticos IAU supuestos inicialmente. Residuos reservados RMS 0,14025°,
máximo 0,24247°, bajo el criterio 0,35° (aproximadamente dos texeles a 2K).
Se conserva matriz, identidades, posiciones fotográficas y residuos en
`star-map/milky-way-registration-v1.json`. Es registro aproximado comprobado,
no un WCS certificado por ESO. Detalles y receta reproducible:
[`tools/milky-way/README.md`](../tools/milky-way/README.md).

Textura 2048×1024 WebP sin pérdida, 595310 bytes; bitmap ARGB_8888: 8388608 bytes
(8 MiB), además de eventual copia GPU. Detección/máscaras de fuentes puntuales,
inpainting, mediana y suavizado lineal offline. En los anclajes la mediana del
residuo puntual baja de 128,216 a 1,201 niveles/255; correlación de estructura
suavizada 0,9970. Se revisó el derivado, sin capturar el emulador. El procesado
es fuerte en regiones densas y no constituye una separación física perfecta de
estrellas/nebulosas; el detalle pequeño y el acercamiento extremo son limitados.

Crédito, autoría embebida, CC BY 4.0, adaptaciones y enlaces accesibles desde
Información del fondo, sin texto permanente sobre el cielo. Aviso distribuido:
`star-map/milky-way-NOTICE.txt`. Se usa el JPEG público 6000×3000, no el original
restringido de 800 millones de píxeles; no se utiliza logotipo de ESO ni IA.

Validación: compilaron Debug/instrumentación y pasaron **24 pruebas JVM** del
mapa, incluidas continuidad en alturas solares, dirección diurna/crepuscular,
atenuación, polos/costura y referencias reservadas. La sonda API 35 pasó ambos
fondos y textura, deslizador, crédito, gestos/selección, tiempo, ambas vistas,
inmersión y rotación con estado conservado. Exploró alturas solares −3,55°,
+70,24°, +2,58°, −5,67° y −22,94° (amanecer, día, atardecer, crepúsculo y noche).
SQLite conserva SHA-256 y 8387 puntos. Se verificó composición/UV y negro sin
iluminación en un bitmap **sintético fuera de pantalla**, nunca una captura,
sin guardar píxeles. No se generaron ni leyeron capturas de pantalla. La revisión
estética directa en el emulador queda a cargo de la persona usuaria, que solicitó
probar esta versión; no se afirma una inspección visual de la pantalla no realizada.

Mediciones finales del benchmark aislado, Debug, 1080×2400 y 70 construcciones
tras 10 de calentamiento (tiempo CPU de construir malla, **no** tiempo total de
frame ni garantía de FPS):

| Medida | Emulador API 35 | Moto g85 5G, API 36 |
|---|---:|---:|
| Decodificación inicial | 34,43 ms | 105,64 ms |
| Construcción malla p50 | 7,46 ms | 6,21 ms |
| Construcción malla p95 | 10,63 ms | 12,04 ms |
| Arrays de malla | 368640 bytes | 368640 bytes |
| Bitmap | 8388608 bytes | 8388608 bytes |
| PSS proceso antes/después | 104192/119192 KiB | 100018/121773 KiB |

PSS incluye proceso, instrumentación, decodificación y construcciones repetidas;
su delta no representa exclusivamente la textura ni memoria GPU. El primer
prototipo daba 21,95/35,41 ms p50/p95 en emulador y fue reducido. La sonda de
interfaz sobre teléfono no pudo avanzar por la pantalla de reloj/bloqueo;
sí pasaron sus verificaciones aisladas de render/memoria. No se intentó
desbloquearlo ni cambiar sus ajustes. Falta perfilado de fluidez interactiva
física y revisión estética directa; no se certifican 60 FPS. El emulador queda
abierto en Realista y textura para probarlo. No se implementó contaminación
geográfica ni otras capas de objetos.

## Legibilidad estelar e investigación de fondos — 08/11/2026

Ambas proyecciones comparten ahora `drawMapStar`: mínimo de radio 0,62 dp
(antes 0,48) y opacidad mínima 0,46 (antes 0,32). Con
`t=clamp((6,5−magnitud)/8,0,1)`, radio=`0,62+1,14 t^1,45` dp y
alpha=`0,46+0,54 t^0,65`. Las diferencias por magnitud permanecen monótonas;
el radio máximo queda en 1,76 dp, independiente del zoom/FOV. Se conserva
literalmente la función RGB de B−V, sin añadir núcleos blancos ni mezcla aditiva.

Sólo magnitudes menores que 1,5 tienen halo radial del mismo color, con
alpha central `0,12 clamp((1,5−magnitud)/3,0,1)`, 45 % de esa alpha a
0,45 del radio y cero en el borde. El halo mide 2,4 veces el radio del punto,
también fijo en pantalla; desaparece continuamente al acercarse a magnitud 1,5.
No se alteraron selección, filtros, posiciones, cantidad ni datos SQLite.

Debug y APK de instrumentación compilaron con JDK 17. Pasaron **21 pruebas JVM**
acotadas del mapa: geometría/apariencia, cámara direccional, objetos y
constelaciones. La sonda existente API 35 pasó ambas proyecciones, zoom,
selección, tiempo, capas, inmersión y rotación; conservó 8387 puntos y los
recuentos de referencia de diez cielos. SHA-256 SQLite sin cambios:
`afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072`.
No se generaron ni leyeron capturas. La comprobación de interfaz fue funcional
mediante semántica y gestos; la apreciación estética directa queda pendiente
en el emulador abierto, sin atribuirle una inspección visual no realizada.

La [investigación de fondos realistas](mapa-cielo-fondos-realistas-investigacion.md)
compara gradientes, modelos atmosféricos, panorama ESO/S. Brunier, memoria,
reproyección y organización futura de capas. Recomienda gradientes angulares
y textura difusa 2K como primera etapa, condicionada a las decisiones allí
enumeradas. No se implementaron fondos, controles ni opciones nuevas.

## Figuras y etiquetas de constelaciones — 08/11/2026

El panel Opciones → Referencias incorpora dos capas independientes, inicialmente
apagadas: Figuras de constelaciones y Nombres de constelaciones. Funcionan en
circular, direccional, normal e inmersivo, con el mismo instante y lugar.

Se distribuye `star-map/constellations-modern-v1.json`, separado de la SQLite:
88 figuras, 695 segmentos y 710 anclajes de Stellarium Modern 26.3. Se conserva
la relación de 708 HIP con `stars.id`, y el `render_id` usado para su posición
de dibujo. Así se mantienen HIP 9487, 71795 y 72105 sin duplicar marcadores ni
redefinir identidades. Los otros dos anclajes, HIP 30665 y HIP 33165, tienen IDs
canónicos/render null: sólo geometría, nunca estrellas visibles o seleccionables.
Sus posiciones ICRS/J2000 fueron suministradas por SIMBAD, referencia
2020yCat.1350....0G. Se conservan extractos, URLs, época y hashes en las fuentes
del generador. No se modificaron bases de ChichipiosBlog ni la SQLite estelar.

`tools/constellations/build.py` reconstruye el recurso offline a partir de las
fuentes vendorizadas y la SQLite abierta inmutable. `--check` comprueba identidad
binaria sin escribir. Los archivos con hashes conservan sus bytes en checkouts
Windows/Linux mediante atributos Git. El JSON incluye procedencia, licencia,
adaptaciones y hashes de entradas; su SHA-256 está en un archivo independiente.
La versión actual ocupa 216276 bytes y su hash es
`d3adab6cd353a0cda6eb67eba0ea4708efa79a883244945da6d02a532d952405`.

`ConstellationGeometry` calcula los anclajes en el lote cancelable del mapa,
independientemente de la lista de estrellas dibujables. Interpola arcos menores
de círculo máximo a pasos de como máximo 0,5°, con intersección exacta del plano
del horizonte. Las dos proyecciones comparten esos arcos; la direccional aplica
además el recorte al frustum existente. El dibujo es azul grisáceo, de 0,55 dp,
sin cambiar el tamaño o color estelar. No se incluyen límites ni ilustraciones.

La política inicial español + IAU fue sustituida por indicación posterior del
titular: **mostrar exclusivamente `name_latin` del catálogo**, sin traducciones
ni abreviaturas anexas. `iau_code` sigue identificando internamente cada figura;
`name_es` se conserva sólo como procedencia y no se utiliza al dibujar. No se
cambian los nombres en las demás secciones de la app.

Las posiciones son centroides esféricos fijos de los anclajes únicos de cada
figura. La corrección al latín conserva exactamente estos centros y los arcos.
Las etiquetas mantienen aproximadamente 11,5 sp (respetando escala de fuente),
sin crecer con el zoom. Se omiten colisiones entre etiquetas y las zonas de
controles/ficha, etiquetas incompletas en bordes y las que cruzan el horizonte;
no se recolocan sus anclajes para hacerlas entrar. Ampliar separa las posiciones
proyectadas, permitiendo mostrar etiquetas antes superpuestas. El orden es estable
por código IAU. El ajuste fino editorial de estos centroides queda para una
revisión estética posterior, especialmente en figuras extensas o desconectadas.

El JSON adaptado está identificado bajo CC BY-SA 4.0, de Stellarium's team,
con versión y enlaces de origen/licencia. El aviso distribuido es
`star-map/constellations-NOTICE.txt`; la atribución es accesible sin conexión en
Sobre → Fuentes y créditos, con enlaces externos a las fuentes y licencia. No se
atribuye esa licencia al resto de la aplicación.

Validación de integración: Debug e instrumentación compilaron y pasaron 21
pruebas JVM acotadas del mapa. `ConstellationsTest` contrasta cada uno de los
695 segmentos con el índice original y los IDs, coordenadas proxy y nombres
contra la instantánea original. Revisa los tres segmentos adicionales de
Monoceros/Canis Major, el cruce de horizonte, cenit, planos esféricos, capas
independientes y ambas proyecciones en distintos lugares/horarios. La geometría
permanece idéntica incluso con una lista de estrellas visibles vacía: no existe
un filtro de magnitud nuevo en esta entrega. La sonda API 35 pasó capas
independientes, cambios de vista, zoom, tiempo, inmersión y rotación conservando
el contexto. Se comprobó además la atribución en la página nativa de créditos.

La corrección al latín verifica los 88 valores contra `name_latin` y las etiquetas
emitidas desde ambos hemisferios, sin abreviaturas añadidas. Una comparación
antes/después confirma que no cambió ningún anclaje, segmento, código IAU ni
posición de etiqueta. La SQLite mantiene su hash original. No se generan ni leen
capturas; el emulador queda abierto para la revisión directa.
La compilación de la corrección y sus siete pruebas focalizadas pasaron. La
sonda actualizada comprobó que los textos de la capa pertenecen exclusivamente
al conjunto de nombres latinos, sin sufijos, en ambas vistas y modo inmersivo,
además de conservar zoom, tiempo, selección y rotación.

## Visor ampliado y modo inmersivo — 08/11/2026

La vista direccional normal aprovecha todo el ancho del contenido, sin el marco
de tarjeta del visor científico. Fecha/hora y Ahora quedan en una franja compacta;
«Tiempo» despliega las flechas, la barra y la zona horaria existentes. La ficha
del objeto seleccionado se superpone al pie sin reducir la altura del cielo.
El tema científico oscuro y el negro del fondo se conservan.
En horizontal, el reloj compacto y el selector de vista comparten una sola fila.

«Pantalla completa» habilita el modo inmersivo sólo en esta vista. `LunasApp`
oculta encabezado, título, navegación inferior/rail y pestañas mientras sigue
activa la misma ruta y su `SaveableStateProvider`. No se crea un segundo mapa ni
otro motor. Cámara, zoom, selección, capas e instante siguen en el mismo estado.
Arriba permanecen Opciones, Fecha y hora, Salir y Vista inicial. Los controles
respetan recortes/barras del sistema, pero el cielo ocupa toda la ventana.
La ficha permanece dentro del mapa y el panel temporal superpuesto tiene altura
limitada y desplazamiento para caber en horizontal. Atrás abandona primero el
modo inmersivo; el siguiente Atrás mantiene el retorno contextual existente.

`SkyMapImmersiveWindow` aplica únicamente mientras ese mapa está inmersivo:
oculta barras del sistema con recuperación transitoria por gesto y habilita
`FULL_USER`, sin imponer horizontal ni ignorar el bloqueo de giro del usuario.
Guarda la orientación previa y la restaura al salir, sin cambiar el manifiesto
ni la política del resto de pantallas. En una recreación de Activity conserva
ese valor y los estados guardados del mapa; el cálculo se vuelve a obtener
para el mismo instante/lugar, sin restablecer la cámara ni repetir una entrada
de conjunción. El campo vertical conserva su valor; el horizontal se adapta al
nuevo aspecto. No se incorporaron sensores ni fondos nuevos.

Validación: Debug e instrumentación compilaron con JDK 17; pasaron 13 pruebas
JVM acotadas de cámara, geometría/tiempo y navegación. La sonda API 35 pasó los
gestos y selección anteriores y la nueva secuencia vertical → inmersivo →
horizontal → normal → inmersivo → vertical → Atrás. Conservó exactamente cámara
y astro seleccionado a través de las recreaciones; verificó edición horaria en
ambas orientaciones y la restauración del valor previo de `requestedOrientation`.
El cielo normal vertical con ficha pasó a ocupar `1080×1454` píxeles, frente a
`1080×2400` inmersivo; en horizontal inmersivo ocupa `2400×1080`.
La compactación horizontal aumentó el cielo normal de 402 a 527 píxeles de alto
(2072 píxeles de ancho disponibles junto al rail). La sonda final comprobó
también que todas las posiciones horizontales de los astros permanecen exactamente
iguales al rotar con el instante fijado, además de cámara y selección.
La sonda usa toques físicos y renueva la caché de accesibilidad antes de buscar
controles. Atiende también la ayuda inicial de inmersión que Android superpone
la primera vez; no es un panel de la aplicación. No captura ni lee imágenes.
Se repitió el recorrido contextual real: Luna–Antares abrió 11/11/2026 01:37;
entrar en pantalla completa y avanzar una hora mostró 02:37; el primer Atrás
volvió al mapa normal conservando esa hora y el segundo regresó al evento.
Se restauraron Mostrar todos y los ajustes temporales de rotación del emulador.
La revisión estética directa queda disponible en el único emulador abierto.

## Vista direccional — 08/11/2026

### Definiciones funcionales acordadas

El selector Mapa circular / Vista direccional alterna la proyección dentro de la
misma sección. Sin una región circular ampliada, el inicio direccional es norte
a 30° de altura. Desde una región ampliada toma la dirección del centro del
viewport circular. Campo **vertical** inicial 60°, mínimo 15° y máximo 100°;
el horizontal se deriva de la relación de aspecto, sin deformar la proyección.
Estas definiciones fueron confirmadas por la persona usuaria.

El arrastre mueve el cielo con el dedo: a izquierda se mira más al este, a
derecha más al oeste; hacia abajo se eleva la mirada. El acimut da vueltas
completas y la altura cubre el cielo visible de 0° a 90°, incluyendo el cenit.
El encuadre no gira sobre su eje. «Vista inicial» recupera norte/30°/60° sin
cambiar instante, selección ni capas. El zoom perspectiva modifica la tangente
del semiancho angular, no los radios gráficos de estrellas o astros.

### Implementación funcional

`DirectionalSkyCamera` contiene navegación/FOV y produce `SkyCameraPose`, una
base ortonormal local este/norte/arriba. `PerspectiveSkyProjection` sólo depende
de esa base y de la óptica; no conoce sensores, pantallas Android ni motores
astronómicos. Un futuro adaptador de sensores podrá aportar una pose a la misma
proyección. No se utilizan sensores, cámara física ni realidad aumentada ahora.

El lote `StarMapFrame`, el catálogo, posiciones, filtros, instante, zona IANA,
selección y capas son compartidos. Los puntos cenitales se convierten de manera
reversible a vectores horizontales; mover la cámara no vuelve a consultar SQLite
ni ejecuta efemérides. Los vectores estelares y de referencias se reutilizan.
El dibujo común conserva tamaños, intensidad y colores. La tangente del limbo
lunar se reproyecta y corrige por aspecto antes de orientar su terminador.

El horizonte y los cardinales se proyectan en sus posiciones reales; un rumbo
con altura cualitativa sigue disponible si el horizonte sale del encuadre.
Las estrellas y discos se recortan al semiplano celeste y al viewport. Las
referencias se recortan al frustum **antes** de dividir por profundidad; no se
unen tramos por detrás de la cámara. Las etiquetas conservan la omisión de
colisiones y su tamaño. El negro continúa también debajo del horizonte, sin
paisajes ni efectos de iluminación del Sol/Luna.

El toque emplea la misma proyección que el dibujo. Centrar funciona para una
estrella seleccionada y para los astros habilitados sobre el horizonte. Pasar
a circular centra la región direccional conservando el zoom circular previo
con un mínimo de 2×; volver a direccional conserva el FOV. La cámara se guarda
en la pantalla, fuera del cálculo del cielo, y no se restablece al modificar
fecha, hora o lugar ni se reproduce una petición de centrado ya consumida.

Las conjunciones siguen abriendo su instante original. Ahora se selecciona la
Luna y se encuadra su dirección una sola vez por entrada, en la modalidad activa.
Si está bajo el horizonte, el encuadre apunta al horizonte de su acimut, muestra
el estado real y no inventa un objeto visible. No se cambia al horario de la
oportunidad fotográfica. Explorar otras horas y volver de Ajustes no reaplica
la entrada; Atrás conserva la tarjeta de origen.

### Diseño visual y alcance posterior

Esta entrega implementa funcionamiento y geometría usando el diseño existente.
La revisión estética se realiza por separado sobre el emulador abierto. No se
incorporaron fondos realistas, textura de Vía Láctea, constelaciones, sensores,
cometas ni estaciones espaciales. La SQLite y las limitaciones científicas del
catálogo permanecen sin cambios.

### Validación de esta entrega

`DirectionalSkyCameraTest` cubre cardinales, cenit, perspectiva/inversa y aspecto,
giros, límites/FOV, cambio circular/direccional, horizonte y recorte del frustum,
coincidencia de direcciones en tres lugares/dos fechas y orientación lunar
contrastada con una tangente 3D independiente hacia el Sol.
La sonda del emulador pasó arrastre horizontal/vertical, pellizco, centrado de
Saturno, selección/centrado de una estrella, cambios entre vistas con las cinco
capas, avance horario sin perder cámara y restablecimiento. También mantuvo las
comprobaciones de la vista circular, su selección, gestos y navegación temporal.
El recorrido real desde Luna–Antares abrió la vista direccional con la Luna
seleccionada a 11/11/2026 01:37; avanzar a 02:37 y volver de Ajustes conservó
la edición. Atrás regresó al evento. Se restauró Mostrar todos.
No se generan ni leen capturas; la revisión estética directa queda en el emulador.
La compilación final Debug/instrumentación y las **16 pruebas JVM seleccionadas**
(seis direccionales, ocho del mapa compartido y dos de navegación) pasaron con
JDK 17. La sonda final pasó en el único emulador API 35 abierto. La suma SHA-256
de la SQLite estelar continúa siendo
`afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072`.

## Sol, Luna, planetas y referencias — 08/11/2026

`SkyMapObjects` calcula un lote cancelable fuera de Compose para el mismo instante
y lugar que las estrellas. Reutiliza `Astronomy.position` sin refracción y
`lunarAppearance` del motor compartido para Sol/Luna, y un ámbito local de
`ObjectEphemeris` para Mercurio a Neptuno. Son posiciones topocéntricas aparentes,
con el ecuador/equinoccio verdadero de fecha del proveedor. Las estrellas mantienen
literalmente sus coordenadas originales; no se cambió su SQLite ni su apariencia.

El Sol es un disco y la Luna un disco geométrico pequeño con el terminador de
`PhaseDiskGeometry`. La fracción iluminada es topocéntrica. La dirección del limbo
brillante se transforma mediante la derivada de la proyección cenital en la
dirección de su ángulo de posición celeste: no se reutiliza directamente el ángulo
de una imagen orientada al horizonte. No hay textura lunar en estos marcadores.
Los discos tienen tamaño gráfico fijo y reconocible, no diámetro angular a escala.
El fondo continúa siendo negro, sin halos ni iluminación ambiental de ningún astro.

Los planetas tienen colores moderados y tamaño/intensidad ilustrativos según su
magnitud aproximada. `SkyMapReferenceFrame` adapta la fotometría geocéntrica del
mismo proveedor; no representa extinción atmosférica ni garantiza visibilidad
real. No se aplica el límite del catálogo estelar. Se consulta `LocalVisibilityMode`:
Urano y Neptuno quedan excluidos en Simple vista y disponibles Con instrumentos.

«Opciones» abre Referencias/Localizar dentro del mapa. Las cinco capas empiezan
apagadas y son independientes: cuadrículas horizontal y ecuatorial, ecuador,
eclíptica verdadera de fecha y meridiano local. Las curvas se muestrean a 1°,
se interrumpen bajo el horizonte y se recortan al círculo y al viewport. Las
etiquetas son escasas, conservan su tamaño y omiten colisiones. No cambian la
orientación ni las transformaciones de cámara existentes.

Localizar permite elegir cualquier astro habilitado. Si está sobre el horizonte,
lo selecciona y centra con al menos 2×; bajo el horizonte muestra ese estado y
no intenta dibujarlo ni centrarlo. El panel de datos permite repetir Centrar.
El toque usa las posiciones efectivamente dibujadas y da prioridad al disco de
un astro sobre una estrella cercana. La cámara y selección sobreviven al retorno
de navegación; una petición de centrado se consume una sola vez.

Las pruebas `SkyMapObjectsTest` cubren 15 cielos de cinco lugares/tres fechas,
posiciones contra los motores originales, horizonte y modos de visibilidad;
planos de referencia y cortes; área iluminada y orientación lunar contrastada
con una tangente independiente hacia el Sol para nueve casos. Junto con las
cinco pruebas geométricas/temporales pasan ocho pruebas JVM del mapa.

La compilación final Debug y de instrumentación pasó con JDK 17. Pasaron además
dos pruebas de navegación y cuatro del motor (transformación horizontal y
posiciones planetarias contra referencias Horizons guardadas): 14 pruebas JVM
en total para esta validación. La sonda API 35 pasó pellizco/arrastre/doble toque,
selección de Fomalhaut, navegación temporal, las cinco capas y centrado/selección
de Saturno tras zoom y pan. Se usaron propiedades semánticas internas para leer
la cámara y selección reales; el restablecimiento se inyecta como toque físico
para evitar acciones de accesibilidad en caché tras cambiar el panel inferior.

Se verificó también el recorrido real desde la conjunción Luna–Antares:
11/11/2026 01:37 → 02:37, Ajustes/retorno sin reaplicar el evento, y Atrás a la
tarjeta de origen. Se restauró Mostrar todos. La interfaz confirmó Urano/Neptuno
en Con instrumentos y su ausencia en Simple vista, que se dejó restaurado.
Localizar el Sol bajo el horizonte mostró su estado con Centrar deshabilitado.
El emulador quedó abierto en el mapa y Ahora, con todas las capas apagadas.
No se generaron ni leyeron capturas: la revisión estética directa sigue disponible
en el emulador, sin sustituirla por una supuesta inspección de píxeles.

## Navegación ampliada — 08/11/2026

El mapa admite pellizco entre 1× y 12×, arrastre con un dedo cuando está ampliado
y doble toque para duplicar el zoom manteniendo el punto tocado como ancla.
No hay rotación. «Vista completa» aparece sobre el área del mapa cuando hay zoom
y restablece escala/centro sin cambiar fecha, hora ni origen de navegación.

`SkyMapViewport` conserva zoom y desplazamiento en unidades del radio original;
su transformación inversa se comparte con la selección táctil. Sólo se transforman
posiciones, horizonte y anclajes cardinales: radio, intensidad y color de cada
estrella no cambian. Las etiquetas mantienen su tamaño y acompañan a los extremos
reales del horizonte; pueden salir de pantalla. Se recorta al viewport además
del horizonte proyectado, permitiendo explorar regiones donde el círculo queda
completamente fuera de la pantalla. El centro de la vista se limita al disco
celeste para evitar perder por completo el mapa. No se agrega contenido bajo el
horizonte ni una proyección distinta.

La cámara se guarda con el estado de la pantalla y no depende de cada cálculo
horario. Los reconocedores de gestos no se recrean al recibir una nueva lista
estelar. Un arrastre/pellizco consume el movimiento y cancela la selección por
toque; el doble toque amplía, el toque simple selecciona.

Sobre el mapa se conservan el selector, Ahora y las flechas de ±1 hora, y se
agrega una única barra continua. Todos editan el mismo instante. La barra recorre
el día civil del observador desde su inicio hasta el último segundo, sin saltar
accidentalmente a mañana al llegar al extremo derecho. En un día normal, 75 %
corresponde exactamente a las 18:00. Las flechas sí cruzan medianoche y actualizan
la fecha y la barra. Ahora recupera el instante/fecha actuales y el reloj vivo.

El día queda fijado al iniciar el arrastre; los cálculos se actualizan durante
el movimiento, con cancelación de solicitudes obsoletas. Mientras llega el nuevo
resultado del mismo lugar se mantiene el último cielo calculado para evitar
parpadeos. Un cambio de lugar sigue retirando inmediatamente sus datos anteriores.
La selección usa siempre las posiciones efectivamente dibujadas.

«24 horas» se interpreta como el día local completo: se reutiliza `CivilDay`,
incluyendo días de 23/25 horas por DST y offsets repetidos. El selector manual
conserva su rechazo de horas inexistentes/ambiguas. Las conjunciones siguen
fijando inicialmente su instante una sola vez; explorar otro momento no modifica
el evento ni elimina el retorno contextual.

Se agregaron pruebas JVM de ancla focal, pan, límites/reset, orientación e inversa
de selección para distintas cámaras; recorrido civil normal y DST, extremos de
barra y cruce de medianoche. `StarMapSmoke` comprueba además gestos físicos
inyectados con dos punteros, selección después de zoom/pan, reset, slider,
flechas y Ahora, sin capturar imágenes. Debug compiló y las **cinco pruebas JVM
del mapa** pasaron. La sonda API 35 pasó los gestos y selección de **Fomalhaut**
tras doble toque, pan y pellizco (2× → aproximadamente 4,05×), reducción y reset,
además de la barra a 18:00 y el paso a 19:00. Lee cámara, posiciones y límites
reales del árbol semántico Compose para no asumir que los movimientos inyectados
equivalen exactamente a la cámara aplicada ni usar límites de accesibilidad
desactualizados tras cerrar el panel. Esas propiedades de inspección no producen
texto de accesibilidad ni controles visibles. No se alteró `StarMapAppearance`,
el catálogo ni las otras secciones.

La prueba final también llevó la barra al último segundo (23:59 mostrado),
avanzó una hora a **00:59 del día siguiente** y comprobó que Ahora recuperara
la fecha actual. Los resultados quedaron en los logs locales ignorados de
`research/star-map-controls-*.log`; no se guardaron imágenes.

Las secciones siguientes documentan la base original; esta ampliación sustituye
sus referencias a una carta de escala fija o a zoom/desplazamiento pendientes.

Implementación del 08/11/2026. Nueva herramienta en **Explorar → Mapa del cielo**,
en Índices y Pestañas, usando encabezado, insets, retorno contextual y controles
temporales existentes. No sustituye El cielo hoy ni modifica sus cálculos.

## Catálogo y dibujo

Se empaqueta una copia exacta de
`artifacts/star-catalog-test-v1/aquellas-lunas-stars-test-v1.sqlite` en
`app/src/main/assets/star-map/`. SHA-256:
`afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072`.
La [documentación del catálogo](catalogo-estelar-prueba.md) mantiene el detalle de
fuentes, selección, limitaciones y reproducción. No se modificó el artefacto.

`StarMapCatalog` instala sólo su archivo conocido `noBackupFilesDir/star-map/stars-test-v1.sqlite`,
verifica checksum/versión/quick_check y lo abre READONLY, fuera del hilo principal.
No utiliza EventPlansDataset, no toca la base de eventos y no agrega sincronización.
La lista inmutable se cachea en el proceso. El dibujo consulta exclusivamente
`ordinary_points`: **8.387 marcadores**, sin Próxima ni T CrB. Conserva nombres,
designaciones, magnitudes, B−V y nombres españoles de constelaciones. Las
identidades adicionales de cada agrupación siguen en SQLite; no se suman flujos.

Fondo negro uniforme, puntos circulares sin puntas, halos, texturas ni etiquetas
permanentes. Radio 0,48–1,75 dp y opacidad 0,32–1 según una curva monotónica de V;
son convenciones gráficas, no radios físicos ni una escala lineal de flujos.
El color interpola las anclas B−V de ChichipiosBlog con saturación reducida; B−V
NULL produce tono neutro. BP−RP nunca se interpreta como B−V. Se conserva el
contenido del catálogo: no se recalibran variables o sistemas desde la interfaz.

Un toque selecciona el marcador más cercano dentro de 18 dp y muestra nombre o
designación, V y constelación en un panel bajo el mapa. Se puede quitar la
selección; no hay lista de etiquetas permanente. En grupos se muestra el marcador
representante previsto por la base, sin dibujar cada componente.

## Geometría

`FixedEquatorialSkyFrame` reutiliza `horizon` y el tiempo sidéreo de Astronomy
Engine 2.1.19. Recibe RA/Dec originales literalmente (RA se convierte de grados a
horas para la API). **No** aplica EQJ→EQD, normalización de épocas, movimiento
propio, paralaje, aberración ni refracción. El proveedor aporta solamente la
rotación al horizonte para el instante y observador. Esta aproximación deliberada
no debe confundirse con las efemérides aparentes de `ObjectAstronomyEngine`.
Las posiciones conservan por tanto las limitaciones de sus épocas mezcladas.

Proyección azimutal equidistante cenital, con altura geométrica h y acimut A
desde el norte hacia el este:

```text
r = (90° − h) / 90°
x = −r sin(A)
y = −r cos(A)
```

Cenit en el centro, horizonte h=0 en el borde. Se excluye toda estrella con h<0
antes de dibujar y se recortan los puntos al círculo. N arriba, S abajo, E a la
izquierda y O a la derecha, como una carta mirando hacia arriba. No hay giro por
sensores, horizonte de terreno, extinción ni ocultación diurna: el fondo negro y
las estrellas representan geometría también de día.

El cálculo por lotes se ejecuta en Dispatchers.Default, es cancelable y no ocurre
en Canvas ni al seleccionar una estrella. Un cambio de instante/lugar retira el
resultado anterior hasta tener uno que coincida con ambos. No hay cálculos de
páginas invisibles; la carga SQLite se realiza en Dispatchers.IO.

## Tiempo y navegación acordados

- Primera apertura en **Ahora**; actualiza el instante cada 30 segundos mientras
  la pantalla está visible y la Activity está RESUMED. Volver a primer plano
  actualiza el reloj. No ejecuta un bucle de render continuo.
- Fecha/hora propias, independientes de El cielo hoy. Elegir una hora o avanzar
  ±1 hora fija el instante; **Ahora** restaura el reloj vivo.
- `LocalMomentDialog` usa la zona IANA del lugar activo. Las horas inexistentes o
  ambiguas por DST se rechazan para que la persona elija otra; no se usa el offset
  del teléfono. Las flechas recorren horas reales. Dominio civil 1900-01-02 a
  2100-12-30.
- Se conservan la selección temporal y el modo al navegar y recrear Activity,
  mediante el SaveableStateHolder compartido. Al cambiar de lugar se conserva
  el instante absoluto, se recalculan las posiciones y se muestra su hora local.
- Índices: entrar desde Explorar guarda ese índice como origen; Atrás y flecha
  vuelven a él. Pestañas: sigue las reglas compartidas, sin historial de pestañas.
  No se agrega un botón principal inferior.
- Las **conjunciones** con contexto/lugar válido ofrecen la acción Mapa del cielo.
  La entrada transmite el **instante original del evento**, fija el reloj y guarda
  su origen. No exige ni reutiliza la oportunidad del resolvedor fotográfico.
  Un token impide reaplicar el enlace al volver de Ajustes o recrear Activity.
  Atrás devuelve a la pantalla de origen con su estado guardado.

El enlace desde una conjunción conserva su instante y retorno y encuadra la
dirección lunar una sola vez, según la ampliación direccional documentada arriba.
Sol, Luna y planetas siguen las mismas reglas de horizonte/visibilidad que al
entrar desde Explorar.

## Validación técnica

Pruebas acotadas:

- `StarMapGeometryTest`: puntos cardinales, centro, radio, rechazo bajo horizonte,
  brillo monotónico, color neutral/rojo/azul y zona IANA con DST/hora repetida y
  fecha omitida de Apia.
- `FixedEquatorialSkyFrameTest`: 108 combinaciones de coordenadas, lugares e
  instantes (Buenos Aires, Greenwich, Tokio, ecuador y polos). Contraste con una
  fórmula esférica independiente y GMST de Meeus; tolerancia 0,01° en altura y
  0,02° en acimut por GAST/nutación/modelo de tiempo. No certifica precisión del
  catálogo sin propagar.
- `SectionNavigationTest`: rutas existentes y nueva entrada en Explorar.
- Las seis pruebas JVM pasaron; Debug y APK de instrumentación compilaron.
- `StarMapSmoke`, modo `star-map` del runner existente: SQLite real en Android,
  IDs únicos/exclusiones, diez cielos de cinco lugares/dos horarios, límites del
  círculo, apertura por navegación, selección por toque y diálogo temporal.
  Pasó en API 35 y API 36.1 y seleccionó Rigil Kentaurus; recuentos visibles:
  4403, 4337, 4173, 3989, 4006, 4013, 4072, 4072, 4315 y 4315.
- Comprobación contextual real en API 36.1: Eventos lunares → Luna junto a
  Antares del 10/11 → Mapa abrió el máximo original **11/11/2026 01:37 UTC−03**.
  Avanzar una hora mostró 02:37; entrar a Ajustes y volver conservó esa edición
  sin reaplicar el token del evento. Atrás volvió a la tarjeta de origen;
  entrar de nuevo desde Explorar mantuvo 02:37 y Ahora restituyó el reloj vivo.
  Se restauró el filtro de eventos a Mostrar todos tras la comprobación.

```powershell
$env:JAVA_HOME = (Resolve-Path '.local-tools/jdk17/jdk-17.0.20.1+1').Path
./gradlew.bat :app:assembleDebug :app:assembleDebugAndroidTest :app:testDebugUnitTest --tests '*DirectionalSkyCameraTest' --tests '*StarMapGeometryTest' --tests '*SkyMapObjectsTest' --tests '*SectionNavigationTest' --offline --console=plain
# Con los APK instalados y un observador configurado:
adb -s EMULADOR shell am instrument -w -e mode star-map com.aquellaslunas.app.debug.test/com.aquellaslunas.app.moon.MoonRendererInstrumentation
```

No se generan ni guardan capturas de pantalla. La prueba de interfaz usa la
jerarquía de accesibilidad e inyección de toques, sin capturar imágenes. La
apreciación estética directa queda disponible en el emulador abierto; no se
presenta una captura ni un análisis de píxeles como validación visual.

## Pendiente fuera de esta etapa

Textura de Vía Láctea, sensores y satélites/cometas.
Permanecen las limitaciones científicas documentadas del catálogo de prueba
(variables, proxies de múltiples y colores desconocidos), sin correcciones
silenciosas. No se cambiaron la resolución horaria, SQLite de eventos ni sus
UUID/modelos publicados.
