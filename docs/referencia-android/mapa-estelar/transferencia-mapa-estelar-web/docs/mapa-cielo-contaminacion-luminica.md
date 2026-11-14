# Mapa del cielo: contaminación lumínica y magnitud límite

Investigación y decisión de implementación: 08/11/2026. La recomendación es
orientativa; no pretende medir las condiciones reales del observador.

## Investigación de fuentes

| Fuente | Cobertura y resolución | Acceso, coste y condiciones | Evaluación Android |
|---|---|---|---|
| Light Pollution Map, capas Sky Brightness | Modelado del brillo artificial a partir de Black Marble; rejilla de 30 segundos de arco, aproximadamente 1 km norte-sur. La cobertura concreta y NoData deben comprobarse para cada capa/año. VIIRS usa 15 segundos, aproximadamente 500 m. | API personal con clave obligatoria; documentación consultada: 1000 consultas/día gratuitas o 100 €/año para acceso ilimitado. La afirmación de que los datos son gratuitos no especifica por sí sola todas las condiciones de caché/redistribución de cada producto derivado. | Es la alternativa más directa: consulta puntual WGS84 `longitud,latitud`, CSV/GeoJSON. Falta obtener una clave y confirmar condiciones para distribución de la aplicación y caché. No se incluyó una clave ni se hicieron solicitudes de alta. |
| NASA Black Marble VNP46A4/VJ146A4 | Productos anuales globales de radiancia ascendente, 15 segundos de arco; v2 incluye tierra y agua y banderas de calidad. | Acceso Earthdata con cuenta; documentación pública. Verificar y conservar política/atribución del producto elegido antes de redistribuir derivados. | No proporciona directamente brillo del cielo observado. Requiere modelo de propagación atmosférica, tratamiento de NoData y preparación de rásteres HDF-EOS5: excede esta etapa. No convertir radiancia satelital directamente a magnitud límite. |
| World Atlas 2015, Falchi et al./GFZ | Atlas de brillo artificial, histórico de 2015; no es una medición actual. | Se identificó el DOI del conjunto; no se consiguió verificar de manera concluyente su licencia y acceso de redistribución en la ficha consultada. La licencia del artículo científico no sustituye la del conjunto de datos. | No se empaqueta ni se consulta hasta resolver licencia, cobertura exacta, resolución y formato del archivo autorizado. |
| Atlas de David Lorenz | Alternativa de atlas calculados y publicados como mapas. | No se verificó en la página consultada una autorización explícita suficiente para redistribución/caché del producto requerido; tampoco un contrato de API para Android. | No extraer mosaicos ni asumir permiso por poder visualizar el mapa. Alternativa para evaluar posteriormente. |

Fuentes primarias consultadas:

