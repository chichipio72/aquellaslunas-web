# Catálogo estelar SQLite de prueba, v1

Generación del 8 de noviembre de 2026, desde la mini PC. Artefacto independiente,
sin integración en Android, cambios en la SQLite de eventos ni modificaciones en
ChichipiosBlog. Se consultaron README/AGENTS Android, `docs/catalogos-celestes.md`,
README/infraestructura y documentación estelar, de variables y sistemas WDS/MSC
de `/srv/proyectos/baul`. Los documentos históricos de multiplicidad no sustituyen
el esquema vigente.

## Archivos

- Generador: `tools/star-catalog/build.py` (Python estándar, sin paquetes externos).
- Extracción: `tools/star-catalog/export.php`, ejecutado por stdin en `baul-web`.
- Validador independiente: `tools/star-catalog/validate.py`.
- Entrega local: `artifacts/star-catalog-test-v1/` con SQLite, instantánea comprimida
  sin credenciales, informe de generación y validación independiente.
- Trabajo aislado en mini PC: `/srv/proyectos/astronomia/android-star-catalog-dev/`.
  La generación definitiva está en `catalog-v1/`; la instantánea de entrada está
  en `run-02/source-snapshot.json.gz`. `reproducibility-v1/` reproduce el binario.

No se copió el generador dentro de ChichipiosBlog. No se ejecutaron importadores,
despliegues, migraciones ni reconstrucciones de sus tablas. Hay modificaciones
preexistentes en ambos repositorios que no pertenecen a esta tarea.

## Reproducción

Copiar los tres archivos de `tools/star-catalog/` a la carpeta `tools/` aislada de
la mini PC. Desde ella, para una extracción nueva:

```bash
python3 build.py --project /srv/proyectos/baul --out ../nueva-generacion
python3 validate.py ../nueva-generacion/aquellas-lunas-stars-test-v1.sqlite ../nueva-generacion/source-snapshot.json.gz
```

El exportador usa `Baul\Database` y la configuración actual `.env`, suministrada
sólo al proceso Docker; no imprime ni guarda sus credenciales. Comprueba
`@@hostname=roma.mariadb` y `DATABASE()=chichipi_contenido`, abre una transacción
REPEATABLE READ de sólo lectura y la revierte tras las consultas. No crea tablas
temporales ni escribe en MariaDB. Lee además dos snapshots ya existentes:
`IAU-WGSN-CSN.html` y `Estrellas.tsv` (calificadores fotométricos omitidos en las
tablas consolidadas). Los hashes se conservan.

Para reconstruir sin acceder a MariaDB, incluso desde Windows con Python:

```bash
python3 build.py --snapshot /ruta/source-snapshot.json.gz --out /ruta/reconstruccion
python3 validate.py /ruta/reconstruccion/aquellas-lunas-stars-test-v1.sqlite /ruta/source-snapshot.json.gz
```

La carpeta destino puede crearse, pero el generador rechaza sobrescribir una
SQLite o instantánea existentes. Un fallo exige revisar la causa y usar otra
carpeta; sólo se considera entregable un archivo que pase el validador. El
timestamp UTC del catálogo se fija al extraer la instantánea para permitir
reproducción exacta; no representa cada ejecución posterior del constructor.
La instantánea entregada identifica `2026-11-08T22:15:11Z`.

## Selección y fotometría

1. Se parte de 8.404 objetos `core` con V consolidada <=6,5.
2. Chechia (`49447`) utiliza V NASA PSCompPars = 6,45591, asociación aceptada,
   registro anfitrión `705`.
