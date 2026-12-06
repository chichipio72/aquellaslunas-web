<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__.'/../../includes/widget-photos-admin.php';
widgetPhotoAdminBoot();
$temporary = null;
try {
    widgetPhotoPostGuard(min(widgetPhotoIniBytes((string) ini_get('post_max_size')), STORE_PHOTO_UPLOAD_MAX_BYTES + 65536));
    $upload = $_FILES['photo'] ?? null;
    if (!is_array($upload) || !is_string($upload['name'] ?? null) || !is_string($upload['tmp_name'] ?? null)
        || !is_int($upload['error'] ?? null) || !is_int($upload['size'] ?? null)) throw new WidgetPhotoException('invalid_upload', 'Seleccioná una fotografía por envío.');
    if ($upload['error'] !== UPLOAD_ERR_OK) throw new WidgetPhotoException('upload_failed', 'La transferencia no se completó o supera el límite del servidor.');
    if (!is_uploaded_file($upload['tmp_name'])) throw new WidgetPhotoException('invalid_upload', 'La carga no es válida.');
    $temporary = $upload['tmp_name'];
    session_write_close();
    $library = widgetPhotoLibrary();
    $result = $library->ingest($upload);
    // The source never enters the library; remove PHP's temporary upload before acknowledging success.
    if (is_file($temporary)) unlink($temporary);
    $temporary = null;
    widgetPhotoJson(200, ['status' => $result['status'], 'photo' => widgetPhotoPresentation($result['photo']), 'stats' => $library->overview()['stats']]);
} catch (Throwable $error) {
    if (is_string($temporary) && is_file($temporary)) unlink($temporary);
    widgetPhotoAdminError($error);
}
