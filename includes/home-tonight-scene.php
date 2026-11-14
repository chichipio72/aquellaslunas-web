<?php

declare(strict_types=1);

require_once __DIR__ . '/tonight.php';
require_once __DIR__ . '/moon-images.php';
require_once __DIR__ . '/photography-links.php';
require_once __DIR__ . '/home-eclipse-notice.php';
require_once __DIR__ . '/event-presentation.php';

/** @return array<string,mixed>|null */
function homeTonightMoonSceneModel(?array $data, array $events, DateTimeImmutable $now, string $timezone, float $latitude, float $longitude, ?array $photographyLocation = null): ?array
{
    if ($data === null) return null;
    $encounters = astronomyTonightPrioritizedMoonEncounters($data, $events, $now, $timezone);
    $anchorId = (string) ($encounters[0]['id'] ?? '');
    if ($anchorId === '') {
        $formalIds = astronomyTonightFormalConjunctionTargetIds($data, $events, $timezone);
        $formalEncounters = [];
        foreach (is_array($data['moon_encounters'] ?? null) ? $data['moon_encounters'] : [] as $encounter) {
            $id = is_array($encounter) && is_string($encounter['id'] ?? null) ? trim($encounter['id']) : '';
            if ($id !== '' && isset($formalIds[$id]) && in_array($encounter['object_kind'] ?? '', ['planet', 'star'], true)) {
                $formalEncounters[] = $encounter;
            }
        }
        usort($formalEncounters, static fn(array $first, array $second): int =>
            [($first['object_kind'] ?? '') === 'planet' ? 0 : 1, (float) ($first['minimum_separation_degrees'] ?? INF)]
            <=> [($second['object_kind'] ?? '') === 'planet' ? 0 : 1, (float) ($second['minimum_separation_degrees'] ?? INF)]
        );
        $anchorId = (string) ($formalEncounters[0]['id'] ?? '');
    }
    if ($anchorId === '') return null;
    return homeTonightMoonSceneForAnchor($data, $anchorId, $now, $timezone, $latitude, $longitude, $photographyLocation);
}

/** @return array<string,mixed>|null */
function homeTonightMoonSceneForAnchor(?array $data, string $anchorId, DateTimeImmutable $now, string $timezone, float $latitude, float $longitude, ?array $photographyLocation = null): ?array
{
    if ($data === null || $anchorId === '') return null;
    $scene = null;
    foreach (is_array($data['moon_scenes'] ?? null) ? $data['moon_scenes'] : [] as $candidate) {
        if (is_array($candidate) && ($candidate['anchor_id'] ?? '') === $anchorId) { $scene = $candidate; break; }
    }
    if (!is_array($scene) || !is_array($scene['moon'] ?? null)) return null;
    $objects = array_values(array_filter(is_array($scene['objects'] ?? null) ? $scene['objects'] : [], static function ($object): bool {
        return is_array($object) && in_array($object['object_kind'] ?? '', ['planet', 'star'], true)
            && is_numeric($object['separation_degrees'] ?? null) && (float) $object['separation_degrees'] <= 10.0
            && is_numeric($object['relative_x_degrees'] ?? null) && is_numeric($object['relative_y_degrees'] ?? null);
    }));
    $starMagnitudes = [];
    foreach (is_array($data['stars'] ?? null) ? $data['stars'] : [] as $star) {
        $id = is_array($star) && is_string($star['id'] ?? null) ? trim($star['id']) : '';
        if ($id !== '' && is_numeric($star['magnitude'] ?? null)) $starMagnitudes[$id] = (float) $star['magnitude'];
    }
    foreach ($objects as &$object) {
        $id = is_string($object['id'] ?? null) ? trim($object['id']) : '';
        if (($object['object_kind'] ?? '') === 'star' && isset($starMagnitudes[$id])) $object['magnitude'] = $starMagnitudes[$id];
    }
    unset($object);
    if ($objects === []) return null;
    $moon = $scene['moon'];
    $image = moonPhaseThumbnail($moon['illumination_percent'] ?? null, $moon['age_days'] ?? null, $latitude);
    $instant = astronomyTonightDateTime($scene['datetime'] ?? null, $timezone);
    if ($image === null || $instant === null || $instant < $now || !is_numeric($moon['altitude_degrees'] ?? null)) return null;
    $model = astronomyMoonSceneModel($moon, $objects, $instant, $latitude, $longitude, $timezone);
    $model['anchor_id'] = $anchorId;
    $model['observation_conditions'] = [
        'low_altitude' => count(array_filter($objects, static fn(array $object): bool => !empty($object['observation_conditions']['low_altitude']))) > 0,
        'twilight' => count(array_filter($objects, static fn(array $object): bool => !empty($object['observation_conditions']['twilight']))) > 0,
    ];
    $model['photography_url'] = $photographyLocation !== null ? photographyTonightSceneUrl($model, $photographyLocation) : null;
    return $model;
}

