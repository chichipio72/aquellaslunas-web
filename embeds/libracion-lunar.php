<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/lunar-embeds.php';
require_once __DIR__ . '/../includes/asset-url.php';
require_once __DIR__ . '/../includes/favicon-links.php';

sendDynamicNoCacheHeaders();
$location = astronomyLocationContext();
$timezone = new DateTimeZone((string) $location['timezone']);
$instant = get_current_datetime($timezone->getName());
$options = lunarLibrationEmbedOptions($_GET);
$adminPreview = ($_GET['admin_preview'] ?? null) === '1';
if (is_string($_GET['date'] ?? null) && is_string($_GET['time'] ?? null)
    && astronomyValidLocalWallTime($_GET['date'], $_GET['time']) !== null) {
    $instant = new DateTimeImmutable($_GET['date'] . ' ' . $_GET['time'], $timezone);
}
// Shared URLs may carry an exact UTC instant after advancing beyond the initial interval.
if (is_scalar($_GET['at'] ?? null) && is_numeric($_GET['at'])
    && (float) $_GET['at'] >= -2208988800 && (float) $_GET['at'] <= 4102444800) {
    $instant = (new DateTimeImmutable('@' . (string) (int) $_GET['at']))->setTimezone($timezone);
    if ($options['period_view'] === 'month') {
        $bounds = lunarLibrationCycleBounds($instant);
        $options['progress'] = ($instant->getTimestamp() - $bounds['start']->getTimestamp()) / ($bounds['end']->getTimestamp() - $bounds['start']->getTimestamp());
    } else $options['progress'] = 0.0;
}
if (isset($_GET['data'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!in_array($_GET['data'], ['timeline', 'cycle'], true)
            || !is_scalar($_GET['start'] ?? null) || !is_numeric($_GET['start'])
            || (float) $_GET['start'] < -2208988800 || (float) $_GET['start'] > 4099680000) {
            throw new InvalidArgumentException('Intervalo inválido.');
        }
        $start = new DateTimeImmutable('@' . (string) (int) $_GET['start']);
        if ($_GET['data'] === 'cycle') {
            $bounds = lunarLibrationCycleBounds($start);
            $start = $bounds['start'];
            $end = $bounds['end'];
        } else {
            $span = (int) lunarEmbedFloat($_GET['span'] ?? null, 43200, 43200, 2764800);
            $end = $start->modify('+' . $span . ' seconds');
        }
        echo json_encode(['samples' => lunarLibrationSamples($start, $end, lunarEmbedObserver($location), $options['view'] === 'geocentric')], JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        http_response_code(400);
        echo json_encode(['error' => 'No se pudo preparar el siguiente intervalo.']);
    }
    exit;
}
$payload = null;
try {
    $payload = lunarLibrationEmbedPayload($instant, lunarEmbedObserver($location), $options);
    foreach (['albedo', 'relief', 'relief_high', 'topography_height'] as $textureKey) {
        if (is_string($payload['textures'][$textureKey] ?? null)) $payload['textures'][$textureKey] = '../' . ltrim($payload['textures'][$textureKey], '/');
    }
} catch (Throwable $exception) {
    error_log('Aquellas Lunas lunar libration embed error: ' . $exception->getMessage());
}
$html = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Apariencia lunar · Widget</title>
    <?php renderFaviconLinks('../'); ?>
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/lunar-widgets.css')) ?>">
    <?php if ($payload !== null): ?><script type="module" src="<?= $html('../' . versionedAssetUrl('assets/js/lunar-libration-widget.js')) ?>"></script><?php endif; ?>
</head>
<body class="lunar-widget lunar-widget--libration<?= $adminPreview ? ' lunar-widget--admin-preview' : '' ?>">
    <main class="lunar-widget__frame">
        <?php if ($payload !== null): ?>
            <div class="libration-widget" data-libration-widget data-libration-state="loading">
                <script type="application/json" data-libration-payload><?= json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                <p class="lunar-widget__loading" data-libration-loading>Preparando apariencia lunar…</p>
                <div class="libration-widget__stage" data-libration-stage></div>
                <?php if ($options['controls']): ?>
                    <details class="libration-widget__settings"><summary>Ajustes · <?= $options['view'] === 'topocentric' ? 'Topocéntrica' : 'Geocéntrica' ?> · <?= ($payload['animation']['presentation_rotation_degrees'] ?? 0.0) === 180.0 ? 'sur celeste arriba' : 'norte celeste arriba' ?></summary>
                    <form class="libration-widget__settings-form" method="get">
                        <?php foreach ($_GET as $key => $value): ?>
                            <?php if (is_string($value) && !in_array($key, ['view', 'orientation', 'profile', 'angular_size', 'watermark', 'period', 'date', 'time', 'progress', 'at'], true)): ?>
                                <input type="hidden" name="<?= $html($key) ?>" value="<?= $html($value) ?>">
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <input type="hidden" name="at" value="<?= $html($instant->getTimestamp()) ?>">
                        <input type="hidden" name="progress" value="<?= $html($options['progress']) ?>">
                        <label>Perspectiva<select name="view"><option value="topocentric" <?= $options['view'] === 'topocentric' ? 'selected' : '' ?>>Topocéntrica</option><option value="geocentric" <?= $options['view'] === 'geocentric' ? 'selected' : '' ?>>Geocéntrica</option></select></label>
                        <label>Orientación<select name="orientation" data-libration-orientation><option value="auto" <?= $options['orientation'] === 'auto' ? 'selected' : '' ?>>Automática según hemisferio</option><option value="north" <?= $options['orientation'] === 'north' ? 'selected' : '' ?>>Norte celeste arriba</option><option value="south" <?= $options['orientation'] === 'south' ? 'selected' : '' ?>>Sur celeste arriba</option></select></label>
                        <label>Perfil visual<select name="profile" data-libration-profile><option value="enhanced" <?= $options['profile'] === 'enhanced' ? 'selected' : '' ?>>Colores realzados</option><option value="nasa" <?= $options['profile'] === 'nasa' ? 'selected' : '' ?>>Natural NASA · experimental</option><option value="nasa_topography" <?= $options['profile'] === 'nasa_topography' ? 'selected' : '' ?>>Natural NASA · topografía experimental</option><option value="telescope" <?= $options['profile'] === 'telescope' ? 'selected' : '' ?>>Natural telescópica · experimental</option><option value="custom" <?= $options['profile'] === 'custom' ? 'selected' : '' ?>>Personalizado</option></select></label>
                        <label>Intervalo<select name="period"><option value="month" <?= $options['period_view'] === 'month' ? 'selected' : '' ?>>Mes lunar</option><option value="night" <?= $options['period_view'] === 'night' ? 'selected' : '' ?>>12 horas</option></select></label>
                        <label>Fecha<input type="date" name="date" value="<?= $html($instant->format('Y-m-d')) ?>" required></label>
                        <label>Hora<input type="time" name="time" value="<?= $html($instant->format('H:i')) ?>" required></label>
                        <input type="hidden" name="angular_size" value="0">
                        <label><input type="checkbox" name="angular_size" value="1" data-libration-size <?= $options['angular_size'] ? 'checked' : '' ?>> Tamaño angular variable</label>
                        <input type="hidden" name="watermark" value="0">
                        <label><input type="checkbox" name="watermark" value="1" data-libration-watermark <?= $options['watermark'] ? 'checked' : '' ?>> Marca de agua en la vista y el video</label>
                        <button type="submit">Aplicar</button>
                        <p><?= $options['view'] === 'topocentric' ? 'Desde tu ubicación: incluye libración orbital y diurna, con referencia celeste fija.' : 'Desde el centro terrestre: incluye libración orbital, con referencia celeste fija y sin libración diurna.' ?> La orientación automática presenta el norte arriba en el hemisferio norte y el sur arriba en el hemisferio sur. Los perfiles naturales son aproximaciones experimentales y comparten la textura base. La escala elige el tramo del control temporal; la reproducción continúa hacia fechas posteriores. El video repite una lunación entre lunas nuevas. El disco permanece centrado. El tamaño variable conserva las proporciones reales; no representa el recorrido por el cielo.</p>
                        <section class="libration-widget__custom" data-libration-custom>
                            <div class="libration-widget__custom-heading"><strong>Parámetros Three.js</strong><button type="button" data-custom-reset>Restablecer perfil de partida</button></div>
                            <details open><summary>Iluminación y material</summary><div class="libration-widget__parameter-grid">
                                <label>Luz direccional<input type="range" min="0" max="8" step="0.05" data-custom-param="sunIntensity"><output data-custom-output="sunIntensity"></output></label>
                                <label>Color direccional<input type="color" data-custom-param="sunColor"></label>
                                <label>Luz ambiente<input type="range" min="0" max="1" step="0.005" data-custom-param="ambientIntensity"><output data-custom-output="ambientIntensity"></output></label>
                                <label>Color ambiente<input type="color" data-custom-param="ambientColor"></label>
                                <label>Exposición<input type="range" min="0.5" max="2" step="0.01" data-custom-param="exposure"><output data-custom-output="exposure"></output></label>
                                <label>Rugosidad<input type="range" min="0" max="1" step="0.01" data-custom-param="roughness"><output data-custom-output="roughness"></output></label>
                                <label>Metallicidad<input type="range" min="0" max="1" step="0.01" data-custom-param="metalness"><output data-custom-output="metalness"></output></label>
                            </div></details>
                            <details><summary>Textura y normal map</summary><div class="libration-widget__parameter-grid">
                                <label>Brillo<input type="range" min="0.5" max="1.5" step="0.01" data-custom-param="textureBrightness"><output data-custom-output="textureBrightness"></output></label>
                                <label>Contraste<input type="range" min="0.5" max="2" step="0.01" data-custom-param="textureContrast"><output data-custom-output="textureContrast"></output></label>
                                <label>Gamma<input type="range" min="0.5" max="2" step="0.01" data-custom-param="textureGamma"><output data-custom-output="textureGamma"></output></label>
                                <label>Saturación<input type="range" min="0" max="2" step="0.01" data-custom-param="textureSaturation"><output data-custom-output="textureSaturation"></output></label>
                                <label>Intensidad del normal map<input type="range" min="0" max="4" step="0.05" data-custom-param="normalScale"><output data-custom-output="normalScale"></output></label>
                            </div></details>
                            <details><summary>Resplandor</summary><div class="libration-widget__parameter-grid">
                                <label>Tipo<select data-custom-param="glowMode"><option value="off">Desactivado</option><option value="halo">Halo</option><option value="sky_diffusion">Difusión de cielo</option></select></label>
                                <label>Intensidad<input type="range" min="0" max="2" step="0.01" data-custom-param="glowScale"><output data-custom-output="glowScale"></output></label>
                                <label>Color<input type="color" data-custom-param="glowColor"></label>
                                <label>Extensión<input type="range" min="1.05" max="3" step="0.05" data-custom-param="glowRadius"><output data-custom-output="glowRadius"></output></label>
                                <label>Suavidad<input type="range" min="0.1" max="1" step="0.01" data-custom-param="glowSoftness"><output data-custom-output="glowSoftness"></output></label>
                            </div></details>
                            <details><summary>Fondo</summary><div class="libration-widget__parameter-grid">
                                <label>Brillo<input type="range" min="0" max="0.3" step="0.01" data-custom-param="backgroundBrightness"><output data-custom-output="backgroundBrightness"></output></label>
                                <label>Degradado horizontal<input type="range" min="0" max="0.3" step="0.01" data-custom-param="backgroundGradient"><output data-custom-output="backgroundGradient"></output></label>
                            </div></details>
                            <details><summary>Topografía experimental</summary><div class="libration-widget__parameter-grid">
                                <label class="libration-widget__check"><input type="checkbox" data-custom-param="topography"> Desplazamiento geométrico LOLA</label>
                                <label>Escala (1 = física)<input type="range" min="0.5" max="1.5" step="0.01" data-custom-param="displacementScale"><output data-custom-output="displacementScale"></output></label>
                                <label class="libration-widget__check"><input type="checkbox" data-custom-param="shadows"> Sombras proyectadas</label>
                            </div><p>El normal map modifica la luz por píxel. El desplazamiento cambia la malla; las sombras proyectadas requieren esa topografía.</p></details>
                        </section>
                    </form></details>
                <div class="libration-widget__readout" aria-live="off">
                    <strong data-libration-date></strong>
                    <span data-libration-values></span>
                    <span class="libration-widget__status" data-libration-status role="status"></span>
                </div>
                    <div class="libration-widget__controls">
                        <button type="button" data-libration-toggle><?= $options['autoplay'] ? 'Pausar' : 'Reproducir' ?></button>
                        <button type="button" data-libration-step="-1" aria-label="Retroceder una hora">−1 h</button><button type="button" data-libration-step="1" aria-label="Avanzar una hora">+1 h</button>
                        <label><span>Tramo temporal</span><input type="range" min="0" max="10000" step="1" value="0" data-libration-progress></label>
                    </div>
                <?php else: ?>
                <div class="libration-widget__readout" aria-live="off">
                    <strong data-libration-date></strong>
                    <span data-libration-values></span>
                    <span class="libration-widget__status" data-libration-status role="status"></span>
                </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="lunar-widget__error" role="alert">No se pudo preparar la animación de libración.</p>
        <?php endif; ?>
    </main>
</body>
</html>
