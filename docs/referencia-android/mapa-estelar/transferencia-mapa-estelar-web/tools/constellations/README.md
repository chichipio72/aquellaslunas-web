# Modern 26.3 — adaptación de constelaciones

Generación offline reproducible, sin paquetes Python adicionales:

```powershell
python -B tools/constellations/build.py
python -B tools/constellations/build.py --check
```

Lee únicamente la SQLite estelar de prueba, con `mode=ro&immutable=1` y hash
fijado; no accede a MariaDB ni modifica el catálogo. `--check` no escribe.
La salida independiente incluye 88 figuras, 695 segmentos y 710 anclajes,
su SHA-256 y metadatos de procedencia y licencia. Sin timestamp variable.

Entradas vendorizadas en `sources/`: `index.json` y `description.md` originales
de https://github.com/Stellarium/stellarium/tree/v26.3/skycultures/modern .
El índice tiene SHA-256
`1f2f5ffd6c9e25a7d0dcfdbf1f756e2db03dd3b8ed4ec016a2839b09f6b0fe1e`.
Estas entradas son fuentes de generación, no se empaquetan en Android; sólo se
extraen `constellations[].lines`. No se incorporan imágenes, límites o asterismos.

Las figuras originales son de Stellarium's team, **CC BY-SA 4.0**.
La adaptación JSON se distribuye identificada bajo esa licencia, separada del
código de la app y de su SQLite. Aviso distribuido:
`app/src/main/assets/star-map/constellations-NOTICE.txt`.

Los HIP se relacionan por `labels.kind=HIP` con `stars.id`, sin redefinirlo.
La coordenada de dibujo se toma del `render_id` existente; se conservan ambos
IDs. Esto mantiene los anclajes HIP 9487, 71795 y 72105. Ningún segmento queda
colapsado tras esa resolución. No se filtran anclajes por magnitud ni visibilidad.

HIP 30665 y HIP 33165 no tienen identidades canónicas verificadas. Sus IDs
canónicos/render son null: son exclusivamente geometría, nunca puntos visibles.
`external-anchors.json` conserva coordenadas SIMBAD, época, referencia y hashes
de los extractos de evidencia junto a sus enlaces de consulta. Ambos emplean las
coordenadas ICRS/J2000 suministradas por SIMBAD, sin propagarlas. El segundo
también existe en el BSC original como HR 2583, pero no se mezclan fuentes entre
ambos anclajes ni se crea una identidad de ChichipiosBlog. No hay fotometría nueva.

Los centros de etiquetas son centroides esféricos de los anclajes únicos de cada
figura, no posiciones oficiales ni etiquetas mitológicas. La etiqueta usa sólo
`name_latin` de la SQLite, sin traducción ni abreviatura. El código IAU se conserva
internamente; `name_es` permanece como dato de procedencia, no se dibuja. Una figura puede usar estrellas
asignadas oficialmente a otra constelación: no se fuerza esa pertenencia.
