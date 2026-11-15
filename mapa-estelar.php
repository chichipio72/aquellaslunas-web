<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/api-client.php';
require_once __DIR__ . '/includes/location-context.php';
require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';
require_once __DIR__ . '/includes/asset-url.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/star-map.php';
sendDynamicNoCacheHeaders();
$location = astronomyLocationContext();
$config = astronomyStarMapConfiguration($location, $_GET);
$pageSeo = aquellasLunasSeoPage('Mapa del cielo | Aquellas Lunas', 'Explorá el cielo de tu lugar: estrellas, planetas y constelaciones en un mapa circular o direccional.', 'mapa-estelar.php');
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<?php renderSeoHead($pageSeo); renderFaviconLinks(); renderAnalyticsTracking(); ?>
<link rel="stylesheet" href="<?= $h(versionedAssetUrl('assets/css/styles.css')) ?>">
<link rel="stylesheet" href="<?= $h(versionedAssetUrl('assets/css/star-map.css')) ?>">
</head><body class="star-map-page">
<?php renderAstronomySiteHeader('star_map', $location); ?>
<?php require __DIR__.'/includes/shared-tools/star-map.php'; ?>
<?php renderAstronomySiteFooter(); ?>
<?php if ($config['hasLocation']): ?><script src="<?= $h(versionedAssetUrl('assets/js/star-map-core.js')) ?>"></script><script src="<?= $h(versionedAssetUrl('assets/js/star-map-time.js')) ?>"></script><script src="<?= $h(versionedAssetUrl('assets/js/star-map-background.js')) ?>"></script><script src="<?= $h(versionedAssetUrl('assets/js/star-map.js')) ?>" defer></script><?php endif; ?>
</body></html>
