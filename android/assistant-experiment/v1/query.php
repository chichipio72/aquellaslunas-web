<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (!isset($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) !== 'on')) {
    http_response_code(404);
    echo '{"schema_version":1,"request_id":null,"error":"access_denied"}';
    exit;
}

require_once dirname(__DIR__, 3) . '/includes/assistant/mobile.php';
header('X-Assistant-Behavior: '.ASSISTANT_MOON_BEHAVIOR_REVISION);
header('X-Assistant-Capabilities: '.ASSISTANT_CAPABILITIES_REVISION);

$id = null;
$respond = static function (int $status, string $error) use (&$id): never {
    http_response_code($status);
    echo assistantJson(['schema_version'=>1, 'request_id'=>$id, 'error'=>$error]);
    exit;
};

try {
    $mobile = assistantMobileConfig();
    if (!assistantMobileAccess($mobile, (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''), time())) {
        $respond(404, 'access_denied');
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') $respond(415, 'invalid_request');
    $bytes = file_get_contents('php://input', false, null, 0, 16385);
    if ($bytes === false || strlen($bytes) > 16384) $respond(413, 'invalid_request');
    $input = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input)) $respond(400, 'invalid_request');
    $request = assistantMobileRequest($input);
    $id = $request['request_id'];
    $request['body_hash']=hash('sha256',$bytes);
    echo assistantJson(assistantMobileRun($request,$mobile,assistantMobilePrompts()->version()));
} catch (InvalidArgumentException | JsonException $exception) {
    $code = $exception->getMessage();
    $respond($code === 'idempotency_conflict' ? 409 : 422, in_array($code,
        ['idempotency_conflict', 'client_unsupported', 'invalid_observer', 'invalid_timezone', 'instant_outside_domain'], true) ? $code : 'invalid_request');
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    if (in_array($code,['continuation_expired','continuation_not_found'],true)) {
        $respond($code==='continuation_expired'?410:404,$code==='continuation_expired'?$code:'access_denied');
    }
    if ($code === 'request_already_in_progress') header('Retry-After: 4');
    $respond($code === 'request_already_in_progress' ? 429 : 503, in_array($code,
        ['experimental_budget_exhausted', 'request_already_in_progress', 'price_or_model_not_approved', 'generation_disabled'], true) ? $code : 'temporarily_unavailable');
}
