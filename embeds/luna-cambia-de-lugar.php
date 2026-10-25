<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/moon-daily-motion.php';
require_once __DIR__ . '/../includes/favicon-links.php';

sendDynamicNoCacheHeaders();
$active = astronomyLocationContext();
$location = moonDailyMotionLocation($_GET, $active);
$options = moonDailyMotionOptions($_GET, $location, get_current_datetime($location['timezone']));
$payload = null;
try {
    $payload = moonDailyMotionPayload($options, $location);
} catch (Throwable $exception) {
    error_log('Aquellas Lunas daily Moon motion: ' . $exception->getMessage());
}
$html = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$rows = $payload['rows'] ?? [];
$selected = 0;
$closestDistance = PHP_INT_MAX;
$preferred = $options['minute'] >= 1440 ? $options['reference']->modify('+1 day') : $options['reference'];
foreach ($rows as $i => $row) {
    $distance = abs((new DateTimeImmutable($row['datetime']))->getTimestamp() - $preferred->getTimestamp());
    if ($distance < $closestDistance) { $selected = $i; $closestDistance = $distance; }
}
foreach ($rows as $i => $row) if ($row['date'] === $options['selected']) $selected = $i;
$canonicalParameters = ['date' => $options['date'], 'time' => $options['time'], 'lat' => $location['latitude'], 'lon' => $location['longitude'], 'elevation' => $location['elevation_meters'] ?? 0];
if ($rows !== []) $canonicalParameters['selected'] = $rows[$selected]['date'];
$sharePath = basename(__FILE__) . '?' . http_build_query($canonicalParameters);
$locationReturn = (string) parse_url($_SERVER['SCRIPT_NAME'] ?? '/embeds/luna-cambia-de-lugar.php', PHP_URL_PATH) . '?' . http_build_query(['date' => $options['date'], 'time' => $options['time']]);
$locationUrl = '../ubicacion.php?return=' . rawurlencode($locationReturn);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>La Luna, noche tras noche, a la misma hora · Aquellas Lunas</title>
    <?php renderFaviconLinks('../'); ?>
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/moon-daily-motion.css')) ?>">
    <script type="module" src="<?= $html('../' . versionedAssetUrl('assets/js/moon-daily-motion.js')) ?>"></script>
</head>
<body class="moon-motion-page">
<main class="moon-motion" data-moon-motion data-selected="<?= $selected ?>" data-motion-state="loading">
    <div class="moon-motion__stage" data-motion-stage tabindex="0" role="region" aria-label="Bóveda celeste interactiva. Arrastrá para mirar alrededor; usá las flechas del teclado para girar la cámara.">
        <div class="moon-motion__labels" data-motion-labels></div>
    </div>
    <header class="moon-motion__top">
        <div class="moon-motion__identity"><h1>La Luna, noche tras noche, a la misma hora</h1><span title="<?= $html($location['timezone']) ?>"><?= $html($location['name']) ?> · hora local</span></div>
        <form method="get" class="moon-motion__controls" data-motion-controls>
            <label><span>Noche</span><input aria-label="Noche de referencia" type="date" name="date" min="1900-01-01" max="2050-12-31" value="<?= $html($options['date']) ?>" required></label>
            <label><span>Hora</span><select name="time" aria-label="Hora local común"<?= $options['hours'] === [] ? ' disabled' : '' ?>><?php foreach ($options['hours'] as $slot): ?><option value="<?= $html($slot['time']) ?>"<?= $slot['time'] === $options['time'] ? ' selected' : '' ?>><?= $html($slot['label']) ?></option><?php endforeach; ?></select></label>
            <input type="hidden" name="lat" value="<?= $html($location['latitude']) ?>">
            <input type="hidden" name="lon" value="<?= $html($location['longitude']) ?>">
            <input type="hidden" name="elevation" value="<?= $html($location['elevation_meters'] ?? 0) ?>">
            <button type="submit">Ver</button>
        </form>
    </header>
    <?php if ($payload !== null && $rows !== []): ?>
        <script type="application/json" data-motion-payload><?= json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <section class="moon-motion__detail" aria-label="Datos de la Luna seleccionada" aria-live="polite">
            <strong data-motion-date><?= $html($rows[$selected]['full_label']) ?></strong>
            <span data-motion-phase><?= $html($rows[$selected]['phase']) ?></span>
            <span data-motion-visibility></span>
            <span data-motion-encounters></span>
        </section>
        <div class="moon-motion__camera" aria-label="Controles de cámara">
            <button type="button" data-motion-reset title="Recuperar el encuadre del recorrido lunar">Encuadrar</button>
            <button type="button" data-motion-zoom-out aria-label="Ampliar campo visual">−</button>
            <button type="button" data-motion-zoom-in aria-label="Acercar la vista">+</button>
            <a href="<?= $html($sharePath) ?>" target="_top" data-motion-expand>Ampliar</a>
        </div>
        <nav class="moon-motion__bottom" aria-label="Posiciones diarias de la Luna">
            <button type="button" data-motion-previous aria-label="Día anterior">←</button>
            <select data-motion-day aria-label="Seleccionar posición lunar"><?php foreach ($rows as $index => $row): ?><option value="<?= $index ?>"<?= $index === $selected ? ' selected' : '' ?>><?= $html($row['label'] . ($row['above_horizon'] ? '' : ' · bajo el horizonte')) ?></option><?php endforeach; ?></select>
            <button type="button" data-motion-next aria-label="Día siguiente">→</button>
            <span data-motion-light></span>
            <a href="<?= $html($sharePath) ?>" target="_top" data-motion-share title="Abrir esta vista con su fecha, ubicación y cámara">Enlace</a>
            <a href="<?= $html($locationUrl) ?>" target="_top" title="Cambiar ubicación">Ubicación</a>
        </nav>
        <p class="moon-motion__hint">Arrastrá para mirar · discos ampliados, fechas distintas · <span class="moon-motion__ecliptic-key">— eclíptica</span></p>
        <p class="moon-motion__status" data-motion-status role="status">Preparando el cielo…</p>
    <?php else: ?>
        <section class="moon-motion__empty" role="status"><h2><?= $payload === null ? 'No pudimos preparar este cielo' : 'Una noche sin puesta de Sol' ?></h2><p><?= $payload === null ? 'Probá otra fecha.' : 'No hay horarios nocturnos disponibles. Elegí otra fecha o ubicación.' ?></p><a href="<?= $html($locationUrl) ?>" target="_top">Cambiar ubicación</a></section>
    <?php endif; ?>
    <?php if ($options['adjusted']): ?><p class="moon-motion__notice">Hora ajustada al horario nocturno disponible.</p><?php endif; ?>
    <?php if (($payload['skipped_dates'] ?? []) !== []): ?><p class="moon-motion__notice">Se omiten horarios inexistentes por el cambio de hora local.</p><?php endif; ?>
    <noscript><p class="moon-motion__empty">Activá JavaScript para explorar este planetario.</p></noscript>
</main>
</body>
</html>
