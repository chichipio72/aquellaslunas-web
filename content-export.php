<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/content-export.php';

// Public editorial data only. The hosting's existing WEB_DB configuration is the authority.
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        http_response_code(405);
        exit;
    }
    $schema = $_GET['schema'] ?? '1';
    if (!is_string($schema) || !in_array($schema, ['1', '2'], true)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo '{"error":"Versión de catálogo no soportada"}';
        exit;
    }
    $snapshot = astronomyContentExportRead(getWebDatabaseConnection(), isContentEnabled(), (int) $schema);
    $revision = astronomyContentExportRevision($snapshot);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-cache, max-age=0, must-revalidate');
    header('ETag: "' . $revision . '"');
    if (astronomyContentExportMatches($_SERVER['HTTP_IF_NONE_MATCH'] ?? '', $revision)) {
        http_response_code(304);
        exit;
    }
    if ($method !== 'HEAD') {
        echo astronomyContentExportEncode($snapshot, $revision);
    }
} catch (Throwable $error) {
    error_log('Editorial export unavailable [' . get_class($error) . ']');
    header_remove('ETag');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    http_response_code(503);
    echo '{"error":"Contenidos temporalmente no disponibles"}';
}
