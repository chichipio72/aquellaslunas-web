# Publicación productiva de eclipses solares 3D — 26/11/2026

Estado: **publicado y verificado** en `https://aquellaslunas.com.ar/astro/`.
Release: `solar-20261126T021727Z`. No se modificaron Android, motores, configuración
privada, contratos astronómicos ni bases de datos. No se ejecutaron migraciones.

## Preparación y alcance

Se revisaron `AGENTS.md`, `docs/despliegue.md`, el script `scripts/desplegar.sh`,
los despliegues dirigidos FTPS existentes, el contrato ALSG y los documentos de
integración. El mirror general excluye storage, documentación, pruebas, Python
y local-tools, pero también publicaría cambios ajenos del árbol de trabajo.
Se utilizó una publicación dirigida con allowlist, comparación contra los bytes
actuales de producción, respaldo y reemplazos mediante archivo temporal/rename.
No se ejecutó el mirror general ni se desplegaron sus migraciones explícitas.

Entorno observado: PHP **8.5.13**, LiteSpeed, hash/JSON disponibles. PHP y FTP
operan con el mismo propietario en el hosting; se comprobó antes de fijar permisos.
La identidad UUID/source_id del registro de eventos existente coincide con el
catálogo local. Ese registro ya estaba publicado, idéntico, y no se reemplazó.

La transferencia usó FTPS explícito, certificado/hostname verificados, datos TLS,
REST STREAM y `lftp mirror --reverse --continue --parallel=2 --no-perms` hacia una
carpeta **privada** de preparación. Se conservaron log y plan local para reanudar.
No se provocó una interrupción artificial de la transferencia para probar REST.

Primero se transfirieron y verificaron los datos y componentes; luego se activó
el catálogo por renombrado atómico. La API y la decodificación de los cuatro tipos
se probaron con los enlaces públicos aún ausentes. Sólo después se publicaron
las fichas y tarjetas. No hubo una etapa con botones apuntando a datos incompletos.

## Espacio antes y después

Mediciones del hosting, incluida su cuota Linux; no se confundió el espacio libre
del volumen compartido con el límite de la cuenta. Valores en bytes y GB decimales.

| Medida | Antes | Después |
|---|---:|---:|
| Límite de cuenta en volumen home | 5.242.880.000 | 5.242.880.000 |
| Uso de cuota | 997.666.816 | 1.415.806.976 |
| **Libre en cuota** | **4.245.213.184 (4,245 GB)** | **3.827.073.024 (3,827 GB)** |
| Libre del volumen compartido | 114.952.323.072 (114,952 GB) | 114.527.895.552 (114,528 GB) |

El uso incluye respaldos y redondeos por bloques. El volumen compartido también
puede variar por actividad de otras cuentas. La medición final se hizo al retirar
el verificador temporal, tras completar las pruebas; no es una promesa de cuota futura.

## Inventario publicado y volumen

**703 archivos de producción transferidos**, 416.500.092 bytes de payload:

- **682 datos**, 416.082.667 bytes: `catalog-manifest.json`, `SHA256SUMS` general,
  y para cada uno de los 340 eclipses `manifest.json` + `geometry.alsg.gz`.
  Los gzip suman 413.766.984 bytes. Los SHA256SUMS individuales no son consumidos
  por esta API y no se copiaron; los hashes de cada recurso se verificaron contra
  los manifiestos originales y el manifiesto general.
- **21 archivos de aplicación**, 417.425 bytes: 14 nuevos y 7 actualizados.
- **6 dependencias existentes reutilizadas**, idénticas por SHA-256, sin transferir
  de nuevo: Three.js módulo/core/licencia y Blue Marble/topografía/SOURCE.json.

Los 21 archivos de aplicación son:

```text
android/v1/solar-eclipses.php
eclipse-simulacion.php
includes/android/solar-geometries.php
includes/solar-geometry-catalog.php
includes/solar-eclipse-simulation.php
includes/solar-eclipse-simulation-view.php
includes/eclipse-detail-component.php
includes/site-navigation.php
index.php
eclipses.php
eventos.php
assets/css/styles.css
assets/css/solar-eclipse-simulation.css
assets/js/eclipses.js
assets/js/solar-eclipse/.htaccess
assets/js/solar-eclipse/alsg-worker.js
assets/js/solar-eclipse/axis-illumination.js
assets/js/solar-eclipse/geometry-loader.js
assets/js/solar-eclipse/sha256-http.js
assets/js/solar-eclipse/solar-geometry.mjs
assets/js/solar-eclipse/viewer.js
```

