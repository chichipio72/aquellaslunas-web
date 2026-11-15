# Recursos lunares del componente compartido

Esta distribución usa `lroc_color_2k.jpg` y `ldem_4_normal.png`, conservados byte por byte desde Aquellas Lunas. Proceden del CGI Moon Kit de NASA Scientific Visualization Studio (Ernie Wright / USRA), con datos LRO/LROC/LOLA: https://svs.gsfc.nasa.gov/4720/ . Los SHA-256 de los derivados distribuidos se registran en el manifiesto del paquete. Se preservan las atribuciones originales; este paquete no concede una licencia nueva sobre recursos ajenos.

La ficha histórica de AL se conserva a continuación; sus mapas adicionales no son dependencias de este componente.

# Fuentes de los mapas astronómicos

## NASA Blue Marble 2048

- Archivo local: `nasa-blue-marble-2048.png`
- Resolución: 2048 × 1024 px
- Producto: Blue Marble, mosaico global de color verdadero construido con
  observaciones MODIS del satélite Terra.
- Fuente oficial: https://svs.gsfc.nasa.gov/2915/
- Recurso descargado: https://svs.gsfc.nasa.gov/vis/a000000/a002900/a002915/bluemarble-2048.png
- SHA-256: `ae6214b078ed0864c96f74bcb10ae3021f6eb116f8059797efe0fa9ea8b89d35`

## Normal map lunar global 8K

- Archivo local: `lola_64ppd_normal_8k.png`
- Resolución: 8192 × 4096 px, PNG de 8 bits.
- Fuente topográfica: DEM global LOLA `ldem_64_uint.tif`, 23040 × 11520,
  64 píxeles por grado y 16 bits; alturas en medios metros respecto de la esfera
  lunar de 1737,4 km.
- Fuente oficial: https://svs.gsfc.nasa.gov/4720/
- Recurso: https://svs.gsfc.nasa.gov/vis/a000000/a004700/a004720/ldem_64_uint.tif
- SHA-256 fuente: `0f40bce8b42864deddb6943a38474879e691d5b20647aa5e54c2612b23106499`
- SHA-256 normal map: `37f644fb3967c2f3ab27cc12f9b2c03a4dcfeb33a6d2ef0ab9e017aed9f0cca3`
- Derivación: `tools/generate-moon-normal-map-8k.sh`; reducción Lanczos directa
  del DEM de 64 ppd a 8K y gradientes Sobel con convención tangente OpenGL.