/** @return array{0:?DateTimeImmutable,1:?DateTimeImmutable} */
function homeTonightWindow(?array $data, string $timezone): array
{
    return [
        astronomyTonightDateTime($data['night']['start'] ?? null, $timezone),
        astronomyTonightDateTime($data['night']['end'] ?? null, $timezone),
    ];
}

function homeTonightEventEnabled(array $event): bool
{
    return astronomyEventVisibleOnSurface($event, ASTRONOMY_EVENT_SURFACE_TONIGHT)
        && astronomyEventRelevantTonight($event);
}

/** @return array{start:?DateTimeImmutable,end:?DateTimeImmutable} */
function homeTonightEclipseVisibleInterval(array $event, string $timezone): array
{
    $details = is_array($event['details'] ?? null) ? $event['details'] : [];
    $local = is_array($details['eclipse_local'] ?? null) ? $details['eclipse_local'] : [];
    return [
        'start' => astronomyTonightDateTime($local['first_visible_instant'] ?? null, $timezone),
        'end' => astronomyTonightDateTime($local['last_visible_instant'] ?? null, $timezone),
    ];
}

/** @return array<string,mixed>|null */
function homeTonightLunarEclipseCandidate(array $events, ?array $data, DateTimeImmutable $now, string $timezone): ?array
{
    [$nightStart, $nightEnd] = homeTonightWindow($data, $timezone);
    if ($nightStart === null || $nightEnd === null) return null;
    $candidates = [];
    foreach ($events as $event) {
        if (!is_array($event) || ($event['type'] ?? '') !== 'eclipse' || ($event['subtype'] ?? '') !== 'lunar_eclipse') continue;
        if (!homeTonightEventEnabled($event) || in_array(homeEclipseVisibilityClassification($event), ['', 'not_visible'], true)) continue;
        $interval = homeTonightEclipseVisibleInterval($event, $timezone);
        $maximum = astronomyTonightDateTime($event['datetime'] ?? null, $timezone);
        $start = $interval['start'] ?? $maximum;
        $end = $interval['end'] ?? $maximum;
        if ($start === null || $end === null || $end < $nightStart || $start > $nightEnd || $end <= $now) continue;
        $candidates[] = ['event' => $event, 'start' => $start, 'end' => $end, 'maximum' => $maximum];
    }
    usort($candidates, static fn(array $first, array $second): int => $first['start'] <=> $second['start']);
    return $candidates[0] ?? null;
}

/** @return array<string,mixed>|null */
function homeTonightFullMoonCandidate(array $events, ?array $data, string $timezone): ?array
{
    [$nightStart, $nightEnd] = homeTonightWindow($data, $timezone);
    if ($nightStart === null || $nightEnd === null) return null;
    $candidates = [];
    foreach ($events as $event) {
        if (!is_array($event) || ($event['type'] ?? '') !== 'moon_phase' || ($event['subtype'] ?? '') !== 'full_moon') continue;
        if (!homeTonightEventEnabled($event)) continue;
        $instant = astronomyTonightDateTime($event['datetime'] ?? null, $timezone);
        if ($instant === null) continue;
        $duringNight = $instant >= $nightStart && $instant <= $nightEnd;
        $duringDayBefore = $instant->format('Y-m-d') === $nightStart->format('Y-m-d') && $instant < $nightStart;
        if (!$duringNight && !$duringDayBefore) continue;
        $details = is_array($event['details'] ?? null) ? $event['details'] : [];
        $size = is_numeric($details['apparent_size_percent'] ?? null)
            ? (float) $details['apparent_size_percent']
            : null;
        $candidates[] = [
            'event' => $event,
            'instant' => $instant,
            'during_night' => $duringNight,
            'supermoon' => $size !== null && $size >= astronomySupermoonMinApparentSizePercent(),
            'size_percent' => $size,
        ];
    }
    usort($candidates, static fn(array $first, array $second): int => $first['instant'] <=> $second['instant']);
    return $candidates[0] ?? null;
}

/** @return array<string,float> */
function homeTonightStarMagnitudes(): array
{
    $magnitudes = [];
    foreach (\AstronomyEngine\TonightCatalog::stars() as $star) {
        if (is_string($star['id'] ?? null) && is_numeric($star['magnitude'] ?? null)) {
            $magnitudes[$star['id']] = (float) $star['magnitude'];
        }
    }
    return $magnitudes;
}

