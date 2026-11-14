# Aquellas Lunas Android

Las reglas generales vigentes de producto, ciencia, interfaz, desarrollo y validación
están en `README.md`. Consultar además la documentación del componente antes de editar.
La web es referencia funcional; sus reglas y entorno se consultan en su propio `AGENTS.md`.

## Zonas horarias

Los puntos nuevos se resuelven exclusivamente mediante el hosting público de Aquellas
Lunas, con alternativa manual offline. No reintroducir polígonos geográficos en Android
ni dependencias operativas de la mini PC. Cada lugar conserva sus coordenadas y zona
IANA; no reemplazar zonas guardadas por la del teléfono ni guardar offsets como sustitutos.
La zona del dispositivo sólo es una propuesta confirmable para adquisición automática.
Cambiar de punto o elegir zona manual cancela la consulta anterior. No redondear coordenadas
para cachés que puedan cruzar fronteras. El borrado de caché heredada se limita al nombre
conocido, sin limpiar otros datos. Contrato y validación: `docs/optimizacion-zonas-horarias.md`.

## Catálogo astronómico

Los UUID y claves publicados son estables. La reparación de libraciones conserva
8057 eventos completos. El perfil Android `android-2000-eclipses-1900-v1` conserva
no eclipses desde 2000 y todos los eclipses desde 1900, hasta 2050 inclusive.
Su migración elimina sólo el histórico no eclipses autorizado, de forma atómica y
verificando revisiones/raíces; no restaurar snapshots completos sobre este perfil.
Conservar bases desconocidas o más recientes. Las consultas usan el coordinador
compartido A/B/C, distinguen vacíos válidos de errores/cobertura parcial y no mezclan
modelos silenciosamente. Contrato y recuperación: `docs/eventos-planes-abc.md`.
