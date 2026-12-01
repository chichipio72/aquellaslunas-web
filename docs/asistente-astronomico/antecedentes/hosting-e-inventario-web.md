# Antecedente aportado: hosting e inventario web

Síntesis atribuida del informe recibido del usuario el 01/12/2026 durante la
definición del contrato. El informe no indicaba fecha propia. Este archivo no
es una auditoría nueva ni reproduce literalmente todo el informe. La auditoría
Android se conserva aparte, como [texto original adjunto](auditoria-android-2026-11-29.txt),
con finales de línea normalizados a LF. Sus enlaces relativos siguen referidos
al repositorio Android de origen y no se reinterpretan como rutas web.

## Evidencia y límites declarados por el informe

El asistente es viable en PHP sobre el hosting sin mini PC, condicionado a
límites del plan, acceso específico a OpenAI/Play Integrity y concurrencia.
Se habían revisado reglas/código/documentación y consultado metadatos de la
base del hosting exclusivamente en lectura, tras comprobar identidad/read-only.
No se modificaron datos/configuración/archivos, ejecutó scheduler ni hicieron
llamadas facturables a OpenAI durante aquella auditoría.

Diagnóstico anterior del 31/10/2026: PHP 8.5.12, LiteSpeed, 30 s, 512 MiB;
JSON, cURL, PDO/pdo_mysql y OpenSSL disponibles. HTTPS Open-Meteo comprobado;
OAuth2 y FCM HTTP v1 documentados. La auditoría aportada confirmó MariaDB
11.4.13 e InnoDB transaccional; Aria/MyISAM sin transacciones no sirven para
reservas presupuestarias. Son evidencia del informe, no nuevas consultas de
esta etapa. Referencias web: `docs/android-hosting-preflight.md`,
`docs/infraestructura-y-operacion.md` y `docs/android-comments.md`.

No se verificaron condiciones completas del plan: CPU, memoria agregada,
procesos/entradas CloudLinux simultáneas, conexiones MySQL, frecuencia mínima
de cron, condiciones contractuales ni límites de proxy. 512 MiB por proceso
no garantiza memoria para concurrencia. Los límites de PHP, cURL, LiteSpeed y
Cloudflare deben considerarse conjuntamente. No se acreditó conexión específica
OpenAI/Integrity, consolas habilitadas, cuotas asignadas, rendimiento del flujo
completo ni integración en la APK publicada.

Credenciales privadas fuera de `public_html` y FCM 0600 aportan un patrón,
no autorización automática para usar esas mismas credenciales o identidades.
Cron existente no acredita capacidad/latencia para trabajos interactivos largos.

## Inventario y arquitectura relevados

AC es propietario del motor compartido. AL usa cliente PHP distribuido y
HTTPS; conservar ese modelo evita mantener otra copia de transición. Se
identificaron posición/horizonte/crepúsculos/estaciones del Sol; fase,
distancia/tamaño/orientación/libración y cruces lunares; calendarios/fases,
ápsides/nodos/conjunciones; eclipses globales/locales; observación, relaciones,
planetas, satélites con TLE y series/Exploradores de coste variable. Su servicio
`capabilities` permite un registro cerrado de herramientas. La existencia de
fallbacks históricos obliga a excluir FastAPI/mini PC en el nuevo adaptador.

El dominio general 1900–2100 no extiende los específicos. La referencia
Android usa Astronomy Engine 2.1.19 y PHP Meeus/VSOP87D/modelos especializados;
no son numéricamente idénticos. Se requieren convenciones/tolerancias por
operación, también para horizonte/refracción, escalas, sectores y redondeos.
El inventario detallado conciliado está en [operaciones](../operaciones.md).

El CMS MySQL, búsqueda por campos/temas y exportación por producto son
reutilizables sin scraping ni lista manual de artículos. Acciones internas
Android aún necesitan registro/versiones/parámetros y validación de referencias;
el modelo no genera rutas. No se necesita base vectorial para esta etapa.

## Controles aún por desarrollar

Registro tipado, orquestación OpenAI, navegación/editorial, cuotas, presupuesto,
seguridad e integración Integrity no estaban implementados. InnoDB, consultas
preparadas, transacciones y patrones existentes de configuración/comentarios
son reutilizables, pero no acreditan que ya haya control de gasto del asistente.

El informe propone reservar atómicamente, ejecutar HTTP fuera de transacción
y ajustar el costo al cerrar, con importes exactos/tarifa/modelo y tratamiento
de duplicados, crash e incertidumbre. Timeout no demuestra ausencia de cobro.
Alertas/límites del proveedor complementan el control local; las condiciones
de cuenta y la fuente real de saldo/créditos no fueron verificadas.

Play Integrity es viable por REST/OAuth server-side, pero exige proyecto,
certificados, permisos, cuotas, clientes reales y política de veredictos.
Integridad no garantiza interacción humana ni sustituye cuotas/idempotencia.
El esquema de comentarios aporta patrón anónimo, no autenticación de APK ni
identidad reutilizable automáticamente. Claves/tokens/ubicación innecesaria
no deben registrarse. `store=false` no es garantía general de retención cero;
las condiciones de datos del proveedor deberán revisarse al contratarlo.

El informe dejaba abiertas respuesta síncrona, trabajo persistido y enfoque
determinista. El pedido posterior fija una llamada normal de interpretación,
cálculo preferente Android, complemento AC y continuación sin otra llamada:
el [contrato común](../README.md) concreta ese alcance con flujo síncrono
acotado; no supone una cola ni agrega tareas largas al scheduler.
