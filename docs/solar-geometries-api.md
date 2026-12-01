# Geometrías solares ALSG 1.0: catálogo, API y visor local

Publicada en producción el 26/11/2026. [Informe, espacio y reversión](despliegue-eclipses-3d-2026-11-26.md).
Las menciones a trabajo local/no publicado que siguen describen la etapa previa.

La [integración en fichas y página dedicada](eclipse-simulacion-web.md) comparte
ahora el renderer bajo `assets/js/solar-eclipse/`; las rutas históricas del
laboratorio conservan wrappers. La API descrita aquí no cambió.

Implementación local del 26/11/2026. No desplegada; Android no se modificó.
Los resultados reproducibles se registran en [validación](solar-geometries-validacion.md).

## Fuente y arquitectura

`includes/solar-geometry-catalog.php` es el repositorio de sólo lectura compartido
por el visor PHP y `includes/android/solar-geometries.php`. No llama a FastAPI,
a motores astronómicos ni a SQL. Se reutiliza la arquitectura PHP de servicios
Android, sus errores y `AndroidRuntime` para limitar solicitudes. No necesita
extensiones opcionales de PHP ni dependencias nuevas.

Fuente única: `storage/solar-eclipses/catalog-manifest.json`, validado contra
su entrada en `SHA256SUMS`. Hay 340 paquetes: 104 totales, 111 anulares,
113 parciales y 12 híbridos, período 1900–2050. Los UUID y `source_id` se
contrastan con el registro existente `content-data/android-events-catalog.json`;
`event_key`/`catalog_id` conservan la identidad NASA. No se generan UUID nuevos.
`source_row_hash` se conserva como dato opaco del productor: no se compara con
el hash de otra representación de la fila en el registro web.

Cada manifiesto individual debe coincidir con el hash del general, identidad
completa, versión/perfil, tamaño/hash del gzip y huella semántica. Al descargar
se verifica SHA-256 y longitud del gzip en un handle que se rebobina y transmite;
no se reabre otro archivo después de verificar. Un fallo responde 503 sin
publicar rutas internas. La disponibilidad indica presencia, lectura y tamaños;
la verificación completa ocurre al acceder al recurso. Los hashes son controles
de integridad, no firmas: HTTPS y un despliegue confiable siguen siendo necesarios.

El directorio sigue bloqueado por Apache. Sólo se habilitó grupo `www-data`
con paso 0710 en el directorio raíz, `eclipses/` y sus subdirectorios; lectura
0640 para el manifiesto general, su SHA256SUMS, y los 680 recursos utilizados.
Los SHA256SUMS individuales conservan sus permisos privados. No hay listados,
rutas elegidas por cliente, escritura de datos ni copias públicas.

## Endpoint público v1

Ruta contractual con extensión, sin redirección ni rewrite adicional:

`GET|HEAD /astro/android/v1/solar-eclipses.php`

En desarrollo se omite `/astro`: `http://192.168.1.74:18080/android/v1/solar-eclipses.php`.
No requiere autenticación, registro ni ubicación. No modifica los endpoints
existentes de eventos. Todas las URLs devueltas son relativas al directorio del
endpoint (`/astro/android/v1/` en producción), nunca al directorio de storage.

| Consulta | Respuesta |
|---|---|
| sin parámetros, o `resource=catalog` | Catálogo liviano con 340 identidades y descriptores; no descarga geometrías |
| `id=UUID` | Disponibilidad, versión, perfil, hashes, tamaños y URLs |
| `event_key=solar-eclipse:catalog:nasa-se5k-09566` | Misma consulta por clave estable alternativa |
| `id=UUID&resource=manifest` | Manifiesto original, bytes sin reserializar |
| `id=UUID&resource=geometry` | Paquete original `geometry.alsg.gz` |
| `resource=next` | Próximo máximo global estrictamente posterior a la hora UTC real del servidor |
| `resource=next&after=2026-11-26T00:00:00Z` | Próximo máximo después de ese instante, para consulta reproducible |

`id` y `event_key` son mutuamente excluyentes. Las tres consultas individuales
admiten cualquiera de las dos claves. `after` sólo se admite en `next` y exige
UTC ISO con segundos, sin fracciones. Otros parámetros, arrays o identificadores
mal formados devuelven 400. Consulta máxima 2048 bytes; If-None-Match 1024 bytes;
JSON máximo 512 KiB. Los límites compartidos existentes incluyen 30 solicitudes
por minuto para esta ruta y cliente, 60 para el cliente entre rutas y 600 globales;
no se confía en X-Forwarded-For proporcionado por un cliente.

La cobertura termina en `2051-01-01T00:00:00Z` exclusivo. `next` devuelve
`status=available`, `none_in_coverage` (después del último máximo pero dentro de
la cobertura), o `outside_coverage` (antes de 1900 o desde 2051). En los dos
últimos casos `event=null`: no significa que no existan eclipses fuera del
catálogo. La selección usa **máximo global del catálogo**, sin filtros de
visibilidad local ni cálculos nuevos. Un eclipse ya iniciado pero cuyo máximo
no pasó puede seguir siendo el próximo según esta definición.
La respuesta lleva `clock=server_utc`, `basis=global_catalog_maximum` y `after`
explícito o null si se usó el reloj del servidor. El modo de simulación temporal
local del sitio no altera el servicio Android.

