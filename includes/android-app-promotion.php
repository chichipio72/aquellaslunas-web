<?php

declare(strict_types=1);

require_once __DIR__ . '/site-configuration.php';
require_once __DIR__ . '/asset-url.php';

function astronomyAndroidAppPromotion(): array
{
    return [
        'mode' => astronomySiteConfigValue('app.android.mode'),
        'title' => astronomySiteConfigValue('app.android.title'),
        'message' => astronomySiteConfigValue('app.android.message'),
        'play_url' => astronomySiteConfigValue('app.android.play_url'),
    ];
}

function renderAstronomyAndroidAppHead(string $rootPrefix = ''): void
{
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $promotion = astronomyAndroidAppPromotion();
    ?>
    <meta name="android-app-promotion" content="<?= $escape($promotion['mode']) ?>">
    <link rel="stylesheet" href="<?= $escape($rootPrefix . versionedAssetUrl('assets/css/android-app-promotion.css')) ?>">
    <script src="<?= $escape($rootPrefix . versionedAssetUrl('assets/js/android-app-promotion.js')) ?>" defer></script>
    <?php
}

function renderAstronomyGooglePlayLink(string $placement, string $rootPrefix = '', ?array $promotion = null): void
{
    $promotion ??= astronomyAndroidAppPromotion();
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    ?>
    <a class="android-app-play" href="<?= $escape($promotion['play_url']) ?>" data-app-play="<?= $escape($placement) ?>" rel="external noopener" aria-label="Descargar Aquellas Lunas en Google Play">
        <img src="<?= $escape($rootPrefix . versionedAssetUrl('assets/images/app-android/google-play-badge.png')) ?>" alt="Descargar en Google Play" width="646" height="250">
    </a>
    <?php
}

function renderAstronomyAndroidAppBanner(string $currentSectionId, string $rootPrefix = ''): void
{
    $promotion = astronomyAndroidAppPromotion();
    if ($promotion['mode'] === 'off' || $currentSectionId === 'android_app') return;
    $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    ?>
    <aside class="container android-app-banner android-app-banner--<?= $escape($promotion['mode']) ?>" data-android-app-banner hidden aria-label="Aplicación oficial para Android">
        <img class="android-app-icon" src="<?= $escape($rootPrefix . versionedAssetUrl('assets/images/app-android/icon.png')) ?>" alt="" width="64" height="64" loading="lazy">
        <div class="android-app-banner__copy">
            <strong><?= $escape($promotion['title']) ?></strong>
            <p><?= $escape($promotion['message']) ?></p>
            <span class="android-app-banner__benefits">Gratis · Sin registro · Sin publicidad</span>
            <a class="android-app-text-link" href="<?= $escape($rootPrefix . 'app-android.php?source=banner') ?>">Ver la app →</a>
        </div>
        <?php renderAstronomyGooglePlayLink('banner', $rootPrefix, $promotion); ?>
        <button type="button" class="android-app-banner__close" data-app-dismiss aria-label="Cerrar promoción de la app durante 30 días">×</button>
    </aside>
    <?php
}

/** Text and original screenshots verified against the official Google Play listing, 2026-11-29.
 * https://play.google.com/store/apps/details?id=com.aquellaslunas.app&hl=es_AR
 * Google Play badge: https://play.google.com/intl/en_us/badges/static/images/badges/es-419_badge_web_generic.png
 */
function astronomyAndroidAppScreenshots(): array
{
    return [
        ['file' => 'home.png', 'label' => 'El cielo hoy', 'alt' => 'Pantalla real de inicio con la fase lunar, su visibilidad y los horarios de salida y puesta.'],
        ['file' => 'lunar-events.png', 'label' => 'Eventos lunares', 'alt' => 'Pantalla real del calendario de eventos lunares y sus fichas.'],
        ['file' => 'eclipses.png', 'label' => 'Eclipses', 'alt' => 'Pantalla real de próximos eclipses solares y lunares y su visibilidad local.'],
        ['file' => 'interactive-moon.png', 'label' => 'Luna interactiva', 'alt' => 'Pantalla real de la Luna interactiva con nombres de accidentes lunares.'],
        ['file' => 'planner.png', 'label' => 'Planificador', 'alt' => 'Pantalla real del planificador con direcciones del Sol y de la Luna sobre un mapa.'],
        ['file' => 'sky-map.png', 'label' => 'Mapa del cielo', 'alt' => 'Pantalla real del mapa estelar interactivo.'],
    ];
}

function astronomyAndroidAppWidgetImages(): array
{
    return [
        ['file' => 'widget-real-astronomical-clock.webp', 'label' => 'Reloj astronómico', 'alt' => 'Widget real de reloj astronómico de Aquellas Lunas.', 'width' => 659, 'height' => 661, 'widget' => true],
        ['file' => 'widget-real-moon-phase.webp', 'label' => 'Fase lunar', 'alt' => 'Widget real de fase lunar de Aquellas Lunas.', 'width' => 675, 'height' => 707, 'widget' => true],
        ['file' => 'widget-real-monthly-phases.webp', 'label' => 'Calendario mensual de fases lunares', 'alt' => 'Widget real del calendario mensual de fases lunares.', 'width' => 675, 'height' => 891, 'widget' => true],
        ['file' => 'widget-real-sun-moon-calendar.webp', 'label' => 'Calendario solar y lunar', 'alt' => 'Widget real del calendario solar y lunar.', 'width' => 675, 'height' => 1256, 'widget' => true],
    ];
}

