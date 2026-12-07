<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__.'/../../includes/widget-photos-admin.php';
require_once __DIR__.'/../../includes/widget-photo-publications-view.php';
require_once __DIR__.'/../../includes/web-database.php';
widgetPhotoAdminBoot();
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'GET') {
        if (($_GET['fragment'] ?? '') !== '1') { header('Location: index.php#publicaciones', true, 303); exit; }
        $csrf = storeAdminCsrfToken(); session_write_close();
        $db = getWebDatabaseConnection();
        $state = widgetPublicationsReady($db) ? (new WidgetPhotoPublications($db))->overview() : null;
        header('Content-Type: text/html; charset=utf-8'); widgetPublicationPanel($state, $csrf); exit;
    }
    widgetPhotoPostGuard(16384);
} catch (Throwable $error) { widgetPhotoAdminError($error); }
try {
    $id = widgetPhotoId($_POST['publication_id'] ?? null); $action = $_POST['action'] ?? '';
    $service = widgetPhotoPublications();
    $revision = null;
    if (in_array($action, ['edit','cancel'], true)) {
        if (!is_string($_POST['revision'] ?? null) || !preg_match('/\A[1-9][0-9]{0,8}\z/', $_POST['revision'])) throw new WidgetPhotoException('invalid_revision', 'La versión de la programación no es válida.');
        $revision = (int)$_POST['revision'];
    }
    if ($action === 'manual') {
        $duration = $_POST['duration'] ?? '';
        $end = $duration === 'fixed' ? widgetPublicationLocalInput($_POST['ends_at'] ?? null) : null;
        $service->save($id, widgetPhotoId($_POST['photo_id'] ?? null), 'manual', null, $end, $duration);
    } elseif (in_array($action, ['schedule','edit'], true)) {
        $service->save($id, widgetPhotoId($_POST['photo_id'] ?? null), 'scheduled', widgetPublicationLocalInput($_POST['starts_at'] ?? null), widgetPublicationLocalInput($_POST['ends_at'] ?? null), 'fixed', $revision);
    } elseif (in_array($action, ['cancel','finish'], true)) {
        if (($_POST['confirm'] ?? '') !== 'yes') throw new WidgetPhotoException('confirmation_required', 'Confirmá la finalización o cancelación.', 403);
        $action === 'cancel' ? $service->cancel($id, $revision) : $service->finish($id);
    } else throw new WidgetPhotoException('invalid_action', 'La acción no es válida.');
    $_SESSION['widget_publication_flash'] = ['message'=>'Publicación actualizada.'];
} catch (WidgetPhotoException $error) {
    $_SESSION['widget_publication_flash'] = ['message'=>$error->getMessage(),'error'=>true];
} catch (Throwable $error) {
    error_log('Widget photo publication unavailable ['.get_debug_type($error).'].');
    $_SESSION['widget_publication_flash'] = ['message'=>'No se pudo guardar. Revisá el estado antes de volver a intentar.','error'=>true];
}
session_write_close(); header('Location: index.php#publicaciones', true, 303); exit;