/** @return list<array<string,mixed>> */
function homeTonightEncounterCandidates(?array $data, array $events, DateTimeImmutable $now, string $timezone): array
{
    if ($data === null) return [];
    $formal = [];
    foreach ($events as $event) {
        if (is_array($event) && ($event['type'] ?? '') === 'conjunction' && homeTonightEventEnabled($event)) {
            $formal[(string) ($event['subtype'] ?? '')] = $event;
        }
    }
    $magnitudes = homeTonightStarMagnitudes();
    $candidates = [];
    foreach (is_array($data['moon_encounters'] ?? null) ? $data['moon_encounters'] : [] as $encounter) {
        if (!is_array($encounter) || !in_array($encounter['object_kind'] ?? '', ['planet', 'star'], true)) continue;
        $id = is_string($encounter['id'] ?? null) ? trim($encounter['id']) : '';
        $end = astronomyTonightDateTime($encounter['visibility_end'] ?? null, $timezone);
        if ($id === '' || $end === null || $end < $now) continue;
        $configurationEvent = ['type' => 'conjunction', 'subtype' => $id];
        if (!homeTonightEventEnabled($configurationEvent)) continue;
        $encounter['formal_event'] = $formal[$id] ?? null;
        $encounter['magnitude'] = $magnitudes[$id] ?? null;
        $candidates[] = $encounter;
    }
    usort($candidates, static function (array $first, array $second): int {
        $firstPlanet = ($first['object_kind'] ?? '') === 'planet';
        $secondPlanet = ($second['object_kind'] ?? '') === 'planet';
        if ($firstPlanet !== $secondPlanet) return $firstPlanet ? -1 : 1;
        if (!$firstPlanet) {
            $byMagnitude = ((float) ($first['magnitude'] ?? INF)) <=> ((float) ($second['magnitude'] ?? INF));
            if ($byMagnitude !== 0) return $byMagnitude;
        }
        return ((float) ($first['minimum_separation_degrees'] ?? INF)) <=> ((float) ($second['minimum_separation_degrees'] ?? INF));
    });
    return $candidates;
}

function homeTonightEncounterSentence(array $encounter, DateTimeImmutable $now, string $timezone): string
{
    $name = trim((string) ($encounter['name'] ?? ''));
    $best = astronomyTonightDateTime($encounter['observation_time'] ?? $encounter['minimum_separation_at'] ?? null, $timezone);
    $separation = number_format((float) ($encounter['observation_separation_degrees'] ?? $encounter['minimum_separation_degrees'] ?? 0.0), 1, ',', '');
    $formal = is_array($encounter['formal_event'] ?? null) ? $encounter['formal_event'] : null;
    $details = is_array($formal['details'] ?? null) ? $formal['details'] : [];
    $classification = (string) ($details['visibility_classification'] ?? '');
    $canonical = astronomyTonightDateTime($formal['datetime'] ?? null, $timezone);
    $visibleEnd = astronomyTonightDateTime($encounter['visibility_end'] ?? null, $timezone);
    if ($best !== null && $best < $now && $visibleEnd !== null && $visibleEnd > $now) {
        return 'La Luna y ' . $name . ' todavía pueden observarse próximas, a unos ' . $separation
            . '°, hasta las ' . $visibleEnd->format('H:i') . '.';
    }
    if ($classification === 'visible_nearby' && $canonical !== null && $best !== null) {
        return 'El máximo acercamiento de la Luna a ' . $name . ' será a las ' . $canonical->format('H:i')
            . ', cuando no será observable desde tu ubicación. La mejor oportunidad será a las '
            . $best->format('H:i') . ', todavía a unos ' . $separation . '°.';
    }
    return 'La Luna y ' . $name . ' podrán verse próximas alrededor de las '
        . ($best?->format('H:i') ?? '—') . ', con una separación de unos ' . $separation . '°.';
}

function homeTonightFullMoonObservationMoment(?array $data, DateTimeImmutable $now, string $timezone, float $latitude, float $longitude, float $elevationMeters = 0.0): ?DateTimeImmutable
{
    [$nightStart, $nightEnd] = homeTonightWindow($data, $timezone);
    if ($nightStart === null || $nightEnd === null) return null;
    $start = $now > $nightStart ? $now : $nightStart;
    if ($start >= $nightEnd) return null;
    $calculator = new \AstronomyEngine\MeeusLunarCalculator();
    $best = null;
    if(function_exists('aquellosCielosScientificPrefetch')){$tasks=[];for($at=$start;$at<=$nightEnd;$at=$at->modify('+15 minutes'))$tasks[]=['class'=>'MeeusLunarCalculator','method'=>'calculate','arguments'=>[$at,$latitude,$longitude,$elevationMeters]];aquellosCielosScientificPrefetch($tasks);}
    for ($instant = $start; $instant <= $nightEnd; $instant = $instant->modify('+15 minutes')) {
        $position = $calculator->calculate($instant, $latitude, $longitude, $elevationMeters);
        if ($position->altitudeDegrees < 0.0 || ($best !== null && $position->altitudeDegrees <= $best['position']->altitudeDegrees)) continue;
        $best = ['instant' => $instant, 'position' => $position];
    }
    return $best['instant'] ?? null;
}

