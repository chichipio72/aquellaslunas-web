# Mapa del cielo: investigación de fondos realistas

8 de noviembre de 2026. Investigación, sin incorporar imágenes, modelos atmosféricos, opciones ni controles. Reglas consultadas: AGENTS.md, README.md, mapa-cielo-android.md y catálogo estelar de prueba. Las estimaciones de recursos siguientes son cálculos orientativos, no mediciones de un prototipo o teléfono de gama media.

## Situación y recomendación

El mapa actual usa Canvas Compose, fondo negro y dos proyecciones: cenital azimutal equidistante y perspectiva rectilínea. Comparte posiciones y cámara independiente de las efemérides. minSdk=26. FixedEquatorialSkyFrame utiliza literalmente AR/Dec del catálogo con el horizonte sideral del proveedor: no propaga movimiento propio, precesión, nutación de coordenadas, paralaje ni aberración. No se debe corregir sólo la textura a coordenadas aparentes mientras las estrellas conservan ese marco simplificado.

Recomiendo una primera implementación futura de **cielo procedural de gradientes angulares continuos**, con una textura difusa de Vía Láctea tratada offline y una única función de composición compartida por ambas proyecciones. Permite graduar coste/calidad sin convertir este mapa educativo en un simulador atmosférico completo. Conservar siempre una ruta de fondo negro que omita toda iluminación solar/lunar. No se ha implementado esta recomendación.

## A. Cielo diurno, crepúsculos y noche

| Alternativa | Calidad y límites | Complejidad | Memoria y rendimiento esperados |
|---|---|---|---|
| Gradientes angulares | Cénit/horizonte, aclaramiento hacia Sol y banda cálida al amanecer/atardecer. Aspecto convincente ajustable, no radiometría física ni predicción de nubes | Baja a media; unas pocas funciones de altura solar, altura del rayo y separación angular al Sol | Sin grandes tablas. Evaluación barata por fragmento; malla de colores en API antiguas. Favorecida para gama media |
| Preetham/Perez | Distribución de luminancia y cromaticidad dependiente de Sol y turbidez; más fundamento diurno que un gradiente. No debe extrapolarse como solución completa de crepúsculo/noche | Media; coeficientes por condición solar, exponenciales por dirección, conversión xyY→RGB y exposición | Coeficientes pequeños, sin gran textura atmosférica; más ALU por píxel. Conviene calcular coeficientes fuera del dibujo |
| Hošek–Wilkie 2012 | Mejora de modelos analíticos de cielo diurno, especialmente condiciones difíciles cercanas al horizonte; no resuelve por sí solo todo el cielo postpuesta | Media/alta; tablas de coeficientes y adaptación de implementación/licencia | Datos y shader mayores que Preetham, todavía candidato viable, requiere perfilado |
| Wilkie y otros 2021 | Incluye patrones posteriores a puesta y modelos más ricos de radiancia/atenuación | Alta; datos ajustados, interpolaciones, elegir variante a nivel del suelo | Depende mucho del conjunto elegido. No asumir que el modelo completo ni su tamaño sean apropiados para móvil |
| Bruneton precomputado | Dispersión múltiple, crepúsculos y mayor coherencia física | Alta: precomputación, LUT, shader, exposición y gestión de recursos | Coste por píxel moderado tras precomputación, pero texturas volumétricas y buffers adicionales. Mayor presión de memoria y ancho de banda |

