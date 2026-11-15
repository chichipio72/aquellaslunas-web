# Componentes compartidos con Aquellos Cielos

Versión inicial: 1.0.0. Fuente editable única: `/srv/proyectos/aquelloscielos/packages/astro-tools/src`. Ejecutar la distribución desde AC, comprobar hashes y publicar sólo recursos/adaptadores enumerados por `tools/shared/release.py`. Las copias AL son generadas, no un fork. El manifiesto está en `assets/shared/astro-tools-manifest.json`.

AL preserva sus perfiles lunar/solar, cabecera, navegación, preferencias `al.star-map`, contexto `siteTimeContext`, transporte científico y Explorador ECharts. Leaflet 1.9.4 se aloja localmente con los mismos bytes antes usados por CDN. Cámara conserva cálculos/presentación y comparte FOV, giro y terminador con AC.

Respaldos y reversión por archivo con verificación SHA-256 se administran desde AC; ver `docs/integracion-compartida/README.md` allí. No publicar tests, AGENTS, configuración privada, DB ni assets ajenos. No ejecutar `tests/site-menu.php`: modifica la DB editorial. Validación original de mapa/fotografía/Esta noche y planificador se registra en el informe de AC.