Además se guardaron **7 archivos previos**, 326.036 bytes, en un respaldo privado
remoto, con un pequeño índice de hashes. No forman parte del payload público.
Las comprobaciones temporales y los protocolos FTPS/TLS añaden tráfico menor no
incluido en las cifras de payload; no se midieron los bytes de red de validación.
No se transfirieron originales de máxima resolución, generadores, tests, informes,
local-tools, archivos .env, vendor Composer, motores ni recursos Android.

El catálogo tiene **una única ubicación activa**, `storage/solar-eclipses/`.
Web y Android usan el mismo repositorio PHP y los mismos bytes. La preparación
se renombró; no quedó una segunda copia productiva de 416 MB. Directorios 0500
y archivos 0400, con el propietario PHP verificado; no se amplió el permiso de
otros árboles. HTTP directo a storage sigue prohibido por la regla existente.

## Integridad y pruebas reales de producción

1. SHA-256 local de los 340 manifiestos y gzip, usando PHP base en Docker antes
   de transferir; asociaciones de los 340 IDs comprobadas con `php -n`.
2. En hosting: SHA-256 del manifiesto general, de los **340 manifiestos** y de los
   **340 paquetes gzip**, identidad/perfil contra el registro existente. Pasaron
   tanto en preparación como después del rename. Los archivos quedaron legibles
   y no escribibles por PHP. Hashes de los 27 componentes/dependencias coinciden
   con el plan de release. Lint PHP de los archivos involucrados: aprobado.
3. API pública: **33 comprobaciones HTTP aprobadas**, catálogo de 340, UUID y
   event_key, manifiesto intacto, descarga con Accept-Encoding gzip/identity,
   SHA del cuerpo exacto, GET/HEAD, If-None-Match fuerte/débil/lista/wildcard y
   304 sin cuerpo, errores de parámetros y cobertura. Próximo mundial al ejecutar:
   **2027-02-06**, sin filtro de visibilidad local.
4. Antes de habilitar enlaces: Chromium decodificó total 2026-08-12, anular
   2027-02-06, parcial 2025-03-29 e híbrido 2023-04-20. SHA gzip/raw, identidad,
   perfil y huella semántica AL-C14N1 aprobados; sin errores JS.
5. Después de habilitar: **8 recorridos completos** reales contra producción,
   cuatro tipos en escritorio 1440×1000 y móvil emulado 390×844. Acceso visible
   desde tarjeta, acceso desde ficha y regreso con filtros al mismo diálogo;
   fecha/hora, capas, rotación, zoom, seguimiento sólo penumbra y reproducción/
   pausa. Híbrido con cambio antumbra/umbra, parcial sin capas centrales.
   Sin selector público ni desbordamiento horizontal. Ninguna precarga de datos
   o renderer al permanecer en tarjetas/fichas. NASA y visibilidad local conservadas.
   Se completaron además dos clics directos sin abrir detalles: tarjeta de Eclipses
   en escritorio y tarjeta de Eventos en móvil, ambos con regreso a la ficha correcto.
6. Regresiones HTTP: Inicio, Eclipses, Eventos, Cielo de hoy y Contenidos 200;
   API config existente 200, weather inválido 400 y administración anónima
   redirige al login. Eclipses/Eventos muestran acceso de tarjeta y ficha más
   mapa NASA. Storage y respaldo remoto responden 403. Son comprobaciones
   acotadas; no constituyen prueba exhaustiva de todas las funciones del sitio.
7. Los siete respaldos remotos se descargaron para verificar sus SHA-256 contra
   la instantánea previa. No se ensayó una reversión real sobre el sitio activo.

## Cabeceras y proxy

Los paquetes conservan **application/gzip**, sin **Content-Encoding**, con tamaño,
SHA-256 y ETag fuerte correctos. El navegador verifica y descomprime una sola vez.
No se descomprime/recomprime el catálogo al servirlo.