/** @return list<array<string,mixed>> */
function homeTonightEncounterScenes(array $encounters, ?array $data, DateTimeImmutable $now, string $timezone, float $latitude, float $longitude, array $location): array
{
    $scenes = [];
    $starCount = 0;
    foreach (array_slice($encounters, 0, 3) as $encounter) {
        if (($encounter['object_kind'] ?? '') === 'star' && ++$starCount > 1) continue;
        $scene = homeTonightMoonSceneForAnchor($data, (string) ($encounter['id'] ?? ''), $now, $timezone, $latitude, $longitude, $location);
        if ($scene === null) continue;
        $sceneKey = $scene['datetime']->format(DateTimeInterface::ATOM);
        $existingKeys = array_map(static fn(array $item): string => $item['datetime']->format(DateTimeInterface::ATOM), $scenes);
        if (!in_array($sceneKey, $existingKeys, true)) $scenes[] = $scene;
    }
    return $scenes;
}

/** Shared angular framing; all positions belong to the supplied instant. */
function astronomyMoonSceneModel(array $moon, array $objects, DateTimeImmutable $instant, float $latitude, float $longitude, string $timezone): array
{
    $image = moonPhaseThumbnail($moon['illumination_percent'] ?? null, $moon['age_days'] ?? null, $latitude);
    $diameter = is_numeric($moon['angular_diameter_degrees'] ?? null) ? (float) $moon['angular_diameter_degrees'] : 0.5;
    $radius = max(0.2, $diameter / 2);
    $xs = [-$radius, $radius]; $ys = [-$radius, $radius];
    foreach ($objects as $object) { $xs[] = (float) $object['relative_x_degrees']; $ys[] = (float) $object['relative_y_degrees']; }
    $margin = max(0.7, $diameter * 1.5);
    $minX = min($xs) - $margin; $maxX = max($xs) + $margin;
    $minY = min($ys) - $margin; $maxY = max($ys) + $margin;
    $moonAltitude = (float) $moon['altitude_degrees'];
    $horizonVisible = $moonAltitude <= max(3.0, max(array_map('abs', $ys)) + 1.5);
    if ($horizonVisible) $maxY = max($maxY, $moonAltitude + 0.35);
    $width = max(3.0, $maxX - $minX); $height = max(2.4, $maxY - $minY); $aspect = 1.65;
    if ($width / $height < $aspect) { $extra = ($height * $aspect - $width) / 2; $minX -= $extra; $maxX += $extra; }
    else { $extra = ($width / $aspect - $height) / 2; $minY -= $extra; $maxY += $extra; }
    $rotation = moonApparentRotation($instant, $latitude, $longitude, $timezone);
    $model = ['datetime' => $instant, 'moon' => $moon, 'moon_image' => $image['url'], 'moon_rotation' => (float) ($rotation['css_degrees'] ?? 0),
        'objects' => $objects, 'bounds' => [$minX, $minY, $maxX - $minX, $maxY - $minY],
        'font_size' => max(0.09, ($maxX - $minX) * 0.026), 'horizon_visible' => $horizonVisible,
        'horizon_y' => $moonAltitude, 'moon_diameter' => $diameter];
    return $model;
}

/** Build a calendar scene without the tonight/future-only selection rules. */
function astronomyConjunctionSceneModel(array $event, array $location): ?array
{
    if (($event['type'] ?? '') !== 'conjunction') return null;
    $details = $event['details'] ?? [];
    $observable = in_array($details['visibility_classification'] ?? '', ['visible_nearby', 'visible_at_closest_approach'], true);
    $timezone = (string) $location['timezone'];
    $instant = astronomyEventDateTime($observable ? ($details['visual_geometry_time'] ?? $details['best_visible_time'] ?? $event['datetime'] ?? null) : ($event['datetime'] ?? null), $timezone);
    if ($instant === null) return null;
    $id = (string) ($details['planet'] ?? $event['subtype'] ?? '');
    $target = null;
    foreach (\AstronomyEngine\ConjunctionCatalog::targets() as $candidate) {
        if ($candidate->id === $id) { $target = $candidate; break; }
    }
    if ($target === null) return null;
    $latitude = (float) $location['latitude']; $longitude = (float) $location['longitude'];
    $geometry = [];
    if (($details['visual_geometry_time'] ?? '') === $instant->format(DateTimeInterface::ATOM)) {
        foreach (['moon_altitude_degrees', 'relative_x_degrees', 'relative_y_degrees', 'separation_degrees'] as $key) {
            if (is_numeric($details['visual_' . $key] ?? null)) $geometry[$key] = (float) $details['visual_' . $key];
        }
    }
    if (count($geometry) !== 4) {
        $geometry = (new \AstronomyEngine\LunarEventCalculator(new \AstronomyEngine\MeeusLunarCalculator()))->conjunctionVisualGeometry($instant, $id, $latitude, $longitude);
    }
    if ($geometry === null) return null;
    $position = (new \AstronomyEngine\MeeusLunarCalculator())->calculate($instant, $latitude, $longitude);
    $moon = ['altitude_degrees' => $geometry['moon_altitude_degrees'], 'illumination_percent' => $position->illuminationFraction * 100,
        'age_days' => $position->ageDays, 'angular_diameter_degrees' => $position->geocentricApparentDiameterArcminutes() / 60];
    $object = ['id' => $id, 'object_kind' => $target->kind, 'name' => \AstronomyEngine\ConjunctionCatalog::names()[$id],
        'relative_x_degrees' => $geometry['relative_x_degrees'], 'relative_y_degrees' => $geometry['relative_y_degrees']];
    $model = astronomyMoonSceneModel($moon, [$object], $instant, $latitude, $longitude, $timezone);
    // Canonical north texture: point its illuminated limb toward the local Sun.
    $image = moonPhaseThumbnail($moon['illumination_percent'], $moon['age_days'], 1.0);
    $rotation = moonApparentRotation($instant, $latitude, $longitude, $timezone);
    if ($image === null || $rotation === null) return null;
    $model['moon_image'] = $image['url'];
    $textureLimb = moonPhaseDirectionFromAge($moon['age_days']) === 'waxing' ? 90.0 : 270.0;
    $model['moon_rotation'] = $rotation['bright_limb_angle_degrees'] - $textureLimb;
    $model['separation_degrees'] = $geometry['separation_degrees'];
    $model['observable'] = $observable;
    return $model;
}

