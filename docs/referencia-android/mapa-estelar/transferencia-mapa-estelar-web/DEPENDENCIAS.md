# Dependencias y límites explícitos

## Para implementar en la web

No faltan recursos de runtime del mapa enumerados por la especificación: se
incluyen catálogo, figuras, textura, registro, avisos y proveedor numérico fijado
con sus tablas. El agente debe adaptar o contrastar el motor astronómico web
existente según §3.1 y casos de §5; no hay un adaptador PHP ya construido en este
paquete. La fuente del proveedor es Kotlin de referencia, no un binario Ubuntu.
No se prescribe una nueva tecnología web ni una traducción automática.

La plataforma receptora deberá proporcionar aritmética doble precisión, calendario
gregoriano, base IANA/tzdata actualizada, instantes absolutos, normalización Unicode
NFD y manejo exacto de identificadores grandes como texto; además de lectura de
los datos y render/interacciones que el agente elija dentro del proyecto web.
tzdata se obtiene por los mecanismos oficiales del sistema/runtime Ubuntu, no
por archivos de zona del teléfono. No sustituir zonas por offsets fijos.

La integración requiere las reglas, rutas, observador, motor y diseño vigentes del
repositorio web de destino. Esos archivos web no se copiaron ni consultaron como
dependencia operativa de esta entrega; el agente receptor los tiene en su propio
checkout y debe respetar su AGENTS.md antes de editar.

Contaminación lumínica: no hay fuente geográfica activa ni clave incluida. La
alternativa investigada Light Pollution Map requiere acordar acceso personal,
cuotas/coste y licencia/caché de la capa. Consultar el informe incluido; sus
precios son evidencia histórica, no garantía actual. Si se incorpora en otra
etapa, obtener credencial del proveedor por el titular y confirmar condiciones.
No inventar resultados: conservar filtro manual y respaldo6.5 actualmente usados.

## Referencias Android, no proyecto compilable

Se incluyen archivos globales citados por la especificación para conservar sus
puntos de integración completos. Sus imports pueden mencionar eventos, eclipses,
fotografía, widgets, privacidad u otras pantallas: esas implementaciones no se
incluyen porque no son parte del mapa. Tampoco recursos generales de marca,
manifiesto Android, Gradle wrapper, SDK, Firebase, configuraciones o dependencias
de toda la app. No deducir que el agente web debe reproducir esos otros módulos.
El alcance del mapa está definido por la especificación, no por la totalidad de
los imports de una Activity o del despachador de instrumentación compartido.

Para ejecutar las pruebas Android originales sin portarlas, usar el repositorio
Android completo del titular y su build autorizado: JDK17/21, Gradle8.13, SDK36,
Kotlin2.0, Compose UI1.7.0/Material3 1.3.0, coroutines1.7.3, JUnit4.13.2 y
org.json20240303, además de las dependencias que declara ese checkout. Obtener
SDK/JDK/herramientas desde sus distribuciones oficiales y dependencias mediante
el build original. Este paquete no instala ni descarga nada y no autoriza a
ejecutar pruebas exploratorias extensas. Los tests sirven como casos de referencia
para portabilidad, aunque las pruebas UI necesiten la app y observador configurado.

## Regeneración opcional de datos (no necesaria para usar los assets)

- Figuras: `python3 tools/constellations/build.py --check` valida contra las
  fuentes incluidas sin reescribir el asset. Usa sólo Python estándar/SQLite.
- Catálogo: `python3 tools/star-catalog/build.py --snapshot
  artifacts/star-catalog-test-v1/source-snapshot.json.gz --out RUTA_NUEVA`.
  Usar una carpeta de salida nueva, fuera de la copia original. Modo snapshot
  no necesita MariaDB, mini PC, export.php ni credenciales. Los modos históricos
  de extracción desde ChichipiosBlog no forman parte de esta entrega: falta el
  exportador y el acceso al servicio, deliberadamente no incluidos. Los informes
  de validación originales están incluidos; el validador histórico independiente
  mencionado por documentos previos tampoco se encuentra en el árbol disponible.
- Textura: ya está procesada y lista para usar. Si es necesario reconstruirla,
  leer tools/milky-way/README.md y usar Python con paquetes fijados en su
  requirements.txt (NumPy, Pillow, SciPy y OpenCV, obtenibles de PyPI en entorno
  aislado). El JPEG y las tablas están incluidos. El generador escribe sus
  destinos; hacerlo sólo en una copia de trabajo, no sobre el paquete verificado.
- No se requiere descargar fotografías, tablas de efemérides o catálogos para
  implementar con los bytes incluidos. Las URL originales se conservan como
  procedencia y condiciones de uso, no como descargas obligatorias de runtime.

## Rutas históricas de documentación

REFERENCIAS-CONTEXTUALES.json identifica enlaces de los documentos originales
que apuntan a documentación de otros componentes excluidos. Si fuese necesaria
para un trabajo distinto, solicitarla al titular desde el repositorio Android,
usando la ruta original indicada. No son recursos del mapa omitidos silenciosamente.
README/AGENTS originales se ubican en reglas-android; sus links `docs/...` se
interpretan desde la raíz original y aquí los documentos seleccionados están
en `docs/`. Las rutas Windows y nombres de servicios de relatos históricos no
son configuraciones locales incluidas ni requisitos de despliegue en Ubuntu.
