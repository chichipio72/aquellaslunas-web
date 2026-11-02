<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/timezone-resolver.php';

/** No rounding, geographic cache, external API or database access. */
function androidTimezoneDocument(array $query, ?callable $lookup = null): array
{
    if (count($query) !== 2 || array_diff(array_keys($query), ['latitude', 'longitude'])) {
        throw new InvalidArgumentException('Expected latitude and longitude.');
    }
    $coordinates = [];
    foreach (['latitude' => 90, 'longitude' => 180] as $key => $maximum) {
        $value = $query[$key] ?? null;
        if (!is_string($value) || strlen($value) > 40 || !is_numeric($value)
            || !is_finite((float) $value) || abs((float) $value) > $maximum) {
            throw new InvalidArgumentException('Invalid coordinates.');
        }
        $coordinates[] = (float) $value;
    }
    [$latitude, $longitude] = $coordinates;
    // Neither a pole nor an ocean offset identifies a unique civil geographic zone.
    $zones = abs($latitude) >= 89.9999 ? [] : ($lookup ?? static fn(float $lat, float $lon): array =>
        \GeoTz\FinderFactory::forDataset(\GeoTz\FinderFactory::DATASET_1970)->find($lat, $lon))($latitude, $longitude);
    $available = array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));
    $zones = array_values(array_unique(array_filter($zones, static fn(mixed $zone): bool =>
        is_string($zone) && isset($available[$zone]) && !str_starts_with($zone, 'Etc/'))));
    sort($zones, SORT_STRING);
    return ['schema_version' => 1, 'status' => count($zones) === 1 ? 'resolved' : (count($zones) > 1 ? 'ambiguous' : 'unresolved'),
        'zone_id' => count($zones) === 1 ? $zones[0] : null, 'candidates' => $zones,
        'dataset' => 'geo-tz-1970-ed663141'];
}
