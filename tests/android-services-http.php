<?php

declare(strict_types=1);

// Ejecutar exclusivamente dentro del contenedor web local. Nunca acepta una URL remota.
require_once dirname(__DIR__) . '/includes/store-admin-auth.php';
if (!isLocalEnvironment()) throw new RuntimeException('La prueba HTTP sólo está habilitada en desarrollo local.');

function androidLocalHttp(string $path, string $method = 'GET', ?string $cookie = null): array
{
    $curl = curl_init('http://127.0.0.1/astro/' . $path);
    $headers = [];
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 5, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            return strlen($line);
        }]);
    if ($cookie !== null) curl_setopt($curl, CURLOPT_COOKIE, $cookie);
    if ($method === 'POST') curl_setopt($curl, CURLOPT_POSTFIELDS, 'action=config');
    $body = curl_exec($curl);
    if ($body === false) throw new RuntimeException('Falló la petición HTTP local.');
    return ['status' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE), 'headers' => $headers, 'body' => $body];
}

$count = 0;
foreach (['config', 'weather', 'notices'] as $route) {
    $response = androidLocalHttp('android/v1/' . $route, 'POST');
    $body = json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR);
    if ($response['status'] !== 405 || ($response['headers']['allow'] ?? '') !== 'GET'
        || ($body['schema_version'] ?? null) !== 1 || ($body['error']['code'] ?? '') !== 'method_not_allowed') {
        throw new RuntimeException('Método/ruta pública incorrectos: ' . $route);
    }
    $count++;
}
foreach (['config?unknown=1', 'weather?latitude=invalid', 'notices', 'notices?channel=release'] as $path) {
    $response = androidLocalHttp('android/v1/' . $path);
    $body = json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR);
    if ($response['status'] !== 400 || ($body['error']['code'] ?? '') !== 'invalid_parameters'
        || ($response['headers']['cache-control'] ?? '') !== 'no-store') {
        throw new RuntimeException('Validación HTTP incorrecta: ' . $path);
    }
    $count++;
}
$response = androidLocalHttp('admin/android/');
if ($response['status'] !== 303 || !str_ends_with($response['headers']['location'] ?? '', 'login.php')) {
    throw new RuntimeException('Administración sin protección de acceso.');
}
$count++;

// Sesión sintética del servidor local, eliminada al finalizar. No inicia sesión en producción.
$sessionId = bin2hex(random_bytes(16));
try {
    session_name('aquellas_lunas_admin');
    session_id($sessionId);
    session_start();
    $_SESSION[STORE_ADMIN_SESSION_KEY] = true;
    storeAdminCsrfToken();
    session_write_close();
    $response = androidLocalHttp('admin/android/', 'POST', 'aquellas_lunas_admin=' . $sessionId);
    if ($response['status'] !== 403 || !str_contains($response['body'], 'token CSRF no es válido')) {
        throw new RuntimeException('El formulario no rechaza un POST sin CSRF válido.');
    }
    $count++;
} finally {
    session_id($sessionId);
    session_start();
    $_SESSION = [];
    session_destroy();
}
echo "android-services-http: $count comprobaciones OK (sin DB ni proveedores externos)\n";
