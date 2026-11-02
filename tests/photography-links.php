<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/api-config.php';
require_once __DIR__ . '/../includes/site-sections.php';
require_once __DIR__ . '/../includes/photography-links.php';
function photographyLinkTest(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$location = ['latitude' => -34.6037, 'longitude' => -58.3816, 'elevation_meters' => 0.0, 'timezone' => 'America/Argentina/Buenos_Aires'];
$conjunction = photographyEventUrl(['type' => 'conjunction', 'subtype' => 'mars', 'datetime' => '2026-09-06T19:28:08+00:00'], $location);
photographyLinkTest(is_string($conjunction) && str_contains($conjunction, 'objects=mars') && str_contains($conjunction, 'aim=automatic'), 'La conjunción no prepara Fotografía.');
parse_str((string) parse_url((string) $conjunction, PHP_URL_QUERY), $conjunctionQuery);
photographyLinkTest(($conjunctionQuery['event_time'] ?? '') === '2026-09-06T16:28:08-03:00' && ($conjunctionQuery['observation_time'] ?? '') !== ($conjunctionQuery['event_time'] ?? ''), 'La conjunción Luna–Marte no separa máximo canónico y momento observable.');
photographyLinkTest((float) ($conjunctionQuery['observation_moon_altitude'] ?? 0) >= 3.0 && (float) ($conjunctionQuery['observation_object_altitude'] ?? 0) >= 3.0, 'El momento observable no conserva margen sobre el horizonte.');
photographyLinkTest((float) ($conjunctionQuery['observation_sun_altitude'] ?? 99) <= PHOTOGRAPHY_SECONDARY_OBJECT_MAX_SOLAR_ALTITUDE_DEGREES + 0.001, 'El momento fotográfico conserva un cielo plenamente diurno.');
$venusMaximum = new DateTimeImmutable('2026-08-16T06:55:50+00:00');
$venusLink = photographyEventUrl(['type' => 'conjunction', 'subtype' => 'venus', 'datetime' => $venusMaximum->format(DateTimeInterface::ATOM)], $location);
photographyLinkTest(is_string($venusLink), 'La conjunción Luna–Venus observable al atardecer perdió su enlace fotográfico.');
parse_str((string) parse_url((string) $venusLink, PHP_URL_QUERY), $venusQuery);
photographyLinkTest(($venusQuery['event_time'] ?? '') === '2026-08-16T03:55:50-03:00' && ($venusQuery['observation_time'] ?? '') !== ($venusQuery['event_time'] ?? ''), 'Luna–Venus no conserva el máximo y la observación crepuscular como instantes distintos.');
photographyLinkTest((float) ($venusQuery['observation_sun_altitude'] ?? 99) <= PHOTOGRAPHY_SECONDARY_OBJECT_MAX_SOLAR_ALTITUDE_DEGREES && (float) ($venusQuery['observation_moon_altitude'] ?? 0) >= 3.0 && (float) ($venusQuery['observation_object_altitude'] ?? 0) >= 3.0, 'Luna–Venus no eligió el instante observable más cercano bajo el umbral solar.');
$horizon = photographyEventUrl(['type' => 'full_moon_observation', 'datetime' => '2026-08-29T07:52:34-03:00', 'details' => ['moon_event' => 'moonset', 'moon_event_time' => '2026-08-29T07:52:34-03:00']], $location, new DateTimeImmutable('2026-08-29T07:40:00-03:00'));
photographyLinkTest(is_string($horizon) && str_contains($horizon, 'horizon=1') && str_contains($horizon, 'event_type=moonset') && str_contains($horizon, 'observation_time='), 'El evento de horizonte no conserva su instante y convención.');
parse_str((string) parse_url((string) $horizon, PHP_URL_QUERY), $moonsetQuery);
photographyLinkTest(($moonsetQuery['event_time'] ?? '') === '2026-08-29T07:52:34-03:00', 'La puesta perdió su instante astronómico canónico.');
photographyLinkTest((int) ($moonsetQuery['time_offset'] ?? 0) < -1 && ($moonsetQuery['time'] ?? '') === '07:52:34', 'La puesta no conserva la base exacta con desplazamiento calculado.');
$riseLink = photographyEventUrl(['type' => 'full_moon_observation', 'datetime' => '2026-08-28T19:12:46-03:00', 'details' => ['moon_event' => 'moonrise', 'moon_event_time' => '2026-08-28T19:12:46-03:00']], $location);
parse_str((string) parse_url((string) $riseLink, PHP_URL_QUERY), $moonriseQuery);
photographyLinkTest(($moonriseQuery['event_time'] ?? '') === '2026-08-28T19:12:46-03:00' && (int) ($moonriseQuery['time_offset'] ?? 0) > 1 && ($moonriseQuery['time'] ?? '') === '19:12:46', 'La salida no conserva base exacta y desplazamiento calculado.');
$lunarDayCalculator = new \AstronomyEngine\LunarDayCalculator(new \AstronomyEngine\MeeusLunarCalculator());
$lunarDay = $lunarDayCalculator->calculate(new DateTimeImmutable('2026-08-29 00:00:00', new DateTimeZone($location['timezone'])), $location['latitude'], $location['longitude'], $location['elevation_meters']);
photographyLinkTest($lunarDay->moonset instanceof DateTimeImmutable, 'No se obtuvo la puesta lunar del caso contractual.');
$moonsetScene = photographyAstronomicalScene($lunarDay->moonset, $location, [], null, ['type' => 'moonset']);
photographyLinkTest($moonsetScene['moon']['above_horizon'] === true, 'La puesta canónica volvió a quedar no visible.');
photographyLinkTest(abs((float) $moonsetScene['horizon']['relative_y_degrees'] + (float) $moonsetScene['moon']['topocentric_semidiameter_degrees']) < 0.001, 'El limbo superior no toca el horizonte efectivo en la puesta.');
$lunarRiseDay = $lunarDayCalculator->calculate(new DateTimeImmutable('2026-08-28 00:00:00', new DateTimeZone($location['timezone'])), $location['latitude'], $location['longitude'], $location['elevation_meters']);
photographyLinkTest($lunarRiseDay->moonrise instanceof DateTimeImmutable, 'No se obtuvo una salida lunar para verificar la geometría inversa.');
$moonriseScene = photographyAstronomicalScene($lunarRiseDay->moonrise, $location, [], null, ['type' => 'moonrise']);
photographyLinkTest(abs((float) $moonriseScene['horizon']['relative_y_degrees'] + (float) $moonriseScene['moon']['topocentric_semidiameter_degrees']) < 0.001, 'El limbo superior no toca el horizonte efectivo en la salida.');
$eclipse = photographyEventUrl(['type' => 'eclipse', 'subtype' => 'lunar_eclipse', 'datetime' => '2026-09-03T01:20:00-03:00', 'details' => ['eclipse_local' => ['visibility_classification' => 'visible_total', 'first_visible_instant' => '2026-09-03T00:20:00-03:00', 'last_visible_instant' => '2026-09-03T02:20:00-03:00']]], $location);
photographyLinkTest(is_string($eclipse) && str_contains($eclipse, 'scene=eclipse') && !str_contains($eclipse, 'focal='), 'El eclipse impone focal o pierde su escena.');
photographyLinkTest(str_contains((string) $eclipse, 'event_type=eclipse') && str_contains((string) $eclipse, 'event_time='), 'El eclipse no transmite su instante canónico.');
parse_str((string) parse_url((string) $eclipse, PHP_URL_QUERY), $eclipseQuery);
photographyLinkTest(($eclipseQuery['event_time'] ?? '') === ($eclipseQuery['observation_time'] ?? ''), 'El eclipse recibió indebidamente el desplazamiento fotográfico de horizonte.');
photographyLinkTest(photographyEventUrl(['type' => 'eclipse', 'subtype' => 'solar_eclipse', 'datetime' => '2026-09-03T01:20:00-03:00', 'details' => ['solar_eclipse_local' => ['visibility_classification' => 'not_visible']]], $location) === null, 'Se enlazó un eclipse no visible localmente.');
photographyLinkTest(photographyEventUrl(['type' => 'apsis', 'datetime' => '2026-09-04T01:00:00-03:00'], $location) === null, 'Se enlazó un evento sin preparación fotográfica definida.');
$tonightSceneLink = photographyTonightSceneUrl([
    'datetime' => new DateTimeImmutable($venusQuery['observation_time']), 'anchor_id' => 'venus', 'horizon_visible' => false,
    'objects' => [['id' => 'venus']],
], $location);
parse_str((string) parse_url((string) $tonightSceneLink, PHP_URL_QUERY), $tonightSceneQuery);
photographyLinkTest(($tonightSceneQuery['time'] ?? '') === (new DateTimeImmutable($venusQuery['observation_time']))->format('H:i:s') && ($tonightSceneQuery['observation_time'] ?? '') === $venusQuery['observation_time'], 'La escena de esta noche no conserva exactamente la hora del esquema.');
photographyLinkTest(($tonightSceneQuery['objects'] ?? '') === 'venus' && ($tonightSceneQuery['event_object'] ?? '') === 'venus', 'La escena de esta noche no conserva sus astros y ancla.');
ob_start();
renderPhotographyEventLink('fotografia.php?scene=moon_with_objects');
$renderedPhotographyLink = (string) ob_get_clean();
photographyLinkTest(str_contains($renderedPhotographyLink, 'calendar-action photography-event-link context-action')
    && str_contains($renderedPhotographyLink, 'photography-event-link__icon')
    && str_contains($renderedPhotographyLink, 'aria-label="Abrir en Fotografía"')
    && str_contains($renderedPhotographyLink, 'title="Abrir en Fotografía"')
    && str_contains($renderedPhotographyLink, 'context-action__label">Fotografía</span>'),
    'La acción fotográfica no se renderizó como icono compacto, descriptivo y accesible.');
ob_start();
renderAstronomyPlannerLink('planificador.php?date=2026-08-16');
$renderedPlannerLink = (string) ob_get_clean();
photographyLinkTest(str_contains($renderedPlannerLink, 'planner-event-link__icon')
    && str_contains($renderedPlannerLink, 'aria-label="Abrir en Planificador"')
    && str_contains($renderedPlannerLink, 'context-action__label">Planificador</span>'),
    'La acción del Planificador no se renderizó como brújula compacta y accesible.');
$moonObservationUrl = photographyMoonObservationUrl(new DateTimeImmutable('2026-10-26T00:30:00-03:00'), $location);
parse_str((string) parse_url((string) $moonObservationUrl, PHP_URL_QUERY), $moonObservationQuery);
photographyLinkTest(($moonObservationQuery['date'] ?? '') === '2026-10-26'
    && ($moonObservationQuery['time'] ?? '') === '00:30:00'
    && ($moonObservationQuery['event_time'] ?? '') === ($moonObservationQuery['observation_time'] ?? '')
    && ($moonObservationQuery['scene'] ?? '') === 'moon_alone',
    'El acceso de Luna llena no conservó fecha, hora, ubicación y escena lunar del momento observado.');
$previousDebugNow = $_GET['debug_now'] ?? null;
$_GET['debug_now'] = '2026-10-24T13:00:00-03:00';
$simulatedPlannerUrl = astronomyPlannerEventUrl(['type' => 'moonrise', 'datetime' => '2026-10-24T17:53:21-03:00'], $location);
$simulatedPhotographyUrl = photographyEventUrl(['type' => 'moonrise', 'datetime' => '2026-10-24T17:53:21-03:00'], $location);
foreach ([$simulatedPlannerUrl, $simulatedPhotographyUrl] as $simulatedToolUrl) {
    photographyLinkTest(substr_count((string) $simulatedToolUrl, '?') === 1, 'La hora simulada generó una URL contextual con dos consultas.');
    parse_str((string) parse_url((string) $simulatedToolUrl, PHP_URL_QUERY), $simulatedToolQuery);
    photographyLinkTest(($simulatedToolQuery['debug_now'] ?? '') === $_GET['debug_now']
        && ($simulatedToolQuery['date'] ?? '') === '2026-10-24'
        && ($simulatedToolQuery['lat'] ?? '') !== '' && ($simulatedToolQuery['lon'] ?? '') !== '',
        'La URL simulada perdió reloj, fecha o ubicación contextual.');
}
if ($previousDebugNow === null) unset($_GET['debug_now']); else $_GET['debug_now'] = $previousDebugNow;

foreach ([$moonriseQuery, $moonsetQuery] as $q) {
    $base = new DateTimeImmutable($q['event_time']);
    $shown = $base->setTimestamp($base->getTimestamp() + (int) $q['time_offset'] * 60);
    photographyLinkTest($shown->format(DateTimeInterface::ATOM) === $q['observation_time'], 'Offset y hora representada no coinciden.');
    $p = (new \AstronomyEngine\MeeusLunarCalculator())->calculate($shown, $location['latitude'], $location['longitude'], 0);
    photographyLinkTest($p->altitudeDegrees >= 4 && $p->altitudeDegrees < 4.25, 'El instante no alcanza 4 grados.');
    $planner = astronomyPlannerEventUrl(['type' => $q['event_type'], 'id' => 'local-crossing', 'datetime' => $q['event_time']], $location);
    parse_str((string) parse_url((string) $planner, PHP_URL_QUERY), $pq);
    photographyLinkTest(($pq['date'] . 'T' . $pq['time']) === $base->format('Y-m-d\TH:i:s') && $pq['event_id'] === 'local-crossing', 'Planificador no conserva el cruce exacto o su ID.');
}
$partial = ['type' => 'eclipse', 'subtype' => 'lunar_eclipse', 'datetime' => '2026-09-03T01:20:00-03:00', 'details' => ['eclipse_local' => ['visibility_classification' => 'visible_partial', 'first_visible_instant' => '2026-09-03T02:00:00-03:00', 'last_visible_instant' => '2026-09-03T03:00:00-03:00']]];
parse_str((string) parse_url((string) photographyEventUrl($partial, $location), PHP_URL_QUERY), $partialQuery);
photographyLinkTest(($partialQuery['observation_time'] ?? '') === '2026-09-03T02:00:00-03:00' && (int) $partialQuery['time_offset'] === 0, 'El máximo oculto no usa la ventana local.');
$unknown = $partial; unset($unknown['details']['eclipse_local']['first_visible_instant']);
photographyLinkTest(photographyEventUrl($unknown, $location) === null && astronomyPlannerEventUrl($unknown, $location) === null, 'Se enlazó visibilidad incompleta.');
photographyLinkTest(astronomyPlannerEventUrl(['type'=>'apsis','datetime'=>'2026-09-04T01:00:00Z'], $location) === null, 'Planificador enlaza fenómenos sin oportunidad.');
photographyLinkTest(photographyTonightSceneUrl(['datetime'=>new DateTimeImmutable('2026-08-16T12:00:00-03:00'),'objects'=>[['id'=>'venus']]], $location) === null, 'Esta noche enlaza una escena diurna no observable.');
$midnightEvent = ['type'=>'moonrise','datetime'=>'2026-09-30T23:45:02-03:00'];
parse_str((string) parse_url((string) photographyEventUrl($midnightEvent, $location), PHP_URL_QUERY), $midnight);
photographyLinkTest($midnight['date'] === '2026-09-30' && str_starts_with($midnight['observation_time'], '2026-10-01T00:') && (int)$midnight['time_offset'] > 24, 'Se perdió el cruce de medianoche.');
$polar = ['latitude'=>69.6492,'longitude'=>18.9553,'timezone'=>'Europe/Oslo','elevation_meters'=>0];
$low = photographyMoonHorizonMoment(new DateTimeImmutable('2026-08-18T15:47:13+02:00'), $polar, 'moonrise');
photographyLinkTest($low !== null && $low->format(DATE_ATOM) === '2026-08-18T17:07:13+02:00', 'La aparición rasante no conserva el máximo de esa aparición.');
$calc = new \AstronomyEngine\MeeusLunarCalculator();
$height = $calc->calculate($low, $polar['latitude'], $polar['longitude'],0)->altitudeDegrees;
photographyLinkTest($height > 0 && $height < .3, 'No se utilizó la máxima altura observable baja.');
foreach ([-60,60] as $delta) photographyLinkTest($calc->calculate($low->setTimestamp($low->getTimestamp()+$delta),$polar['latitude'],$polar['longitude'],0)->altitudeDegrees <= $height, 'No es un máximo local.');
photographyLinkTest(astronomyPlannerEventUrl(['type'=>'moonrise','datetime'=>'2026-08-28T12:00:00-03:00'],$location) === null, 'Se enlazó una falsa salida sin aparición.');
photographyLinkTest(photographyEventUrl(['type'=>'conjunction','subtype'=>'venus','datetime'=>'2026-08-28T12:00:00-03:00'],$location) === null, 'Se enlazó una conjunción sin ventana observable.');
require_once __DIR__ . '/../includes/current-datetime.php';
photographyLinkTest(astronomyValidLocalWallTime('2026-09-30','23:45:02',true) !== null && astronomyValidLocalWallTime('2026-09-30','23:45:02') === null, 'El soporte de segundos modificó el contrato anterior.');
photographyLinkTest(astronomyValidLocalWallTime('2026-02-30','23:45:02',true) === null && astronomyValidLocalWallTime('2026-09-30','23:45:61',true) === null, 'Se admitió fecha/hora inválida.');
echo "Photography and Planner event links passed.\n";