/** @return array<string,mixed> */
function homeTonightHighlightModel(
    ?array $data,
    array $events,
    array $eclipseEvents,
    DateTimeImmutable $now,
    string $timezone,
    float $latitude,
    float $longitude,
    array $location,
    array $satelliteEvents = []
): array {
    $events = array_values(array_filter($events, static fn($event): bool => is_array($event)));
    $allEclipses = array_merge($events, $eclipseEvents);
    $eclipse = homeTonightLunarEclipseCandidate($allEclipses, $data, $now, $timezone);
    $fullMoon = homeTonightFullMoonCandidate($events, $data, $timezone);
    $encounters = homeTonightEncounterCandidates($data, $events, $now, $timezone);
    $primarySatellite = null;
    foreach ($satelliteEvents as $satelliteEvent) {
        if (!$satelliteEvent instanceof \AstronomyEngine\Satellite\SatelliteTransitEvent
            || $satelliteEvent->targetBody !== 'moon'
            || $satelliteEvent->classification !== 'transit') continue;
        $end = $satelliteEvent->exit ?? $satelliteEvent->maximum;
        if ($end >= $now) { $primarySatellite = $satelliteEvent; break; }
    }

    $kind = 'usual';
    $primaryText = '';
    $eclipseEvent = null;
    $scenes = [];
    $toolUrls = [];
    $primaryEncounterId = null;
    if ($eclipse !== null) {
        $kind = 'lunar_eclipse';
        $eclipseEvent = $eclipse['event'];
        $presentation = astronomyEventPresentation($eclipseEvent, $timezone);
        $visibility = astronomyEclipseVisibilityKey('lunar_eclipse', homeEclipseVisibilityClassification($eclipseEvent));
        $title = trim((string) ($presentation['title'] ?? 'Eclipse de Luna'));
        $maximum = $eclipse['maximum'];
        $ongoing = $now >= $eclipse['start'] && $now < $eclipse['end'];
        $primaryText = $ongoing
            ? 'Hay ' . lcfirst($title) . ' en curso desde tu ubicación.'
            : 'Esta noche será visible ' . lcfirst($title) . ' desde tu ubicación.';
        if ($maximum instanceof DateTimeImmutable) $primaryText .= ' Máximo: ' . $maximum->format('H:i') . '.';
        if ($visibility !== null) $primaryText .= ' ' . $visibility . '.';
    } elseif ($fullMoon !== null) {
        $kind = $fullMoon['supermoon'] ? 'supermoon' : 'full_moon';
        $name = $fullMoon['supermoon'] ? 'Superluna' : 'Luna llena';
        $instant = $fullMoon['instant'];
        if ($fullMoon['during_night']) {
            $exact = $instant > $now ? 'será' : 'fue';
            $primaryText = $name . ': la fase exacta ' . $exact . ' a las ' . $instant->format('H:i')
                . '. Podrás observarla durante la noche mientras esté sobre el horizonte.';
        } else {
            $exact = $instant > $now ? 'será' : 'fue';
            $primaryText = $name . ': la fase exacta ' . $exact . ' durante el día, a las ' . $instant->format('H:i')
                . '. Esta noche será la oportunidad recomendada para observarla.';
        }
        if ($fullMoon['supermoon'] && is_numeric($fullMoon['size_percent'])) {
            $primaryText .= ' Su tamaño aparente en la fase exacta alcanza el '
                . number_format((float) $fullMoon['size_percent'], 1, ',', '.') . '% del promedio.';
        }
        $observationMoment = homeTonightFullMoonObservationMoment($data, $now, $timezone, $latitude, $longitude, (float) ($location['elevation_meters'] ?? 0.0));
        if ($observationMoment !== null) {
            $photographyUrl = photographyMoonObservationUrl($observationMoment, $location);
            $toolUrls = [
                'planner' => astronomyTonightPlannerUrl($photographyUrl),
                'photography' => $photographyUrl,
            ];
        }
        if ($encounters !== []) {
            $scenes = homeTonightEncounterScenes($encounters, $data, $now, $timezone, $latitude, $longitude, $location);
        }
    } elseif ($primarySatellite !== null) {
        $kind = 'satellite_transit';
        $satellite = $primarySatellite->satellite === 'iss' ? 'la ISS' : 'Tiangong';
        $entry = $primarySatellite->entry ?? $primarySatellite->maximum;
        $exit = $primarySatellite->exit ?? $primarySatellite->maximum;
        $maximumLabel = $primarySatellite->maximum->setTimezone(new DateTimeZone($timezone))->format('H:i');
        $primaryText = $now >= $entry && $now < $exit
            ? 'El tránsito de ' . $satellite . ' frente a la Luna está en curso. Máximo: ' . $maximumLabel . '.'
            : 'Esta noche ' . $satellite . ' transitará frente a la Luna a las ' . $maximumLabel . '.';
    } elseif ($encounters !== []) {
        $kind = ($encounters[0]['object_kind'] ?? '') === 'planet' ? 'moon_planet' : 'moon_star';
        $primaryEncounterId = (string) ($encounters[0]['id'] ?? '');
        $primaryText = homeTonightEncounterSentence($encounters[0], $now, $timezone);
        $scenes = homeTonightEncounterScenes($encounters, $data, $now, $timezone, $latitude, $longitude, $location);
    }

    $secondary = [];
    if ($kind !== 'lunar_eclipse') {
        $addedStars = 0;
        foreach ($encounters as $encounter) {
            if (($encounter['id'] ?? '') === $primaryEncounterId) continue;
            if (($encounter['object_kind'] ?? '') === 'star' && ++$addedStars > 1) continue;
            $secondary[] = 'También ' . lcfirst(homeTonightEncounterSentence($encounter, $now, $timezone));
            if (count($secondary) >= 2) break;
        }
    }
    $prepared = $data !== null ? astronomyTonightPreparedSections($data, $now, $timezone) : [];
    $excluded = [];
    foreach ($encounters as $encounter) $excluded[] = astronomyTonightComparisonKey((string) ($encounter['name'] ?? ''));
    $planetNames = [];
    foreach ($prepared['planets'] ?? [] as $planet) {
        $name = trim((string) ($planet['name'] ?? ''));
        if ($name !== '' && !in_array(astronomyTonightComparisonKey($name), $excluded, true)) $planetNames[] = $name;
        if (count($planetNames) >= (int) astronomyEditorialNumber('tonight.card.planets_max')) break;
    }
    if ($planetNames !== [] && $kind !== 'lunar_eclipse') {
        $secondary[] = 'También estarán visibles ' . astronomyTonightNaturalList($planetNames) . '.';
    }
    if ($primaryText === '') {
        $primaryText = $planetNames !== []
            ? 'Esta noche estarán visibles ' . astronomyTonightNaturalList($planetNames) . '.'
            : 'No se destacan planetas visibles a simple vista para esta noche.';
        $secondary = [];
    }
    $text = trim($primaryText . ' ' . implode(' ', $secondary));
    return [
        'kind' => $kind,
        'text' => $text,
        'eclipse_text' => $kind === 'lunar_eclipse' ? $primaryText : null,
        'scene' => $scenes[0] ?? null,
        'scenes' => $scenes,
        'eclipse' => $eclipseEvent,
        'primary_satellite' => $primarySatellite,
        'tool_urls' => $toolUrls,
    ];
}