Ejemplos locales:

```sh
curl -i 'http://localhost:18080/android/v1/solar-eclipses.php?resource=next&after=2026-11-26T00:00:00Z'
curl -i 'http://localhost:18080/android/v1/solar-eclipses.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5'
curl -o geometry.alsg.gz 'http://localhost:18080/android/v1/solar-eclipses.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5&resource=geometry'
```

Respuesta de disponibilidad (campos representativos; hashes y tamaños del piloto reales):

```json
{
  "schema_version": 1,
  "format": "aquellas-lunas.solar-geometry",
  "version": [1, 0],
  "identity": {
    "id": "cf987ecc-75d7-5018-876c-1bf0ecde44f5",
    "event_key": "solar-eclipse:catalog:nasa-se5k-09566",
    "date": "2026-08-12",
    "type": "total",
    "maximum_utc": "2026-08-12T17:45:50Z"
  },
  "available": true,
  "profile": "p500-c20-a005-q5q7-delta30-v1",
  "manifest": {
    "url": "solar-eclipses.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5&resource=manifest",
    "bytes": 5179,
    "sha256": "fa65b5be520e9d5a396606ac39d2e24bb3f8d0ded5b3ffd45b1dd614708fc061"
  },
  "geometry": {
    "url": "solar-eclipses.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5&resource=geometry",
    "media_type": "application/gzip",
    "http_content_encoding": null,
    "bytes": 1068688,
    "sha256": "9cfcdb7247942746c92ac7f4bbff86b4f7cd3d944be513d1bc0301f20159a329"
  }
}
```

La respuesta completa agrega `revision` (SHA-256 del manifiesto general),
`coverage`, todos los campos de identidad y `decoded_fingerprint_sha256`.
El catálogo contiene esos mismos descriptores en `events`; `next` en `event`.
El manifiesto original y el binario conservan el contrato ALSG, no se envuelven
con `schema_version` ni se alteran para ajustarlos al JSON de servicios.

## HTTP y caché

- Manifiestos/JSON: `application/json; charset=utf-8`.
- Paquete: **`application/gzip`, sin `Content-Encoding`**, incluso con
  `Accept-Encoding: gzip`. Su cuerpo ya es un archivo gzip; descomprimir una vez.
- Todas las representaciones correctas llevan ETag fuerte `"sha256-HASH"` de
  sus bytes exactos, `Content-Length` y `Cache-Control: public, no-cache,
  max-age=0, must-revalidate, no-transform`. Se desactiva gzip Apache en la ruta.
- `If-None-Match` admite valor fuerte/débil, lista y `*`; coincidencia: 304 sin
  cuerpo. HEAD conserva estado y cabeceras del GET sin transferir cuerpo.
- Un ETag de disponibilidad no sustituye el SHA del gzip. Cada recurso tiene
  su propio ETag. Para el gzip, el hash de ETag coincide con el manifiesto.
- No hay Range/206. Las descargas son completas y pequeñas por eclipse.
- Errores: 400, 404 desconocido, 405 con `Allow: GET, HEAD`, 429 con Retry-After,
  503 con Retry-After; JSON `schema_version=1,status=error,error={code,message,retryable}`,
  sin detalles internos y con `no-store`. No cachear errores como datos válidos.

Android podrá guardar manifiesto y gzip en almacenamiento privado por UUID,
versión y hash, verificar antes de reemplazar atómicamente su copia y conservar
el último conjunto válido sin conexión. Una respuesta 304 sólo permite reutilizar
una copia local íntegra. Esto describe el consumo previsto; no se implementó
Android ni se añadió caché al service worker web.

## Visor experimental generalizado

`http://192.168.1.74:18080/local-tools/solar-eclipses/`

Selector de los 340 eclipses; por defecto abre el próximo máximo mundial.
`?id=UUID` o `?event_key=...` selecciona otro. Se descarga exclusivamente el
manifiesto y paquete del seleccionado. PHP valida el catálogo e incorpora en la
página identidad y hash esperado; el Worker verifica manifiesto, gzip/raw,
perfil/identidad y AL-C14N1 con el decodificador de referencia **sin modificar**.
El adaptador SHA-256 para HTTP LAN sigue limitado al Worker.

Reutiliza plantilla, controles, Three.js, texturas, máscaras y seguimiento del
piloto en `local-tools/eclipse-solar-2026/`. Los segmentos marcados como cierres
artificiales no se dibujan como contornos; se conservan para cerrar rellenos.
Los trazos se envuelven gráficamente al cruzar ±180° para evitar segmentos
artificiales de un extremo del mapa al otro. No se cambian coordenadas.

