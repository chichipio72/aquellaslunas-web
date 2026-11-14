<?php

declare(strict_types=1);

define('STORE_ADMIN_LOGIN_PATH', '../login.php');
require_once __DIR__ . '/../../includes/store-admin-auth.php';
require_once __DIR__ . '/../../includes/store-admin-navigation.php';
require_once __DIR__ . '/../../includes/asset-url.php';
require_once __DIR__ . '/../../includes/favicon-links.php';
sendStoreAdminHeaders();
startStoreAdminSession();
requireStoreAdminAuthentication();
require_once __DIR__ . '/../../includes/web-database.php';
require_once __DIR__ . '/../../includes/android/repository.php';

$html = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$posted = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$zone = new DateTimeZone('America/Argentina/Buenos_Aires');
$localDate = static fn(string $utc): string => (new DateTimeImmutable($utc))->setTimezone($zone)->format('Y-m-d\TH:i');
$errors = [];
$repository = null;
$state = ['config_revision' => 0, 'notices_revision' => 0];
$config = null;
$history = $notices = [];
$editing = null;
$draft = null;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'POST') {
        if (strlen($_SERVER['CONTENT_LENGTH'] ?? '') > 10 || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
            throw new InvalidArgumentException('El formulario supera el tamaño permitido.');
        }
        if (!storeAdminCsrfIsValid($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            throw new InvalidArgumentException('La sesión expiró o el token CSRF no es válido. Recargá la página.');
        }
    } elseif ($method !== 'GET') {
        header('Allow: GET, POST');
        http_response_code(405);
        throw new InvalidArgumentException('Método no permitido.');
    }
    $repository = new AndroidRepository(getWebDatabaseConnection());
    $state = $repository->state();
    if ($method === 'POST') {
        $expected = androidPositiveInt($posted('expected_revision'), true);
        $action = $posted('action');
        if ($action === 'comments') {
            $settings = androidConfigSettings($repository->config());
            $settings['comments']['enabled'] = $posted('comments_enabled') === '1';
            $repository->publishConfig($settings, $expected);
        } elseif ($action === 'config') {
            $settings = ['compatibility' => ['min_version_code' => androidPositiveInt($posted('min_version_code'))],
                'weather' => ['mode' => $posted('weather_mode'), 'automatic_proxy_fallback' => $posted('fallback') === '1'],
                'play_review' => ['enabled' => $posted('play_review') === '1'],
                'comments' => $state['config_revision'] > 0 ? $repository->config()['comments'] : ['enabled' => true]];
            $repository->publishConfig($settings, $expected);
        } elseif ($action === 'restore') {
            $revision = androidPositiveInt($posted('restore_revision'));
            $repository->publishConfig(androidConfigSettings($repository->config($revision)), $expected, $revision);
        } elseif ($action === 'notice') {
            $url = trim($posted('link_url'));
            $input = ['title' => $posted('title'), 'text' => $posted('text'), 'active' => $posted('active') === '1',
                'audience' => $posted('audience'), 'starts_at' => androidAdminDate($posted('starts_at')),
                'ends_at' => androidAdminDate($posted('ends_at')),
                'link' => $url === '' && trim($posted('link_label')) === '' ? null : ['url' => $url, 'label' => $posted('link_label')]];
            $repository->saveNotice($posted('id') === '' ? null : $posted('id'), $input, $expected);
        } elseif ($action === 'delete') {
            if ($posted('confirm_delete') !== '1') throw new InvalidArgumentException('Confirmá la eliminación del aviso.');
            $repository->deleteNotice($posted('id'), $expected);
        } else throw new InvalidArgumentException('La acción no es válida.');
        header('Location: index.php?saved=1', true, 303);
        exit;
    }
} catch (InvalidArgumentException $error) {
    if (http_response_code() !== 403 && http_response_code() !== 405) http_response_code(422);
    $errors[] = $error->getMessage();
    if ($posted('action') === 'notice') $draft = $_POST;
} catch (Throwable $error) {
    error_log('Android administration failed [type=' . get_debug_type($error) . '].');
    http_response_code(503);
    $errors[] = 'El módulo Android no está disponible. Comprobá la conexión y la migración de sus tablas.';
}

if ($repository !== null) try {
    $state = $repository->state();
    if ($state['config_revision'] > 0) $config = $repository->config();
    $history = $repository->history();
    $notices = $repository->notices();
    if (isset($_GET['edit'])) {
        foreach ($notices as $notice) if (is_string($_GET['edit']) && $notice['id'] === $_GET['edit']) $editing = $notice;
        if ($editing === null) { http_response_code(404); $errors[] = 'El aviso solicitado no existe.'; }
    }
} catch (Throwable) { $repository = null; }

