<?php

declare(strict_types=1);

require_once __DIR__ . '/lunar-embeds.php';
require_once __DIR__ . '/moon-images.php';

use AstronomyEngine\ApproximatePlanetCalculator;
use AstronomyEngine\ConjunctionCatalog;
use AstronomyEngine\EquatorialCoordinates;
use AstronomyEngine\LunarEventCalculator;
use AstronomyEngine\MeeusLunarCalculator;
use AstronomyEngine\MeeusSolarPositionCalculator;
use AstronomyEngine\SolarDayCalculator;
use AstronomyEngine\TonightCalculator;

/** URL coordinates describe this instance only; they never replace the active location. */
function moonDailyMotionLocation(array $query, array $active): array
{
    $lat = astronomyLocationCoordinate($query['lat'] ?? null, -90, 90);
    $lon = astronomyLocationCoordinate($query['lon'] ?? null, -180, 180);
    if ($lat === null || $lon === null) return $active;
    $elevation = astronomyLocationCoordinate($query['elevation'] ?? 0, -500, 10000) ?? 0.0;
    return [
        'latitude' => $lat, 'longitude' => $lon, 'elevation_meters' => $elevation,
        'timezone' => astronomyResolveTimezone($lat, $lon),
        'name' => astronomyLocationCoordinateLabel($lat, $lon),
    ];
}

/** Equidistant all-sky projection: north up, east left, zenith at the centre. */
function moonDailyMotionProject(float $altitude, float $azimuth): array
{
    $radius = 420 * (90 - $altitude) / 90;
    return ['x' => 500 - $radius * sin(deg2rad($azimuth)), 'y' => 500 - $radius * cos(deg2rad($azimuth))];
}

/** @return array<string,mixed> */
function moonDailyMotionOptions(array $query, array $location, DateTimeImmutable $now): array
{
    $zone = new DateTimeZone($location['timezone']);
    $date = $now->setTimezone($zone)->format('Y-m-d');
    $candidate = is_string($query['date'] ?? null) ? $query['date'] : '';
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $candidate, $zone);
    if ($parsed !== false && $parsed->format('Y-m-d') === $candidate && $candidate >= '1900-01-01' && $candidate <= '2050-12-31') $date = $candidate;
    $reference = new DateTimeImmutable($date . ' 12:00', $zone);
    $sun = new MeeusSolarPositionCalculator();
    $hours = [];
    // A single local observing night, including civil, nautical and astronomical twilight.
    // Sampling selectable clock times also handles polar days/nights without invented rise/set times.
    if(function_exists('aquellosCielosScientificPrefetch')){$tasks=[];for($m=720;$m<2160;$m+=15){$clock=sprintf('%02d:%02d',intdiv($m%1440,60),$m%60);$d=$m>=1440?$reference->modify('+1 day')->format('Y-m-d'):$date;$at=new DateTimeImmutable($d.' '.$clock,$zone);if($at->format('Y-m-d H:i')!==$d.' '.$clock)continue;$tasks[]=['class'=>'MeeusSolarPositionCalculator','method'=>'calculate','arguments'=>[$at,$location['latitude'],$location['longitude'],$location['elevation_meters']??0]];}aquellosCielosScientificPrefetch($tasks);}
    for ($minute = 720; $minute < 2160; $minute += 15) {
        $clock = sprintf('%02d:%02d', intdiv($minute % 1440, 60), $minute % 60);
        $nightDate = $minute >= 1440 ? $reference->modify('+1 day')->format('Y-m-d') : $date;
        $instant = new DateTimeImmutable($nightDate . ' ' . $clock, $zone);
        if ($instant->format('Y-m-d H:i') !== $nightDate . ' ' . $clock) continue;
        $position = $sun->calculate($instant, $location['latitude'], $location['longitude'], $location['elevation_meters'] ?? 0);
        if ($position->altitudeDegrees <= SolarDayCalculator::SUN_HORIZON_DEGREES) {
            $hours[] = ['time' => $clock, 'minute' => $minute, 'label' => $clock . ($minute >= 1440 ? ' · día siguiente' : '')];
        }
    }
    $requested = is_string($query['time'] ?? null) ? $query['time'] : '21:00';
    if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $requested) !== 1) $requested = '21:00';
    [$hour, $minute] = array_map('intval', explode(':', $requested));
    $requestedMinute = $hour * 60 + $minute + ($hour < 12 ? 1440 : 0);
    $selected = null;
    foreach ($hours as $slot) {
        if ($selected === null || abs($slot['minute'] - $requestedMinute) < abs($selected['minute'] - $requestedMinute)) $selected = $slot;
    }
    return [
        'reference' => $reference, 'date' => $date, 'time' => $selected['time'] ?? '21:00',
        'minute' => $selected['minute'] ?? 1260, 'hours' => $hours,
        'adjusted' => $selected !== null && $selected['time'] !== $requested,
        'selected' => is_string($query['selected'] ?? null) ? $query['selected']
            : (($selected['minute'] ?? 1260) >= 1440 ? $reference->modify('+1 day')->format('Y-m-d') : $date),
    ];
}

