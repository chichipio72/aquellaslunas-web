# Latencia del motor compartido

Publicado 2026-11-14. La portada conserva su frontend y contratos. Usa lotes iniciales y contextos agrupados, selección de noche/instante lunar y búsqueda de visibilidad ejecutadas por Aquellos Cielos. El estado actual se reevalúa siempre; el caché de pronóstico conserva sus anclas e invalidez y añade la huella del propietario.

Transporte HTTPS al origen 167.250.5.107 mediante resolve_ip privado, SNI y certificado verificados; conexiones reutilizadas durante la petición. Público por Cloudflare. Cliente transport-only distribuido desde AC.

Generación completa equivalente: mediana 7,571 → 1,506 s; 27 → 13 solicitudes. Tres muestras finales sin fallback. No son tiempos LCP del navegador. Un valor público aislado de 7,524 s se conserva en la evidencia; ocho repeticiones dieron 1,508–2,534 s.

Informe, pruebas, respaldos, referencias iniciales y herramienta de reversión: `/srv/proyectos/aquelloscielos/docs/latencia-motor/README.md`. Revertir consumidores antes del propietario; no usar la reversión general de migración para esta versión.
