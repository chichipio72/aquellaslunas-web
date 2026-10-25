<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/lunar-embeds.php';
require_once __DIR__ . '/../includes/asset-url.php';
require_once __DIR__ . '/../includes/favicon-links.php';
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store');
$geometry = null;
try {
    $location = astronomyLocationContext();
    $instant = get_current_datetime((string) $location['timezone']);
    $geometry = (new AstronomyEngine\MoonDiskAppearanceCalculator())->calculate($instant, lunarEmbedObserver($location));
    $geometry['datetime'] = $instant->format(DateTimeInterface::ATOM);
} catch (Throwable $exception) {
    error_log('Aquellas Lunas lunar globe error: ' . $exception->getMessage());
}
$html = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Globo lunar · Eje y rotación</title>
    <?php renderFaviconLinks('../'); ?>
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/lunar-widgets.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/lunar-globe.css')) ?>">
    <script type="module" src="<?= $html('../' . versionedAssetUrl('assets/js/lunar-globe.js')) ?>"></script>
</head>
<body class="lunar-widget">
<main class="lunar-widget__frame lunar-globe" data-lunar-globe data-state="loading" data-albedo="<?= $html('../' . versionedAssetUrl('assets/images/moon-three/lroc_color_2k.jpg')) ?>">
    <script type="application/json" data-globe-geometry><?= json_encode($geometry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <div class="lunar-globe__view" data-globe-view tabindex="0" role="img" aria-label="Globo lunar con eje, polo norte y polo sur. Arrastrá o usá las flechas del teclado para mover la cámara." aria-describedby="globe-help"></div>
    <div class="lunar-widget__toolbar" aria-label="Controles del globo lunar">
        <button type="button" data-globe-toggle aria-pressed="false" disabled>Iniciar rotación</button>
        <button type="button" data-globe-reset disabled>Volver a mi vista</button>
        <button type="button" data-globe-zoom="-1" aria-label="Alejar cámara" disabled>−</button>
        <button type="button" data-globe-zoom="1" aria-label="Acercar cámara" disabled>+</button>
    </div>
    <p class="lunar-widget__loading" data-globe-status role="status">Cargando Luna…</p>
    <p class="lunar-globe__help" id="globe-help">Arrastrá para mover la cámara · + / − para zoom</p>
    <noscript><p class="lunar-widget__error">Activá JavaScript para explorar el globo lunar.</p></noscript>
</main>
</body>
</html>