/** Geometry and ephemerides stay on the server; the client only presents this bounded dataset. */
function moonDailyMotionPayload(array $options, array $location): array
{
    $zone = new DateTimeZone($location['timezone']);
    $cycle = lunarLibrationCycleBounds($options['reference']);
    $moon = new MeeusLunarCalculator();
    $sun = new MeeusSolarPositionCalculator();
    $events = new LunarEventCalculator($moon);
    $planets = new ApproximatePlanetCalculator();
    $lat = (float) $location['latitude'];
    $lon = (float) $location['longitude'];
    $elevation = (float) ($location['elevation_meters'] ?? 0);
    $rows = [];
    $skipped = [];
    if ($options['hours'] !== []) {
        $day = $cycle['start']->setTimezone($zone)->setTime(12, 0)->modify('-1 day');
        $last = $cycle['end']->setTimezone($zone)->setTime(12, 0);
        if(function_exists('aquellosCielosScientificPrefetch')){$tasks=[];$obs=new \AstronomyEngine\Facade\AstronomyObserver($lat,$lon,$zone->getName(),$elevation);for($d=$day;$d<=$last;$d=$d->modify('+1 day')){$actual=$options['minute']>=1440?$d->modify('+1 day'):$d;$wall=$actual->format('Y-m-d').' '.$options['time'];$at=new DateTimeImmutable($wall,$zone);if($at->format('Y-m-d H:i')!==$wall||$at<$cycle['start']||$at>=$cycle['end'])continue;$args=[$at,$lat,$lon,$elevation];foreach(['MeeusLunarCalculator','MeeusSolarPositionCalculator']as$class)$tasks[]=['class'=>$class,'method'=>'calculate','arguments'=>$args];$tasks[]=['class'=>'MoonBrightLimbCalculator','method'=>'calculate','arguments'=>[$at,$obs]];// Rows serialize ATOM timestamps and are read back with a fixed-offset timezone.
            // Use that same representation in the memo key, rather than the IANA zone.
            $encounterInstant = new DateTimeImmutable($at->format(DateTimeInterface::ATOM));
            foreach(ConjunctionCatalog::targets()as$t)$tasks[]=['class'=>'LunarEventCalculator','method'=>'conjunctionVisualGeometry','arguments'=>[$encounterInstant,$t->id,$lat,$lon,$elevation]];}aquellosCielosScientificPrefetch($tasks);}
        for (; $day <= $last; $day = $day->modify('+1 day')) {
            $actualDay = $options['minute'] >= 1440 ? $day->modify('+1 day') : $day;
            $wallTime = $actualDay->format('Y-m-d') . ' ' . $options['time'];
            $instant = new DateTimeImmutable($wallTime, $zone);
            if ($instant->format('Y-m-d H:i') !== $wallTime) { $skipped[] = $actualDay->format('Y-m-d'); continue; }
            if ($instant < $cycle['start'] || $instant >= $cycle['end']) continue;
            $p = $moon->calculate($instant, $lat, $lon, $elevation);
            $solar = $sun->calculate($instant, $lat, $lon, $elevation);
            // One known texture frame for every observer; apparent orientation comes from the Sun.
            $image = moonPhaseThumbnail($p->illuminationFraction * 100, $p->ageDays, 0.0);
            $rotation = moonApparentRotation($instant, $lat, $lon, $zone->getName(), $elevation);
            $rows[] = [
                'date' => $instant->format('Y-m-d'), 'datetime' => $instant->format(DateTimeInterface::ATOM),
                'label' => $instant->format('d/m'), 'full_label' => $instant->format('d/m/Y · H:i'),
                'phase' => ucfirst($p->phaseName), 'illumination' => round($p->illuminationFraction * 100, 1),
                'altitude' => $p->altitudeDegrees, 'azimuth' => $p->azimuthDegrees,
                'above_horizon' => $p->altitudeDegrees >= 0,
                'sun_altitude' => $solar->altitudeDegrees, 'sun_azimuth' => $solar->azimuthDegrees,
                'image' => $image === null ? null : '../' . $image['url'],
                'bright_limb_angle_degrees' => $rotation['bright_limb_angle_degrees'] ?? null,
                // Canonical north thumbnails: waxing lights the right side, waning the left.
                'texture_bright_limb_angle_degrees' => ($image['direction'] ?? '') === 'waning' ? 270.0 : 90.0,
                'local_rotation' => (float) ($rotation['css_degrees'] ?? 0),
                'rotation' => (float) ($rotation['css_degrees'] ?? 0) + 180 - $p->azimuthDegrees,
                'point' => moonDailyMotionProject($p->altitudeDegrees, $p->azimuthDegrees), 'encounters' => [],
            ];
        }
    }
    $middle = $rows === [] ? $options['reference'] : new DateTimeImmutable($rows[intdiv(count($rows), 2)]['datetime']);
    $names = ConjunctionCatalog::names();
    $targets = [];
    $representatives = [];
    $coordinateTasks = [];
    foreach (ConjunctionCatalog::targets() as $target) {
        $closest = null;
        foreach ($rows as $index => &$row) {
            $instant = new DateTimeImmutable($row['datetime']);
            $g = $events->conjunctionVisualGeometry($instant, $target->id, $lat, $lon, $elevation);
            if ($g === null) continue;
            if ($closest === null || $g['separation_degrees'] < $closest['separation']) {
                $closest = ['index' => $index, 'separation' => $g['separation_degrees'], 'geometry' => $g];
            }
            if ($g['separation_degrees'] <= TonightCalculator::MOON_ENCOUNTER_MAX_SEPARATION_DEGREES) {
                $row['encounters'][] = [
                    'id' => $target->id, 'name' => $names[$target->id],
                    'separation' => round($g['separation_degrees'], 1),
                    'above_horizon' => $g['target_altitude_degrees'] >= 0,
                ];
            }
        }
        unset($row);
        $representative = $target->kind === 'planet' && $closest !== null
            ? new DateTimeImmutable($rows[$closest['index']]['datetime']) : $middle;
        $representatives[] = ['target' => $target, 'instant' => $representative, 'closest' => $closest];
        $coordinateTasks[] = [
            'class' => 'ApproximatePlanetCalculator',
            'method' => $target->kind === 'planet' ? 'target' : 'fixed',
            'arguments' => [$target->kind === 'planet' ? $target->id : $target, $representative],
        ];
    }
    // These dates depend on the closest approaches above. Batch each dependent stage
    // so hosting does not pay a separate network round trip for every reference.
    if (function_exists('aquellosCielosScientificPrefetch')) aquellosCielosScientificPrefetch($coordinateTasks);
    $horizontalTasks = [];
    foreach ($representatives as &$reference) {
        $target = $reference['target'];
        $representative = $reference['instant'];
        $reference['coordinates'] = $target->kind === 'planet'
            ? $planets->target($target->id, $representative) : $planets->fixed($target, $representative);
        $horizontalTasks[] = [
            'class' => 'LunarEventCalculator', 'method' => 'horizontal',
            'arguments' => [$reference['coordinates'], $representative, $lat, $lon],
        ];
    }
    unset($reference);
    if (function_exists('aquellosCielosScientificPrefetch')) aquellosCielosScientificPrefetch($horizontalTasks);
    foreach ($representatives as $reference) {
        $target = $reference['target'];
        $representative = $reference['instant'];
        $closest = $reference['closest'];
        $horizontal = $events->horizontal($reference['coordinates'], $representative, $lat, $lon);
        $targets[] = [
            'id' => $target->id, 'name' => $names[$target->id], 'kind' => $target->kind,
            'datetime' => $representative->format(DateTimeInterface::ATOM),
            'date_label' => $representative->format('d/m/Y'),
            'altitude' => $horizontal['altitude_degrees'], 'azimuth' => $horizontal['azimuth_degrees'],
            'above_horizon' => $horizontal['altitude_degrees'] >= 0,
            'point' => moonDailyMotionProject($horizontal['altitude_degrees'], $horizontal['azimuth_degrees']),
            'closest_date' => $closest === null ? null : $rows[$closest['index']]['date'],
        ];
    }
    // Mean ecliptic of date, sampled as a great circle, then projected by the engine's existing transform.
    $centuries = (2440587.5 + (float) $middle->format('U.u') / 86400 - 2451545) / 36525;
    $epsilon = deg2rad(23 + (26 + (21.448 - $centuries * (46.815 + $centuries * (0.00059 - 0.001813 * $centuries))) / 60) / 60);
    $ecliptic = [];
    if(function_exists('aquellosCielosScientificPrefetch')){$tasks=[];for($l=0;$l<=360;$l+=2){$lambda=deg2rad($l);$eq=new EquatorialCoordinates(rad2deg(atan2(sin($lambda)*cos($epsilon),cos($lambda))),rad2deg(asin(sin($lambda)*sin($epsilon))));$tasks[]=['class'=>'LunarEventCalculator','method'=>'horizontal','arguments'=>[$eq,$middle,$lat,$lon]];}aquellosCielosScientificPrefetch($tasks);}
    for ($longitude = 0; $longitude <= 360; $longitude += 2) {
        $lambda = deg2rad($longitude);
        $eq = new EquatorialCoordinates(rad2deg(atan2(sin($lambda) * cos($epsilon), cos($lambda))), rad2deg(asin(sin($lambda) * sin($epsilon))));
        $horizontal = $events->horizontal($eq, $middle, $lat, $lon);
        $ecliptic[] = $horizontal['altitude_degrees'] < 0 ? null
            : [...moonDailyMotionProject($horizontal['altitude_degrees'], $horizontal['azimuth_degrees']), ...$horizontal];
    }
    return [
        'cycle' => ['start' => $cycle['start']->setTimezone($zone)->format(DateTimeInterface::ATOM), 'end' => $cycle['end']->setTimezone($zone)->format(DateTimeInterface::ATOM)],
        'reference_datetime' => $middle->format(DateTimeInterface::ATOM), 'reference_label' => $middle->format('d/m/Y · H:i'),
        'rows' => $rows, 'targets' => $targets, 'ecliptic' => $ecliptic, 'skipped_dates' => $skipped,
    ];
}
