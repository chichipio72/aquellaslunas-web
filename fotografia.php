<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/photography-scene.php';
require_once __DIR__ . '/includes/photography-initial-scene.php';
require_once __DIR__ . '/includes/astronomy-events.php';
require_once __DIR__ . '/includes/photography-geometry.php';
require_once __DIR__ . '/includes/photography-editorial.php';
require_once __DIR__ . '/includes/web-database.php';
require_once __DIR__ . '/includes/location-context.php';
require_once __DIR__ . '/includes/timezone-resolver.php';
require_once __DIR__ . '/includes/current-datetime.php';
require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';
require_once __DIR__ . '/includes/site-sections.php';
require_once __DIR__ . '/includes/asset-url.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/photography-simulation.php';
require_once __DIR__ . '/includes/astronomy-data.php';

sendDynamicNoCacheHeaders();

function photographyNumber(mixed $value, float $minimum, float $maximum, float $fallback): float
{
    return is_numeric($value) && is_finite((float) $value) && (float) $value >= $minimum && (float) $value <= $maximum ? (float) $value : $fallback;
}

function photographyDailyEventMoment(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
{
    if (!is_string($value) || trim($value) === '') return null;
    try {
        return (new DateTimeImmutable($value))->setTimezone($timezone);
    } catch (Throwable) {
        return null;
    }
}

$location = astronomyToolLocationContext(astronomyLocationContext(), $_GET);
$now = get_current_datetime((string) $location['timezone']);
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : $now->format('Y-m-d');
$time = is_string($_GET['time'] ?? null) ? $_GET['time'] : $now->format('H:i');
$wallTime = astronomyValidLocalWallTime($date, $time, true);
if ($wallTime === null || $date < '1900-01-01' || $date > '2050-12-31') {
    $date = $now->format('Y-m-d'); $time = $now->format('H:i'); $wallTime = $date . ' ' . $time;
}
$timeOffset = (int) round(photographyNumber($_GET['time_offset'] ?? null, -(PHOTOGRAPHY_OBSERVABLE_SEARCH_MINUTES + PHOTOGRAPHY_MOON_CLEAR_SEARCH_MINUTES), PHOTOGRAPHY_OBSERVABLE_SEARCH_MINUTES + PHOTOGRAPHY_MOON_CLEAR_SEARCH_MINUTES, 0.0));
$eventType = is_string($_GET['event_type'] ?? null) && in_array($_GET['event_type'], ['moonrise', 'moonset', 'conjunction', 'eclipse'], true) ? $_GET['event_type'] : null;
$eventTime = null; $observationTime = null;
try {
    if ($eventType !== null && is_string($_GET['event_time'] ?? null)) $eventTime = (new DateTimeImmutable($_GET['event_time']))->setTimezone(new DateTimeZone((string) $location['timezone']));
    if ($eventType !== null && is_string($_GET['observation_time'] ?? null)) $observationTime = (new DateTimeImmutable($_GET['observation_time']))->setTimezone(new DateTimeZone((string) $location['timezone']));
} catch (Throwable) {
    $eventTime = null; $observationTime = null; $eventType = null;
}
$isHorizonEvent = in_array($eventType, ['moonrise', 'moonset'], true);
$entryBase = $isHorizonEvent ? $eventTime : $observationTime;
$observationMatchesForm = $entryBase instanceof DateTimeImmutable
    && $entryBase->format(strlen($time) === 8 ? 'Y-m-d H:i:s' : 'Y-m-d H:i') === $date . ' ' . $time;
$baseInstant = $observationMatchesForm ? $entryBase : new DateTimeImmutable($wallTime, new DateTimeZone((string) $location['timezone']));
$instant = $baseInstant->setTimestamp($baseInstant->getTimestamp() + $timeOffset * 60);
$eventContext = $observationMatchesForm && $eventType !== null ? ['type' => $eventType, 'canonical_time' => $eventTime?->format(DateTimeInterface::ATOM), 'observation_time' => $instant->format(DateTimeInterface::ATOM)] : null;
$effectiveTimeLabel = $instant->format('Y-m-d') === $date ? $instant->format('H:i:s') : $instant->format('d/m H:i:s');
$sensors = photographySensorPresets();
$sensorId = is_string($_GET['sensor'] ?? null) && isset($sensors[$_GET['sensor']]) ? $_GET['sensor'] : 'full_frame';
$sensorWidth = $sensorId === 'custom' ? photographyNumber($_GET['sensor_width'] ?? null, 1, 100, 36) : (float) $sensors[$sensorId]['width_mm'];
$sensorHeight = $sensorId === 'custom' ? photographyNumber($_GET['sensor_height'] ?? null, 1, 100, 24) : (float) $sensors[$sensorId]['height_mm'];
$focal = photographyNumber($_GET['focal'] ?? null, 1, 3000, 200);
$hasExplicitOrientation = isset($_GET['orientation']) && in_array($_GET['orientation'], ['horizontal', 'vertical'], true);
$preferredOrientation = ($_GET['preferred_orientation'] ?? '') === 'vertical' ? 'vertical' : 'horizontal';
$orientation = $hasExplicitOrientation ? (string) $_GET['orientation'] : $preferredOrientation;
$hasExplicitSceneEntry = !$hasExplicitOrientation && (isset($_GET['scene']) || isset($_GET['event_type']));
$roll = photographyNumber($_GET['roll'] ?? null, -45, 45, 0.0);
$displayMode = ($_GET['mode'] ?? '') === 'simulated' ? 'simulated' : 'scheme';
$hasExplicitAim = isset($_GET['aim']) && in_array($_GET['aim'], ['automatic', 'moon', 'manual'], true);
$centeringEnabled = !array_key_exists('centering', $_GET) || $_GET['centering'] !== '0';
$includeHorizon = array_key_exists('horizon', $_GET) ? ($_GET['horizon'] !== '0') : false;
$objectIds = isset($_GET['objects']) && is_string($_GET['objects']) ? array_filter(explode(',', $_GET['objects'])) : [];
$aim = $hasExplicitAim ? (string) $_GET['aim'] : (($includeHorizon || $objectIds !== []) ? 'automatic' : 'moon');
$manualOffsetX = $aim === 'manual' ? photographyNumber($_GET['offset_x'] ?? null, -180, 180, 0.0) : 0.0;
$manualOffsetY = $aim === 'manual' ? photographyNumber($_GET['offset_y'] ?? null, -180, 180, 0.0) : 0.0;
$initialSceneWarnings = [];
$resolveInitialScene = photographyNeedsInitialScene($_GET);
if ($resolveInitialScene) {
    $initialScene = photographyResolveInitialScene($baseInstant, $location, array_replace($_GET, ['object_ids' => $objectIds, 'time_offset' => $timeOffset, 'event_type' => $eventType]), [
        'sensor_width' => $sensorWidth, 'sensor_height' => $sensorHeight, 'roll' => $roll,
        'preferred_orientation' => $preferredOrientation,
        'explicit_orientation' => $hasExplicitOrientation ? $orientation : null,
    ]);
    $baseInstant = $initialScene['base']; $instant = $initialScene['instant'];
    $date = $baseInstant->format('Y-m-d'); $time = $baseInstant->format('H:i:s');
    $timeOffset = $initialScene['time_offset'];
    $objectIds = $initialScene['objects']; $includeHorizon = $initialScene['horizon'];
    $orientation = $initialScene['orientation']; $focal = $initialScene['focal']; $aim = $initialScene['aim'];
    $manualOffsetX = $manualOffsetY = 0.0;
    $initialSceneWarnings = $initialScene['warnings'];
    if ($eventContext !== null) $eventContext['observation_time'] = $instant->format(DateTimeInterface::ATOM);
    $effectiveTimeLabel = $instant->format('Y-m-d') === $date ? $instant->format('H:i:s') : $instant->format('d/m H:i:s');
}
$eclipseState = ['active' => false, 'type' => null, 'stage' => null, 'source' => 'astronomy_events'];
try {
    $eclipseResponse = astronomyEvents([
        'start_date' => $instant->modify('-1 day')->format('Y-m-d'), 'days' => 3, 'types' => 'eclipse',
        'latitude' => (float) $location['latitude'], 'longitude' => (float) $location['longitude'], 'timezone' => (string) $location['timezone'],
    ], 'photography eclipse state', 25);
    $eclipseState = photographyEclipseStateFromEvents(is_array($eclipseResponse['items'] ?? null) ? $eclipseResponse['items'] : [], $instant);
} catch (Throwable $exception) {
    error_log('Aquellas Lunas photography eclipse state unavailable: ' . $exception->getMessage());
}
$state = photographyAstronomicalScene($instant, $location, $objectIds, $eclipseState, $eventContext);
if (!$resolveInitialScene && $hasExplicitSceneEntry) {
    $orientation = photographyCompositionOrientation($state, $objectIds, $includeHorizon, $preferredOrientation);
}
$orientationSource = ($_GET['orientation_auto'] ?? '') === '1'
    ? 'scene_auto'
    : ($hasExplicitOrientation ? 'explicit' : (($hasExplicitSceneEntry || $resolveInitialScene) ? 'scene_auto' : 'preference'));
$dailyEventTimes = ['sunrise' => null, 'sunset' => null, 'moonrise' => null, 'moonset' => null];
try {
    $dailyAstronomy = astronomyDataDaily($location, $date, false, 'photography daily events', 15);
    $eventTimezone = new DateTimeZone((string) $location['timezone']);
    $dailyEventTimes = [
        'sunrise' => photographyDailyEventMoment($dailyAstronomy['sun']['rise'] ?? null, $eventTimezone),
        'sunset' => photographyDailyEventMoment($dailyAstronomy['sun']['set'] ?? null, $eventTimezone),
        'moonrise' => photographyDailyEventMoment($dailyAstronomy['moon']['rise'] ?? null, $eventTimezone),
        'moonset' => photographyDailyEventMoment($dailyAstronomy['moon']['set'] ?? null, $eventTimezone),
    ];
    foreach (['sunrise', 'sunset'] as $solarEventKey) {
        $solarEventMoment = $dailyEventTimes[$solarEventKey];
        if (!$solarEventMoment instanceof DateTimeImmutable) continue;
        $solarEventScene = photographyAstronomicalScene($solarEventMoment, $location);
        $dailyEventTimes[$solarEventKey] = ['moment' => $solarEventMoment, 'selectable' => $solarEventScene['moon']['visibility_state'] !== 'below_horizon'];
    }
    foreach (['moonrise', 'moonset'] as $lunarEventKey) {
        if ($dailyEventTimes[$lunarEventKey] instanceof DateTimeImmutable) {
            $dailyEventTimes[$lunarEventKey] = ['moment' => $dailyEventTimes[$lunarEventKey], 'selectable' => true];
        }
    }
} catch (Throwable $exception) {
    error_log('Aquellas Lunas photography daily events unavailable: ' . $exception->getMessage());
}
$classification = photographySceneClassification($state, $includeHorizon);
$classification['conditions'] = array_merge($classification['conditions'], $initialSceneWarnings);
$elementCandidates = photographyElementCandidates($state, $includeHorizon);
$selectedEditorialScene = null;
try {
    $editorialCatalog = photographyEditorialCatalog(getWebDatabaseConnection());
    foreach ($editorialCatalog as $editorialScene) {
        if ($editorialScene['scene_key'] === $classification['primary_scene'] && (bool) $editorialScene['active']) {
            $selectedEditorialScene = $editorialScene;
            $classification['available_variants'] = array_values(array_filter($editorialScene['variants'], static fn(array $variant): bool => (bool) $variant['active']));
            break;
        }
    }
} catch (Throwable $exception) {
    $editorialCatalog = [];
}
$variantIds = array_map(static fn(array $variant): string => (string) $variant['variant_key'], $classification['available_variants']);
$selectedVariant = is_string($_GET['variant'] ?? null) && in_array($_GET['variant'], $variantIds, true) ? $_GET['variant'] : ($variantIds[0] ?? '');
$selectedEditorialVariant = null;
foreach ($classification['available_variants'] as $variant) if ((string) $variant['variant_key'] === $selectedVariant) { $selectedEditorialVariant = $variant; break; }
$editorialReferenceImage = null;
$editorialReferenceImageLabel = null;
$editorialReferenceImageWidth = null;
$editorialReferenceImageHeight = null;
$editorialReferenceImageOrientation = null;
if (is_array($selectedEditorialVariant) && is_string($selectedEditorialVariant['example_image_path'] ?? null) && trim($selectedEditorialVariant['example_image_path']) !== '' && is_file(__DIR__ . '/' . $selectedEditorialVariant['example_image_path'])) {
    $editorialReferenceImage = $selectedEditorialVariant['example_image_path'];
    $editorialReferenceImageLabel = $selectedEditorialVariant['title'];
} elseif (is_array($selectedEditorialScene) && is_string($selectedEditorialScene['example_image_path'] ?? null) && trim($selectedEditorialScene['example_image_path']) !== '' && is_file(__DIR__ . '/' . $selectedEditorialScene['example_image_path'])) {
    $editorialReferenceImage = $selectedEditorialScene['example_image_path'];
    $editorialReferenceImageLabel = $selectedEditorialScene['title'];
}
if ($editorialReferenceImage !== null) {
    $editorialReferenceImageSize = @getimagesize(__DIR__ . '/' . $editorialReferenceImage);
    if (is_array($editorialReferenceImageSize) && (int) $editorialReferenceImageSize[0] > 0 && (int) $editorialReferenceImageSize[1] > 0) {
        $editorialReferenceImageWidth = (int) $editorialReferenceImageSize[0];
        $editorialReferenceImageHeight = (int) $editorialReferenceImageSize[1];
        $editorialReferenceImageOrientation = $editorialReferenceImageHeight > $editorialReferenceImageWidth ? 'portrait' : 'landscape';
    }
}
$framing = photographyFraming($state, $objectIds, $includeHorizon, $sensorWidth, $sensorHeight, $focal, $orientation, $aim, $manualOffsetX, $manualOffsetY, $roll);
$outsideFrame = array_values(array_filter($framing['points'], static fn(array $point): bool => !$point['in_frame']));
$simulationConfig = photographySimulationConfig();
$payload = ['astronomy' => $state, 'classification' => $classification, 'framing' => $framing, 'orientation' => $orientation, 'orientation_source' => $orientationSource, 'include_horizon' => $includeHorizon, 'display_mode' => $displayMode, 'event_context' => $eventContext, 'simulation' => $simulationConfig, 'simulation_moon' => photographySimulationMoonPayload($state, $simulationConfig)];
$pageTitle = 'Fotografía lunar';
$pageDescription = 'Planificá un encuadre lunar con geometría astronómica y campo visual reales.';
$pageSeo = aquellasLunasSeoPage($pageTitle, $pageDescription, '/fotografia.php');
?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php renderSeoHead($pageSeo); renderFaviconLinks(); renderAnalyticsTracking(); ?>
<link rel="stylesheet" href="<?= htmlspecialchars(versionedAssetUrl('assets/css/styles.css'), ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars(versionedAssetUrl('assets/css/photography.css'), ENT_QUOTES, 'UTF-8') ?>">
</head><body>
<?php renderAstronomySiteHeader('photography', $location); ?>
<?php require __DIR__.'/includes/shared-tools/photography-lunar.php'; ?>
<script>window.photographyScene=<?= json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/location.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/camera-core.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/photography-planner.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/protected-photos.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php renderAstronomySiteFooter(); ?>
</body></html>
