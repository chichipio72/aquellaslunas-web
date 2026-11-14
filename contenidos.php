<?php

require_once __DIR__ . '/includes/api-client.php';
require_once __DIR__ . '/includes/location-context.php';
require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';
require_once __DIR__ . '/includes/current-datetime.php';
require_once __DIR__ . '/includes/site-sections.php';
require_once __DIR__ . '/includes/asset-url.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/content-system.php';

sendDynamicNoCacheHeaders();
$adminPreview = astronomyContentAdminPreviewEnabled();
$contentEnabled = isContentEnabled();
if (!$contentEnabled && !$adminPreview) {
    http_response_code(404);
    exit;
}

$catalog = astronomyLoadContentCatalog();
$rawSearchQuery = $_GET['q'] ?? '';
$searchQuery = is_string($rawSearchQuery) ? astronomyContentSearchLimitQuery($rawSearchQuery) : '';
$topicValue = $_GET['topic'] ?? '';
$topic = is_string($topicValue) && isset(astronomyContentTopics()[$topicValue]) ? $topicValue : '';
$invalidTopic = $topicValue !== '' && $topic === '';
if ($invalidTopic) http_response_code(404);
$articles = $invalidTopic ? [] : astronomyContentSearchArticles(astronomyContentTopicFilter(astronomyContentVisibleArticles($catalog), $topic), $searchQuery);
$location = astronomyLocationContext();
$now = get_current_datetime($location['timezone']);
$pageSeo = aquellasLunasSeoPage(
    'Contenidos | Aquellas Lunas',
    'Artículos para comprender y disfrutar la Luna y el cielo.',
    '/contenidos.php',
    'collection'
);
$pageSeo['robots'] = $searchQuery === '' && $topic === '' && !$invalidTopic ? 'index, follow' : 'noindex, follow';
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
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/protected-photos.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <script src="<?= htmlspecialchars(versionedAssetUrl('assets/js/navigation-indicator.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</head>
<body>
    <?php require __DIR__ . '/includes/navigation-indicator.php'; ?>
    <?php renderAstronomyDebugClock($now); ?>
    <?php renderAstronomySiteHeader('content', $location); ?>
    <main class="page"><div class="container public-page-container content-container">
        <header class="hero">
            <p class="eyebrow">PARA SEGUIR DESCUBRIENDO</p>
            <h1>Contenidos</h1>
            <p>Artículos para comprender y disfrutar la Luna y el cielo.</p>
            <?php if (!$contentEnabled && $adminPreview): ?><p class="status-info">La sección pública de contenidos está deshabilitada en la configuración del sitio.</p><?php endif; ?>
        </header>
        <form class="content-search" method="get" action="contenidos.php" role="search">
            <?php if ($topic !== ''): ?>
                <input type="hidden" name="topic" value="<?= htmlspecialchars($topic, ENT_QUOTES, 'UTF-8') ?>">
                <p> Tema: <strong><?= htmlspecialchars(astronomyContentTopics()[$topic], ENT_QUOTES, 'UTF-8') ?></strong> · <a class="content-card__read-link" href="<?= htmlspecialchars(astronomyContentTopicUrl('', $searchQuery), ENT_QUOTES, 'UTF-8') ?>">Quitar filtro</a></p>
            <?php elseif ($invalidTopic): ?><p>El tema solicitado no está disponible.</p><?php endif; ?>
            <label for="content-search-query">Buscar en contenidos</label>
            <div class="content-search__controls">
                <input id="content-search-query" name="q" type="search" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>" maxlength="120" placeholder="Buscar en contenidos..." autocomplete="off">
                <button type="submit">Buscar</button>
                <?php if ($searchQuery !== ''): ?><a href="<?= htmlspecialchars(astronomyContentTopicUrl($topic), ENT_QUOTES, 'UTF-8') ?>">Limpiar</a><?php endif; ?>
            </div>
        </form>
        <section class="content-index" aria-label="Artículos">
            <?php foreach ($articles as $article): ?>
                <?php renderAstronomyContentIndexCard($article, $topic, $searchQuery); ?>
            <?php endforeach; ?>
            <?php if ($articles === [] && $searchQuery !== '' && !astronomyContentDebugEnabled()): ?><div class="card content-search-empty"><p>No encontramos contenidos relacionados con “<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>”.</p></div><?php endif; ?>
            <?php if ($articles === [] && $searchQuery === '' && !astronomyContentDebugEnabled()): ?><div class="card content-search-empty"><p>No hay artículos disponibles por el momento.</p></div><?php endif; ?>
            <?php if (astronomyContentDebugEnabled()): ?><?php foreach ($catalog['diagnostics'] as $diagnostic): ?><?php renderAstronomyContentDiagnostic($diagnostic); ?><?php endforeach; ?><?php endif; ?>
            <?php if (astronomyContentDebugEnabled()): ?><?php foreach ($catalog['warnings'] as $warning): ?><?php renderAstronomyContentWarning($warning); ?><?php endforeach; ?><?php endif; ?>
        </section>
    </div></main>
    <?php renderAstronomySiteFooter(); ?>
</body>
</html>
