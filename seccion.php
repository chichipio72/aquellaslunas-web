<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/api-client.php';

// El encabezado contiene ubicación y hora personalizadas. Los índices de grupo
// no pueden compartirse entre visitantes ni reutilizar una variante anterior.
sendDynamicNoCacheHeaders();

$requestedGroup = $_GET['grupo'] ?? 'explore';
$groupId = is_string($requestedGroup) ? $requestedGroup : '';
$menu = astronomySiteMenuLoad();
$validGroup = $groupId !== 'home' && (isset(astronomyNavigationDestinations()[$groupId]) || isset($menu['groups'][$groupId]));
if (!$validGroup) http_response_code(404);
$label = $validGroup ? astronomyNavigationGroupLabel($groupId) : 'Sección no disponible';
$tools = astronomyNavigationTools();
$groupTools = array_filter($tools, static fn(array $tool): bool => $tool['group_id'] === $groupId);
$descriptions = [
    'events' => 'Consultá el cielo y los próximos acontecimientos desde tu ubicación.',
    'explore' => 'Herramientas y experiencias para descubrir, entender y fotografiar el cielo.',
    'configuration' => 'Prepará Aquellas Lunas para tu lugar y tu forma de observar.',
    'about' => 'Conocé el proyecto, sus posibilidades y las fuentes que lo hacen posible.',
];
$pageSeo = aquellasLunasSeoPage($label, $descriptions[$groupId] ?? 'Explorá las herramientas de Aquellas Lunas.', '/seccion.php?grupo=' . rawurlencode($groupId));
if (!$validGroup) $pageSeo['robots'] = 'noindex, follow';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php renderSeoHead($pageSeo); ?>
    <?php renderAnalyticsTracking(); ?>
    <?php renderFaviconLinks(); ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(versionedAssetUrl('assets/css/styles.css'), ENT_QUOTES, 'UTF-8') ?>">
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/location.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/navigation-indicator.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navigation-indicator.php'; ?>
    <?php renderAstronomySiteHeader('', null, '', $validGroup ? $groupId : 'explore'); ?>
    <main class="page"><div class="container navigation-index">
        <section class="card navigation-index__heading"><h1><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></h1><p><?= htmlspecialchars($validGroup ? ($descriptions[$groupId] ?? 'Elegí una herramienta para continuar.') : 'La sección solicitada no existe. Podés continuar desde la navegación principal.', ENT_QUOTES, 'UTF-8') ?></p></section>
        <?php if ($validGroup): ?>
        <div class="navigation-index__grid"><?php foreach ($groupTools as $tool) renderAstronomyNavigationCard($tool); ?></div>
        <?php if ($groupTools === []): ?><section class="card"><p>No hay herramientas visibles en esta sección por el momento.</p></section><?php endif; ?>
        <?php if ($groupId === 'configuration'): ?>
        <section class="card navigation-personalization"><h2>Accesos rápidos</h2><p>Personalizá los favoritos que se muestran en pantallas anchas. Se guardan en este navegador.</p><button type="button" class="navigation-control" data-favorites-open hidden>Editar favoritos</button><noscript><p>Activá JavaScript para personalizar los favoritos.</p></noscript></section>
        <?php endif; ?>
        <?php if ($groupId === 'about'): ?>
        <section class="card" id="instalar-y-usar" data-install-guide aria-labelledby="install-guide-title">
            <h2 id="install-guide-title">Instalar y usar la aplicación</h2>
            <p data-install-guide-copy>Aquellas Lunas también se puede usar desde el navegador. Las opciones para instalarla o agregarla a la pantalla de inicio dependen de tu dispositivo y navegador.</p>
            <p data-install-guide-help></p>
            <button type="button" class="navigation-control" data-install-trigger data-install-source="about" hidden>Ver opciones de instalación</button>
            <noscript><p>Activá JavaScript para consultar las opciones disponibles en este navegador.</p></noscript>
        </section>
        <?php endif; ?>
        <?php if ($groupId === 'explore'): foreach ($menu['groups'] as $extraId => $extraGroup): if (isset(astronomyNavigationDestinations()[$extraId])) continue;
            $extraTools = array_filter($tools, static fn(array $tool): bool => $tool['group_id'] === $extraId);
            if ($extraTools === []) continue; ?>
        <section class="card navigation-index__heading"><h2><a href="<?= htmlspecialchars(astronomyNavigationGroupUrl($extraId), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($extraGroup['label'], ENT_QUOTES, 'UTF-8') ?> →</a></h2></section>
        <div class="navigation-index__grid"><?php foreach ($extraTools as $tool) renderAstronomyNavigationCard($tool); ?></div>
        <?php endforeach; endif; ?>
        <?php endif; ?>
    </div></main>
    <?php renderAstronomySiteFooter(); ?>
</body>
</html>
