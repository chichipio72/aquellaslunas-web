<?php
declare(strict_types=1);
define('STORE_ADMIN_LOGIN_PATH', '../login.php');
require_once __DIR__.'/../../includes/widget-photos-admin.php';
require_once __DIR__.'/../../includes/widget-photo-publications-view.php';
require_once __DIR__.'/../../includes/store-admin-navigation.php';
require_once __DIR__.'/../../includes/asset-url.php';
require_once __DIR__.'/../../includes/favicon-links.php';
widgetPhotoAdminBoot(false);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); http_response_code(405); exit; }
$html = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$state = null; $error = null;
try { $state = widgetPhotoLibrary()->overview(widgetPhotoRequestedPage($_GET['page'] ?? '1')); }
catch (Throwable) { http_response_code(503); $error = 'La biblioteca todavía no está preparada. Revisá la base de datos y la carpeta privada antes de cargar fotografías.'; }
$publicationState = null;
try {
    $db = getWebDatabaseConnection();
    if (widgetPublicationsReady($db)) $publicationState = (new WidgetPhotoPublications($db))->overview(widgetPhotoRequestedPage($_GET['history_page'] ?? '1'), null, widgetPhotoRequestedPage($_GET['plan_page'] ?? '1'));
} catch (Throwable) { /* Preserve the stage-one gallery when publications are not prepared. */ }
$publicationFlash = $_SESSION['widget_publication_flash'] ?? null; unset($_SESSION['widget_publication_flash']);
$processor = widgetPhotoProcessorAvailable(); $csrf = storeAdminCsrfToken();
?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive">
<title>Fotografías del widget · Aquellas Lunas</title><?php renderFaviconLinks('../../'); ?>
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/styles.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/android-admin.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('admin/contenidos/editor.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('admin/widget-photos/photos.css')) ?>">
<script src="<?= $html('../../'.versionedAssetUrl('admin/widget-photos/photos.js')) ?>" defer></script>
</head><body class="store-admin widget-photos-page"><?php renderStoreAdminNavigation('widget_photos', 'Fotografías del widget'); ?>
<main class="store-admin-main android-admin" data-widget-photos data-csrf="<?= $html($csrf) ?>">
<section class="card"><h2>Fotografías del widget</h2><p>Biblioteca privada e independiente de las galerías. Activar una fotografía la habilita para la selección. La publicación vigente se gestiona por separado.</p>
<p data-photo-stats><?php if ($state !== null): ?><?= $html($state['stats']['active']) ?> disponibles · <?= $html($state['stats']['inactive']) ?> inactivas · <?= $html($state['stats']['total']) ?> en total · <?= $html($state['stats']['size_text']) ?> utilizados<?php endif; ?></p>
<p role="status" data-library-status><?= $html($error ?? (isset($_GET['saved']) ? 'Cambio guardado.' : '')) ?></p></section>
<div data-publications-panel><?php widgetPublicationPanel($publicationState, $csrf, $publicationFlash); ?></div>
<section class="card"><h2>Cargar fotografías</h2><p id="photo-upload-help">JPEG, PNG o WebP, hasta <?= $html(widgetPhotoSizeText(widgetPhotoUploadLimit())) ?> por archivo en este servidor. Se conservan las marcas de agua y la imagen completa, con un máximo de 1080 × 1920 píxeles, sin ampliación. Sólo se guardan versiones WebP optimizadas.</p>
<?php if (!$processor): ?><p role="alert">El procesamiento de imágenes no está disponible en este servidor.</p><?php endif; ?>
<form data-upload-form class="store-admin-form android-admin__form" data-ready="<?= $state !== null && $processor ? 'true' : 'false' ?>" data-limit="<?= $html(widgetPhotoUploadLimit()) ?>">
<label for="widget-photo-files">Seleccionar fotografías</label><input id="widget-photo-files" type="file" accept="image/jpeg,image/png,image/webp" multiple data-photo-files <?= $state === null || !$processor ? 'disabled' : '' ?>>
<div class="editor-photo-dropzone" data-photo-dropzone tabindex="0" role="button" aria-describedby="photo-upload-help"><strong>Arrastrá tus fotografías acá</strong><span>o usá el selector de archivos.</span></div>
<button class="button" type="submit" data-upload-button disabled>Cargar fotografías</button>
<noscript><p>La carga por lotes y su progreso requieren JavaScript. La consulta de imágenes y los cambios de disponibilidad siguen funcionando.</p></noscript>
</form><p class="editor-photo-upload__status" data-upload-status role="status"></p><ol class="editor-photo-results" data-upload-results></ol></section>
<section class="card"><h2>Biblioteca</h2><p data-gallery-empty <?= !empty($state['photos']) ? 'hidden' : '' ?>><?= $state === null ? 'La biblioteca no se puede consultar por el momento.' : 'Todavía no hay fotografías en esta biblioteca.' ?></p>
<div class="widget-photo-grid" data-photo-gallery>
<?php foreach ($state['photos'] ?? [] as $photo): ?>
<article class="widget-photo-card" data-photo-id="<?= $html($photo['id']) ?>">
<a class="widget-photo-preview" href="image.php?id=<?= $html($photo['id']) ?>&amp;variant=full" data-photo-enlarge data-photo-name="<?= $html($photo['name']) ?>"><img src="image.php?id=<?= $html($photo['id']) ?>&amp;variant=thumb" alt="<?= $html($photo['name']) ?>" loading="lazy" decoding="async"></a>
<h3><?= $html($photo['name']) ?></h3><p><?= $html($photo['width'].' × '.$photo['height'].' · '.$photo['size_text']) ?></p><p class="store-admin-status"><?= $photo['active'] ? 'Activa' : 'Inactiva' ?></p>
<div class="widget-photo-actions">
<form method="post" action="api.php" data-photo-action><input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>"><input type="hidden" name="photo_id" value="<?= $html($photo['id']) ?>"><input type="hidden" name="action" value="availability"><input type="hidden" name="active" value="<?= $photo['active'] ? '0' : '1' ?>"><button class="editor-button"><?= $photo['active'] ? 'Desactivar' : 'Activar' ?></button></form>
<form method="post" action="api.php" data-photo-action data-photo-delete data-photo-name="<?= $html($photo['name']) ?>"><input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>"><input type="hidden" name="photo_id" value="<?= $html($photo['id']) ?>"><input type="hidden" name="action" value="delete"><noscript><label><input type="checkbox" name="confirm" value="yes" required>Confirmar</label></noscript><button class="editor-button">Eliminar</button></form>
</div></article><?php endforeach; ?></div>
<nav class="widget-photo-actions" aria-label="Páginas de fotografías" data-photo-pagination><?php if ($state !== null): ?>
<?php if ($state['page'] > 1): ?><a class="editor-button" href="?page=<?= $html($state['page'] - 1) ?>">Anterior</a><?php endif; ?><span>Página <?= $html($state['page']) ?> de <?= $html($state['pages']) ?></span><?php if ($state['page'] < $state['pages']): ?><a class="editor-button" href="?page=<?= $html($state['page'] + 1) ?>">Siguiente</a><?php endif; ?><?php endif; ?></nav>
</section>
<section class="card" data-pending-section <?= empty($state['pending_deletions']) ? 'hidden' : '' ?>><h2>Eliminaciones pendientes</h2><p>Estas fotografías ya no están disponibles. Reintentá para terminar de liberar su espacio.</p><div data-pending-deletions><?php foreach ($state['pending_deletions'] ?? [] as $photo): ?><form method="post" action="api.php" class="widget-photo-actions" data-photo-action><input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>"><input type="hidden" name="photo_id" value="<?= $html($photo['id']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="confirm" value="yes"><span><?= $html($photo['original_name']) ?></span><button class="editor-button">Completar eliminación</button></form><?php endforeach; ?></div></section>
<dialog class="editor-image-dialog widget-photo-dialog" data-photo-dialog aria-labelledby="photo-dialog-title"><div class="editor-image-dialog__heading"><h2 id="photo-dialog-title"></h2><button type="button" class="editor-button" data-close-dialog>Cerrar</button></div><img alt="" data-full-photo></dialog>
<dialog class="editor-image-dialog editor-confirm-dialog" data-delete-dialog aria-labelledby="photo-delete-title"><h2 id="photo-delete-title">Eliminar fotografía</h2><p data-delete-message></p><div class="editor-confirm-dialog__actions"><button type="button" class="editor-button" data-cancel-delete>Cancelar</button><button type="button" class="editor-button" data-confirm-delete>Eliminar definitivamente</button></div></dialog>
</main></body></html>
