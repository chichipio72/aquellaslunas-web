<?php

declare(strict_types=1);

require_once __DIR__ . '/photography-scene.php';
require_once __DIR__ . '/photography-geometry.php';

/** Umbral fotográfico inicial para astros secundarios; centralizado para futura configuración administrativa. */
const PHOTOGRAPHY_SECONDARY_OBJECT_MAX_SOLAR_ALTITUDE_DEGREES = -6.0;
const PHOTOGRAPHY_CONJUNCTION_MAX_OBSERVATION_SEPARATION_DEGREES = 10.0;
const PHOTOGRAPHY_INITIAL_MOON_CLEARANCE_DEGREES = 4.0;
const PHOTOGRAPHY_OBSERVABLE_SEARCH_MINUTES = 1440;
const PHOTOGRAPHY_MOON_CLEAR_SEARCH_MINUTES = 1080;
const PHOTOGRAPHY_INITIAL_LOW_MOON_DEGREES = 10.0;
const PHOTOGRAPHY_INITIAL_NEAR_HORIZON_DEGREES = 20.0;

function photographyConjunctionGeometry(DateTimeImmutable $instant, array $location, string $objectId): ?array
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyConjunctionGeometry',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyConjunctionGeometry',$args))return$remote;}

    $targets = [];
    foreach (\AstronomyEngine\ConjunctionCatalog::targets() as $target) $targets[$target->id] = $target;
    if (!isset($targets[$objectId])) return null;
    $observer = new \AstronomyEngine\Facade\AstronomyObserver(
        (float) $location['latitude'], (float) $location['longitude'], (string) $location['timezone'],
        (float) ($location['elevation_meters'] ?? 0.0)
    );
    $moon = (new \AstronomyEngine\MeeusLunarCalculator())->calculate(
        $instant, $observer->latitudeDegrees, $observer->longitudeDegrees, $observer->elevationMeters
    );
    $sun = (new \AstronomyEngine\MeeusSolarPositionCalculator())->calculate(
        $instant, $observer->latitudeDegrees, $observer->longitudeDegrees, $observer->elevationMeters
    );
    $target = $targets[$objectId];
    $calculator = new \AstronomyEngine\ApproximatePlanetCalculator();
    $equatorial = $target->kind === 'planet' ? $calculator->target($objectId, $instant) : $calculator->fixed($target, $instant);
    $horizontal = photographyEquatorialToHorizontal($equatorial->rightAscensionDegrees, $equatorial->declinationDegrees, $instant, $observer);
    $relative = photographyRelativeCoordinates($moon->altitudeDegrees, $moon->azimuthDegrees, $horizontal['altitude_degrees'], $horizontal['azimuth_degrees']);
    return [
        'instant' => $instant,
        'moon_visible' => photographyMoonHorizonVisibility($moon->altitudeDegrees, $moon->topocentricDistanceKilometers)['state'] !== 'below_horizon',
        'moon_altitude_degrees' => $moon->altitudeDegrees,
        'target_altitude_degrees' => (float) $horizontal['altitude_degrees'],
        'sun_altitude_degrees' => $sun->altitudeDegrees,
        'separation_degrees' => (float) $relative['separation_degrees'],
    ];
}

/** Same observability policy for incoming links and the initial resolver. */
function photographyInitialGeometryIsObservable(array $geometry, bool $relocated = false): bool
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyInitialGeometryIsObservable',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyInitialGeometryIsObservable',$args))return$remote;}

    return ($geometry['moon_visible'] ?? false)
        && (float) $geometry['target_altitude_degrees'] > 0.0
        && (float) $geometry['sun_altitude_degrees'] <= PHOTOGRAPHY_SECONDARY_OBJECT_MAX_SOLAR_ALTITUDE_DEGREES
        && (float) $geometry['separation_degrees'] <= PHOTOGRAPHY_CONJUNCTION_MAX_OBSERVATION_SEPARATION_DEGREES
        && (!$relocated || min((float) $geometry['moon_altitude_degrees'], (float) $geometry['target_altitude_degrees']) >= PHOTOGRAPHY_INITIAL_MOON_CLEARANCE_DEGREES);
}

/** Exact input first, then nearest simultaneous observable scene, at minute resolution. */
function photographyObservableObjectsMoment(DateTimeImmutable $reference, array $location, array $objectIds): ?array
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyObservableObjectsMoment',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyObservableObjectsMoment',$args))return$remote;}

    static $cache = [];
    $key = serialize([$reference->format(DATE_ATOM), $location, $objectIds]);
    if (array_key_exists($key, $cache)) return $cache[$key];
    if ($objectIds === [] || array_diff($objectIds, photographySelectableObjectIds()) !== []) return null;
    for ($minute = 0; $minute <= PHOTOGRAPHY_OBSERVABLE_SEARCH_MINUTES; $minute++) {
        foreach ($minute === 0 ? [0] : [-1, 1] as $direction) {
            $moment = $reference->setTimestamp($reference->getTimestamp() + $direction * $minute * 60);
            if ($moment->format('Y-m-d') < '1900-01-01' || $moment->format('Y-m-d') > '2050-12-31') continue;
            $valid = true; $geometry = null;
            foreach ($objectIds as $id) {
                $g = photographyConjunctionGeometry($moment, $location, $id);
                if ($g === null || !photographyInitialGeometryIsObservable($g, $minute !== 0)) { $valid = false; break; }
                $geometry ??= $g;
            }
            if ($valid) return $cache[$key] = ['moment' => $moment, 'geometry' => $geometry,
                'source' => $minute === 0 ? 'astronomical_maximum' : 'nearest_simultaneous_visibility'];
        }
    }
    return $cache[$key] = null;
}

