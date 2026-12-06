<?php
declare(strict_types=1);
require_once __DIR__.'/store-admin-auth.php';
require_once __DIR__.'/widget-photos.php';

function widgetPhotoJson(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function widgetPhotoAdminBoot(bool $json = true): void
{
    sendStoreAdminHeaders();
    header('X-Content-Type-Options: nosniff');
    startStoreAdminSession();
    if ($json && !storeAdminIsAuthenticated()) widgetPhotoJson(401, ['error' => 'session_required', 'message' => 'La sesión administrativa venció. Volvé a ingresar.']);
    if (!$json) requireStoreAdminAuthentication();
}

function widgetPhotoPostGuard(int $maxBytes): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new WidgetPhotoException('method_not_allowed', 'Método no permitido.', 405);
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxBytes) throw new WidgetPhotoException('request_too_large', 'La carga supera el límite del servidor.', 413);
    if (!storeAdminCsrfIsValid($_POST['csrf_token'] ?? null)) throw new WidgetPhotoException('csrf_invalid', 'La sesión de este formulario venció. Recargá la página.', 403);
}

function widgetPhotoAdminError(Throwable $error): never
{
    if ($error instanceof WidgetPhotoException) widgetPhotoJson($error->status, ['error' => $error->reason, 'message' => $error->getMessage()]);
    error_log('Widget photo library unavailable ['.get_debug_type($error).'].');
    widgetPhotoJson(503, ['error' => 'storage_unavailable', 'message' => 'La biblioteca no está disponible. Revisá su preparación y volvé a intentar.']);
}

function widgetPhotoRequestedPage(mixed $page): int
{
    if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,5}\z/', $page)) throw new WidgetPhotoException('invalid_page', 'La página no es válida.');
    return (int) $page;
}