Totales: umbra; anulares: antumbra; híbridos: etiqueta según `central_type` de
cada muestra, sin inferir transiciones entre muestras. Parciales: sólo penumbra,
con línea/franja/núcleo deshabilitados. Antumbra y umbra comparten relleno oscuro
esquemático, con pequeña transparencia y borde claro; no modelan fotometría.
El foco inicial se adapta a cada eclipse; el zoom y la cámara siguen siendo
exploratorios. El seguimiento usa el centro suministrado o un foco visual de la
huella cuando aquél no existe. No calcula un nuevo centro astronómico.

**Iluminación acordada:** se evalúan únicamente los coeficientes precalculados
Besselianos `d`/`mu` en el instante UT1 suministrado, con el ΔT del paquete para
su referencia temporal. La dirección del eje se usa como aproximación solar;
no se llama a `solar.php`, al motor o a una efeméride nueva. La noche sigue
aclarada para leer el globo. No equivale a una serie solar certificada. Frecuencia
30 s sin interpolación de contornos. Convenciones UT1/UTC y ΔT del productor
intactas. La penumbra polar sigue sin certificación astronómica.

La ruta histórica `local-tools/eclipse-solar-2026/?source=alsg|original` conserva
la comparación del piloto, comparte renderer y adopta la misma iluminación por
eje para comparar bajo iguales condiciones. El endpoint solar antiguo queda
sin uso por ambos visores. No queda una vista 2D visible.

## Despliegue futuro, todavía no ejecutado

1. Revisar/aprobar código y contrato; confirmar PHP compatible con el proyecto,
   hash/JSON/streams disponibles. Ejecutar la prueba de catálogo en staging,
   también con `php -n`. No instalar Node ni Java para servir archivos.
2. Desplegar los tres archivos PHP del repositorio/endpoint por el procedimiento
   normal: `includes/solar-geometry-catalog.php`,
   `includes/android/solar-geometries.php`, `android/v1/solar-eclipses.php`.
   `storage/` y `local-tools/` están excluidos del script normal: el visor no se
   publica ni se agrega a Eclipses, menú o sitemap.
3. Transferir **por separado** el árbol de datos a una ubicación privada de
   staging. Verificar SHA256SUMS general y de cada paquete; conservar nombres,
   bytes y manifiestos. Verificar coincidencia UUID con el registro de eventos
   que ya se despliega. No copiar fuentes de desarrollo a una ruta pública.
4. Identificar usuario/grupo efectivo de PHP en cPanel (no asumir www-data).
   Habilitar sólo lectura de manifiestos/gzip y paso de directorios para ese
   usuario. Prohibir escritura por PHP y conservar denegación HTTP de storage.
   No usar 0777 ni ampliar permisos del árbol entero recursivamente.
5. Activar el árbol completo como unidad mediante renombrado atómico en el mismo
   filesystem o una ventana de mantenimiento; evitar mezclar manifiestos de una
   entrega con paquetes de otra. Conservar copia anterior para rollback. Si se
   usa enlace a release privado, debe respetar realpath dentro del root resuelto.
6. Probar en hosting `GET`, `HEAD`, 304 fuerte/débil, SHA del cuerpo con
   Accept-Encoding gzip/identity, MIME y ausencia de Content-Encoding; storage
   directo debe dar 403/404. Confirmar HTTPS. No verificar sólo con el navegador:
   comprobar los bytes descargados.
7. Revisar configuración del proxy/CDN de **esta ruta**: debe reenviar
   If-None-Match y conservar ETag; no recomprimir ni transformar gzip/JSON.
   El caso documentado de nginx que elimina If-None-Match puede exigir una
   excepción específica del hosting. No tocar globalmente otras APIs para ello.
8. Probar catálogo, próximo global y un eclipse de cada tipo desde la URL
   `/astro/`; medir coste de hashes/lecturas y límites según tráfico real.
   Ante fallos, retirar el endpoint o revertir código y datos juntos.

No se verificó producción ni se realizó ninguna publicación con esta tarea.

## Archivos de esta entrega

- Nuevos: `includes/solar-geometry-catalog.php`,
  `includes/android/solar-geometries.php`, `android/v1/solar-eclipses.php`,
  `local-tools/solar-eclipses/index.php`.
- Visor compartido en `local-tools/eclipse-solar-2026/`: `index.php`, nueva
  plantilla `view.php`, `viewer.js`, `viewer.css`, `geometry-loader.js`,
  `alsg-worker.js` y nuevo `axis-illumination.js`. El decodificador de referencia,
  datos y motores permanecen intactos.
- Pruebas nuevas: `tests/solar-geometry-catalog.php`,
  `tests/solar-geometries-headers.py`, `tests/solar-geometries-http.py`,
  `tests/solar-geometries-browser.py`. Se reutilizó además la suite ALSG del piloto.
- Documentación: este contrato, `solar-geometries-validacion.md`, referencias en
  `android-services.md` y actualización histórica en
  `eclipse-solar-experimento-local.md`; regla permanente incorporada en `AGENTS.md`.
- Permisos de lectura/paso ajustados sólo en el árbol de datos indicado arriba;
  no se modificaron sus contenidos. Los cambios ajenos ya presentes en el árbol
  de trabajo no forman parte de esta entrega.
