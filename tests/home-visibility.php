<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/site-configuration.php';

function homeVisibilityAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$values = astronomySiteConfigDefaults();
$values['home.today.enabled'] = false;
$values['home.install.enabled'] = false;
$cache = &astronomySiteConfigRuntimeCache();
$cache = ['loaded' => true, 'values' => $values, 'error_reported' => false];

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/index.php';
$_GET = [];
$_POST = [];

ob_start();
require __DIR__ . '/../index.php';
$html = (string) ob_get_clean();

homeVisibilityAssert(!str_contains($html, 'id="v2-today-title"'), 'La portada siguió renderizando la tarjeta El cielo hoy deshabilitada.');
homeVisibilityAssert(!str_contains($html, 'data-install-card'), 'La portada siguió renderizando la tarjeta de instalación deshabilitada.');
homeVisibilityAssert(str_contains($html, 'id="v2-tonight-title"'), 'La portada ocultó tarjetas no deshabilitadas.');
homeVisibilityAssert($cache['values']['home.today.enabled'] === false, 'La simulación aislada no conservó la configuración de la tarjeta.');

echo "home-visibility: ok\n";
