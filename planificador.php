<?php
require_once __DIR__ . '/includes/location-context.php';
require_once __DIR__ . '/includes/location-map.php';
require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';
require_once __DIR__ . '/includes/current-datetime.php';
require_once __DIR__ . '/includes/api-client.php';
require_once __DIR__ . '/includes/asset-url.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/featured-dates.php';
require_once __DIR__ . '/includes/site-sections.php';
require_once __DIR__ . '/includes/explore-sky.php';
sendDynamicNoCacheHeaders();

$usualLocation = astronomyLocationContext();
$location = astronomyToolLocationContext($usualLocation, $_GET);
$now = get_current_datetime($location['timezone']);
$initialMoment = $now;
$dateInput = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$timeInput = is_string($_GET['time'] ?? null) ? $_GET['time'] : '';
if (astronomyValidLocalWallTime($dateInput, $timeInput, true) !== null && $dateInput >= '1900-01-01' && $dateInput <= '2050-12-31') {
    $initialMoment = new DateTimeImmutable($dateInput . ' ' . $timeInput, new DateTimeZone($location['timezone']));
    try {
        if (is_string($_GET['event_time'] ?? null)) {
            $exact = (new DateTimeImmutable($_GET['event_time']))->setTimezone(new DateTimeZone($location['timezone']));
            if ($exact->format('Y-m-d H:i:s') === $initialMoment->format('Y-m-d H:i:s')) $initialMoment = $exact;
        }
    } catch (Throwable) { /* Valid date and time remain usable without event metadata. */ }
}
$featuredDates = ['upcoming' => [], 'recent' => []];
$featuredDatesAvailable = true;
try {
    $featuredDates = astronomyFeaturedDates(
        $now->format('Y-m-d'),
        $location['latitude'],
        $location['longitude'],
        $location['timezone']
    );
} catch (RuntimeException $exception) {
    $featuredDatesAvailable = false;
    error_log('Aquellas Lunas planner featured dates error: ' . $exception->getMessage());
}
$pageSeo = aquellasLunasSeoPage(
    'Planificador del Sol y la Luna | Aquellas Lunas',
    'Consultá desde qué dirección salen, se ponen y se encuentran el Sol y la Luna para una fecha, hora y ubicación.',
    '/planificador.php',
    'website'
);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php renderSeoHead($pageSeo); renderAnalyticsTracking(); renderFaviconLinks(); ?>
    <link rel="stylesheet" href="assets/vendor/leaflet/1.9.4/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="<?= htmlspecialchars(versionedAssetUrl('assets/css/styles.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(versionedAssetUrl('assets/css/home-v2.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(versionedAssetUrl('assets/css/planner.css'), ENT_QUOTES, 'UTF-8') ?>">
    <script src="assets/vendor/leaflet/1.9.4/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer></script>
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/location.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/astro-map.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/planner.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/navigation-indicator.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php renderAstronomyMobileSwipeNavigationScript('planner'); ?>
</head>
<body<?= astronomyMobileSwipeNavigationAttributes('planner') ?>>
    <?php require __DIR__ . '/includes/navigation-indicator.php'; ?>
    <?php renderAstronomyDebugClock($now); ?>
    <?php renderAstronomySiteHeader('planner', $usualLocation); ?>
<?php require __DIR__.'/includes/shared-tools/planner.php'; ?>
    <?php renderAstronomySiteFooter(); ?>
</body>
</html>
