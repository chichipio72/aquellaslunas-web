<?php

declare(strict_types=1);

require_once __DIR__ . '/weather.php';
require_once __DIR__ . '/repository.php';

function androidHttpRepresentation(array $document, int $maxAge, ?string $ifNoneMatch, bool $revalidate = false): array
{
    $body = androidJson($document);
    if (strlen($body) > 524288) throw new RuntimeException('Respuesta Android demasiado grande.');
    $etag = '"' . hash('sha256', $body) . '"';
    $match = false;
    foreach (explode(',', $ifNoneMatch ?? '') as $candidate) {
        $candidate = trim($candidate);
        if ($candidate === '*' || preg_replace('/^W\//', '', $candidate) === $etag) $match = true;
    }
    $response = ['status' => $match ? 304 : 200, 'body' => $match ? '' : $body,
        'headers' => ['ETag' => $etag, 'Cache-Control' => $revalidate
            ? 'public, no-cache, max-age=0, must-revalidate'
            : 'public, max-age=' . max(0, $maxAge) . ', must-revalidate']];
    // Control del proxy nginx del hosting, sin impedir ETag/304 en el cliente.
    if ($revalidate) $response['headers']['X-Accel-Expires'] = '0';
    return $response;
}

function androidRunEndpoint(string $route): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cache-Control: no-store');
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            throw new AndroidServiceError(405, 'method_not_allowed', 'Método no permitido');
        }
        if (strlen($_SERVER['QUERY_STRING'] ?? '') > 2048 || strlen($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') > 1024) {
            throw new InvalidArgumentException('Solicitud demasiado grande.');
        }
        $now = time(); // Nunca el reloj simulado del sitio.
        $runtime = new AndroidRuntime();
        $runtime->clientLimit($route, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $now);
        if ($route === 'timezone') {
            require_once __DIR__ . '/timezone.php';
            // Exact coordinates only; never let a browser/CDN reuse another point.
            header('Cache-Control: no-store');
            header('X-Accel-Expires: 0');
            echo androidJson(androidTimezoneDocument($_GET));
            return;
        }
        if ($route === 'weather') {
            $request = androidWeatherRequest($_GET, $now);
            $document = androidWeatherForecast($runtime, androidWeatherProvider(), $request, $now);
            $age = max(0, time() - androidUtcTimestamp($document['upstream_fetched_at']));
            if ($age > 21600) throw new AndroidServiceError(503, 'no_usable_data', 'Sin datos meteorológicos utilizables', true, 60);
            // Un respaldo antiguo se revalida; no debe quedar fresco en otra caché.
            $maxAge = $age < 1800 ? min(300, 1800 - $age) : 0;
        } else {
            if ($route === 'config' && $_GET !== []) throw new InvalidArgumentException('Configuración no admite parámetros.');
            if ($route === 'notices' && (array_diff(array_keys($_GET), ['channel'])
                || !in_array($_GET['channel'] ?? null, ['debug', 'all'], true))) {
                throw new InvalidArgumentException('Indicá channel=debug o channel=all.');
            }
            require_once dirname(__DIR__) . '/web-database.php';
            $repository = new AndroidRepository(getWebDatabaseConnection());
            if ($route === 'config') {
                $document = $repository->config();
                // El interruptor de comentarios requiere revalidación en cada consulta.
                $maxAge = 0;
            } elseif ($route === 'notices') {
                $snapshot = $repository->noticesSnapshot();
                $document = androidNoticesDocument($snapshot['notices'], $snapshot['revision'], $_GET['channel'], $now);
                // Cada URL/canal debe revalidar, también al publicar o retirar avisos.
                // no-cache permite almacenar y recibir 304, sin conservar 5 min un estado viejo.
                $maxAge = 0;
            } else throw new AndroidServiceError(404, 'not_found', 'Recurso no disponible');
        }
        $response = androidHttpRepresentation($document, $maxAge, $_SERVER['HTTP_IF_NONE_MATCH'] ?? null, in_array($route, ['config', 'notices'], true));
        http_response_code($response['status']);
        foreach ($response['headers'] as $key => $value) header($key . ': ' . $value);
        echo $response['body'];
    } catch (Throwable $error) {
        if ($error instanceof InvalidArgumentException) {
            $error = new AndroidServiceError(400, 'invalid_parameters', 'Los parámetros no son válidos');
        }
        if (!$error instanceof AndroidServiceError) {
            error_log('Android service failed [route=' . $route . ' type=' . get_debug_type($error) . '].');
            $error = new AndroidServiceError(503, 'service_unavailable', 'Servicio temporalmente no disponible', true, 60);
        }
        http_response_code($error->status);
        header('Cache-Control: no-store');
        if ($error->retryAfter !== null) header('Retry-After: ' . $error->retryAfter);
        echo androidJson(['schema_version' => 1, 'error' => ['code' => $error->errorCode,
            'message' => $error->getMessage(), 'retryable' => $error->retryable]]);
    }
}
