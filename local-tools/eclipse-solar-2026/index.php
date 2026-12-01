<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/api-config.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if (!isLocalEnvironment()) { http_response_code(404); exit; }
require_once __DIR__ . '/../../includes/asset-url.php';
$asset = static fn(string $path): string => htmlspecialchars('../../' . versionedAssetUrl($path), ENT_QUOTES, 'UTF-8');

$eclipseViewConfig = ['mode'=>'pilot','identity'=>['id'=>'cf987ecc-75d7-5018-876c-1bf0ecde44f5','event_key'=>'solar-eclipse:catalog:nasa-se5k-09566','catalog_id'=>'NASA-SE5K-09566','date'=>'2026-08-12','type'=>'total','maximum_utc'=>'2026-08-12T17:45:50Z'], 'manifest_sha256'=>'fa65b5be520e9d5a396606ac39d2e24bb3f8d0ded5b3ffd45b1dd614708fc061'];
require __DIR__.'/view.php';
