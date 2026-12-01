<?php
declare(strict_types=1);
require_once __DIR__.'/../../includes/api-config.php';
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow, noarchive');
if (!isLocalEnvironment()) { http_response_code(404); exit; }
require_once __DIR__.'/../../includes/android/solar-geometries.php';
require_once __DIR__.'/../../includes/asset-url.php';
try {
    if (array_diff(array_keys($_GET),['id','event_key','frame','view','layers','speed','follow','source'])) throw new InvalidArgumentException();
    foreach ($_GET as $value) if (!is_string($value)) throw new InvalidArgumentException();
    $repo = new SolarGeometryCatalog();
    $eclipseViewNext = $repo->next(gmdate('Y-m-d\TH:i:s\Z'));
    $entry = isset($_GET['id']) || isset($_GET['event_key']) ? $repo->find($_GET['id'] ?? null,$_GET['event_key'] ?? null) : ($eclipseViewNext ?? $repo->catalog['events'][0]);
    if ($entry===null) { http_response_code(404); throw new OutOfBoundsException(); }
    $repo->manifest($entry);
    $eclipseViewConfig = ['mode'=>'catalog','identity'=>$repo->identity($entry),'revision'=>$repo->revision,'entry'=>solarGeometryPublicEntry($repo,$entry)];
    $eclipseViewEvents = $repo->catalog['events'];
    $eclipseViewTypes = ['total'=>'Total','annular'=>'Anular','partial'=>'Parcial','hybrid'=>'Híbrido'];
    $asset = static fn(string $path):string=>htmlspecialchars('../../'.versionedAssetUrl($path),ENT_QUOTES,'UTF-8');
    require __DIR__.'/../eclipse-solar-2026/view.php';
} catch (Throwable $error) {
    if ($error instanceof InvalidArgumentException) http_response_code(400);
    elseif (!$error instanceof OutOfBoundsException) http_response_code(503);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="../../assets/css/styles.css"><main class="card"><h1>Visualizador no disponible</h1><p>No se pudo abrir el eclipse o el catálogo de geometrías.</p></main></html>';
}