Preetham presenta un ajuste analítico económico del cielo diurno; necesitaría una transición crepuscular adicional, no sólo fijar el Sol al horizonte. Hošek 2012 y el modelo de 2021 deben distinguirse: el segundo incorpora condiciones postpuesta. Bruneton requiere una arquitectura de tablas/precomputación más compleja. Fuentes primarias: [artículo de Preetham, Shirley y Smits](https://thinks.github.io/docs/1999_a_practical_analytic_model_for_daylight.pdf), [proyecto Hošek–Wilkie](https://cgg.mff.cuni.cz/projects/SkylightModelling/), [artículo Wilkie y otros 2021](https://cgg.mff.cuni.cz/wp-content/uploads/2021/05/atmo_model.pdf), [implementación documentada de Bruneton](https://ebruneton.github.io/precomputed_atmospheric_scattering/).

Propuesta de gradiente: evaluar color como función de dirección unitaria local v, dirección solar s y altura solar hs; usar v.up para horizonte/cénit y dot(v,s) para cercanía solar. No un degradado vertical pegado a la pantalla: fallaría al mover cámara o pasar a circular. Interpolar paletas/exposición en espacio lineal con funciones suaves, incluyendo día, civil, náutico, astronómico y noche; −6/−12/−18° pueden ser anclas, nunca interruptores visibles. Debe funcionar igual al amanecer y atardecer y en latitudes polares. La geometría usa el mismo instante y observador del mapa.

Mantener exposición coherente para fondo, textura y objetos; mezclar en RGB lineal y convertir a salida sRGB al final. Una rampa de exposición/adaptación es una decisión visual independiente de la magnitud del catálogo. No añadir un segundo disco solar en el fondo si ya existe el marcador del mapa. Una futura iluminación lunar requiere su propia aproximación de fondo, no una simple regla basada sólo en fase.

En Android 33+ RuntimeShader/AGSL puede evaluar el rayo y color dentro del Canvas. Como la app admite API 26, es necesaria una alternativa: malla adaptativa de vértices/colores y UV con Canvas, o una capa GLES si el perfilado la justifica. Evitar mantener dos modelos visuales distintos: compartir parámetros y ecuaciones. La alternativa de malla debe subdividir costuras, horizonte y regiones de alta curvatura. No recalcular un bitmap CPU de pantalla completa durante cada gesto. [RuntimeShader: API 33](https://developer.android.com/reference/android/graphics/RuntimeShader).

Presupuestos orientativos: una malla 65×33 con xy,uv y color ocupa unos 42 KiB de datos crudos, antes de índices, copias y objetos. Un buffer RGBA de 512×256 ocupa 0,5 MiB; doble buffer, 1 MiB. Cada buffer de pantalla 1080×2400 ocupa 9,89 MiB: trabajar a pantalla completa tiene coste aunque no haya imágenes grandes. Comparar tiempo de frame p50/p95, jank, asignaciones y memoria CPU/GPU en un dispositivo real medio; el emulador no certifica ese rendimiento. Objetivo futuro propuesto: 60 Hz con margen dentro de 16,7 ms; no es un resultado medido.

## B. Panorama ESO/S. Brunier

### Reutilización y atribución

El recurso público eso0932a es un panorama completo 360° de 6000×3000. La página excluye expresamente de su descarga pública el original de 800 millones de píxeles, que se solicita al autor; esa copia no debe suponerse incluida en la misma entrega. Crédito exacto: **ESO/S. Brunier**. [Ficha oficial](https://www.eso.org/public/images/eso0932a/).

La política ESO establece CC BY 4.0 para imágenes salvo excepción: permite redistribuir/adaptar, incluso comercialmente, conservando crédito completo visible, enlace de licencia y señalando modificaciones. No implica respaldo de ESO ni autoriza su logotipo. Para la textura derivada indicar reducción, reproyección, eliminación de fuentes puntuales y ajustes de color; si se usara IA, declararlo. Mantener fuente, versión/hash y receta de transformación. Crédito próximo al mapa cuando esté activa y detalle offline en Fuentes y créditos; no relegarlo sólo a un aviso oculto. No es una exigencia de publicar el código entero bajo esa licencia. [Condiciones y preguntas de ESO](https://www.eso.org/public/outreach/copyright/), [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).

### Coordenadas, proyección y alineación

Confirmado por ESO: cielo completo y plano galáctico horizontal. **La ficha consultada no proporciona un WCS ni la convención exacta de longitud, sentido y corte del panorama.** La relación 2:1 y el uso panorámico sugieren una parametrización equirectangular galáctica, pero no bastan para certificarla. No convertir esa inferencia en un contrato de coordenadas ni declarar el centro exacto sin comprobarlo. Éste es un requisito pendiente previo a integrar, no una razón para alterar posiciones del catálogo.

Procedimiento propuesto: conservar la imagen original sin suavizar para registrar anclajes identificables repartidos por el cielo; verificar centro galáctico, ambos hemisferios, polos y costura; ajustar orientación y comprobar residuos. Identificar l0, sentido horizontal, eje vertical y posible deformación no lineal. Si no es equirectangular exacta, reproyectarla offline a una textura de contrato explícito, preferiblemente ecuatorial ICRS/J2000, validada con estrellas. Guardar metadatos de registro y no alinear “a ojo” con un único objeto. Nebulosas y estructura difusa pueden tolerar más error que puntos, pero la tolerancia debe definirse.

Si se valida una equirectangular galáctica, la consulta de textura sería u=wrap((l−l0)/360) o su inversión, v=(90−b)/180; la elección concreta depende del registro. Convertir entre ecuatorial/galáctico con una matriz de rotación estándar ICRS/J2000 validada, no restando inclinaciones escalares. El mapa actual debe transformar las direcciones de textura con el mismo FixedEquatorialSkyFrame que utiliza para estrellas. No aplicar precesión sólo a una capa. Los epochs mezclados del catálogo y movimiento propio omitido limitan una alineación perfecta a todas las fechas; corregir ese motor sería otra tarea.

### Evitar duplicación de estrellas

No usar la fotografía nítida detrás de las estrellas dibujadas: duplica fuentes y puede conservar planetas fotografiados que ya no están allí. Pipeline offline propuesto: detectar fuentes puntuales a varias escalas, máscaras de núcleos y halos, reconstrucción local del fondo y filtro suave de baja frecuencia/mediana multiescala, conservando nebulosas extensas, polvo y carriles oscuros. Tratar fuentes saturadas y planetas por separado; revisar regiones densas y Nubes de Magallanes. Un desenfoque global fuerte crea halos artificiales y borra precisamente las estructuras oscuras que se quieren conservar.

Resultado buscado: resplandor colectivo de estrellas no resueltas y nebulosidad, con sólo los puntos resueltos en la capa vectorial. No se promete ausencia absoluta de toda estrella en una fotografía: exigir reducción comprobable de fuentes brillantes/dobles y de contaminación por objetos móviles. Mantener procesamiento determinista y trazable, sin necesidad de generación IA. Ningún proceso se ha ejecutado en esta tarea.

### Resoluciones, formatos y memoria

Estimaciones para bitmap RGBA_8888, cuatro bytes por texel, sin compresión GPU:

| Tamaño | Base | Con mipmaps completos, aproximadamente |
|---|---:|---:|
| 2048×1024 | 8 MiB | 10,67 MiB |
| 4096×2048 | 32 MiB | 42,67 MiB |
| 6000×3000 | 68,66 MiB | 91,55 MiB |

Además de esos valores puede haber copia decodificada CPU, copia GPU y buffers temporales. F16 duplica el almacenamiento base; un JPEG/WebP pequeño en disco no reduce por sí mismo la memoria decodificada. [Formatos Bitmap de Android](https://developer.android.com/reference/android/graphics/Bitmap.Config).

Recomendación inicial: **2048×1024**, por ser un campo difuso, con filtrado bilineal y mipmaps donde la ruta lo permita; evaluar 4096 sólo si un prototipo demuestra detalle útil. A 15° de campo, 2K ofrece apenas ~85 texeles sobre ese ángulo ecuatorial: adecuado para resplandor amplio, no detalle fotográfico al zoom. No usar la copia de 6000×3000 entera por defecto.

Para distribución considerar WebP de buena calidad o PNG sin pérdida; comparar bandas de gradientes oscuros, costura y peso real. Decodificar fuera del hilo de UI sin escalado por densidad (assets/nodpi). Evitar RGB565 por bandas y cambios de tono. JPEG/formatos con pérdida pueden introducir bloques en sombras. Compresión GPU ETC2/ASTC sólo en una futura ruta compatible y medida: no confundir un contenedor de textura GPU con Bitmap Compose. No fijar formato final sin comparar el derivado real.

Una consulta bilineal por fragmento suele ser viable en gama media; lo preocupante es el ancho de banda a pantalla completa, las múltiples pasadas y asignaciones por gesto. Compartir una sola textura entre ambas vistas, cargar bajo demanda, liberar cuando no se use y no mantener simultáneamente 2K/4K. Presupuestar también matriz, malla y superficies de composición. Ninguna cifra anterior es medición de FPS.

### Proyección correcta en ambas vistas

Para cada píxel obtener dirección celeste, transformarla al marco de la textura y consultar UV. En circular: invertir pan/zoom, calcular r=sqrt(x²+y²), altura=90°*(1−r), acimut=atan2(−x,−y), con N arriba y E izquierda; omitir r>1. En direccional: reutilizar PerspectiveSkyProjection.ray, su base este/norte/arriba y FOV/aspecto; omitir rayos bajo horizonte. Transformar luego horizontal→ecuatorial con la inversa de la misma rotación usada por el lote estelar.

No dibujar el rectángulo 2:1 estirado dentro de un círculo ni rotar sólo una imagen en pantalla. Reproyección por rayo o malla UV adaptativa; costura U envuelta, V limitado y tratamiento correcto de polos. En malla, partir triángulos en costura para impedir interpolación UV atravesando toda la textura. Aplicar los mismos recortes del mapa y frustum. Al mover cámara sólo cambia la consulta/proyección; instante/lugar actualizan la rotación, sin volver a leer SQLite ni reprocesar fotografía.

## C. Capas y atenuación futuras

Orden propuesto, no implementado: base negra → resplandor galáctico reproyectado y atenuado → luminancia atmosférica en composición coherente → referencias/estrellas/astros → etiquetas, selección y controles. Si se usa radiancia lineal, combinar contribuciones antes de tone mapping; no pintar un cielo opaco encima de la Vía Láctea ni sumar directamente valores sRGB fotográficos como si fueran cd/m² calibrados.

Separar estado de presentación (negro/realista, textura activada, intensidad) de astrometría, catálogo y selección. La ruta negra omite el modelo solar/lunar por completo. Para mantener un modo negro puro, textura apagada por defecto; si se permite activarla sobre negro, sería una capa ilustrativa de intensidad manual sin iluminación ambiental. Esa relación de opciones debe decidirse, no imponerse ahora.

Atenuación propuesta: Iefectiva=Iusuario*Dsol*Dluna*Dcontaminación, con factores continuos acotados [0,1] o una función de contraste integrada. Es una propuesta de arquitectura, no ecuación científica validada. Para Sol considerar altura y dirección; para Luna fase, altura, separación angular y transparencia; para contaminación usar una condición explícita del usuario/dato conocido, nunca inferir una clase Bortle precisa de las coordenadas. No introducir fuentes online ni meteorología operativa sin acuerdo. La fotografía está procesada, por lo que su intensidad inicial es ilustrativa: requiere calibración visual y no permite predecir detectabilidad por sí sola.

Un control manual puede servir como ajuste fino multiplicativo, limitado y con restauración de valor inicial; no debería anular la atenuación diurna en modo realista salvo decisión explícita. Evitar controles científicos innecesarios para el público general. Sin añadir controles en esta etapa.

## Decisiones previas a implementar

1. Objetivo visual: aproximación educativa plausible o simulación atmosférica más física; aceptar gradientes o financiar modelo/LUT y calibración.
2. Semántica negro/realista y activación de Vía Láctea: si negro significa siempre puro o admite capa ilustrativa independiente.
3. Registro del panorama: confirmar proyección, orientación y tolerancia con anclajes; aceptar el marco simplificado actual o tratar astrometría como trabajo aparte.
4. Derivado fotográfico: nivel de eliminación estelar, preservación de nebulosas/polvo, exposición y reconocimiento del carácter ilustrativo.
5. Memoria/compatibilidad: 2K inicial, límite CPU+GPU y estrategia API 26–32 frente a AGSL 33+; dispositivo medio real para medir calidad/jank.
6. Condiciones: datos disponibles de contaminación/transparencia y alcance del brillo lunar; intensidad manual, valor inicial y si será visible en interfaz.
7. Ubicación del crédito visible y detalle de licencia/adaptaciones offline. No distribuir el original restringido ni atribuir una licencia de imagen al resto de la aplicación.

Estas decisiones quedan abiertas. No hay fondos ni controles nuevos en el código entregado.
