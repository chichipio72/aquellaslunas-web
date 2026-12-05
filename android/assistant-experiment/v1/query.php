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
    $budget = $mobile['budget_micro_usd'] ?? ASSISTANT_BUDGET_MICRO_USD;
    if (!is_int($budget)) $respond(503, 'generation_disabled');
    $ledger = new AssistantLedger(ASSISTANT_MOBILE_LEDGER, $budget, ASSISTANT_MOBILE_PRIOR_NANO_USD);
    $config = assistantPrivateConfig();
    $model = assistantConfiguredModel($mobile['model'] ?? $config['model']);
    $prices = $mobile['approved_prices'] ?? $config['approved_prices'];
    if ($config['openai_api_key'] === '' || !is_array($prices) || ($mobile['generation_enabled'] ?? false) !== true) {
        $respond(503, 'generation_disabled');
    }
    // The flags of the web laboratory and any public feature are independent of this authorized route.
    $generation = ['enabled'=>true, 'generation_enabled'=>true, 'model'=>$model, 'approved_prices'=>$prices];
    try { $catalog = assistantEditorialSnapshot(); }
    catch (Throwable) { $catalog = ['articles'=>[], 'topics'=>[], 'revision'=>'unavailable']; }
    $generated = assistantGenerate($generation, new AssistantOpenAI($config['openai_api_key']), $ledger, $id,
        $request['question'], $request['context'], $model, assistantArticleCandidates($catalog, $request['question']),
        $request['client'], $request['history'], hash('sha256', $bytes));
    echo assistantJson(assistantMobileResponse($request, $catalog, $generated, $ledger->summary()));
} catch (InvalidArgumentException | JsonException $exception) {
    $code = $exception->getMessage();
    $respond($code === 'idempotency_conflict' ? 409 : 422, in_array($code,
        ['idempotency_conflict', 'client_unsupported', 'invalid_observer', 'invalid_timezone', 'instant_outside_domain'], true) ? $code : 'invalid_request');
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    if ($code === 'request_already_in_progress') header('Retry-After: 4');
    $respond($code === 'request_already_in_progress' ? 429 : 503, in_array($code,
        ['experimental_budget_exhausted', 'request_already_in_progress', 'price_or_model_not_approved', 'generation_disabled'], true) ? $code : 'temporarily_unavailable');
}
