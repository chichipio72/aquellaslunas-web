<?php
declare(strict_types=1);
ini_set('display_errors', '0');
define('STORE_ADMIN_LOGIN_PATH', '../login.php');
require_once __DIR__.'/../../includes/widget-photos-admin.php';
widgetPhotoAdminBoot(false);
try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD'); throw new WidgetPhotoException('method_not_allowed', 'Método no permitido.', 405);
    }
    $id = widgetPhotoId($_GET['id'] ?? null); $variant = $_GET['variant'] ?? 'full';
    if (!is_string($variant)) throw new WidgetPhotoException('invalid_variant', 'Variante inválida.');
    session_write_close();
    $image = widgetPhotoLibrary()->image($id, $variant);
    $stream = fopen($image['path'], 'rb');
    if ($stream === false) throw new WidgetPhotoException('not_found', 'La imagen no está disponible.', 404);
    header('Content-Type: image/webp');
    header('Content-Disposition: inline; filename="widget-photo-'.$id.'.webp"');
    header('Content-Length: '.fstat($stream)['size']);
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') fpassthru($stream);
    fclose($stream);
} catch (Throwable $error) { widgetPhotoAdminError($error); }