$now = new DateTimeImmutable('now', $zone);
$form = $editing === null ? ['id' => '', 'title' => '', 'text' => '', 'audience' => 'debug', 'active' => true,
    'starts_at' => $now->format('Y-m-d\TH:i'), 'ends_at' => $now->modify('+7 days')->format('Y-m-d\TH:i'),
    'link_label' => '', 'link_url' => ''] : array_replace($editing, [
        'starts_at' => $localDate($editing['starts_at']), 'ends_at' => $localDate($editing['ends_at']),
        'link_label' => $editing['link']['label'] ?? '', 'link_url' => $editing['link']['url'] ?? '']);
if ($draft !== null) {
    foreach (['id', 'title', 'text', 'audience', 'starts_at', 'ends_at', 'link_label', 'link_url'] as $field) {
        $form[$field] = is_string($draft[$field] ?? null) ? $draft[$field] : '';
    }
    $form['active'] = ($draft['active'] ?? '') === '1';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive"><title>Android · Aquellas Lunas</title>
    <?php renderFaviconLinks('../../'); ?>
    <link rel="stylesheet" href="<?= $html('../../' . versionedAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../../' . versionedAssetUrl('assets/css/android-admin.css')) ?>">
</head>
<body class="store-admin">
<?php renderStoreAdminNavigation('android', 'Android'); ?>
<main class="store-admin-main android-admin">
    <section class="card" id="niveles"><h2>Niveles de uso</h2><p>Administrar funciones por nivel y filtros predeterminados de Eventos lunares.</p><a class="button" href="usage-policy.php">Administrar niveles de uso</a></section>

    <?php if ($errors !== [] || isset($_GET['saved'])): ?>
    <section class="card" aria-label="Resultado de la operación">
        <?php foreach ($errors as $error): ?><p class="api-error-notice" role="alert"><?= $html($error) ?></p><?php endforeach; ?>
        <?php if ($errors === []): ?><p class="status-info" role="status">Cambios guardados.</p><?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($repository !== null): ?>
    <section class="card" id="comentarios">
        <h2>Comentarios Android</h2>
        <form method="post" class="store-admin-form android-admin__form">
            <input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>">
            <input type="hidden" name="action" value="comments">
            <input type="hidden" name="expected_revision" value="<?= $html($state['config_revision']) ?>">
            <label class="android-admin__check"><input type="checkbox" role="switch" name="comments_enabled" value="1"<?= ($config['comments']['enabled'] ?? true) ? ' checked' : '' ?>> Habilitar comentarios</label>
            <p>Al deshabilitar, se bloquea toda la API de comentarios y se pausa FCM. Se conservan el historial, las credenciales y las preferencias. La administración sigue disponible.</p>
            <button class="button" type="submit"<?= $config === null ? ' disabled' : '' ?>>Guardar estado de comentarios</button>
        </form>
    </section>
    <section class="card">
        <h2>Configuración remota · revisión <?= $html($state['config_revision']) ?></h2>
        <p>La última configuración válida permanece hasta una nueva revisión. El intervalo de actualización es de una hora y no desactiva una contingencia.</p>
        <?php if ($config === null): ?><p class="status-info">Todavía no hay configuración publicada. Indicá la primera versión Android compatible y publicá la revisión inicial.</p><?php endif; ?>
        <form method="post" class="store-admin-form android-admin__form">
            <input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>">
            <input type="hidden" name="action" value="config">
            <input type="hidden" name="expected_revision" value="<?= $html($state['config_revision']) ?>">
            <label>Primera versión Android compatible (versionCode)
                <input type="number" name="min_version_code" min="1" max="2147483647" required value="<?= $html($config['compatibility']['min_version_code'] ?? '') ?>">
            </label>
            <label>Modo meteorológico
                <select name="weather_mode"><option value="direct"<?= ($config['weather']['mode'] ?? 'direct') === 'direct' ? ' selected' : '' ?>>Directo · Plan A</option><option value="proxy"<?= ($config['weather']['mode'] ?? '') === 'proxy' ? ' selected' : '' ?>>Proxy · forzar Plan B</option></select>
            </label>
            <label class="android-admin__check"><input type="checkbox" name="fallback" value="1"<?= ($config['weather']['automatic_proxy_fallback'] ?? true) ? ' checked' : '' ?>> Fallback automático al proxy en modo directo</label>
            <label class="android-admin__check"><input type="checkbox" name="play_review" value="1"<?= ($config['play_review']['enabled'] ?? false) ? ' checked' : '' ?>> Habilitar la futura solicitud de calificación de Google Play</label>
            <p>Forzar el proxy impide consultar directamente Open-Meteo, incluso si el hosting falla. La bandera de calificación no implementa por sí sola esa función en Android.</p>
            <button class="button" type="submit">Publicar nueva revisión</button>
        </form>
        <?php if ($history !== []): ?>
        <details><summary>Historial y reversión (últimas 100 revisiones)</summary>
        <div class="android-admin__list">
        <?php foreach ($history as $entry): ?>
            <form method="post" class="android-admin__history">
                <input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>">
                <input type="hidden" name="action" value="restore">
                <input type="hidden" name="expected_revision" value="<?= $html($state['config_revision']) ?>">
                <input type="hidden" name="restore_revision" value="<?= $html($entry['revision']) ?>">
                <span>Revisión <?= $html($entry['revision']) ?> · <?= $html(str_replace('T', ' ', $localDate($entry['issued_at_utc']))) ?> (Buenos Aires)<?= $entry['restored_from'] !== null ? ' · restaurada desde ' . $html($entry['restored_from']) : '' ?></span>
                <button class="button compact-secondary-button" type="submit">Restaurar como nueva revisión</button>
            </form>
        <?php endforeach; ?>
        </div></details>
        <?php endif; ?>
    </section>
    <section class="card" id="aviso">
        <h2><?= $form['id'] !== '' ? 'Editar aviso' : 'Nuevo aviso · Debug' ?></h2>
        <p>Fechas en Buenos Aires (UTC−3), con reloj real. Debug no es confidencial. Publicado incluye Debug y todas las versiones Google Play.</p>
        <form method="post" class="store-admin-form android-admin__form">
            <input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>">
            <input type="hidden" name="action" value="notice">
            <input type="hidden" name="id" value="<?= $html($form['id']) ?>">
            <input type="hidden" name="expected_revision" value="<?= $html($state['notices_revision']) ?>">
            <?php if ($form['id'] !== ''): ?><p>Identificador: <?= $html($form['id']) ?></p><?php endif; ?>
            <label>Título (hasta 120 caracteres)<input name="title" maxlength="120" required value="<?= $html($form['title']) ?>"></label>
            <label>Texto plano (hasta 2000 caracteres)<textarea name="text" maxlength="2000" rows="4" required><?= $html($form['text']) ?></textarea></label>
            <div class="android-admin__dates">
                <label>Inicio · Buenos Aires<input type="datetime-local" name="starts_at" required value="<?= $html($form['starts_at']) ?>"></label>
                <label>Fin · Buenos Aires<input type="datetime-local" name="ends_at" required value="<?= $html($form['ends_at']) ?>"></label>
            </div>
            <label>Visibilidad<select name="audience"><option value="debug"<?= $form['audience'] === 'debug' ? ' selected' : '' ?>>Debug</option><option value="all"<?= $form['audience'] === 'all' ? ' selected' : '' ?>>Publicado · Debug y Google Play</option></select></label>
            <label class="android-admin__check"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>> Aviso activo dentro de su vigencia</label>
            <label>Enlace HTTPS opcional<input type="url" name="link_url" maxlength="2048" value="<?= $html($form['link_url']) ?>"></label>
            <label>Texto del enlace (obligatorio si hay enlace)<input name="link_label" maxlength="80" value="<?= $html($form['link_label']) ?>"></label>
            <div class="android-admin__actions"><button class="button" type="submit">Guardar aviso</button><a class="button compact-secondary-button" href="index.php#aviso">Nuevo aviso</a></div>
        </form>
    </section>
    <section class="card">
        <h2>Avisos · revisión <?= $html($state['notices_revision']) ?></h2>
        <?php if ($notices === []): ?><p>No hay avisos. Una lista vacía válida retira los avisos anteriores del cliente cuando vuelva a sincronizar.</p><?php endif; ?>
        <div class="android-admin__list">
        <?php foreach ($notices as $notice): ?>
            <article class="android-admin__notice">
                <h3><?= $html($notice['title']) ?></h3>
                <p><?= $notice['audience'] === 'debug' ? 'Debug' : 'Publicado' ?> · <?= $notice['active'] ? 'Activo' : 'Inactivo' ?> · <?= $html($notice['id']) ?></p>
                <p><?= $html(str_replace('T', ' ', $localDate($notice['starts_at']))) ?> → <?= $html(str_replace('T', ' ', $localDate($notice['ends_at']))) ?> · Buenos Aires</p>
                <p class="android-admin__text"><?= $html($notice['text']) ?></p>
                <div class="android-admin__actions"><a class="button compact-secondary-button" href="?edit=<?= $html(rawurlencode($notice['id'])) ?>#aviso">Editar / publicar / desactivar</a></div>
                <form method="post" class="android-admin__delete">
                    <input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $html($notice['id']) ?>">
                    <input type="hidden" name="expected_revision" value="<?= $html($state['notices_revision']) ?>">
                    <label class="android-admin__check"><input type="checkbox" name="confirm_delete" value="1" required> Confirmo eliminar este aviso</label>
                    <button class="button compact-secondary-button" type="submit">Eliminar</button>
                </form>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</main>
</body></html>
