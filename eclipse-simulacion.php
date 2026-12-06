<?php
declare(strict_types=1);
if(($_SERVER['REQUEST_METHOD']??'GET')==='HEAD'){header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');exit;}
require_once __DIR__.'/includes/api-client.php';
require_once __DIR__.'/includes/solar-eclipse-simulation.php';
require_once __DIR__.'/includes/android/solar-geometries.php';
require_once __DIR__.'/includes/site-header.php';
require_once __DIR__.'/includes/site-footer.php';
require_once __DIR__.'/includes/asset-url.php';
require_once __DIR__.'/includes/favicon-links.php';
require_once __DIR__.'/includes/analytics.php';
require_once __DIR__.'/includes/seo.php';
sendDynamicNoCacheHeaders();
header('X-Robots-Tag: noindex, follow');
$asset=static fn(string $path):string=>htmlspecialchars(versionedAssetUrl($path),ENT_QUOTES,'UTF-8');
$entry=null; $renderError=null;
try {
    if (array_diff(array_keys($_GET),['id','return','frame','view','layers','speed','follow','debug_now'])) throw new InvalidArgumentException();
    foreach ($_GET as $value) if (!is_string($value)) throw new InvalidArgumentException();
    if (preg_match('/^lunar-(\d{4}-\d{2}-\d{2})$/D', $_GET['id'] ?? '', $lunarMatch)) {
        $eclipseViewConfig=lunarSimulationConfig($lunarMatch[1]);
        $entry=['id'=>$_GET['id'],'date'=>$lunarMatch[1],'kind'=>'lunar'];
        $eclipseViewReturn=solarSimulationReturnUrl($entry,$_GET['return'] ?? null);
    } else {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$_GET['id'] ?? '')) throw new InvalidArgumentException();
        $repo=solarSimulationCatalog(); if ($repo===null) throw new RuntimeException();
        $entry=$repo->find($_GET['id']);
        if ($entry===null) { http_response_code(404); $renderError='No hay una simulación disponible para ese eclipse.'; }
        else {
            $repo->manifest($entry);
            $eclipseViewConfig=['mode'=>'public','identity'=>$repo->identity($entry),'revision'=>$repo->revision,
                'entry'=>solarGeometryPublicEntry($repo,$entry),'api_url'=>'android/v1/solar-eclipses.php'];
            $eclipseViewReturn=solarSimulationReturnUrl($entry,$_GET['return'] ?? null);
        }
    }
} catch (Throwable $error) {
    http_response_code($error instanceof InvalidArgumentException ? 400 : ($error instanceof OutOfBoundsException ? 404 : 503));
    $renderError=$error instanceof InvalidArgumentException ? 'El enlace de la simulación no es válido.' : 'La simulación no está disponible en este momento. Podés consultar la ficha del eclipse.';
}
$location=astronomyLocationContext();
$isLunar=($eclipseViewConfig['kind'] ?? '') === 'lunar';
$pageSeo=aquellasLunasSeoPage('Simulación 3D de eclipse '.($isLunar ? 'lunar' : 'solar').' | Aquellas Lunas',$isLunar ? 'Visibilidad geográfica de un eclipse lunar sobre la Tierra.' : 'Recorrido de la sombra lunar sobre la Tierra.','/eclipse-simulacion.php','website');
$pageSeo['robots']='noindex, follow';
if ($renderError===null) { require __DIR__.'/includes/solar-eclipse-simulation-view.php'; exit; }
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><?php renderSeoHead($pageSeo); renderFaviconLinks(); ?><link rel="stylesheet" href="<?= $asset('assets/css/styles.css') ?>"></head>
<body><?php renderAstronomySiteHeader('eclipses',$location); ?><main class="page"><div class="container"><section class="card"><h1>Simulación 3D</h1><p><?= htmlspecialchars($renderError,ENT_QUOTES,'UTF-8') ?></p><a class="button" href="<?= htmlspecialchars($entry!==null ? solarSimulationReturnUrl($entry,$_GET['return'] ?? null) : 'eclipses.php',ENT_QUOTES,'UTF-8') ?>">Volver a Eclipses</a></section></div></main><?php renderAstronomySiteFooter(); ?></body></html>
