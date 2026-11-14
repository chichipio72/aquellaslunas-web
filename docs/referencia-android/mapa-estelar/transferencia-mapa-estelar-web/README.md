# Transferencia del mapa estelar Android a Aquellas Lunas Web

Paquete técnico para el agente que implementará el mapa en la mini PC Ubuntu.
No es una implementación web ni un checkout compilable del proyecto Android.
Contiene sólo fuentes, pruebas y recursos pertinentes, con algunos archivos
globales como contexto de sus puntos de integración. No ejecutar sus generadores
ni las instrucciones históricas como autorización para modificar otros proyectos.

## Punto de entrada

Leer [docs/mapa-estelar-especificacion-web.md](docs/mapa-estelar-especificacion-web.md).
Describe el árbol de trabajo Android del 08/11/2026, no sólo un commit publicado.
Antes de implementar, leer y respetar las reglas propias del repositorio web.
Las reglas Android copiadas en `reglas-android/` son contexto histórico; no
sustituyen las de la web. El README de esta raíz corresponde al paquete.

## Contenido y rutas

| Directorio/archivo | Contenido y uso |
|---|---|
| docs/ | Especificación completa y documentación complementaria seleccionada. Casos numéricos y tolerancias en sección 5 de la especificación. |
| app/src/main/java/.../starmap/ | Referencia Kotlin completa del mapa: escena, proyecciones, cámaras, tiempo, búsqueda, filtro, render y fondos. |
| app/src/main/java/... (otros archivos) | Contratos y contexto de diseño, observador, estado y navegación. No copiar sus otras funciones como nuevo alcance. |
| app/src/main/assets/star-map/ | Recursos reutilizables: SQLite, figuras JSON y hash, textura WebP, registro celeste y avisos de licencias. Son los bytes originales. |
| app/src/main/assets/about/ | Créditos distribuidos de la app como referencia; algunos se refieren a otros módulos, no se incluyen sus recursos ajenos al mapa. |
| astronomy-core/, astronomy-engine/ | Modelos y adaptadores científicos pertinentes, incluidos giro fijo sin propagación y efemérides de cuerpos cercanos. |
| astronomy-vendor/ | Fuente íntegra fijada de Astronomy Engine 2.1.19 con tablas, README, licencia MIT y regla original de comprobación SHA. No necesita descargar efemérides para los cálculos que utiliza el mapa. |
| app/src/test/, astronomy-engine/src/test/ | Pruebas Kotlin/JUnit de referencia; incluyen geometría, tiempo/DST, filtros, búsquedas, registros y navegación. |
| app/src/androidTest/ | Sondas Android y benchmark históricos como referencia de flujos y criterios, no ejecutables directamente en Ubuntu sin el proyecto original. |
| tools/ | Generadores offline y fuentes públicas fijadas para figuras/textura; constructor de catálogo con alternativa desde snapshot. No son tareas de runtime. |
| artifacts/star-catalog-test-v1/ | Snapshot astronómico sin credenciales e informes de generación/validación. Se evita duplicar la SQLite ya incluida en assets. |
| reglas-android/ | Copias del README y AGENTS Android consultados. |
| PROCEDENCIA.json | Ruta original, destino, tamaño y SHA-256 de cada archivo copiado sin modificaciones. |
| COBERTURA-ESPECIFICACION.json | Cobertura de los nombres concretos de archivos del inventario principal, con rutas incluidas. |
| DEPENDENCIAS.md | Límites del paquete, dependencias externas y ejecución de pruebas/generadores. |
| REFERENCIAS-CONTEXTUALES.json | Enlaces históricos a documentos de otros componentes que no se copiaron; no son recursos requeridos del mapa. |
| MANIFIESTO.json | Tamaños y SHA-256 de todos los archivos excepto el propio manifiesto, por la imposibilidad de un hash de sí mismo. |
| VERIFICACION.json | Resultados de lectura, cobertura, revisión de contenido y coincidencia con originales al empaquetar. |
| verificar_paquete.py | Verificador portable de integridad y lectura básica usando Python estándar. |

Se mantienen las rutas originales relativas a la raíz para los recursos, código,
pruebas y generadores. Las rutas absolutas Windows que aparezcan en los documentos
originales sólo identifican el entorno inspeccionado: no son rutas operativas en
Ubuntu. `app/...` en la especificación abrevia `app/src/main/java/com/aquellaslunas/app/`.
Las referencias originales `README.md` y `AGENTS.md` corresponden aquí a sus
copias bajo `reglas-android/`. Algunos links de esas copias y de documentos
históricos apuntan a otros módulos excluidos; están identificados en el registro
de referencias contextuales. No se alteraron esos documentos para reescribirlos.

## Uso en Ubuntu y comprobación

Descomprimir el ZIP: contiene una única carpeta `transferencia-mapa-estelar-web/`.
Desde ella ejecutar:

```sh
python3 verificar_paquete.py
```

No escribe ni requiere red, cuenta, SDK Android o credenciales. Verifica listado
exacto, tamaño, SHA-256, SQLite readonly, JSON/gzip, dimensiones WebP/JPEG y rutas
del registro de cobertura. El fichero externo `.zip.sha256` permite comprobar el
contenedor con `sha256sum -c transferencia-mapa-estelar-web.zip.sha256` desde su
directorio, antes de descomprimirlo. No confundir integridad con autenticación
criptográfica de un remitente: no se firma con una clave privada.

No se incluye un build Gradle/Android completo; las pruebas Kotlin se portan como
referencia, no se ejecutan con el verificador. Los comandos Gradle de documentos
originales sólo funcionan en el repositorio Android completo. Las dependencias
de ese entorno y los generadores opcionales se describen en DEPENDENCIAS.md.

## Licencias y procedencia

- Proveedor Astronomy Engine: MIT, conservar `astronomy-vendor/LICENSE` y avisos.
- Figuras adaptadas de Stellarium Modern 26.3: CC BY-SA 4.0 para ese recurso;
  conservar `constellations-NOTICE.txt`, procedencia y obligaciones de compartir
  adaptaciones bajo esa licencia. No usar esto como licencia general de la app.
- Textura: CC BY 4.0, crédito **ESO/S. Brunier**, autoría embebida Serge Brunier
  y Frédéric Tapissier. Conservar `milky-way-NOTICE.txt`, registro, fuentes y
  descripción de adaptaciones. JPEG público 6000x3000 incluido; no se distribuye
  el original restringido de 800 millones de píxeles ni se usa el logo de ESO.
- SQLite/snapshot: conservar las fuentes y advertencias internas. Su procedencia
  no concede una licencia global nueva a BSC/Gaia/WGSN/SIMBAD ni al código propio.
  Es transferencia técnica para el proyecto del titular; revisar condiciones de
  cada fuente antes de redistribuir fuera de ese contexto. La información ya
  disponible y sus límites están en docs/catalogo-estelar-prueba.md.
- Código propio Kotlin/documentación: referencias del mismo proyecto. Este
  paquete no introduce una licencia abierta nueva ni transfiere derechos ajenos.

No contiene APK, clases compiladas, cachés, SDK/JDK, configuraciones locales,
bases de usuario, claves, credenciales o archivos de firma. No se transfirió a
la mini PC ni se modificó el repositorio web al prepararlo.
