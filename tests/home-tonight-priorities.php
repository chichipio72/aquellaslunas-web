<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/home-tonight-scene.php';

function homeTonightPriorityAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$configurationCache = &astronomyEventTypeConfigCache();
$previousConfigurationCache = $configurationCache;
$configurationCache = ['loaded' => true, 'available' => false, 'rows' => [], 'error_reported' => false];

$timezone = 'America/Argentina/Buenos_Aires';
$location = ['latitude' => -34.6, 'longitude' => -58.4, 'elevation_meters' => 0.0, 'timezone' => $timezone];
$night = [
    'night' => ['start' => '2026-10-25T19:30:00-03:00', 'end' => '2026-10-26T06:00:00-03:00'],
    'planets' => [],
    'moon_encounters' => [],
    'moon_scenes' => [],
];
$now = new DateTimeImmutable('2026-10-25T20:00:00-03:00');

$daytimeFullMoon = [[
    'type' => 'moon_phase', 'subtype' => 'full_moon', 'datetime' => '2026-10-25T14:00:00-03:00',
    'details' => ['apparent_size_percent' => 106.0],
]];
$supermoon = homeTonightHighlightModel($night, $daytimeFullMoon, [], $now, $timezone, -34.6, -58.4, $location);
homeTonightPriorityAssert($supermoon['kind'] === 'supermoon', 'La Luna llena diurna no se asignó a la noche posterior como superluna.');
homeTonightPriorityAssert(str_contains($supermoon['text'], 'fase exacta fue durante el día'), 'La Luna llena diurna se anunció como futura durante la noche.');
$beforeDaytimeExact = homeTonightHighlightModel($night, $daytimeFullMoon, [], new DateTimeImmutable('2026-10-25T12:00:00-03:00'), $timezone, -34.6, -58.4, $location);
homeTonightPriorityAssert(str_contains($beforeDaytimeExact['text'], 'fase exacta será durante el día'), 'La fase diurna futura se anunció como ya ocurrida.');

$afterMidnightFullMoon = [[
    'type' => 'moon_phase', 'subtype' => 'full_moon', 'datetime' => '2026-10-26T01:11:00-03:00',
    'details' => ['apparent_size_percent' => 103.0],
]];
$fullMoon = homeTonightHighlightModel($night, $afterMidnightFullMoon, [], $now, $timezone, -34.6, -58.4, $location);
homeTonightPriorityAssert($fullMoon['kind'] === 'full_moon', 'La Luna llena posterior a medianoche no perteneció a la noche en curso.');
homeTonightPriorityAssert(str_contains($fullMoon['text'], 'será a las 01:11'), 'No se distinguió el instante astronómico de la Luna llena.');
homeTonightPriorityAssert($fullMoon['scenes'] === [], 'Una Luna llena aislada conservó una escena gráfica sin información adicional.');
homeTonightPriorityAssert(is_string($fullMoon['tool_urls']['planner'] ?? null) && is_string($fullMoon['tool_urls']['photography'] ?? null),
    'La Luna llena perdió los accesos al Planificador o Fotografía.');
parse_str((string) parse_url($fullMoon['tool_urls']['planner'], PHP_URL_QUERY), $fullMoonPlanner);
parse_str((string) parse_url($fullMoon['tool_urls']['photography'], PHP_URL_QUERY), $fullMoonPhotography);
homeTonightPriorityAssert(($fullMoonPlanner['observation_time'] ?? '') === ($fullMoonPhotography['observation_time'] ?? '')
    && ($fullMoonPhotography['scene'] ?? '') === 'moon_alone' && ($fullMoonPhotography['event_type'] ?? '') === 'full_moon',
    'Las herramientas no conservaron el mismo momento de observación de Luna llena.');

