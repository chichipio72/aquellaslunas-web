<?php

declare(strict_types=1);

require_once __DIR__ . '/photography-scene.php';
require_once __DIR__ . '/current-datetime.php';

require_once __DIR__ . '/photography-initial-scene.php';

require_once __DIR__ . '/event-tool-context.php';

function photographyEventUrl(array $event, array $location, ?DateTimeImmutable $preferredMoment = null): ?string
{
    $context = astronomyEventToolContext($event, $location);
    return $context === null ? null : astronomyInternalUrl('fotografia.php?' . http_build_query(astronomyEventToolParameters($context, $event, $location, true), '', '&', PHP_QUERY_RFC3986));
}

/** @param array<string,mixed> $scene */
function photographyTonightSceneUrl(array $scene, array $location): ?string
{
    $moment = $scene['datetime'] ?? null;
    if (!$moment instanceof DateTimeImmutable) return null;
    try {
        $moment = $moment->setTimezone(new DateTimeZone((string) $location['timezone']));
    } catch (Throwable) {
        return null;
    }
    $supportedObjects = photographySelectableObjectIds();
    $objects = [];
    foreach (is_array($scene['objects'] ?? null) ? $scene['objects'] : [] as $object) {
        $id = is_array($object) ? strtolower(trim((string) ($object['id'] ?? ''))) : '';
        if (in_array($id, $supportedObjects, true)) {
            $geometry = photographyConjunctionGeometry($moment, $location, $id);
            if ($geometry !== null && photographyInitialGeometryIsObservable($geometry)) $objects[] = $id;
        }
    }
    $objects = array_values(array_unique($objects));
    if ($objects === []) return null;
    $anchorId = strtolower(trim((string) ($scene['anchor_id'] ?? $objects[0])));
    if (!in_array($anchorId, $objects, true)) $anchorId = $objects[0];
    $parameters = [
        'date' => $moment->format('Y-m-d'), 'time' => $moment->format('H:i:s'),
        'lat' => (float) $location['latitude'], 'lon' => (float) $location['longitude'],
        'elevation' => (float) ($location['elevation_meters'] ?? 0.0),
        'horizon' => !empty($scene['horizon_visible']) ? 1 : 0,
        'objects' => implode(',', $objects), 'aim' => 'automatic', 'scene' => 'moon_with_objects',
        'event_type' => 'conjunction', 'event_object' => $anchorId,
        'event_time' => $moment->format(DateTimeInterface::ATOM),
        'observation_time' => $moment->format(DateTimeInterface::ATOM),
    ];
    return astronomyInternalUrl('fotografia.php?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986));
}

function photographyMoonObservationUrl(DateTimeImmutable $moment, array $location): ?string
{
    try {
        $moment = $moment->setTimezone(new DateTimeZone((string) $location['timezone']));
    } catch (Throwable) {
        return null;
    }
    if ($moment->format('Y-m-d') < '1900-01-01' || $moment->format('Y-m-d') > '2050-12-31') return null;
    $instant = $moment->format(DateTimeInterface::ATOM);
    $parameters = [
        'date' => $moment->format('Y-m-d'),
        'time' => $moment->format('H:i:s'),
        'lat' => (float) $location['latitude'],
        'lon' => (float) $location['longitude'],
        'elevation' => (float) ($location['elevation_meters'] ?? 0.0),
        'event_type' => 'full_moon',
        'event_time' => $instant,
        'observation_time' => $instant,
        'horizon' => 0,
        'objects' => '',
        'aim' => 'moon',
        'scene' => 'moon_alone',
        'time_offset' => 0,
    ];
    return astronomyInternalUrl('fotografia.php?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986));
}

function renderPhotographyEventLink(?string $url, string $className = ''): void
{
    if ($url === null) return;
    $classes = trim('calendar-action photography-event-link context-action ' . $className);
    $label = 'Abrir en Fotografía';
    ?><a class="<?= htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>"><span class="photography-event-link__icon" aria-hidden="true"></span><span class="context-action__label">Fotografía</span></a><?php
}
