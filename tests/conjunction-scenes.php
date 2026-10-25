<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/astronomy-events.php';
require_once __DIR__ . '/../includes/home-tonight-scene.php';
function sceneAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$location = ['latitude' => -34.6037, 'longitude' => -58.3816, 'timezone' => 'America/Argentina/Buenos_Aires'];
$events = astronomyEventsFromPhp('lunar_conjunction', new DateTimeImmutable('2026-10-01Z'), new DateTimeImmutable('2026-11-01Z'), $location['latitude'], $location['longitude'], $location['timezone']);
$events = astronomyEnrichConjunctionVisualGeometry($events, $location['latitude'], $location['longitude']);
$html = ''; $kinds = []; $visibility = [];
foreach ($events as $event) {
    $scene = astronomyConjunctionSceneModel($event, $location);
    sceneAssert($scene !== null, 'Missing scene: ' . $event['subtype']);
    $details = $event['details']; $kinds[$scene['objects'][0]['object_kind']] = true; $visibility[$scene['observable'] ? 'yes' : 'no'] = true;
    $expectedTime = $scene['observable'] ? $details['visual_geometry_time'] : $event['datetime'];
    sceneAssert($scene['datetime']->getTimestamp() === (new DateTimeImmutable($expectedTime))->getTimestamp(), 'Wrong instant');
    $geometry = (new AstronomyEngine\LunarEventCalculator(new AstronomyEngine\MeeusLunarCalculator()))->conjunctionVisualGeometry($scene['datetime'], $event['subtype'], $location['latitude'], $location['longitude']);
    sceneAssert(abs($scene['separation_degrees'] - $geometry['separation_degrees']) < 1e-9, 'Wrong local separation');
    sceneAssert(abs(hypot($scene['objects'][0]['relative_x_degrees'], $scene['objects'][0]['relative_y_degrees']) - $scene['separation_degrees']) < 1e-8, 'Wrong angular scale');
    ob_start(); renderHomeTonightMoonScene($scene, false); $svg = ob_get_clean();
    sceneAssert(str_contains($svg, $scene['observable'] ? 'Horario observable' : 'no observable'), 'Missing visibility');
    $html .= '<article class="event-card"><span>☾</span><div class="event-content event-content--with-scene"><div class="event-content__information"><h3>Luna – ' . htmlspecialchars($scene['objects'][0]['name']) . '</h3><p>Posiciones relativas para la ubicación configurada.</p><div class="event-actions"><a href="#">Agregar al calendario</a></div></div><div class="event-conjunction-scene">' . $svg . '</div></div></article>';
}
foreach (['pleiades', 'hyades', 'm44'] as $id) {
    $fixture = ['type' => 'conjunction', 'subtype' => $id, 'datetime' => '2026-10-01T21:00:00-03:00', 'details' => ['visibility_classification' => 'not_observable']];
    sceneAssert(astronomyConjunctionSceneModel($fixture, $location)['objects'][0]['object_kind'] === 'open_cluster', 'Missing cluster ' . $id);
}
foreach ([-34.6, 51.5] as $latitude) {
    $observer = $location; $observer['latitude'] = $latitude;
    $scene = astronomyConjunctionSceneModel($events[0], $observer);
    $limb = moonApparentRotation($scene['datetime'], $latitude, $observer['longitude'], $observer['timezone']);
    $axis = moonPhaseDirectionFromAge($scene['moon']['age_days']) === 'waxing' ? 90 : 270;
    sceneAssert(abs($scene['moon_rotation'] + $axis - $limb['bright_limb_angle_degrees']) < 1e-8, 'Incorrect bright limb orientation');
}
foreach (['planet', 'star', 'open_cluster'] as $kind) sceneAssert(isset($kinds[$kind]), 'Missing coverage ' . $kind);
sceneAssert(count($visibility) === 2, 'Missing visibility coverage');
preg_match_all('/\bid="([^"]+)"/', $html, $ids); sceneAssert(count($ids[1]) === count(array_unique($ids[1])), 'Duplicate SVG IDs');
sceneAssert(astronomyConjunctionSceneModel(['type'=>'apsis'], $location) === null, 'Non conjunction');
if (isset($argv[1])) file_put_contents($argv[1], '<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><base href="http://127.0.0.1:18080/"><link rel="stylesheet" href="assets/css/styles.css"><link rel="stylesheet" href="assets/css/home-v2.css"></head><body><main style="max-width:1100px;margin:auto;display:grid;gap:1rem">'.$html.'</main></body></html>');
echo 'OK ' . count($events) . " conjunction scenes: planets, stars, all clusters, observable/non-observable; local geometry, times and unique IDs.\n";