function photographyConjunctionObservableMoment(DateTimeImmutable $maximum, array $location, string $objectId): ?array
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyConjunctionObservableMoment',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyConjunctionObservableMoment',$args))return$remote;}

    return photographyObservableObjectsMoment($maximum->setTimezone(new DateTimeZone($location['timezone'])), $location, [$objectId]);
}

/** One altitude search for incoming crossings and menu initialization. */
function photographyMoonClearMoment(DateTimeImmutable $reference, array $location, array $directions): ?array
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyMoonClearMoment',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyMoonClearMoment',$args))return$remote;}

    $calculator = new \AstronomyEngine\MeeusLunarCalculator();
    $best = null;
    for ($minute = 1; $minute <= PHOTOGRAPHY_MOON_CLEAR_SEARCH_MINUTES; $minute++) {
        foreach ($directions as $direction) {
            $moment = $reference->setTimestamp($reference->getTimestamp() + $direction * $minute * 60);
            if ($moment->format('Y-m-d') < '1900-01-01' || $moment->format('Y-m-d') > '2050-12-31') continue;
            $position = $calculator->calculate($moment, (float) $location['latitude'], (float) $location['longitude'], (float) ($location['elevation_meters'] ?? 0));
            if ($position->altitudeDegrees >= PHOTOGRAPHY_INITIAL_MOON_CLEARANCE_DEGREES) return ['moment' => $moment, 'reached' => true];
            if ($best === null || $position->altitudeDegrees > $best['altitude']) {
                $best = ['moment' => $moment, 'reached' => false, 'altitude' => $position->altitudeDegrees];
            }
        }
    }
    return $best !== null && $best['altitude'] > 0 ? $best : null;
}

function photographyMoonHorizonMoment(DateTimeImmutable $event, array $location, string $kind): ?DateTimeImmutable
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyMoonHorizonMoment',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyMoonHorizonMoment',$args))return$remote;}

    $calculator = new \AstronomyEngine\MeeusLunarCalculator();
    $position = static fn(DateTimeImmutable $t) => $calculator->calculate($t, (float) $location['latitude'], (float) $location['longitude'], (float) ($location['elevation_meters'] ?? 0));
    $initial = $position($event);
    if (abs($initial->altitudeDegrees - \AstronomyEngine\LunarDayCalculator::horizonCenterAltitudeDegrees($initial->topocentricDistanceKilometers)) > .15) return null;
    $direction = $kind === 'moonrise' ? 1 : -1;
    if ($position($event->setTimestamp($event->getTimestamp() + $direction * 60))->altitudeDegrees <= $initial->altitudeDegrees) return null;
    return photographyMoonClearMoment($event, $location, [$direction])['moment'] ?? null;
}

function photographyNextMoonrise(DateTimeImmutable $after, array $location): ?DateTimeImmutable
{
    if(function_exists('aquellosCielosScientific')){$args=func_get_args();$remote=aquellosCielosScientific('PhotographyPlanner','photographyNextMoonrise',$args);if($remote!==null||aquellosCielosScientificResultAvailable('PhotographyPlanner','photographyNextMoonrise',$args))return$remote;}

    $calculator = new \AstronomyEngine\LunarDayCalculator(new \AstronomyEngine\MeeusLunarCalculator());
    $day = $after->setTimezone(new DateTimeZone($location['timezone']))->setTime(0, 0);
    for ($offset = 0; $offset < 28; $offset++) {
        $date = $day->modify('+' . $offset . ' days');
        if ($date->format('Y-m-d') > '2050-12-31') break;
        $rise = $calculator->calculate($date, (float) $location['latitude'], (float) $location['longitude'], (float) ($location['elevation_meters'] ?? 0))->moonrise;
        if ($rise instanceof DateTimeImmutable && $rise > $after) return $rise;
    }
    return null;
}

function photographyNeedsInitialScene(array $query): bool
{
    return ($query['initial_scene_resolved'] ?? '') !== '1'
        && !(isset($query['focal'], $query['orientation']));
}

