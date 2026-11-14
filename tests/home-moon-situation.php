<?php

require_once __DIR__ . '/../includes/api-client.php';
require_once __DIR__ . '/../includes/home-sky.php';

// Unit tests use catalog defaults, independently of local editorial overrides.
$cache = &astronomyEditorialCache();
$cache['parameters_loaded'] = $cache['texts_loaded'] = true;
$cache['parameters'] = $cache['texts'] = [];

function homeMoonSituationAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function homeMoonSituationInstant(float $altitude, float $azimuth = 0.0, bool $aboveHorizon = true): array
{
    return [
        'instant' => new DateTimeImmutable('2026-07-22T20:00:00-03:00'),
        'altitude_degrees' => $altitude,
        'azimuth_degrees' => $azimuth,
        'above_horizon' => $aboveHorizon,
        'age_days' => 10.0,
    ];
}

$boundaryCases = [
    [14.9, 'Está visible, muy baja hacia norte.'],
    [15.0, 'Está visible, baja hacia norte.'],
    [34.9, 'Está visible, baja hacia norte.'],
    [35.0, 'Está visible, a media altura hacia norte.'],
    [59.9, 'Está visible, a media altura hacia norte.'],
    [60.0, 'Está visible, muy alta. Mirá casi hacia arriba.'],
    [79.9, 'Está visible, muy alta. Mirá casi hacia arriba.'],
    [80.0, 'Está visible, prácticamente sobre tu cabeza.'],
];
foreach ($boundaryCases as [$altitude, $expected]) {
    homeMoonSituationAssert(
        homeMoonVisibleSituation($altitude, 0.0) === $expected,
        'Mensaje incorrecto para altura ' . $altitude . '°.'
    );
}

$directionCases = [
    [0.0, 'norte'], [45.0, 'noreste'], [90.0, 'este'], [135.0, 'sudeste'],
    [180.0, 'sur'], [225.0, 'sudoeste'], [270.0, 'oeste'], [315.0, 'noroeste'],
];
foreach ($directionCases as [$azimuth, $direction]) {
    $text = homeMoonVisibleSituation(40.0, $azimuth);
    homeMoonSituationAssert($text === 'Está visible, a media altura hacia ' . $direction . '.', 'Dirección incorrecta para azimut ' . $azimuth . '°.');
}

foreach ([60.0, 70.0, 79.9, 80.0, 89.9] as $altitude) {
    foreach (array_column($directionCases, 0) as $azimuth) {
        $text = homeMoonVisibleSituation($altitude, (float) $azimuth);
        homeMoonSituationAssert(
            preg_match('/\b(?:norte|sur|este|oeste|noreste|noroeste|sudeste|sudoeste)\b/u', $text) !== 1,
            'Una Luna cenital incluyó un punto cardinal.'
        );
    }
}

$below = homeMoonSituation(homeMoonSituationInstant(-5.0, 180.0, false), 0.1);
homeMoonSituationAssert($below === 'No está sobre el horizonte.', 'El mensaje bajo el horizonte perdió prioridad.');
$base = homeMoonSituationInstant(40.0, 90.0, false);
$base['observability_evaluation'] = ['sunMoonSeparationDegrees' => 3.0, 'sunAltitudeDegrees' => 40.0, 'visibility' => 'NO_VISIBLE'];
$near = astronomyMoonObservability($base);
homeMoonSituationAssert($near['state'] === 'difficult' && $near['above_horizon'] === true, 'Debe prevalecer la altura sobre el flag legado.');
homeMoonSituationAssert(homeMoonSituation($base, 10.0) === $near['text'], 'Inicio debe compartir la evaluación.');
$day = array_replace($base, ['observability_evaluation' => ['sunMoonSeparationDegrees' => 90.0, 'sunAltitudeDegrees' => 30.0, 'visibility' => 'VISIBLE']]);
homeMoonSituationAssert(astronomyMoonObservability($day)['state'] === 'day', 'Luna diurna separada del Sol.');
$night = array_replace($day, ['observability_evaluation' => array_replace($day['observability_evaluation'], ['sunAltitudeDegrees' => -25.0])]);
homeMoonSituationAssert(astronomyMoonObservability($night)['state'] === 'night', 'Luna nocturna.');
homeMoonSituationAssert(homeMoonSituation($night, 0.1) === homeMoonSituation($night, 10.0), 'La edad lunar no debe decidir observabilidad.');
foreach ([-1.0, 0.0] as $altitude) {
    $below = array_replace($day, ['altitude_degrees' => $altitude, 'above_horizon' => true]);
    homeMoonSituationAssert(astronomyMoonObservability($below)['state'] === 'below', 'Horizonte por altura, incluido cero.');
}
homeMoonSituationAssert(astronomyMoonObservability(array_replace($night, ['altitude_degrees' => 2.0]))['state'] === 'night', 'Cautela a baja altura.');
homeMoonSituationAssert(astronomyMoonObservability(array_replace($day, ['observability_evaluation' => array_replace($day['observability_evaluation'], ['sunAltitudeDegrees' => -3.0])]))['state'] === 'twilight', 'Crepúsculo civil.');
homeMoonSituationAssert(astronomyMoonObservability(['altitude_degrees' => 30.0])['state'] === 'above_unknown', 'Sin geometría solar no afirmar visibilidad.');
homeMoonSituationAssert(astronomyMoonObservability(['altitude_degrees' => NAN])['state'] === 'unknown', 'Rechazar altura inválida.');
$today = file_get_contents(__DIR__ . '/../cielo-de-hoy.php');
homeMoonSituationAssert(str_contains($today, 'astronomyMoonVisibilityReading($now, $location)'), 'El cielo hoy debe usar la evaluación compartida.');

foreach ($boundaryCases as [$altitude]) {
    $text = homeMoonVisibleSituation((float) $altitude, 90.0);
    homeMoonSituationAssert(substr_count($text, 'Está visible') === 1, 'Se duplicó “Está visible”.');
    homeMoonSituationAssert(preg_match('/(?:,,|\.\.|,\s*\.|hacia\s*[.,]|\s{2,})/u', $text) !== 1, 'Se generó puntuación o un conector incorrecto.');
}

fwrite(STDOUT, "home moon situation tests: ok\n");
