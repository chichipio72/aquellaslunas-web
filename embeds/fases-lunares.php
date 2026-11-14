<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/api-client.php';
require_once __DIR__ . '/../includes/location-context.php';
require_once __DIR__ . '/../includes/asset-url.php';

sendDynamicNoCacheHeaders();
$location = astronomyLocationContext();
$hemisphere = $location['latitude'] < 0.0 ? 'south' : 'north';
// Only presentation metadata changes; HTML, CSS and animation stay shared with WebView.
$html = str_replace('data-hemisphere="north"', 'data-hemisphere="' . $hemisphere . '"', file_get_contents(__DIR__ . '/fases-lunares.html'));
// Keep offline paths static, but invalidate browser/CDN assets after web deployments.
foreach (['assets/css/lunar-phases-widget.css', 'assets/js/lunar-phases-widget.js'] as $asset) {
    $html = str_replace('../' . $asset . '"', '../' . versionedAssetUrl($asset) . '"', $html);
}
echo $html;
