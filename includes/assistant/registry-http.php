<?php
declare(strict_types=1);
require_once __DIR__.'/registry-service.php';
function assistantRegistryHttpError(Throwable $error): never
{
    $code=$error->getMessage();
    $status=match($code){
        'record_not_found'=>404,'record_redacted'=>410,
        'idempotency_conflict','outcome_revision_conflict','continuation_not_recorded','materialization_not_ready'=>409,
        default=>$error instanceof InvalidArgumentException||$error instanceof JsonException?422:503};
    if(!in_array($code,['record_not_found','record_redacted','idempotency_conflict','outcome_revision_conflict','continuation_not_recorded','materialization_not_ready','outcome_not_expected','installation_required','invalid_installation','registry_unavailable','unverified_presented_reference','unverified_execution','missing_execution'],true))$code=$status===422?'invalid_registration':'registry_unavailable';
    http_response_code($status);echo assistantJson(['schema_version'=>1,'error'=>$code]);exit;
}
function assistantRegistryHttp(string $method): array
{
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
    if(($_SERVER['REQUEST_METHOD']??'')!==$method||strtolower($_SERVER['HTTPS']??'')!=='on') {
        http_response_code(404);echo '{"schema_version":1,"error":"access_denied"}';exit;
    }
    $mobile=assistantMobileConfig();
    if(!assistantMobileAccess($mobile,(string)($_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??''),time())) {
        http_response_code(404);echo '{"schema_version":1,"error":"access_denied"}';exit;
    }
    $repo=assistantRegistryRuntime($mobile);if($repo===null)throw new RuntimeException('registry_unavailable');
    $installation=assistantInstallationHash($_SERVER['HTTP_X_ASSISTANT_INSTALLATION']??null);
    $ledger=new AssistantLedger(ASSISTANT_MOBILE_LEDGER,$mobile['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD,ASSISTANT_MOBILE_PRIOR_NANO_USD);
    return [$mobile,$repo,$installation,$ledger];
}
