<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/api-config.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: application/json; charset=utf-8');
if (!isLocalEnvironment()) { http_response_code(404); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit;
}
try {
    $body = file_get_contents('php://input', false, null, 0, 100001);
    if ($body === false || strlen($body) > 100000) throw new InvalidArgumentException();
    $input = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    $instants = $input['instants'] ?? null;
    if (!is_array($instants) || !array_is_list($instants) || count($instants) < 1 || count($instants) > 2000) throw new InvalidArgumentException();
    $dates = []; $previous = null;
    foreach ($instants as $instant) {
        if (!is_string($instant) || preg_match('/^2026-08-12T\d{2}:\d{2}:\d{2}(?:\.000)?Z$/D', $instant) !== 1) throw new InvalidArgumentException();
        $date = new DateTimeImmutable($instant);
        if ($date->format('Y-m-d\TH:i:s') !== substr($instant, 0, 19) || ($previous !== null && $date->getTimestamp() - $previous !== 30)) throw new InvalidArgumentException();
        $dates[] = $date; $previous = $date->getTimestamp();
    }
} catch (Throwable $error) {
    http_response_code(400); echo '{"error":"Secuencia UTC inválida para este experimento"}'; exit;
}
try {
    // Existing autoloader and owner/batch transport; no DB and no new ephemeris.
    require_once __DIR__ . '/../../includes/api-client.php';
    $tasks = array_map(static fn(DateTimeImmutable $date): array => [
        'class' => 'SolarEclipseShadowGeometry', 'method' => 'calculate', 'arguments' => [$date],
    ], $dates);
    aquellosCielosScientificPrefetch($tasks);
    $calculator = new AstronomyEngine\SolarEclipseShadowGeometry();
    $samples = [];
    foreach ($dates as $i => $date) {
        $sun = $calculator->calculate($date)['sun_position_earth_fixed_km'];
        $length = sqrt($sun['x'] ** 2 + $sun['y'] ** 2 + $sun['z'] ** 2);
        if (!is_finite($length) || $length <= 0) throw new RuntimeException();
        $samples[] = ['utc' => $instants[$i], 'direction_earth_fixed' => [
            'x' => $sun['x'] / $length, 'y' => $sun['y'] / $length, 'z' => $sun['z'] / $length,
        ]];
    }
    echo json_encode(['model' => 'SolarEclipseShadowGeometry', 'samples' => $samples], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code(503); echo '{"error":"No se pudo calcular la iluminación solar"}';
}
