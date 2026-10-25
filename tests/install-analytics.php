<?php

require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/site-navigation.php';

function installAnalyticsAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

ob_start();
renderAstronomyNavigationCard(astronomySiteSectionCatalog()['install']);
$navigation = ob_get_clean();
installAnalyticsAssert(str_contains($navigation, 'Instalar Aquellas Lunas'), 'La tarjeta de Ajustes perdió el nombre de instalación.');
installAnalyticsAssert(!str_contains($navigation, 'Guardar Aquellas Lunas'), 'La instalación conserva el nombre anterior.');
installAnalyticsAssert(str_contains($navigation, 'data-install-source="menu"'), 'La tarjeta no identifica el origen de Analytics.');

ob_start();
renderAnalyticsTracking();
renderAnalyticsTracking();
$analytics = ob_get_clean();
installAnalyticsAssert(substr_count($analytics, 'googletagmanager.com/gtag/js') === 1, 'Analytics se carga más de una vez.');
installAnalyticsAssert(str_contains($analytics, 'aquellasLunasTrackAnalyticsEvent'), 'Falta el helper seguro de eventos.');

$installScript = file_get_contents(__DIR__ . '/../assets/js/install-prompt.js');
installAnalyticsAssert(is_string($installScript), 'No se pudo leer el script de instalación.');
foreach ([
    'pwa_install_open',
    'pwa_install_prompt',
    'pwa_install_accepted',
    'pwa_install_dismissed',
    'pwa_ios_instructions',
    'pwa_favorite_help',
    'pwa_promo_closed',
    'pwa_embedded_browser_notice',
    'pwa_embedded_open_external',
    'pwa_install_intent_unavailable',
] as $eventName) {
    installAnalyticsAssert(str_contains($installScript, "'$eventName'"), 'Falta el evento ' . $eventName . '.');
}
foreach (['source', 'platform', 'browser', 'display_mode', 'action'] as $parameter) {
    installAnalyticsAssert(str_contains($installScript, $parameter . ':'), 'Falta el parámetro ' . $parameter . '.');
}
installAnalyticsAssert(str_contains($installScript, "choice?.outcome === 'accepted'"), 'No se distingue la aceptación del diálogo.');
installAnalyticsAssert(str_contains($installScript, "choice?.outcome === 'dismissed'"), 'No se distingue el rechazo del diálogo.');
installAnalyticsAssert(str_contains($installScript, "isInstalledApp()"), 'No se contempla el modo instalado.');
installAnalyticsAssert(str_contains($installScript, 'getEmbeddedBrowserContext()'), 'Falta la detección centralizada de navegadores embebidos.');
installAnalyticsAssert(str_contains($installScript, 'package=com.android.chrome'), 'Falta la apertura explícita del navegador en Android.');
installAnalyticsAssert(str_contains($installScript, 'sessionStorage'), 'El descarte del aviso embebido no se limita a la navegación actual.');

echo "Instalación y Analytics: OK\n";