- [Light Pollution Map: API](https://www.lightpollutionmap.info/api-html/doc-rasterquery.html),
  [ayuda, resolución y créditos](https://www.lightpollutionmap.info/help.html).
- [NASA: VNP46A4](https://ladsweb.modaps.eosdis.nasa.gov/missions-and-measurements/products/VNP46A4),
  [Earthdata: acceso](https://urs.earthdata.nasa.gov/documentation/for_users/welcome).
- [World Atlas: conjunto GFZ](https://doi.org/10.5880/GFZ.1.4.2016.001),
  [artículo](https://doi.org/10.1126/sciadv.1600377).
- [Atlas de David Lorenz](https://djlorenz.github.io/astronomy/lp/).

**Decisión:** esta versión implementa el ajuste manual y el respaldo offline,
conforme a la alternativa autorizada. No hay una estimación geográfica activa.
No se presenta el valor de respaldo como contaminación lumínica calculada.
Para completar la automática se recomienda resolver primero el acceso y permisos
de Sky Brightness de Light Pollution Map, idealmente con un servicio público
propio que proteja la credencial y respete sus cuotas. No se creó ese servicio.

## Implementación y precedencia

`SkyBrightnessSource` es una interfaz independiente que recibe el
`ObserverLocation` completo, sin redondear coordenadas, y devuelve
`SkyBrightnessEstimate(sqm, source, epoch)` o `null`. `sqm` representa brillo
**total del cielo cenital en mag/arcsec²**, no radiancia ascendente ni solamente
la contribución artificial. Un adaptador de una capa de brillo artificial deberá
resolver la conversión a brillo total según el contrato de esa fuente antes de
crear la estimación. Se conserva fuente y época del dato. No se conecta todavía
ningún proveedor: `UnconfiguredSkyBrightnessSource` devuelve `null`.

La conversión orientativa preparada es la relación SQM → NELM publicada en
el [manual de Unihedron, ecuación 2.3](https://www.unihedron.com/projects/darksky/cd/SQM-LE/SQM-LE_Users_manual.pdf):

```text
NELM = 7.93 − 5 log10(10^(4.316 − SQM/5) + 1)
recomendado = clamp(NELM, −1.5, 6.5)
sin datos / error: recomendado = 6.5, estimación = null
```

Es una aproximación subjetiva de visibilidad a simple vista, no una garantía;
no se incorporan nubosidad, meteorología ni iluminación lunar. Referencias
numéricas: SQM 18 → 3.9680555741943446; 20 → 5.4942081460882894;
21.6 → 6.4348269959105515; 22 → 6.5 tras limitar al catálogo.

1. Si existe ajuste manual, siempre prevalece, incluso offline y al cambiar de
   ubicación. No se sobrescribe al completar una consulta asíncrona.
2. Sin ajuste manual se usa la recomendación del lugar actual; si falta, 6.5.
   Al cambiar de lugar se descarta la aplicación de resultados del anterior y
   se cancela su productor. Una implementación futura no debe bloquear ni
   publicar resultados cancelados.
3. El deslizador guarda una magnitud manual entre −1.5 y 6.5 en pasos de 0.1.
   Se conserva en SharedPreferences `sky_map_magnitude_v1`, clave `manual`.
4. «Usar valor predeterminado» elimina la preferencia manual; cuando exista una
   fuente válida la acción se presenta como «Recuperar recomendado». Recupera
   la recomendación del lugar actual, no una copia del valor anterior.

El filtro utiliza la magnitud del punto representado `m <= límite` en ambas
vistas; no modifica el catálogo ni el aspecto de cada estrella. Una estrella
localizada sobre el horizonte puede representarse como excepción temporal única
sin alterar el límite. Las figuras y nombres de constelaciones, Sol, Luna y
planetas quedan fuera del filtro.

La estimación y la preferencia manual son estados distintos: un futuro ajuste
de Vía Láctea podrá depender de la primera sin depender del deslizador. En esta
entrega no se modifica la textura ni su atenuación existente por fondo realista.

## Rendimiento y validación

El índice se carga una vez desde la SQLite de sólo lectura y se conserva en
memoria; las consultas parciales se ejecutan fuera del hilo de interfaz, con
máximo 40 resultados. El filtro se memoriza por cielo, límite y selección;
no recalcula posiciones astronómicas al mover el deslizador. Una futura caché
geográfica debe incluir fuente, versión/año y coordenadas exactas o identidad de
celda obtenida del propio ráster; no redondear coordenadas arbitrariamente.
Debe conservar NoData, fecha y procedencia y funcionar sin red permanente.

Debug compiló. Pasaron 14 pruebas relacionadas: búsqueda/encuadre (4),
magnitud/preferencia/conversión (3) y geometría/catálogo de constelaciones (7).
Una expectativa inicial de prueba se corrigió: «ori» también coincide
legítimamente con «Majoris»; la coincidencia exacta «Ori» tiene prioridad.
Se instaló el APK en el emulador y se confirmó el diálogo Localizar con tipos y
estado bajo horizonte de los cuerpos. Las lecturas de accesibilidad durante la
secuencia fueron inconsistentes, por lo que la comprobación funcional completa
y la apreciación visual quedan pendientes de revisión manual en el emulador
abierto. No se generaron capturas ni se ejecutó la sonda exploratoria extensa.
