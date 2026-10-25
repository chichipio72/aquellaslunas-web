<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/moon-daily-motion.php';

use AstronomyEngine\ConjunctionCatalog;
use AstronomyEngine\LunarEventCalculator;
use AstronomyEngine\MeeusLunarCalculator;
use AstronomyEngine\MeeusSolarPositionCalculator;
use AstronomyEngine\SolarDayCalculator;

function motionAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
$location = ['latitude' => -34.6037, 'longitude' => -58.3816, 'elevation_meters' => 20.0, 'timezone' => 'America/Argentina/Buenos_Aires', 'name' => 'Buenos Aires'];
$now = new DateTimeImmutable('2026-10-17T15:00:00-03:00');
$options = moonDailyMotionOptions([], $location, $now);
motionAssert($options['time'] === '21:00' && $options['date'] === '2026-10-17', 'Defaults must use the site clock and local 21:00.');
$invalid = moonDailyMotionOptions(['date' => '2026-02-30', 'time' => '<script>'], $location, $now);
motionAssert($invalid['date'] === $options['date'] && $invalid['time'] === '21:00', 'Invalid URL values must fall back safely.');
motionAssert(moonDailyMotionLocation(['lat' => 'x', 'lon' => '-58'], $location) === $location, 'Invalid URL coordinates must preserve the active location.');
$shared = moonDailyMotionLocation(['lat' => '40.7128', 'lon' => '-74.006', 'elevation' => 10, 'timezone' => 'Asia/Tokyo'], $location);
motionAssert($shared['timezone'] === 'America/New_York' && $shared['elevation_meters'] === 10.0, 'URL timezone must be resolved from coordinates, never trusted.');
$payload = moonDailyMotionPayload($options, $location);
$rows = $payload['rows'];
motionAssert(count($rows) >= 29 && count($rows) <= 30, 'One lunation must contain 29–30 daily samples.');
$start = new DateTimeImmutable($payload['cycle']['start']); $end = new DateTimeImmutable($payload['cycle']['end']);
$moon = new MeeusLunarCalculator(); $sun = new MeeusSolarPositionCalculator(); $events = new LunarEventCalculator($moon);
$above = 0; $below = 0;
foreach ($rows as $i => $row) {
    $instant = new DateTimeImmutable($row['datetime']);
    motionAssert($instant >= $start && $instant < $end && $instant->format('H:i') === '21:00', 'All samples must remain in this lunation at the same local clock time.');
    if ($i > 0) motionAssert($row['date'] > $rows[$i - 1]['date'], 'Samples must be strictly chronological.');
    $p = $moon->calculate($instant, $location['latitude'], $location['longitude'], 20);
    motionAssert(abs($row['altitude'] - $p->altitudeDegrees) < 1e-10 && abs($row['illumination'] - $p->illuminationFraction * 100) <= .051, 'Lunar positions and phases must come from the engine.');
    $radius = hypot($row['point']['x'] - 500, $row['point']['y'] - 500);
    motionAssert(($row['above_horizon'] && $radius <= 420.00001) || (!$row['above_horizon'] && $radius > 420), 'Hidden Moons must not be projected into the visible hemisphere.');
    $row['above_horizon'] ? $above++ : $below++;
    foreach ($row['encounters'] as $encounter) motionAssert(isset(ConjunctionCatalog::names()[$encounter['id']]), 'Encounter targets must belong to the existing catalogue.');
}
motionAssert($above > 0 && $below > 0, 'The example cycle must distinguish both sides of the horizon.');
motionAssert(array_column($payload['targets'], 'id') === array_keys(ConjunctionCatalog::names()), 'No extra objects or synthetic stars may enter the reference sky.');
foreach ($payload['targets'] as $target) {
    if ($target['kind'] !== 'planet') continue;
    $separations = [];
    foreach ($rows as $row) $separations[$row['date']] = $events->conjunctionVisualGeometry(new DateTimeImmutable($row['datetime']), $target['id'], $location['latitude'], $location['longitude'], 20)['separation_degrees'];
    motionAssert(abs($separations[$target['closest_date']] - min($separations)) < 1e-9, 'Planet references must use the sampled day of closest approach.');
    motionAssert(str_starts_with($target['datetime'], $target['closest_date']), 'The plotted planet date must match its representative day.');
}
foreach ($options['hours'] as $slot) {
    $date = $slot['minute'] >= 1440 ? $options['reference']->modify('+1 day') : $options['reference'];
    $instant = new DateTimeImmutable($date->format('Y-m-d') . ' ' . $slot['time'], $options['reference']->getTimezone());
    motionAssert($sun->calculate($instant, $location['latitude'], $location['longitude'], 20)->altitudeDegrees <= SolarDayCalculator::SUN_HORIZON_DEGREES, 'Selectable times must be within the observing night.');
}
$morning = moonDailyMotionOptions(['time' => '03:00'], $location, $now);
motionAssert($morning['minute'] === 1620 && $morning['time'] === '03:00', 'Midnight must not truncate the night.');
$morningPayload = moonDailyMotionPayload($morning, $location);
foreach ($morningPayload['rows'] as $row) motionAssert((new DateTimeImmutable($row['datetime']))->format('H:i') === '03:00', 'Morning samples must keep their local clock time.');
$dstOptions = moonDailyMotionOptions(['date' => '2026-03-01', 'time' => '02:00'], $shared, $now);
$dst = moonDailyMotionPayload($dstOptions, $shared);
motionAssert(in_array('2026-03-08', $dst['skipped_dates'], true), 'A nonexistent DST clock time must be skipped explicitly, not silently shifted.');
foreach ($dst['rows'] as $row) motionAssert((new DateTimeImmutable($row['datetime']))->format('H:i') === '02:00', 'DST must not change the common local clock time.');
$polar = ['latitude' => 78.2232, 'longitude' => 15.6469, 'elevation_meters' => 0.0, 'timezone' => 'Arctic/Longyearbyen', 'name' => 'Svalbard'];
$summer = moonDailyMotionOptions(['date' => '2026-06-21'], $polar, $now);
motionAssert($summer['hours'] === [] && moonDailyMotionPayload($summer, $polar)['rows'] === [], 'Polar daylight must yield an honest empty state.');
$winter = moonDailyMotionOptions(['date' => '2026-12-21'], $polar, $now);
motionAssert(count($winter['hours']) === 96, 'Polar night must retain all clock times.');
$zenith = moonDailyMotionProject(90, 0); $east = moonDailyMotionProject(0, 90);
motionAssert($zenith === ['x' => 500.0, 'y' => 500.0] && abs($east['x'] - 80) < 1e-9, 'Sky projection orientation must remain north up and east left.');
echo "moon daily motion: OK (cycle, engine positions, catalogue, night, timezone, DST, polar cases)\n";
