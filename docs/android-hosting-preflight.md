# Servicios Android: verificación previa

Estado: verificación previa completada mediante informes aportados por el usuario.
La implementación posterior se documenta en [Servicios Android](android-services.md).
Este documento conserva la etapa previa. Posteriormente se desplegaron los
servicios, se aplicó la migración de tres tablas y se publicó la configuración
inicial con autorización. El resultado comprobado vigente está en
[Servicios Android](android-services.md#corrección-y-verificación-en-producción--31-de-octubre-de-2026).

## Decisiones recibidas

La propuesta técnica compartida se conserva con estas correcciones explícitas:

- La última configuración operativa válida permanece hasta una nueva revisión
  válida. El intervalo de actualización no constituye una caducidad operativa.
- Android sincroniza configuración y avisos al abrir o recuperar la aplicación,
  con al menos una hora desde la última actualización correcta y reintentos
  independientes tras fallos. No bloquea Inicio ni presenta errores visibles.
- `direct` consulta Open-Meteo; `proxy` consulta exclusivamente el hosting, sin
  intentar la ruta directa si éste falla. Ambos planes usan inicialmente el
  mismo proveedor. Su sustitución futura pertenece al servidor.
- El intervalo meteorológico es UTC `[start, end)`, como máximo 168 horas. Una
  solicitud `00:00–01:00` puede incluir `00:00`, nunca `01:00`.
- La caché meteorológica tiene un máximo de seis horas desde la obtención real;
  servirla no cambia `upstream_fetched_at`. El intervalo normal de refresco es
  diferente de esa antigüedad máxima de respaldo: se implementó en 30 minutos.
- Avisos nuevos: audiencia `debug`. Publicados: `all`. Debug recibe ambos;
  Google Play recibe sólo `all`, sin distinguir pruebas de producción.
- Las fechas de administración se interpretan exclusivamente en
  `America/Argentina/Buenos_Aires` y se serializan en UTC. La vigencia de avisos
  usa el reloj real, sin simulación.
- Los servicios funcionan en el hosting sin la mini PC. No se implementan
  comentarios ni modelos para conversaciones; lectura pública, escritura
  autenticada futura y administración conservan responsabilidades separadas.

Decisiones posteriores: canales `debug` y `all`; API gratuita para uso no comercial.
`expires_at` expresa actualización debida, sin caducidad operativa de la última
configuración válida. El versionCode se exige al publicar la primera revisión.
La comprobación exacta de horas recientes del cliente se pospone al proyecto
Android antes de integrar y desplegar; no requiere acceso desde este repositorio.

## Capacidades verificadas en el hosting

Informe aportado por el usuario el 31 de octubre de 2026: PHP 8.5.12, SAPI
LiteSpeed, 30 segundos de ejecución y 512 MiB de memoria. JSON, cURL, PDO,
pdo_mysql y OpenSSL disponibles. MySQL identificado y validado como el hosting
esperado, MariaDB 11.4.13 con InnoDB y consultas preparadas nativas. La sesión
reporta timezone SYSTEM. Este diagnóstico sólo probó lecturas; la migración y
publicación posteriores están documentadas en Servicios Android.

Open-Meteo devolvió HTTP 200 por HTTPS validado en aproximadamente 0,93 segundos,
con 168 muestras y las ocho variables/unidades acordadas. El directorio temporal
admitió escritura, bloqueo y rename. El PHP temporal se autoeliminó según ambos
informes. La etapa posterior comprobó la creación de tablas y publicación de configuración,
y las respuestas HTTP 200/304 de los nuevos endpoints. No es necesario repetir
este diagnóstico para programar o actualizar documentación.

## Diagnóstico CLI preparado

Archivo: `scripts/diagnose-android-hosting.php`. Rechaza ejecución HTTP con 404.
No se agrega al despliegue normal. Una copia temporal autorizada puede ejecutarse
fuera de `public_html`, indicando la raíz existente de la web:

```sh
php /ruta/privada/diagnose-android-hosting.php --root=/home/aquellaslunascom/public_html/astro
```

`php` debe reemplazarse por el ejecutable PHP de cPanel si fuera necesario; no se
presupone una ruta de binario no verificada. Retirar esa copia al terminar. No
publicar el script como endpoint ni copiar credenciales a sus argumentos.

El diagnóstico:

1. Informa versión, SAPI, extensiones, límites PHP, reloj UTC y zona administrativa.
2. Crea un archivo temporal propio, prueba escritura, bloqueo y rename, y lo retira.
3. Valida host lógico, `@@hostname`, `DATABASE()` y zona de sesión antes del
   diagnóstico MySQL. Usa una conexión propia con transacción de sólo lectura.
   Desde local exige la IP remota documentada; en producción admite además
   `localhost`, `127.0.0.1` o `::1`, sin sustituir el host configurado. Después
   de conectar siempre exige `roma.mariadb` y `aquellaslunascom_web`.
4. Comprueba InnoDB y consultas preparadas nativas, sin crear tablas ni escribir
   registros. No revela credenciales, mensajes PDO ni datos personales.
5. Hace una única solicitud HTTPS a Open-Meteo de siete días y ocho variables,
   con verificación TLS, sin redirecciones, máximo 128 KiB y timeout total de
   diez segundos. Informa estado, tiempos, estructura y unidades; no imprime el
   cuerpo remoto.

`--runtime-only` omite completamente MySQL y Open-Meteo. Sirve para validar la
herramienta localmente; **no verifica producción**.

Limitaciones que requieren otra comprobación:

- CLI no acredita las extensiones o límites del SAPI web CGI/FastCGI.
- El archivo temporal no acredita permisos en un directorio de caché diferente.
- Las lecturas no acreditan permisos de creación de tablas ni escrituras.
- ETag, 304, cache-control y reglas Cloudflare requieren pruebas HTTP reales del
  servicio una vez autorizado su despliegue.
- Una respuesta satisfactoria es evidencia puntual, no garantía de latencia.

## ISS: inspección sin modificaciones

`scripts/update-satellite-tles.php` actualiza ISS y Tiangong mediante
`CachedCelesTrakTleProvider`. La caché existente predeterminada es
`astronomy-engine/cache/satellite/tle-cache.json`, reemplazable mediante
`ASTRONOMY_TLE_CACHE_PATH`. Contiene NORAD, epoch implícito en TLE, fecha de
descarga, nombre y líneas TLE validadas. Las vistas consumen esa caché a través
del proveedor actual.

No se encontró un endpoint público estable que entregue esos elementos a
Android. El archivo de caché es estado interno, excluido del despliegue; no
constituye un contrato público. Falta comprobar en el hosting que el cron esté
activo y que exista una entrada ISS válida. No se ejecutó el actualizador ni se
agregaron consultas a CelesTrak, procesos, rutas o cambios al sistema orbital.