function renderHomeTonightMoonScene(array $model, bool $includePhotographyLink = true): void
{
    [$x, $y, $width, $height] = $model['bounds']; $font = (float) $model['font_size']; $diameter = (float) $model['moon_diameter'];
    $format = static fn(float $value): string => number_format($value, 4, '.', '');
    static $renderCount = 0;
    $gradientPrefix = 'tonight-star-' . (++$renderCount);
    ?>
    <figure class="home-tonight-scene">
        <svg viewBox="<?= $format($x) ?> <?= $format($y) ?> <?= $format($width) ?> <?= $format($height) ?>" role="img" aria-labelledby="<?= $gradientPrefix ?>-title <?= $gradientPrefix ?>-desc">
            <title id="<?= $gradientPrefix ?>-title">Posición relativa de la Luna y los astros cercanos</title>
            <desc id="<?= $gradientPrefix ?>-desc">Esquema angular calculado para el <?= htmlspecialchars($model['datetime']->format('d/m'), ENT_QUOTES, 'UTF-8') ?> a las <?= htmlspecialchars($model['datetime']->format('H:i'), ENT_QUOTES, 'UTF-8') ?>. El diámetro lunar sirve como referencia de escala.</desc>
            <defs>
                <linearGradient id="<?= $gradientPrefix ?>-horizontal" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#eef6ff" stop-opacity="0"/><stop offset=".42" stop-color="#f7fbff" stop-opacity=".12"/><stop offset=".5" stop-color="#fff" stop-opacity=".95"/><stop offset=".58" stop-color="#f7fbff" stop-opacity=".12"/><stop offset="1" stop-color="#eef6ff" stop-opacity="0"/></linearGradient>
                <linearGradient id="<?= $gradientPrefix ?>-vertical" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#eef6ff" stop-opacity="0"/><stop offset=".42" stop-color="#f7fbff" stop-opacity=".12"/><stop offset=".5" stop-color="#fff" stop-opacity=".95"/><stop offset=".58" stop-color="#f7fbff" stop-opacity=".12"/><stop offset="1" stop-color="#eef6ff" stop-opacity="0"/></linearGradient>
            </defs>
            <?php if ($model['horizon_visible']): ?><g class="home-tonight-scene__horizon"><line x1="<?= $format($x) ?>" y1="<?= $format($model['horizon_y']) ?>" x2="<?= $format($x + $width) ?>" y2="<?= $format($model['horizon_y']) ?>"/><text x="<?= $format($x + .2) ?>" y="<?= $format($model['horizon_y'] - .12) ?>" style="font-size:<?= $format($font * .72) ?>px">horizonte</text></g><?php endif; ?>
            <image class="home-tonight-scene__moon" href="<?= htmlspecialchars($model['moon_image'], ENT_QUOTES, 'UTF-8') ?>" x="<?= $format(-$diameter / 2) ?>" y="<?= $format(-$diameter / 2) ?>" width="<?= $format($diameter) ?>" height="<?= $format($diameter) ?>" transform="rotate(<?= $format($model['moon_rotation']) ?> 0 0)"/>
            <text class="home-tonight-scene__moon-label" x="<?= $format($diameter * .7) ?>" y="<?= $format(-$diameter * .65) ?>" style="font-size:<?= $format($font) ?>px">Luna</text>
            <?php foreach ($model['objects'] as $object): $ox = (float) $object['relative_x_degrees']; $oy = (float) $object['relative_y_degrees']; $id = (string) $object['id']; $kind = (string) $object['object_kind']; $symbol = max(.07, min(.14, $width * .012)); $right = $ox >= 0; $magnitude = is_numeric($object['magnitude'] ?? null) ? (float) $object['magnitude'] : 1.0; $starStrength = max(0.0, min(1.0, (3.0 - $magnitude) / 4.5)); $starCore = $symbol * (.22 + .28 * $starStrength); $starHalo = $symbol * (.7 + 1.15 * $starStrength); $starRay = $symbol * (.7 + 2.15 * $starStrength); $starRayWidth = $symbol * (.035 + .055 * $starStrength); ?>
                <g class="home-tonight-scene__object home-tonight-scene__object--<?= htmlspecialchars($kind, ENT_QUOTES, 'UTF-8') ?> home-tonight-scene__object--<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>" transform="translate(<?= $format($ox) ?> <?= $format($oy) ?>)">
                    <?php if ($id === 'saturn'): ?><ellipse class="home-tonight-scene__saturn-ring" rx="<?= $format($symbol * 1.8) ?>" ry="<?= $format($symbol * .65) ?>"/><circle r="<?= $format($symbol * .72) ?>"/>
                    <?php elseif ($kind === 'open_cluster'): ?><g class="home-tonight-scene__cluster"><ellipse rx="<?= $format($symbol * 1.8) ?>" ry="<?= $format($symbol * 1.4) ?>"/><?php foreach ([[-.9,-.4],[.2,-.8],[.9,.1],[-.3,.7],[0,0]] as [$cx,$cy]): ?><circle cx="<?= $format($cx * $symbol) ?>" cy="<?= $format($cy * $symbol) ?>" r="<?= $format($symbol * .18) ?>"/><?php endforeach; ?></g>
                    <?php elseif ($kind === 'star'): ?><g class="home-tonight-scene__star" transform="rotate(11)"><circle class="home-tonight-scene__star-halo" r="<?= $format($starHalo) ?>" style="opacity:<?= $format(.08 + .24 * $starStrength) ?>"/><?php if ($starStrength > .12): ?><path class="home-tonight-scene__star-ray" d="M <?= $format(-$starRay) ?> 0 L 0 <?= $format(-$starRayWidth) ?> L <?= $format($starRay) ?> 0 L 0 <?= $format($starRayWidth) ?> Z" fill="url(#<?= $gradientPrefix ?>-horizontal)" style="opacity:<?= $format(.15 + .65 * $starStrength) ?>"/><path class="home-tonight-scene__star-ray" d="M 0 <?= $format(-$starRay) ?> L <?= $format($starRayWidth) ?> 0 L 0 <?= $format($starRay) ?> L <?= $format(-$starRayWidth) ?> 0 Z" fill="url(#<?= $gradientPrefix ?>-vertical)" style="opacity:<?= $format(.15 + .65 * $starStrength) ?>"/><?php endif; ?><circle class="home-tonight-scene__star-core" r="<?= $format($starCore) ?>"/></g>
                    <?php else: ?><circle r="<?= $format($symbol) ?>"/><?php endif; ?>
                    <text x="<?= $format($right ? $symbol * 2.2 : -$symbol * 2.2) ?>" y="<?= $format($oy <= 0 ? -$symbol * 1.35 : $font) ?>" text-anchor="<?= $right ? 'start' : 'end' ?>" style="font-size:<?= $format($font) ?>px"><?= htmlspecialchars((string) $object['name'], ENT_QUOTES, 'UTF-8') ?></text>
                </g>
            <?php endforeach; ?>
        </svg>
        <figcaption><?php if (!empty($model['observation_conditions']['low_altitude'])): ?><span><?= htmlspecialchars(astronomyEditorialText('tonight.moon_encounter.low_altitude'), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?><?php if (!empty($model['observation_conditions']['twilight'])): ?><span><?= htmlspecialchars(astronomyEditorialText('tonight.moon_encounter.twilight'), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?><?php if (isset($model['separation_degrees'])): ?><span>Separación local: <?= htmlspecialchars(astronomyEventNumber($model['separation_degrees'], 2)) ?>°</span><span><?= $model['observable'] ? 'Horario observable' : 'Máximo exacto · no observable desde esta ubicación' ?></span><?php endif; ?><span>Posiciones el <?= htmlspecialchars($model['datetime']->format('d/m'), ENT_QUOTES, 'UTF-8') ?> a las <?= htmlspecialchars($model['datetime']->format('H:i'), ENT_QUOTES, 'UTF-8') ?> · escala angular</span><?php if ($includePhotographyLink) { $photoUrl = is_string($model['photography_url'] ?? null) ? $model['photography_url'] : null; renderAstronomyPlannerLink(astronomyTonightPlannerUrl($photoUrl), 'home-tonight-scene__photography'); renderPhotographyEventLink($photoUrl, 'home-tonight-scene__photography'); } ?></figcaption>
    </figure>
    <?php
}

/** @param list<array<string,mixed>> $models */
function renderHomeTonightMoonScenes(array $models): void
{
    if ($models === []) return;
    static $groupNumber = 0;
    $groupId = 'home-tonight-scenes-' . (++$groupNumber);
    ?>
    <div class="home-tonight-scenes" data-home-tonight-scenes>
        <?php if (count($models) > 1): ?><div class="home-tonight-scenes__times" role="tablist" aria-label="Horarios de la escena">
            <?php foreach ($models as $index => $model): $panelId = $groupId . '-panel-' . $index; $tabId = $groupId . '-tab-' . $index; ?>
                <button id="<?= htmlspecialchars($tabId, ENT_QUOTES, 'UTF-8') ?>" type="button" role="tab" aria-controls="<?= htmlspecialchars($panelId, ENT_QUOTES, 'UTF-8') ?>" aria-selected="<?= $index === 0 ? 'true' : 'false' ?>" data-home-tonight-scene-tab="<?= $index ?>"><?= htmlspecialchars($model['datetime']->format('d/m H:i'), ENT_QUOTES, 'UTF-8') ?></button>
            <?php endforeach; ?>
        </div><?php endif; ?>
        <?php foreach ($models as $index => $model): ?><div id="<?= htmlspecialchars($groupId . '-panel-' . $index, ENT_QUOTES, 'UTF-8') ?>" role="tabpanel"<?= count($models) > 1 ? ' aria-labelledby="' . htmlspecialchars($groupId . '-tab-' . $index, ENT_QUOTES, 'UTF-8') . '"' : '' ?> data-home-tonight-scene-panel="<?= $index ?>"<?= $index === 0 ? '' : ' hidden' ?>><?php renderHomeTonightMoonScene($model); ?></div><?php endforeach; ?>
    </div>
    <?php
}

function homeTonightMergeEclipseText(string $eclipseText, ?string $usualText): string
{
    $usualText = trim((string) $usualText);
    if ($usualText === '') return $eclipseText;
    $tonightPrefix = trim(astronomyEditorialText('tonight.card.prefix.tonight'));
    $additionalPrefix = trim(astronomyEditorialText('tonight.card.prefix.also'));
    $andConnector = trim(astronomyEditorialText('tonight.card.connector.and'));
    if ($tonightPrefix !== '' && str_starts_with($usualText, $tonightPrefix . ' ')) {
        $usualText = substr($usualText, strlen($tonightPrefix) + 1);
    }
    if ($additionalPrefix !== '' && $andConnector !== '') {
        $usualText = str_replace('. ' . $additionalPrefix . ' ', ' ' . $andConnector . ' ', $usualText);
    }
    return trim($eclipseText . ' ' . $additionalPrefix . ' ' . $usualText);
}
