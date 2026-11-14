# Catálogo celeste Android: procedencia y alcance

Revisión del 19 de octubre de 2026 mediante `ssh mini`, exclusivamente en lectura.
No se instalaron herramientas ni se escribieron archivos en el servidor web.

Se consultaron `/srv/proyectos/astronomia/web/astronomy-engine/src/TonightCatalog.php`,
`ConjunctionCatalog.php`, `TonightCalculator.php`, `ApproximatePlanetCalculator.php`,
el README del motor y `includes/photography-links.php`.

| Fuente | SHA-256 |
| --- | --- |
| TonightCatalog.php | d6bdf1941c46bc8a50e3c30842e00b2638a3d7a1f58a504da9933f7fb374dcfe |
| ConjunctionCatalog.php | 819951756e29d235ccb90f1153062b9e544916ff4cf8464f861bc32c9561a566 |

`CelestialCatalog` incorpora los 23 registros factuales de TonightCatalog: veinte
estrellas y los centros Pléyades/Mel 22, Híades/Mel 25 y M44. Conserva identificadores
web, nombres, HIP, magnitud V, coordenadas, paralaje, movimientos propios y las
constelaciones declaradas donde existen. Versión: `hipparcos-i-239-2026-07-25`.
No se copió código PHP ni se descargó un catálogo masivo. Los cinco objetivos
estelares adicionales exclusivos de ConjunctionCatalog no se incorporan
automáticamente: allí faltan varios metadatos del catálogo nocturno. El catálogo
puede sustituirse por inyección y no depende de los ocho slots globales estelares.

Origen estelar declarado: ESA (1997), *The Hipparcos and Tycho Catalogues*, SP-1200,
I/239. Documentación primaria consultada:
[ESA Hipparcos](https://www.cosmos.esa.int/web/Hipparcos) y
[CDS I/239](https://cdsarc.cds.unistra.fr/viz-bin/ReadMe/I/239?format=html&tex=true).
ICRS/J2000 describe los ejes; J1991.25 es la época de posición. pmRA es μᵅ·cos δ,
en mas/año juliano; pmDec es μδ. El calculador nocturno web aplica el coseno y el
de conjunciones no. Android usa vectores tangentes sin división polar.

## Revisión P03: coordenadas verificadas, licencia específica pendiente

La fuente web no incluía época ni cita de catálogo/edición de cada centro. La
revisión anterior conservaba J2000 por inferencia; **esa inferencia ha sido
reemplazada por una comprobación externa** de las presentaciones CDS/SIMBAD:

| ID web / identificador | AR ICRS | Dec ICRS | Época declarada por SIMBAD |
| --- | --- | --- | --- |
| pleiades / M45, Mel 22 | 03h46m24,2s | +24°06′50″ | J2000 |
| hyades / Mel 25 | 04h29m47,3s | +16°56′53″ | J2000 |
| m44 / M44, NGC 2632 | 08h40m13,0s | +19°37′16″ | J2000 |

Fuentes consultadas el 19-10-2026:
[M45](https://simbad.cds.unistra.fr/simbad/sim-id?Ident=M45),
[Híades](https://simbad.u-strasbg.fr/simbad/sim-id?Ident=hyades&protocol=html),
[M44](https://simbad.cds.unistra.fr/simbad/sim-id?Ident=M44).
Las tres páginas declaran ICRS, ep=J2000 y calidad E (≥10″); sus valores coinciden
con los decimales ya empaquetados dentro de 0,2″ de redondeo. Ese umbral sólo
verifica transcripción: **no significa exactitud física de 0,2″**. Se guardó una
tabla mínima de referencia para pruebas offline, sin imágenes ni catálogo masivo.

La referencia bibliográfica de coordenadas enlazada es Tarricq et al. (2021),
2021A&A...647A..19T, DOI 10.1051/0004-6361/202039388:
[CDS/VizieR J/A+A/647/A19](https://cdsarc.cds.unistra.fr/viz-bin/ReadMe/J/A+A/647/A19?format=html&tex=true).
Su tabla declara ICRS **época 2015.5**, y remite el origen de esas columnas a
Cantat-Gaudin et al. (2020), 2020A&A...640A...1C:
[CDS/VizieR J/A+A/640/A1](https://cdsarc.cds.unistra.fr/viz-bin/ReadMe/J/A+A/640/A1?format=html&tex=true).
Allí son coordenadas medias de los miembros en ICRS a 2015.5. No se tomó una fila
2015.5 y se la etiquetó J2000: Android conserva los valores redondeados que se
contrastaron con la **presentación derivada J2000 de SIMBAD**. Esto establece una
cadena bibliográfica actual, no demuestra cómo se eligieron históricamente los
valores de la web ni audita la transformación interna realizada por CDS.

`coordinateBibliographicCode` registra la referencia SIMBAD; `referenceEpochAssumed`
queda falso para estos tres centros verificados. El adaptador rechaza cualquier
registro que siga marcado con época supuesta, en vez de calcular con esa suposición.
Se conservan identificadores y valores anteriores. No se cambió el algoritmo de
rotación: no se encontró una confusión EQJ/EQD en él. El centro se modela como
dirección de referencia fija y aproximada, sin movimiento global/interno del
cúmulo; no es una estrella individual, centro dinámico único ni contorno visual.
No se inventan distancia, magnitud, diámetro, paralaje o velocidad de los centros.

La [política oficial CDS](https://cds.unistra.fr/legals/) requiere respetar la
licencia específica de cada conjunto y citar fuente, servicio y DOI cuando existe.
Menciona varias licencias posibles; no asigna automáticamente una sola a estas
tres posiciones derivadas. La consulta oficial no permitió identificar una
licencia específica inequívoca de esa selección. `reuseLicense=null` expresa que
está pendiente, **no** dominio público. No se atribuye MIT, CC0, CC-BY u ODbL por
suposición ni se declara autorización para redistribuir bases completas. P03
permanece P por esta limitación y por no disponer de una validación independiente
de las posiciones aparentes de los centros. La licencia del proveedor orbital
se conserva en astronomy-vendor.

Las distancias estelares son estimaciones por inversión del paralaje positivo;
faltan errores, covarianzas y velocidades radiales. El resultado lo advierte: no
son distancias con incertidumbre garantizada. No se modelan órbitas binarias ni
aceleraciones, relevantes para Alfa Centauri. La constelación declarada es metadato
histórico; la clasificación calculada usa los límites IAU del proveedor.


### Catálogo local de circunstancias para encuentros web (2026-10-19)

La semilla SQLite incorpora además Elnath, Alhena, Zubenelgenubi, Nunki y Deneb Algedi desde `app/services/lunar_events/conjunction_catalog.py` del proyecto web: Hipparcos I/239, ICRS J1991.25, coordenadas, movimientos propios y paralajes publicados explícitamente. El catálogo PHP `ConjunctionCatalog` coincide en coordenadas y movimientos; el catálogo de generación declara la época. Datos offline en `data/web-encounter-local-catalog.json`. No se atribuye una licencia desconocida. Se usan para circunstancias Kotlin de eventos importados de MariaDB, sin modificar el catálogo fundamental ni incluir centros de cúmulos en esta etapa.