/** The single initial scene policy. Pure geometry providers can be injected for focused tests. */
function photographyResolveInitialScene(DateTimeImmutable $base, array $location, array $input, array $camera,
    ?callable $sceneProvider = null, ?callable $nextRiseProvider = null, ?callable $clearProvider = null,
    ?callable $objectsMomentProvider = null): array
{
    $sceneProvider ??= 'photographyAstronomicalScene';
    $nextRiseProvider ??= 'photographyNextMoonrise';
    $clearProvider ??= 'photographyMoonClearMoment';
    $objectsMomentProvider ??= 'photographyObservableObjectsMoment';
    $external = isset($input['scene']) || isset($input['event_type']) || isset($input['date']) || isset($input['time']);
    $objects = array_values(array_intersect(photographySelectableObjectIds(), $input['object_ids'] ?? []));
    $offset = (int) ($input['time_offset'] ?? 0);
    $instant = $base->setTimestamp($base->getTimestamp() + $offset * 60);
    $receivedInstant = $instant;
    $state = $sceneProvider($instant, $location, $objects);
    $warnings = []; $forcedHorizon = false;
    if (!$state['moon']['above_horizon'] && (!$external || abs((float) $state['moon']['altitude_degrees']) <= PHOTOGRAPHY_INITIAL_NEAR_HORIZON_DEGREES)
        && ($input['event_type'] ?? '') !== 'eclipse') {
        if (!$external) {
            $rise = $nextRiseProvider($instant, $location);
            if ($rise !== null) { $base = $rise; $instant = $rise; $offset = 0; }
        }
        $directions = !$external || ($input['event_type'] ?? '') === 'moonrise' ? [1]
            : (($input['event_type'] ?? '') === 'moonset' ? [-1] : [1, -1]);
        $clear = $clearProvider($instant, $location, $directions);
        if ($clear !== null && $clear['reached']) {
            $instant = $clear['moment']; $forcedHorizon = true;
        } else {
            if ($clear !== null) $instant = $clear['moment'];
            $warnings[] = 'No se encontró una oportunidad con la Luna a 4° de altura en el intervalo de búsqueda.';
        }
        $state = $sceneProvider($instant, $location, $objects);
    }
    if ($external && $objects !== [] && ($input['event_type'] ?? '') !== 'eclipse') {
        $opportunity = $objectsMomentProvider($receivedInstant, $location, $objects);
        if ($opportunity !== null) {
            $instant = $opportunity['moment'];
            $state = $sceneProvider($instant, $location, $objects);
        } else {
            $objects = [];
            $warnings[] = 'No hay una oportunidad conjunta con cielo suficientemente oscuro dentro de las 24 horas próximas a la hora recibida; se muestra sólo la Luna.';
        }
    }
    if (($input['event_type'] ?? '') === 'eclipse' && $objects !== []) {
        $eligible = [];
        foreach ($state['objects'] as $object) {
            if ($object['above_horizon'] && (float) $state['sun']['altitude_degrees'] <= PHOTOGRAPHY_SECONDARY_OBJECT_MAX_SOLAR_ALTITUDE_DEGREES) $eligible[] = $object['id'];
        }
        $objects = array_values(array_intersect($objects, $eligible));
    }
    // Additive: low Moon adds horizon, nearby objects add bodies; neither rule replaces the other.
    $horizon = $forcedHorizon || !empty($input['horizon'])
        || ($state['moon']['above_horizon'] && (float) $state['moon']['altitude_degrees'] < PHOTOGRAPHY_INITIAL_LOW_MOON_DEGREES);
    if (!$external && $state['moon']['above_horizon'] && (float) $state['sun']['altitude_degrees'] <= PHOTOGRAPHY_SECONDARY_OBJECT_MAX_SOLAR_ALTITUDE_DEGREES) {
        foreach ($state['objects'] as $object) {
            if (in_array($object['kind'], ['planet', 'star'], true) && $object['above_horizon']
                && (float) $object['separation_from_moon_degrees'] < PHOTOGRAPHY_CONJUNCTION_MAX_OBSERVATION_SEPARATION_DEGREES) $objects[] = $object['id'];
        }
    }
    $objects = array_values(array_unique($objects));
    foreach ($state['objects'] as &$object) $object['selected'] = in_array($object['id'], $objects, true);
    unset($object);
    if (!$state['moon']['above_horizon']) $warnings[] = 'La Luna no está visible en el instante de esta escena; no se desplazó a una oportunidad ajena al contexto recibido.';
    $orientation = $camera['explicit_orientation'] ?? photographyCompositionOrientation($state, $objects, $horizon, $camera['preferred_orientation'] ?? 'horizontal');
    $aim = $horizon || $objects !== [] ? 'automatic' : 'moon';
    $framing = photographyFraming($state, $objects, $horizon, $camera['sensor_width'], $camera['sensor_height'], 600, $orientation, $aim, 0, 0, (float) ($camera['roll'] ?? 0));
    $focal = $horizon || $objects !== [] ? max(1.0, min(3000.0, floor($framing['suggested_focal_mm'] * 10) / 10)) : 600.0;
    $offset = (int) round(($instant->getTimestamp() - $base->getTimestamp()) / 60);
    return ['base' => $base, 'instant' => $instant, 'time_offset' => $offset, 'objects' => $objects,
        'horizon' => $horizon, 'orientation' => $orientation, 'aim' => $aim, 'focal' => $focal,
        'warnings' => $warnings, 'state' => $state];
}

