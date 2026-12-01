<?php
require_once __DIR__ . '/includes/asset-url.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';

$promotion = astronomyAndroidAppPromotion();
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$pageSeo = aquellasLunasSeoPage(
    'Aquellas Lunas: app de astronomía gratis para Android',
    'Descargá Aquellas Lunas para Android: fases de la Luna, calendario solar y lunar, widgets y carátulas para Wear OS. Gratis, sin registro y sin publicidad.',
    '/app-android.php',
    'webpage'
);
$pageSeo['robots'] = 'index, follow';
$pageSeo['software_application'] = [
    'name' => 'Aquellas Lunas',
    'url' => $pageSeo['canonical_url'],
    'description' => $pageSeo['description'],
    'operatingSystem' => 'Android',
    'applicationCategory' => 'EducationalApplication',
    'inLanguage' => 'es',
    'isAccessibleForFree' => true,
    'image' => aquellasLunasCanonicalUrl('/assets/images/app-android/icon.png'),
    'installUrl' => $promotion['play_url'],
    'sameAs' => $promotion['play_url'],
    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD', 'url' => $promotion['play_url']],
    'screenshot' => array_map(static fn(array $image): string => aquellasLunasCanonicalUrl('/assets/images/app-android/' . $image['file']), astronomyAndroidAppScreenshots()),
];
$pageSeo['image'] = ['url' => aquellasLunasCanonicalUrl('/assets/images/app-android/promotion-landscape.webp'), 'width' => 1672, 'height' => 941, 'type' => 'image/webp', 'alt' => 'Aquellas Lunas para Android: el cielo hoy en el celular y dos carátulas lunares para Wear OS.'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php renderSeoHead($pageSeo); ?>
    <?php renderAnalyticsTracking(); ?>
    <?php renderFaviconLinks(); ?>
    <link rel="stylesheet" href="<?= $escape(versionedAssetUrl('assets/css/styles.css')) ?>">
    <script src="<?= $escape(versionedAssetUrl('assets/js/location.js')) ?>" defer></script>
    <script src="<?= $escape(versionedAssetUrl('assets/js/navigation-indicator.js')) ?>" defer></script>
    <script src="<?= $escape(versionedAssetUrl('assets/js/android-app-carousel.js')) ?>" defer></script>
    <?php renderAstronomyMobileSwipeNavigationScript('android_app'); ?>
</head>
<body<?= astronomyMobileSwipeNavigationAttributes('android_app') ?>>
    <?php require __DIR__ . '/includes/navigation-indicator.php'; ?>
    <?php renderAstronomySiteHeader('android_app'); ?>
    <main class="page" data-app-presentation>
        <div class="container android-app-page">
            <section class="card android-app-hero" id="instalar" aria-labelledby="app-title">
                <div>
                    <img class="android-app-icon" src="<?= $escape(versionedAssetUrl('assets/images/app-android/icon.png')) ?>" alt="Icono oficial de Aquellas Lunas" width="80" height="80">
                    <div class="android-app-kicker"><?= $escape($promotion['title']) ?></div>
                    <h1 id="app-title">Aquellas Lunas: astronomía gratis para Android</h1>
                    <p><?= $escape($promotion['message']) ?></p>
                    <p>Una aplicación gratuita de astronomía para Android para conocer las fases de la Luna, consultar el calendario lunar y solar y planificar tus observaciones y fotografías.</p>
                    <p class="android-app-benefits">Gratis · Sin registro · Sin publicidad</p>
                    <?php renderAstronomyGooglePlayLink('page_hero', '', $promotion); ?>
                </div>
                <figure class="android-app-qr">
                    <a href="<?= $escape(aquellasLunasCanonicalUrl('/app-android.php?source=qr#instalar')) ?>" aria-label="Abrir la presentación de la app para instalarla desde el teléfono">
                        <img src="<?= $escape(versionedAssetUrl('assets/images/app-android/install-qr.svg')) ?>" alt="Código QR para abrir esta página en tu teléfono" width="180" height="180">
                    </a>
                    <figcaption>¿Estás en una computadora? Escaneá el QR con tu teléfono y tocá Google Play para instalar la app.</figcaption>
                </figure>
            </section>
            <section class="card android-app-artwork-card" aria-label="Aquellas Lunas en tu celular y reloj">
                <a class="android-app-artwork-link" href="<?= $escape($promotion['play_url']) ?>" data-app-play="page_artwork" rel="external noopener" aria-label="Conocer Aquellas Lunas para Android y Wear OS en Google Play">
                    <picture>
                        <source media="(min-width: 700px)" srcset="<?= $escape(versionedAssetUrl('assets/images/app-android/promotion-landscape.webp')) ?>" width="1672" height="941">
                        <img class="android-app-artwork" src="<?= $escape(versionedAssetUrl('assets/images/app-android/promotion-portrait.webp')) ?>" alt="Aquellas Lunas en Android y Wear OS: el cielo hoy en el teléfono e información lunar en carátulas de reloj compatibles. Gratis, sin publicidad y sin registro." width="941" height="1672" loading="lazy">
                    </picture>
                </a>
            </section>
            <section class="card" aria-labelledby="app-features-title">
                <h2 id="app-features-title">Explorá la Luna y el cielo desde tu ubicación</h2>
                <div class="android-app-features">
                    <div><h3>Fases de la Luna</h3><p>Consultá sus fases, horarios de salida y puesta y visibilidad. Recorré mares y cráteres en la Luna interactiva.</p></div>
                    <div><h3>Descubrí tu cielo</h3><p>Identificá estrellas, constelaciones y planetas en el mapa estelar. Conocé qué observar durante la noche.</p></div>
                    <div><h3>Planificá tus fotografías</h3><p>Explorá las direcciones del Sol y la Luna sobre mapas y anticipá su posición y tamaño en el encuadre.</p></div>
                    <div><h3>Calendario solar y lunar</h3><p>Consultá los horarios del Sol y la Luna, las fases principales, acercamientos, superlunas y eclipses, con información para tu ubicación.</p></div>
                    <div><h3>Explorá y aprendé</h3><p>Recorré el Sistema Solar en tres dimensiones y descubrí artículos, explicaciones interactivas, curiosidades y trivias.</p></div>
                    <div><h3>A tu manera</h3><p>Elegí los modos Básico, Fotográfico o Experto. Gran parte de las herramientas funciona sin conexión; el clima, los mapas y algunos contenidos requieren Internet.</p></div>
                </div>
            </section>
            <section class="card" aria-labelledby="app-screens-title">
                <h2 id="app-screens-title">Así se ve la aplicación</h2>
                <p>Capturas reales publicadas en Google Play. Deslizá para recorrerlas.</p>
                <?php renderAstronomyAndroidAppCarousel('app-screens-gallery', 'Capturas de la aplicación', astronomyAndroidAppScreenshots()); ?>
            </section>
            <section class="card" aria-labelledby="app-widgets-title">
                <h2 id="app-widgets-title">El cielo, también en tu pantalla de inicio</h2>
                <p>Sumá widgets lunares a la pantalla de inicio de Android: un reloj astronómico, la fase lunar y calendarios de fases, del Sol y de la Luna. Deslizá para conocerlos.</p>
                <?php renderAstronomyAndroidAppCarousel('app-widgets-gallery', 'Widgets de Android', astronomyAndroidAppWidgetImages()); ?>
            </section>
            <section class="card android-app-wear" aria-labelledby="app-wear-title">
                <div class="android-app-widget-copy">
                    <h2 id="app-wear-title">Información lunar en tu muñeca</h2>
                    <p>Elegí entre las dos carátulas lunares de Aquellas Lunas para Wear OS y consultá información de la Luna desde tu muñeca, en relojes compatibles.</p>
                    <p>También podés usar las complicaciones disponibles para mostrar datos astronómicos en otras carátulas que las admitan.</p>
                </div>
                <figure>
                    <img src="<?= $escape(versionedAssetUrl('assets/images/app-android/wear-os-watchfaces.webp')) ?>" alt="Las dos carátulas de Aquellas Lunas en dos relojes Wear OS completos, bajo un cielo estrellado." width="1254" height="1254" loading="lazy">
                    <figcaption>Dos carátulas e información lunar para Wear OS compatible.</figcaption>
                </figure>
            </section>
            <section class="card" aria-labelledby="app-download-title">
                <h2 id="app-download-title">Llevá Aquellas Lunas con vos</h2>
                <p class="android-app-benefits">Gratis · Sin registro · Sin publicidad</p>
                <?php renderAstronomyGooglePlayLink('page_footer', '', $promotion); ?>
                <p><small>Google Play y su logotipo son marcas de Google LLC.</small></p>
            </section>
        </div>
    </main>
    <?php renderAstronomySiteFooter(); ?>
</body>
</html>