Cloudflare presenta algunos JSON con ETag débil y Transfer-Encoding chunked,
sin Content-Length. El hash del cuerpo sigue siendo correcto y las solicitudes
condicionales reciben 304. Las pruebas se adaptaron a esta normalización HTTP;
**no se cambió la API ni la configuración global del proxy para forzarla**.
El cliente debe guardar y reenviar el ETag como valor opaco, sin asumir que todos
los recursos públicos llevan validador fuerte o Content-Length. El gzip sí
conservó ambas propiedades en las pruebas.

La comprobación de cuota/integridad usó temporalmente un verificador con nombre
aleatorio, token en header, expiración y operaciones acotadas. No permitía paths
ni comandos arbitrarios. Se retiró al finalizar: HTTP **404** confirmado.
Los detalles privados de autenticación no se incluyen en este documento.

## URLs públicas

- Fichas: `https://aquellaslunas.com.ar/astro/eclipses.php`.
- Ejemplo desde tarjeta/ficha:
  `https://aquellaslunas.com.ar/astro/eclipses.php?filters_submitted=1&start_date=2026-08-11&end_date=2026-08-13&type_filter=solar&visibility_filter=all`.
- Total: `https://aquellaslunas.com.ar/astro/eclipse-simulacion.php?id=cf987ecc-75d7-5018-876c-1bf0ecde44f5`.
- Anular: `https://aquellaslunas.com.ar/astro/eclipse-simulacion.php?id=8bdccaff-65d7-54ad-a169-0e0187e3b046`.
- Parcial: `https://aquellaslunas.com.ar/astro/eclipse-simulacion.php?id=e26319e1-74b9-5252-a8b5-b86a36f70ade`.
- Híbrido: `https://aquellaslunas.com.ar/astro/eclipse-simulacion.php?id=d9d7cc94-7318-5fe5-a56a-dab9ffe698ab`.
- Catálogo: `https://aquellaslunas.com.ar/astro/android/v1/solar-eclipses.php`.
- Próximo global: `https://aquellaslunas.com.ar/astro/android/v1/solar-eclipses.php?resource=next`.
- Disponibilidad: misma ruta `?id=UUID`.
- Manifiesto: misma ruta `?id=UUID&resource=manifest`.
- Descarga: misma ruta `?id=UUID&resource=geometry`.

## Reversión preparada

Respaldo local persistente, fuera de Git y protegido por storage:

`/srv/proyectos/astronomia/web/storage/deployments/solar-20261126T021727Z/`

Contiene `plan.json`, `before.json`, `backup/`, recibo, logs y resultados, además
del controlador FTPS `deploy.py`. No publicar esa carpeta.

Respaldo remoto: `storage/.solar-20261126T021727Z-rollback/`, HTTP 403,
con las siete versiones anteriores y el índice `before.json`.

Desde la Mini PC, con `ASTRONOMY_FTP_PASSWORD` disponible por el mecanismo privado
existente (sin escribirlo en argumentos ni en el repositorio):

```sh
python3 /srv/proyectos/astronomia/web/storage/deployments/solar-20261126T021727Z/deploy.py rollback
```

El controlador restaura primero las tres páginas de tarjetas y el componente de
fichas, retira los dos entrypoints nuevos y restaura el resto de archivos anteriores;
elimina sólo los 14 archivos nuevos de esta release. Compara el hash remoto con
el esperado antes de cambiar cada archivo y se detiene ante cambios concurrentes.
No necesita el verificador HTTP ya retirado ni ejecuta SQL.

El catálogo queda privado y disponible para investigar/republicar; no se borra
como efecto colateral. Si se desea desactivarlo completamente, tras retirar los
entrypoints se puede renombrar por FTPS `storage/solar-eclipses/` a una carpeta de
reserva privada. No borrar 416 MB ni retirar respaldos hasta decidir su retención.
Después de revertir comprobar Inicio/Eclipses/Eventos, mapas NASA, API config y
que hayan desaparecido los enlaces nuevos. Los GET de simulación/API nuevos
pasarán a 404; validar también caché de estáticos y consultar el respaldo si hay
cambios concurrentes. No usar el mirror general como mecanismo de reversión.

## Límites conservados

Móvil probado mediante emulación, no dispositivos físicos ni Android. No se
certificaron Safari/Firefox ni FPS en hardware real. La penumbra polar sigue sin
certificación astronómica; iluminación aproximada mediante el eje precalculado,
convención UT1/UTC y ΔT del productor intactos. No se añadieron cálculos ni se
interpolaron contornos. El laboratorio sigue siendo local y no fue publicado.
