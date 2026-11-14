# Panorama difuso del mapa

Ejecutar desde la raíz: `python tools/milky-way/build.py`. Dependencias en
requirements.txt; se conservan los bytes públicos del JPEG en sources/.
El programa verifica SHA-256 y abre la SQLite sólo en lectura. No descarga
efemérides, no usa IA y no modifica el catálogo.

Entrada: https://cdn.eso.org/images/large/eso0932a.jpg, 6000×3000, SHA-256
60400c92c54b7c1bd12299c69e83b16e5b6256e7dabacc478c021758ecd28179.
Ficha/licencia/crédito: https://www.eso.org/public/images/eso0932a/,
https://www.eso.org/public/outreach/copyright/, CC BY 4.0, **ESO/S. Brunier**.
Conservar también la autoría/copyright embebidos de Serge Brunier y Frédéric
Tapissier. No se usa el original restringido de 800 millones de píxeles.

El JSON distribuido detalla la matriz ajustada y todas las correspondencias.
Se detectan máximos fotográficos de diferencia de gaussianas. Tras excluir pares
de catálogo separados menos de 0,12°, se dividen 57 referencias: 29 para ajustar
y 28 reservadas. El ajuste iterativo de rotación empieza en IAU Galactic,
pero entrega la matriz empírica, no esa suposición. Hay correspondencias únicas
y todos los residuos de ambos grupos deben ser <0,35° (aproximadamente dos
texeles de la textura). RMS reservado 0,14025°, máximo 0,24247°. Es registro
angular aproximado, no un WCS certificado por ESO ni astrometría de precisión.

Se usa una equirectangular en el marco rotado ajustado: longitud=180−360*x/6000,
latitud=90−180*y/3000. X aumenta a la derecha, Y hacia abajo. El runtime transforma
el rayo local con la inversa del mismo marco fijo que usa el catálogo y después
aplica esa matriz. El fichero conserva orientación/corte del panorama original.

El procesado reduce a 2048×1024, detecta residuos puntuales respecto de mediana5,
añade máscaras de núcleos registrados, dilata, reconstruye con Telea, mediana3,
y Gaussian sigma1,2 px en luz lineal (aproximación gamma2,2), longitud periódica.
Máscara 51,83 %: intervención fuerte en regiones densas, conservando estructura
amplia, no una separación física exacta entre estrellas y nebulosas.
Salida WebP sin pérdida: 595310 bytes, SHA-256
aaedaffd11adf4ef39a9aa5237f6938088d313bdf87cfc2a9cab0fad7ede18d5.

Comprobación offline en los 57 anclajes: mediana de máximo residual local
de alta frecuencia (gris sRGB, original reducido menos gaussiana sigma4,
ventana ±2 px) baja de 128,216 a 1,201 niveles/255. Correlación de campos
suavizados sigma8: 0,9970. Estas métricas y la revisión del derivado muestran
supresión fuerte de puntos, pero no certifican toda región al zoom del visor.
No se han usado capturas de pantalla para ellas.
