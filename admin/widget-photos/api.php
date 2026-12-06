<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__.'/../../includes/widget-photos-admin.php';
widgetPhotoAdminBoot();
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new WidgetPhotoException('method_not_allowed', 'Método no permitido.', 405);
    }
    if ($method === 'POST') widgetPhotoPostGuard(8192);
    $page = widgetPhotoRequestedPage($_GET['page'] ?? '1');
    session_write_close();
    $library = widgetPhotoLibrary();
    if ($method === 'POST') {
        $id = widgetPhotoId($_POST['photo_id'] ?? null);
        $action = $_POST['action'] ?? null;
        if ($action === 'availability' && in_array($_POST['active'] ?? null, ['0', '1'], true)) {
            $library->setActive($id, $_POST['active'] === '1');
        } elseif ($action === 'delete') {
            if (($_POST['confirm'] ?? null) !== 'yes') throw new WidgetPhotoException('confirmation_required', 'Confirmá la eliminación de esta fotografía.', 403);
            $library->delete($id);
        } else throw new WidgetPhotoException('invalid_action', 'La acción no es válida.');
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header('Location: index.php?saved=1', true, 303); exit;
        }
    }
    widgetPhotoJson(200, $library->overview($page));
} catch (Throwable $error) { widgetPhotoAdminError($error); }
