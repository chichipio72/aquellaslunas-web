<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/api-config.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if (!isLocalEnvironment()) {
    http_response_code(404);
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
// Exact allowlist: no client-controlled paths or access to other storage files.
$files = ['animation' => 'animation.json.gz', 'paths' => 'paths.geojson.gz', 'manifest' => 'manifest.json'];
$key = $_GET['file'] ?? null;
if (is_string($key) && in_array($key, ['alsg', 'alsg-manifest'], true)) {
    $directory = __DIR__ . '/../../storage/experimental-data/alsg-1.0-solar-eclipse-2026-08-12/dist/solar-eclipse-2026-08-12/';
    $file = $directory . ($key === 'alsg' ? 'geometry.alsg.gz' : 'manifest.json');
    $stream = @fopen($file, 'rb');
    if ($stream === false) { http_response_code(503); exit; }
    // ALSG contract: gzip is the RESOURCE, not HTTP Content-Encoding. Never
    // decompress here or let Apache add a second compression/encoding layer.
    if (function_exists('apache_setenv')) apache_setenv('no-gzip', '1');
    header_remove('Content-Encoding');
    header('Cache-Control: no-store, no-transform');
    header('Content-Type: ' . ($key === 'alsg' ? 'application/gzip' : 'application/json; charset=utf-8'));
    header('Content-Length: ' . (string) fstat($stream)['size']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') fpassthru($stream);
    fclose($stream);
    exit;
}
if (!is_string($key) || !isset($files[$key])) {
    http_response_code(404);
    exit;
}
$path = __DIR__ . '/../../storage/experimental-data/solar-eclipse-2026-08-12/' . $files[$key];
$stream = @fopen($path, 'rb');
if ($stream === false) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":"Datos experimentales no disponibles"}';
    exit;
}
header('Content-Type: ' . ($key === 'paths' ? 'application/geo+json' : 'application/json') . '; charset=utf-8');
// Stream gzip unchanged when supported; otherwise decompress server-side.
$compressed = $key !== 'manifest';
$acceptsGzip = preg_match('/(?:^|,)\s*gzip\s*(?:;\s*q=(0(?:\.0*)?|[\d.]+))?\s*(?:,|$)/i', $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', $match)
    && (!isset($match[1]) || (float) $match[1] > 0);
header('Vary: Accept-Encoding');
if ($compressed && $acceptsGzip) {
    header('Content-Encoding: gzip');
} elseif ($compressed) {
    stream_filter_append($stream, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') fpassthru($stream);
fclose($stream);
