<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/home-tonight-scene.php';

use AstronomyEngine\ConjunctionTarget;
use AstronomyEngine\Facade\AstronomyObserver;
use AstronomyEngine\LunarEventCalculator;
use AstronomyEngine\MeeusLunarCalculator;
use AstronomyEngine\MeeusSolarPositionCalculator;
use AstronomyEngine\TonightCalculator;

function lowEncounterAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$observer = new AstronomyObserver(-34.6037, -58.3816, 'America/Argentina/Buenos_Aires', 25.0);
$calculator = new TonightCalculator();
$now = new DateTimeImmutable('2026-11-06T20:00:00-03:00');
$date = new DateTimeImmutable('2026-11-06', $observer->timezone);
$data = $calculator->calculate($date, $observer, 'full', $now);
$encounters = array_column($data['moon_encounters'], null, 'id');
lowEncounterAssert(isset($encounters['venus'], $encounters['spica']), 'Se perdieron los encuentros bajos del 7/11.');

// The joint opportunity is earlier than Venus's minimum local separation.
$scene = array_column($data['moon_scenes'], null, 'anchor_id')['venus'] ?? null;
lowEncounterAssert(is_array($scene) && $scene['datetime'] === '2026-11-07T05:05:00-03:00',
    'No se eligió la oportunidad conjunta de las 05:05.');
lowEncounterAssert(array_column($scene['objects'], 'id') === ['venus', 'spica'], 'El SVG no reúne Venus y Spica.');
lowEncounterAssert($encounters['venus']['observation_time'] === $scene['datetime']
    && $encounters['venus']['minimum_separation_at'] !== $scene['datetime'],
    'Se confundieron el mínimo local y el horario elegido para dibujar.');

$instant = new DateTimeImmutable($scene['datetime']);
$geometry = new LunarEventCalculator(new MeeusLunarCalculator());
foreach ($scene['objects'] as $object) {
    $actual = $geometry->conjunctionVisualGeometry($instant, $object['id'], $observer->latitudeDegrees, $observer->longitudeDegrees);
    lowEncounterAssert(abs($actual['relative_x_degrees'] - $object['relative_x_degrees']) < 0.001
        && abs($actual['relative_y_degrees'] - $object['relative_y_degrees']) < 0.001,
        'Se mezclaron posiciones de distintos instantes.');
    lowEncounterAssert($object['altitude_degrees'] >= 3 && $object['altitude_degrees'] < 10
        && $object['observation_conditions']['low_altitude'] && $object['observation_conditions']['twilight'],
        'Se confundió elegibilidad con calidad de observación.');
}
lowEncounterAssert($scene['moon']['altitude_degrees'] > 6 && $scene['moon']['altitude_degrees'] < 7,
    'La escena perdió la Luna baja del caso real.');

$configurationCache = &astronomyEventTypeConfigCache();
$previousConfigurationCache = $configurationCache;
$configurationCache = ['loaded' => true, 'available' => false, 'rows' => [], 'error_reported' => false];
$editorialCache = &astronomyEditorialCache();
$previousEditorialCache = $editorialCache;
$editorialCache['parameters_loaded'] = $editorialCache['texts_loaded'] = true;
$editorialCache['parameters'] = $editorialCache['texts'] = [];
$location = ['latitude' => $observer->latitudeDegrees, 'longitude' => $observer->longitudeDegrees,
    'elevation_meters' => 25.0, 'timezone' => $observer->timezone->getName()];
$formal = [['type' => 'conjunction', 'subtype' => 'venus', 'datetime' => '2026-11-07T07:42:50-03:00',
    'details' => ['visibility_classification' => 'visible_nearby']]];
$highlight = homeTonightHighlightModel($data, $formal, [], $now, $location['timezone'],
    $location['latitude'], $location['longitude'], $location);
lowEncounterAssert($highlight['kind'] === 'moon_planet' && count($highlight['scenes']) === 1,
    'La portada no prioriza el encuentro o duplica la misma escena conjunta.');
lowEncounterAssert(str_contains($highlight['text'], '07:42') && str_contains($highlight['text'], '05:05'),
    'La portada no separa el máximo astronómico del horario observable.');
ob_start();
renderHomeTonightMoonScenes($highlight['scenes']);
$html = (string) ob_get_clean();
lowEncounterAssert(str_contains($html, '>Venus</text>') && str_contains($html, '>Spica</text>')
    && str_contains($html, 'horizonte despejado') && str_contains($html, 'crepúsculo'),
    'Faltan los objetos o los avisos discretos dentro de la figura.');
lowEncounterAssert(!str_contains($html, 'role="tablist"'), 'Una única escena conjunta generó pestañas redundantes.');
lowEncounterAssert(str_contains($html, 'observation_time=2026-11-07T05%3A05%3A00-03%3A00'),
    'Los enlaces no conservan el instante representado.');

// An older API can return valid, explicitly empty encounter arrays. Refresh both
// together, without replacing its other visibility data or changing source settings.
$legacyApi = ['night' => $data['night'], 'planets' => [['id' => 'api-planet']],
    'moon_encounters' => [], 'moon_scenes' => []];
