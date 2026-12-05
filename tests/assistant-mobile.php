<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/assistant/mobile.php';

function mobileCheck(bool $ok, string $why): void { if (!$ok) throw new RuntimeException($why); }
function mobileReject(Closure $action, string $why): void {
    try { $action(); } catch (Throwable $e) { mobileCheck($e->getMessage() === $why, $e->getMessage()); return; }
    throw new RuntimeException("Accepted forbidden case: $why");
}

$code = str_repeat('a', 64);
$config = ['enabled'=>true, 'access_sha256'=>hash('sha256', $code), 'access_expires_at'=>200];
mobileCheck(assistantMobileAccess($config, 'Bearer '.$code, 199), 'valid access');
mobileCheck(!assistantMobileAccess($config, 'Bearer '.$code, 200), 'expired access');
mobileCheck(!assistantMobileAccess($config, 'Bearer '.str_repeat('b', 64), 199), 'wrong access');
mobileCheck(!assistantMobileAccess($config + [], '', 199), 'anonymous access');

$wire = ['schema_version'=>1, 'request_id'=>str_repeat('1', 32), 'question'=>'¿Y mañana?',
    'context'=>['reference_instant'=>'2026-12-05T20:00:00Z', 'observer'=>['latitude'=>-34.6, 'longitude'=>-58.4,
        'elevation_meters'=>25, 'timezone'=>'America/Argentina/Buenos_Aires']],
    'history'=>[['question'=>'¿A qué hora sale la Luna hoy?', 'answer'=>'Salida de la Luna: 23:30.']],
    'client'=>['product'=>'aquellas_lunas','package'=>'com.aquellaslunas.app.debug','version_code'=>27,
        'registry_revision'=>'android-debug.1','level'=>'basic','visibility'=>'NAKED_EYE','policy_revision'=>1,
        'actions'=>['sky.day.open','settings.notifications']]];
$request = assistantMobileRequest($wire);
$bad = $wire;
$bad['client']['package'] = 'com.aquellaslunas.app';
mobileReject(fn()=>assistantMobileRequest($bad), 'client_unsupported');
$bad = $wire;
$bad['client']['actions'][] = 'https://example.invalid';
mobileReject(fn()=>assistantMobileRequest($bad), 'invalid_action');

$model = 'gpt-6-luna';
$price = assistantPriceReferences()['models'][$model] + ['responses_structured_output_reviewed'=>true,'valid_until'=>'2099-01-01','revision'=>'test'];
$data = assistantBuildRequest($request['question'], $request['context'], $model, [], $request['client'], $request['history']);
$contextText = json_decode($data['input'][0]['content'][0]['text'], true, 16, JSON_THROW_ON_ERROR);
mobileCheck(count($contextText['prior_turns']) === 1 && $contextText['question'] === $wire['question'], 'bounded continuation');
mobileCheck(!str_contains(assistantJson($data), '-34.6') && !str_contains(assistantJson($data), '-58.4'), 'precise location leak');

$intent = ['schema_version'=>2,'feature_ids'=>[],'unavailable_reason'=>'none','kind'=>'calculation','explanation'=>'',
    'article_search_terms'=>[],'article_ids'=>[],'action_ids'=>[],
    'tasks'=>[['operation_id'=>'sun_moon.daily_events','time_basis'=>'civil_day','instant'=>null,'date'=>null,
        'day_offset'=>1,'bodies'=>['moon'],'requested_fields'=>['moon.rise']]],
    'clarification'=>['question'=>'','options'=>[]]];
$hits = 0;
$client = new AssistantOpenAI('', static function ($method, $resource, $body) use (&$hits, $intent) {
    mobileCheck($method === 'POST' && $resource === 'responses' && $body['store'] === false, 'extra provider call');
    $hits++;
    return ['model'=>'gpt-6-luna', 'status'=>'completed', 'usage'=>['input_tokens'=>1000,'output_tokens'=>150,
            'input_tokens_details'=>['cached_tokens'=>0,'cache_write_tokens'=>0], 'output_tokens_details'=>['reasoning_tokens'=>0]],
        'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>assistantJson($intent)]]]]];
});
$tmp = sys_get_temp_dir().'/assistant-mobile-test-'.bin2hex(random_bytes(8));
$ledger = new AssistantLedger($tmp, 20000, 1000);
try {
    $flag = ['enabled'=>true,'generation_enabled'=>true,'model'=>$model,'approved_prices'=>[$model=>$price]];
    $generate = fn($id, $hash)=> assistantGenerate($flag, $client, $ledger, $id, $request['question'], $request['context'],
        $model, [], $request['client'], $request['history'], $hash);
    $digest = hash('sha256', assistantJson($wire));
    $result = $generate($wire['request_id'], $digest);
    $response = assistantMobileResponse($request, ['articles'=>[],'revision'=>'fixture'], $result, $ledger->summary());
    mobileCheck($response['status'] === 'plan' && $response['tasks'][0]['date'] === '2026-12-06'
        && $response['tasks'][0]['requested_fields'] === ['moon.rise']
        && $response['tasks'][0]['fallback_allowed'] === false
        && $response['actions'][0]['parameters']->date === '2026-12-06', 'native task/day action');
    mobileCheck($response['diagnostics']['input_tokens'] === 1000 && $response['diagnostics']['output_tokens'] === 150
        && $response['diagnostics']['total_nano_usd'] === 176000, 'exact diagnostics');
    mobileCheck($generate($wire['request_id'], $digest)['status'] === 'replayed_receipt' && $hits === 1, 'idempotency');
    mobileReject(fn()=>$generate($wire['request_id'], str_repeat('b', 64)), 'idempotency_conflict');
    $ledger->reserve(str_repeat('2', 32), str_repeat('b', 64), $model, 3000);
    mobileReject(fn()=>$generate(str_repeat('3', 32), str_repeat('c', 64)), 'experimental_budget_exhausted');
    mobileCheck($hits === 1, 'provider called after budget denial');
    $ledger->finish(str_repeat('2', 32), null, $price, 'uncertain');
    mobileCheck($ledger->summary()['uncertain_calls'] === 1, 'uncertain hold');
} finally {
    foreach (glob($tmp.'/*') as $path) unlink($path);
    rmdir($tmp);
}
echo "mobile contract, auth, continuation, actions and budget OK\n";