$fullMoonWithEncounterNight = $night;
$fullMoonWithEncounterNight['moon_encounters'] = [[
    'id' => 'venus', 'name' => 'Venus', 'object_kind' => 'planet',
    'minimum_separation_degrees' => 4.0, 'minimum_separation_at' => '2026-10-25T21:00:00-03:00',
    'visibility_start' => '2026-10-25T20:30:00-03:00', 'visibility_end' => '2026-10-25T22:00:00-03:00',
]];
$fullMoonWithEncounterNight['moon_scenes'] = [[
    'anchor_id' => 'venus', 'datetime' => '2026-10-25T21:00:00-03:00',
    'moon' => ['altitude_degrees' => 35.0, 'azimuth_degrees' => 80.0, 'illumination_percent' => 99.8, 'age_days' => 14.5, 'angular_diameter_degrees' => .52],
    'objects' => [[
        'id' => 'venus', 'name' => 'Venus', 'object_kind' => 'planet', 'altitude_degrees' => 34.0,
        'azimuth_degrees' => 84.0, 'separation_degrees' => 4.0, 'relative_x_degrees' => 3.8, 'relative_y_degrees' => .9,
    ]],
]];
$fullMoonWithEncounter = homeTonightHighlightModel($fullMoonWithEncounterNight, $afterMidnightFullMoon, [], $now, $timezone, -34.6, -58.4, $location);
homeTonightPriorityAssert($fullMoonWithEncounter['kind'] === 'full_moon' && count($fullMoonWithEncounter['scenes']) === 1
    && ($fullMoonWithEncounter['scenes'][0]['anchor_id'] ?? '') === 'venus',
    'La Luna llena no conservó prioridad editorial junto a la escena de un acercamiento real.');

foreach (['new_moon', 'first_quarter', 'last_quarter'] as $ordinaryPhase) {
    $ordinary = homeTonightHighlightModel($night, [[
        'type' => 'moon_phase', 'subtype' => $ordinaryPhase, 'datetime' => '2026-10-26T01:11:00-03:00',
    ]], [], $now, $timezone, -34.6, -58.4, $location);
    homeTonightPriorityAssert($ordinary['kind'] === 'usual', 'Una fase distinta de Luna llena compitió por el destacado nocturno: ' . $ordinaryPhase);
}

$eclipseEvent = [
    'type' => 'eclipse', 'subtype' => 'lunar_eclipse', 'datetime' => '2026-10-26T01:30:00-03:00',
    'details' => [
        'eclipse_global' => ['global_type' => 'partial'],
        'eclipse_local' => [
            'visibility_classification' => 'visible_partial',
            'first_visible_instant' => '2026-10-26T00:30:00-03:00',
            'last_visible_instant' => '2026-10-26T03:00:00-03:00',
        ],
    ],
];
$duringEclipse = homeTonightHighlightModel($night, $afterMidnightFullMoon, [$eclipseEvent], new DateTimeImmutable('2026-10-26T02:00:00-03:00'), $timezone, -34.6, -58.4, $location);
homeTonightPriorityAssert($duringEclipse['kind'] === 'lunar_eclipse', 'El eclipse no prevaleció sobre la Luna llena después del máximo.');
$afterEclipse = homeTonightHighlightModel($night, $afterMidnightFullMoon, [$eclipseEvent], new DateTimeImmutable('2026-10-26T03:00:00-03:00'), $timezone, -34.6, -58.4, $location);
homeTonightPriorityAssert($afterEclipse['kind'] === 'full_moon', 'El eclipse no se retiró al finalizar su visibilidad local.');

$configurationCache = [
    'loaded' => true,
    'available' => true,
    'error_reported' => false,
    'rows' => [[
        'scope' => 'persisted',
        'event_group' => 'moon_phase',
        'event_type' => 'full_moon',
        'public_type' => 'moon_phase',
        'public_subtype' => 'full_moon',
        'habilitado' => 0,
        'relevante_esta_noche' => 1,
        'surfaces' => [ASTRONOMY_EVENT_SURFACE_TONIGHT],
    ]],
];
homeTonightPriorityAssert(
    homeTonightFullMoonCandidate($afterMidnightFullMoon, $night, $timezone) === null,
    'Una Luna llena deshabilitada en Administración siguió destacándose.'
);
$configurationCache['rows'][0]['habilitado'] = 1;
$configurationCache['rows'][0]['relevante_esta_noche'] = 0;
homeTonightPriorityAssert(
    homeTonightFullMoonCandidate($afterMidnightFullMoon, $night, $timezone) === null,
    'Una Luna llena no relevante para esta noche siguió destacándose.'
);
$configurationCache['rows'][0]['relevante_esta_noche'] = 1;
$configurationCache['rows'][0]['surfaces'] = [];
homeTonightPriorityAssert(
    homeTonightFullMoonCandidate($afterMidnightFullMoon, $night, $timezone) === null,
    'Una Luna llena retirada de la superficie Esta noche siguió destacándose.'
);

$configurationCache = $previousConfigurationCache;
echo "Prioridades nocturnas de Inicio: OK\n";