$resolved = astronomyDataTonight($location, '2026-11-06', 'summary', 'legacy API fixture', 1, $now,
    static fn() => $legacyApi);
lowEncounterAssert(array_column($resolved['moon_encounters'], 'id') === array_column($data['moon_encounters'], 'id')
    && $resolved['moon_scenes'] === $data['moon_scenes'],
    'Una respuesta API antigua impidió recuperar los encuentros o mezcló criterios con las escenas.');
lowEncounterAssert($resolved['planets'] === $legacyApi['planets'] && $resolved['night'] === $legacyApi['night'],
    'El enriquecimiento de encuentros reemplazó otros datos de la fuente primaria.');

// The last eligible sampled instant remains usable; later times never reuse it.
foreach (['2026-11-07T05:05:00-03:00', '2026-11-07T05:06:00-03:00',
    '2026-11-07T05:16:00-03:00', '2026-11-07T08:00:00-03:00'] as $clock) {
    $current = new DateTimeImmutable($clock);
    $remaining = $calculator->calculate($date, $observer, 'summary', $current);
    foreach ($remaining['moon_scenes'] as $futureScene) {
        lowEncounterAssert(new DateTimeImmutable($futureScene['datetime']) >= $current, 'Se reutilizó una escena pasada.');
    }
    $ids = array_column($remaining['moon_encounters'], 'id');
    if ($clock === '2026-11-07T05:05:00-03:00') {
        lowEncounterAssert(in_array('spica', $ids, true), 'Se perdió una muestra todavía observable.');
    } else {
        lowEncounterAssert(!in_array('spica', $ids, true), 'Se conservó una oportunidad estelar finalizada.');
    }
    if ($current >= new DateTimeImmutable('2026-11-07T05:16:00-03:00')) {
        lowEncounterAssert($remaining['moon_encounters'] === [] && $remaining['moon_scenes'] === [],
            'Se anunciaron oportunidades después de su final.');
        lowEncounterAssert(homeTonightEncounterCandidates($data, [], $current, $location['timezone']) === []
            && astronomyTonightMoonEncounters($data, [], $current, $location['timezone']) === [],
            'Un consumidor conservó encuentros vencidos de una respuesta anterior.');
    }
}
$configurationCache = $previousConfigurationCache;
$editorialCache = $previousEditorialCache;

// Isolate the shared eligibility policy at physical boundaries, independently of
// ephemeris dates. Unknown stellar brightness must never inherit Spica's allowance.
$policy = new ReflectionMethod(TonightCalculator::class, 'moonEncounterConditions');
$venus = new ConjunctionTarget('venus', 'planet');
$spica = new ConjunctionTarget('spica', 'star');
$unknown = new ConjunctionTarget('unknown', 'star');
$cluster = new ConjunctionTarget('m44', 'open_cluster');
$allows = static fn(ConjunctionTarget $target, float $moon, float $object, float $sun, float $elongation = 25): bool =>
    $policy->invoke($calculator, $target, $moon, $object, $sun, $elongation) !== null;
lowEncounterAssert($allows($spica, 6.46, 4.57, -8.63), 'Se rechazó la oportunidad confirmada de Spica.');
lowEncounterAssert(!$allows($spica, 6, -1, -15) && !$allows($venus, -1, 6, -15)
    && !$allows($venus, 6, 2.9, -15), 'Se admitieron cuerpos ocultos o demasiado rasantes.');
lowEncounterAssert(!$allows($venus, 20, 20, 5) && !$allows($spica, 20, 20, -7),
    'Se admitió un cielo demasiado luminoso.');
lowEncounterAssert(!$allows($unknown, 20, 20, -9) && $allows($unknown, 20, 20, -13),
    'Una estrella sin magnitud perdió el filtro conservador.');
lowEncounterAssert(!$allows($venus, 6, 4, -7, 10), 'Se admitió un planeta demasiado próximo al Sol.');
lowEncounterAssert(!$allows($cluster, 6, 6, -19) && !$allows($cluster, 20, 20, -13)
    && $allows($cluster, 20, 20, -19), 'Se alteraron los requisitos de cúmulos difusos.');

// General visibility and darkness still use their original thresholds.
$planets = array_column($data['planets'], null, 'id');
lowEncounterAssert($planets['venus']['visibility_status'] === 'not_visible_tonight',
    'La corrección modificó la visibilidad general de planetas.');
lowEncounterAssert(!in_array('spica', array_column($data['stars'], 'id'), true) && !isset($data['moon']),
    'La corrección modificó la visibilidad general de estrellas o de la Luna.');
$sun = (new MeeusSolarPositionCalculator())->calculate(new DateTimeImmutable($data['night']['end']),
    $observer->latitudeDegrees, $observer->longitudeDegrees, $observer->elevationMeters);
lowEncounterAssert(abs($sun->altitudeDegrees + 6) < 0.05, 'Se cambió la ventana de oscuridad civil.');

echo "OK encuentros bajos: Buenos Aires 7/11, escena conjunta, horarios, calidad, exclusiones y frescura\n";