3. Uñallamacha (`49475`) utiliza V = 6,487 del snapshot WGSN. Se verifica
   nombre, HIP fuente 84556, designación HD 155985 y concordancia de posición
   sin modificar RA/Dec. La banda V fue corroborada en
   [SIMBAD HD 155985](https://simbad.cds.unistra.fr/simbad/sim-id?Ident=HD+155985),
   referencia `2000A&A...355L..27H`, error publicado 0,010 mag. Su proximidad al
   límite queda advertida; el corte se aplica al valor central, sin redondearlo.
4. T CrB (`38528`) tiene V BSC = 2, máximo excepcional. Se adopta el promedio
   publicado en quiescencia V = 9,8 de
   [Schaefer 2023](https://doi.org/10.1093/mnras/stad735), corroborado en la
   [introducción del artículo](https://arxiv.org/html/2303.04933v1).
   Por superar el límite, **no entra en `stars`**. Su identidad, coordenadas,
   valor original, decisión y referencia se conservan en `audited_exclusions`
   dentro de metadatos y en los informes. No se presenta como brillo actual.
5. Próxima (`49473`) utiliza V NASA = 11,01, registro anfitrión `3158`.
   Es la **única excepción especial**, siempre fuera de la vista ordinaria.

Resultado: **8.406 estrellas** = 8.404 originales - T CrB + Chechia + Uñallamacha
+ Próxima. Hay **8.405 identidades ordinarias** y una especial.

Las otras **785 variables** incluidas conservan V estática del catálogo, con
advertencia `variable_representative_unverified`: no hay promedio fiable adoptado
ni curva de luz. No se promedian extremos, convierten bandas GCVS ni interpretan
automáticamente períodos como predicciones de brillo. Se conservan rango, banda,
tipo y fuente GCVS para revisión.

RA/Dec se copian exactamente, en grados. No hay precesión, normalización de
época, movimiento propio ni cambio de constelación. BSC conserva referencia
FK5/J2000; Gaia, su posición J2016.0. No usar este catálogo para afirmar posiciones
aparentes precisas en cualquier fecha.

## Colores

Se conserva B−V BSC sin convertirlo en RGB. Las **247 estrellas sin B−V** quedan
con `bv=NULL`, indicación explícita de color neutral. Cuando existe BP−RP Gaia
aceptado se conserva como fotometría suplementaria, **no** como B−V ni RGB. No se
adoptaron transformaciones de color ni se dedujeron colores desde el espectro.
Los calificadores originales de BSC se trasladan a advertencias.

Próxima, Chechia y Uñallamacha quedan neutrales en esta versión. No se convirtió
su BP−RP ni se restaron magnitudes B y V compiladas de procedencia potencialmente
heterogénea. Para T CrB tampoco se considera verificado que el B−V BSC = 0,1
represente la quiescencia.

## Múltiples y contrato de dibujo

`stars.id` conserva la identidad canónica. `render_id` es sólo una relación de
visualización: para direcciones almacenadas separadas <=1 segundo de arco se
forman grupos de colisión y se selecciona como marcador la componente de menor
magnitud (desempate por ID). Su posición no cambia. No se fusionan identidades,
colores ni flujos y no se declara que la agrupación sea un sistema físico.

La vista **`ordinary_points`** es la entrada prevista para dibujar: filtra
`ordinary_visible=1 AND render_id=id`. No dibujar directamente todas las filas de
`stars` ni sólo filtrar por magnitud, porque se reintroducirían puntos superpuestos.
Consultar los miembros por `render_id` permite conservar sus fichas y búsquedas.

Se encontraron **18 pares** de colisión: 10 con posiciones idénticas y ocho
subarcsegundo. Se conservan 36 identidades y se emiten 18 marcadores, dando
**8.387 puntos ordinarios**. La elección del más brillante es un **proxy**, no una
magnitud combinada: puede subestimar el brillo total. No se encontraron pruebas
suficientes de independencia fotométrica para sumar flujos en esta versión.

Los grupos incluyen las entradas coincidentes de Alpha Psc, Beta Mon, Zeta Cnc,
Gamma Vir, Alpha Com, Zeta Boo, Pi Lup, Eta CrB, Xi Sco y Gamma CrA. La lista
completa de IDs y separaciones está en `validation.json`.

Se detectaron además **seis conflictos de etiqueta de componente en origen**:
sistemas 95, 98, 115, 123, 140 y 157 tienen dos identidades asignadas al mismo
label A. Se conservan las afirmaciones fuente con advertencia, sin corregirlas ni
deducir de ellas una suma de flujos. El agrupamiento a otras escalas angulares
dependerá del zoom/resolución del mapa futuro; no queda resuelto por esta prueba.

## Estructura SQLite

- `stars`: identidad, nombre preferido, coordenadas/fuente, constelación, V
  original/adoptada/procedencia, clase de adopción, B−V/BP−RP, espectro,
  flags especial/ordinaria, referencia de dibujo y advertencias.
- `labels`: nombres, Bayer, Flamsteed, BSC, HR/HD/HIP/Gaia/SAO/FK5 y evidencia
  de designación/HIP WGSN; 52.612 filas, índice para búsqueda exacta/prefijos.
  Los identificadores Gaia se conservan como texto.
- `constellations`: las 88 constelaciones con código y nombres español/latín.
- `variables`: 785 rangos/tipos/bandas fuente; sin un motor de variabilidad.
- `memberships`: 198 membresías aceptadas fuente. `system_id` es identificador
  **externo de ChichipiosBlog**, no una FK a una tabla de sistemas ausente.
- `metadata`: versión, fecha UTC de la instantánea/generación, reglas, hashes,
  fuentes/atribuciones, versiones fuente y exclusiones auditadas.

FKs internas hacia estrellas/constelaciones, unicidad de labels, checks de
coordenadas/visibilidad e índice parcial por magnitud. No se trasladan las tablas
masivas WDS, auditorías completas o parámetros físicos ajenos al alcance.

## Validación de la entrega

SQLite final: **3.682.304 bytes**, aproximadamente **3,512 MiB**.

SHA-256:

```text
afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072
```

- `PRAGMA integrity_check`: `ok`.
- `PRAGMA foreign_key_check`: cero infracciones.
- Todas las coordenadas incluidas coinciden exactamente con la instantánea.
- Un único ID especial: 49473; ningún objeto ordinario con V>6,5.
- Ningún marcador ordinario duplicado dentro de 1″. Se comprobó mediante un
  segundo cálculo angular independiente (producto vectorial/escalar).
- Referencias `render_id` sin ciclos, targets válidos y conservación de nombres.
- Dos reconstrucciones offline producen el mismo SHA-256, byte por byte.
- La copia Windows coincide con el SHA-256 generado en la mini PC.

| Muestra | RA original (°) | Dec original (°) | V adoptada | B−V | Resultado |
|---|---:|---:|---:|---:|---|
| Sirio, 35310 | 101,287083 | −16,716111 | −1,46 | 0,00 | Ordinaria |
| Betelgeuse, 34930 | 88,792917 | 7,406944 | 0,50 | 1,85 | Ordinaria, V estática advertida |
| Próxima, 49473 | 217,39232147201 | −62,67607511677 | 11,01 | NULL | Sólo especial |
| Chechia, 49447 | 304,02483344585 | 4,58056349425 | 6,45591 | NULL | Ordinaria, NASA |
| Uñallamacha, 49475 | 259,2731050362 | −44,77861240065 | 6,487 | NULL | Ordinaria, WGSN/SIMBAD |
| T CrB, 38528 | 239,875833 | 25,920278 | 9,8 | No adoptado | Excluida; evidencia en metadatos |

## Límites pendientes

Promedios representativos de las otras variables, independencia/alcance de la
fotometría de múltiples, seis conflictos de labels fuente, calibración de colores
alternativos y política de agrupación según zoom. Los metadatos conservan fuentes
y atribuciones sin asignar licencias por suposición; revisar condiciones de
redistribución de cada fuente antes de una publicación. Se trata de un recurso
local de prueba, no de una integración ni de un catálogo científicamente cerrado.

No se compiló ni abrió Android: no se cambió código, dependencias o recursos de
la aplicación. La validación de esta entrega se acotó a extracción, construcción,
consistencia científica declarada y SQLite.