function renderAstronomyAndroidHomeDecorations(): void
{
    // Decorative presentation only: no links, live clock, permissions or device data.
    $icons = [
        'Teléfono' => '<rect width="48" height="48" rx="13" fill="#2479ed"/><path d="M15 10l7 8-4 5c3 5 5 7 10 10l5-4 7 7c-3 7-8 7-15 3-8-4-15-11-18-19-2-5 0-9 8-10Z" fill="white" transform="translate(3 0) scale(.9)"/>',
        'Contactos' => '<rect width="48" height="48" rx="13" fill="#3689ef"/><circle cx="24" cy="17" r="8" fill="white"/><path d="M10 40v-4c0-13 28-13 28 0v4Z" fill="white"/>',
        'Gmail' => '<rect width="48" height="48" rx="13" fill="#fff"/><path d="M9 15v22" stroke="#4285f4" stroke-width="6"/><path d="M39 15v22" stroke="#34a853" stroke-width="6"/><path d="M9 14l15 12 15-12" fill="none" stroke="#ea4335" stroke-width="6" stroke-linejoin="round"/><path d="M8 14l5 4" stroke="#c5221f" stroke-width="6"/><path d="M35 18l5-4" stroke="#fbbc04" stroke-width="6"/>',
        'Chrome' => '<circle cx="24" cy="24" r="24" fill="#ea4335"/><path d="M24 24h24A24 24 0 0 1 12 45Z" fill="#fbbc05"/><path d="M24 24L12 45A24 24 0 0 1 3 12Z" fill="#34a853"/><circle cx="24" cy="24" r="11" fill="#4285f4" stroke="white" stroke-width="2.5"/>',
        'Cámara' => '<rect width="48" height="48" rx="13" fill="#edf1f6"/><path d="M7 16h9l3-5h10l3 5h9v23H7Z" fill="#253249"/><circle cx="24" cy="27" r="9" fill="#7095ca"/><circle cx="24" cy="27" r="6" fill="#112541"/><circle cx="22" cy="25" r="2" fill="#a8dafa"/><circle cx="36" cy="20" r="2" fill="#fff"/>',
    ];
    ?>
    <div class="android-app-phone__status" aria-hidden="true"><span>12:42</span><svg viewBox="0 0 58 16" focusable="false"><path d="M1 14h3v-4H1zm5 0h3V7H6zm5 0h3V3h-3" fill="currentColor"/><path d="M20 6q8-8 16 0m-13 3q5-5 10 0m-7 3q2-2 4 0" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><rect x="42" y="4" width="12" height="9" rx="1.5" fill="none" stroke="currentColor"/><path d="M44 6h8v5h-8zm11 1h2v3h-2" fill="currentColor"/></svg></div>
    <div class="android-app-phone__dock" aria-hidden="true">
        <?php foreach ($icons as $name => $svg): ?>
        <span data-phone-app="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"><svg viewBox="0 0 48 48" focusable="false"><?= $svg ?></svg></span>
        <?php endforeach; ?>
    </div>
    <?php
}

function renderAstronomyAndroidAppPhone(array $image, int $width = 266, int $height = 592): void
{
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $widget = ($image['widget'] ?? false) === true;
    ?>
    <div class="android-app-phone">
        <span class="android-app-phone__buttons" aria-hidden="true"></span>
        <div class="android-app-phone__screen<?= $widget ? ' android-app-phone__screen--widget' : '' ?>">
            <?php if ($widget) renderAstronomyAndroidHomeDecorations(); ?>
            <img src="<?= $escape(versionedAssetUrl('assets/images/app-android/' . $image['file'])) ?>" alt="<?= $escape($image['alt']) ?>" width="<?= (int) ($image['width'] ?? $width) ?>" height="<?= (int) ($image['height'] ?? $height) ?>" loading="lazy">
        </div>
    </div>
    <?php
}

function renderAstronomyAndroidAppCarousel(string $id, string $label, array $images, int $width = 266, int $height = 592): void
{
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $count = count($images);
    ?>
    <div class="android-app-carousel carousel" data-app-carousel data-swipe-navigation-ignore>
        <div class="android-app-gallery" id="<?= $escape($id) ?>" tabindex="0" role="region" aria-roledescription="carrusel" aria-label="<?= $escape($label) ?>">
            <?php foreach ($images as $index => $image): ?>
            <figure role="group" aria-label="<?= $escape(($index + 1) . ' de ' . $count . ': ' . $image['label']) ?>">
                <?php renderAstronomyAndroidAppPhone($image, $width, $height); ?>
                <figcaption><?= $escape($image['label']) ?></figcaption>
            </figure>
            <?php endforeach; ?>
        </div>
        <button type="button" class="android-app-carousel__arrow android-app-carousel__arrow--previous" data-carousel-previous aria-label="Imagen anterior" aria-controls="<?= $escape($id) ?>" hidden><span aria-hidden="true">‹</span></button>
        <button type="button" class="android-app-carousel__arrow android-app-carousel__arrow--next" data-carousel-next aria-label="Imagen siguiente" aria-controls="<?= $escape($id) ?>" hidden><span aria-hidden="true">›</span></button>
        <div class="android-app-carousel__positions" data-carousel-positions role="group" aria-label="Posiciones de <?= $escape($label) ?>" hidden></div>
    </div>
    <?php
}
