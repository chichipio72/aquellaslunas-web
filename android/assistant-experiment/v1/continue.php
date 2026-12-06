<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||strtolower($_SERVER['HTTPS']??'')!=='on') {
    http_response_code(404);echo '{"schema_version":1,"error":"access_denied"}';exit;
}
require_once dirname(__DIR__,3).'/includes/assistant/mobile.php';
require_once dirname(__DIR__,3).'/includes/assistant/registry-service.php';
header('X-Assistant-Capabilities: '.ASSISTANT_CAPABILITIES_REVISION);
try {
    $mobile=assistantMobileConfig();
    if (!assistantMobileAccess($mobile,(string)($_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??''),time())) {
        http_response_code(404);echo '{"schema_version":1,"error":"access_denied"}';exit;
    }
    if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]))!=='application/json') throw new InvalidArgumentException('invalid_continuation');
    $bytes=file_get_contents('php://input',false,null,0,8193);
    if ($bytes===false||strlen($bytes)>8192) {http_response_code(413);echo '{"schema_version":1,"error":"invalid_continuation"}';exit;}
    $input=json_decode($bytes,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new InvalidArgumentException('invalid_continuation');
    $repo=assistantRegistryRuntime($mobile);
    if($repo?->find($input['request_id'])['redacted_at_utc']??null)throw new RuntimeException('record_redacted');
    $reply=assistantMobileContinuations()->continue($input,assistantContinuationBinding($mobile));
    if($repo!==null)$repo->continuation($input['request_id'],$reply);
    if (($reply['status']??null)==='pending') {http_response_code(202);header('Retry-After: 2');}
    echo assistantJson($reply);
} catch (InvalidArgumentException|JsonException $error) {
    $code=$error->getMessage();http_response_code($code==='idempotency_conflict'?409:422);
    echo assistantJson(['schema_version'=>1,'error'=>in_array($code,['idempotency_conflict','task_not_recoverable','continuation_limit'],true)?$code:'invalid_continuation']);
} catch (Throwable $error) {
    $expired=in_array($error->getMessage(),['continuation_expired','record_redacted'],true);$missing=$error->getMessage()==='continuation_not_found';
    http_response_code($expired?410:($missing?404:503));
    echo assistantJson(['schema_version'=>1,'error'=>$expired?$error->getMessage():($missing?'access_denied':'temporarily_unavailable')]);
}
