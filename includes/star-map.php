<?php
declare(strict_types=1);
require_once __DIR__ . '/current-datetime.php';
require_once __DIR__ . '/asset-url.php';
require_once __DIR__ . '/location-context.php';

/** The map receives only the active server-resolved observer and public static resources. */
function astronomyStarMapConfiguration(array $location, array $query): array
{
    $now = get_current_datetime((string) $location['timezone']);
    $context = null;
    $value = $query['event_time'] ?? null;
    if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
        try {
            $instant = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();
            if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) throw new InvalidArgumentException('Fecha inválida.');
            $local = $instant->setTimezone(new DateTimeZone((string) $location['timezone']));
            if ($local->format('Y-m-d') >= '1900-01-02' && $local->format('Y-m-d') <= '2100-12-30') {
                $kind = in_array($query['event_type'] ?? null, ['conjunction','solar_eclipse','lunar_eclipse'], true) ? $query['event_type'] : 'conjunction';
                $object = is_string($query['event_object'] ?? null) && preg_match('/^[a-z_]{1,40}$/D', $query['event_object']) ? $query['event_object'] : null;
                $context = ['instant' => $instant->format('Y-m-d\TH:i:s.uP'), 'kind' => $kind, 'object' => $object,
                    'token' => hash('sha256', $value . ':' . (is_scalar($query['event_id'] ?? null) ? (string) $query['event_id'] : '') . ':' . $kind . ':' . ($object ?? ''))];
            }
        } catch (Throwable) {}
    }
    return [
        'hasLocation' => ($location['confirmed'] ?? false) === true,
        'location' => array_intersect_key($location, array_flip(['name','latitude','longitude','elevation_meters','timezone'])),
        'now' => $now->format('Y-m-d\TH:i:s.uP'),
        'context' => $context,
        'return' => astronomyLocationReturnPath($query['return'] ?? null) ?? 'seccion.php?grupo=explore',
        'instruments' => false, // Web has no global Android visibility-mode preference.
        'worker' => versionedAssetUrl('assets/js/star-map-worker.js'),
        'core' => versionedAssetUrl('assets/js/star-map-core.js'),
        'engine' => versionedAssetUrl('assets/vendor/astronomy-engine/astronomy-2.1.19.min.js'),
        'stars' => versionedAssetUrl('assets/data/star-map/stars-v1.json'),
        'starsHash' => '55d35fa3166131d979f733d4942f5715464502192f641fcb0729b4a691c14400',
        'figures' => versionedAssetUrl('assets/data/star-map/constellations-modern-v1.json'),
        'textureSmall' => versionedAssetUrl('assets/data/star-map/milky-way-nasa-2048.webp'),
        'textureHash' => 'f8ef97d79033aa7176cae30d6edc28f220257d5195a11569ff27cc8f2a2b09ab',
        'textureSmallHash' => 'd626b394499075db4e519c945a798f4c045fd26f7055aec3c1928dc78d31897a',
        'texture' => versionedAssetUrl('assets/data/star-map/milky-way-nasa-4096.webp'),
    ];
}
