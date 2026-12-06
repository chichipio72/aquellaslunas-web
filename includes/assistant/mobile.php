<?php
declare(strict_types=1);

require_once __DIR__ . '/prototype.php';
require_once __DIR__ . '/occurrences.php';

const ASSISTANT_MOBILE_REGISTRY = 'android-debug.1';
const ASSISTANT_MOBILE_VERSION_CODE = 27;
const ASSISTANT_MOBILE_PRIOR_NANO_USD = 40977775; // Closed campaign of 2026-12-05, 40 settled receipts.
const ASSISTANT_MOBILE_CONFIG = '/home/aquellaslunascom/config/assistant-mobile.json';
const ASSISTANT_MOBILE_LEDGER = '/home/aquellaslunascom/config/assistant-mobile-ledger';

function assistantMobileActions(): array
{
    return ['settings.open', 'settings.notifications', 'sky.day.open', 'eclipses.open', 'content.search', 'interactive_moon.open'];
}

function assistantMobileAccess(array $config, string $authorization, int $now): bool
{
    $digest = $config['access_sha256'] ?? null;
    $expires = $config['access_expires_at'] ?? null;
    return ($config['enabled'] ?? false) === true
        && is_int($expires) && $now < $expires
        && is_string($digest) && preg_match('/\A[a-f0-9]{64}\z/', $digest)
        && preg_match('/\ABearer ([a-f0-9]{64})\z/', $authorization, $match)
        && hash_equals($digest, hash('sha256', $match[1]));
}

function assistantMobileConfig(): array
{
    if (!is_file(ASSISTANT_MOBILE_CONFIG) || filesize(ASSISTANT_MOBILE_CONFIG) > 16384) return [];
    $data = json_decode(file_get_contents(ASSISTANT_MOBILE_CONFIG), true, 12, JSON_THROW_ON_ERROR);
    return is_array($data) ? $data : [];
}

function assistantMobileRequest(array $input): array
{
    assistantKeys($input, ['schema_version', 'request_id', 'question', 'history', 'context', 'client']);
    $id = $input['request_id'];
    if ($input['schema_version'] !== 1 || !is_string($id) || !preg_match('/\A[0-9a-f]{32}\z/', $id)) {
        throw new InvalidArgumentException('invalid_request');
    }
    $client = $input['client'];
    if (!is_array($client) || !is_array($input['context'])) throw new InvalidArgumentException('invalid_request');
    assistantKeys($client, ['product', 'package', 'version_code', 'registry_revision', 'level', 'visibility', 'policy_revision', 'actions']);
    if ($client['product'] !== 'aquellas_lunas' || $client['package'] !== 'com.aquellaslunas.app.debug'
        || $client['version_code'] !== ASSISTANT_MOBILE_VERSION_CODE || $client['registry_revision'] !== ASSISTANT_MOBILE_REGISTRY) {
        throw new InvalidArgumentException('client_unsupported');
    }
    if (!in_array($client['level'], ['basic', 'photography', 'complete'], true)
        || !in_array($client['visibility'], ['NAKED_EYE', 'TELESCOPE'], true)
        || !is_int($client['policy_revision']) || $client['policy_revision'] < 0
        || !is_array($client['actions']) || !array_is_list($client['actions'])
        || count($client['actions']) > count(assistantMobileActions())) throw new InvalidArgumentException('invalid_request');
    foreach ($client['actions'] as $idValue) {
        if (!is_string($idValue) || !in_array($idValue, assistantMobileActions(), true)) throw new InvalidArgumentException('invalid_action');
    }
    if (count(array_unique($client['actions'])) !== count($client['actions'])) throw new InvalidArgumentException('invalid_action');
    foreach (['screen.day'=>'sky.day.open', 'screen.eclipses'=>'eclipses.open', 'screen.content'=>'content.search',
        'screen.moon'=>'interactive_moon.open'] as $key => $action) {
        $client['policy'][$key] = in_array($action, $client['actions'], true);
    }

    $history = $input['history'];
    if (!is_array($history) || !array_is_list($history) || count($history) > 3) throw new InvalidArgumentException('invalid_history');
    foreach ($history as &$turn) {
        if (!is_array($turn)) throw new InvalidArgumentException('invalid_history');
        assistantKeys($turn, ['question', 'answer']);
        $turn = ['question'=>assistantText($turn['question'], 400), 'answer'=>assistantText($turn['answer'], 500)];
    }
    unset($turn);
    return ['request_id'=>$id, 'question'=>assistantText($input['question'], 2000), 'history'=>$history,
        'context'=>assistantContext($input['context']), 'client'=>$client];
}

function assistantMobileRun(array $request,array $mobile,array $prompt,?AssistantOpenAI $provider=null,
    ?AssistantLedger $ledger=null,?array $catalog=null): array
{
    $budget=$mobile['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD;
    if (($mobile['enabled']??false)!==true || ($mobile['generation_enabled']??false)!==true
        || !is_int($mobile['access_expires_at']??null) || time()>=$mobile['access_expires_at'] || !is_int($budget)) {
        throw new RuntimeException('generation_disabled');
    }
    $ledger ??= new AssistantLedger(ASSISTANT_MOBILE_LEDGER,$budget,ASSISTANT_MOBILE_PRIOR_NANO_USD);
    $config=assistantPrivateConfig();
    $model=assistantConfiguredModel($mobile['model']??$config['model']);
    $prices=$mobile['approved_prices']??$config['approved_prices'];
    if (($provider===null && $config['openai_api_key']==='') || !is_array($prices)) throw new RuntimeException('generation_disabled');
    $provider ??= new AssistantOpenAI($config['openai_api_key']);
    if ($catalog===null) {
        try { $catalog=assistantEditorialSnapshot(); }
        catch (Throwable) { $catalog=['articles'=>[],'topics'=>[],'revision'=>'unavailable']; }
    }
    $generated=assistantGenerate(['enabled'=>true,'generation_enabled'=>true,'approved_prices'=>$prices],
        $provider,$ledger,$request['request_id'],$request['question'],$request['context'],$model,
        assistantArticleCandidates($catalog,$request['question']),$request['client'],$request['history'],$request['body_hash']??null,$prompt);
    return assistantMobileResponse($request,$catalog,$generated,$ledger->summary());
}

function assistantMobileResponse(array $request, array $catalog, array $generated, array $summary, ?Closure $owner=null): array
{
    ['question'=>$question,'context'=>$context,'client'=>$client] = $request;
    $id = $request['request_id'];
    $retrieved = array_column(assistantRetrieveFeatures($question, $client), 'id');
    $receipt = $generated['receipt'];
    $raw = $generated['raw_interpretation'] ?? null;
    $requested = [];
    foreach (array_slice(is_array($raw['tasks'] ?? null) ? $raw['tasks'] : [], 0, 2) as $task) {
        $operation = $task['operation_id'] ?? null;
        if (is_string($operation) && isset(assistantOperationCatalog()[$operation])) $requested[] = $operation;
    }
    $diagnostics = ['model'=>$generated['provider_model'] ?? $receipt['model'] ?? null,
        'input_tokens'=>$receipt['usage']['input_tokens'] ?? null, 'output_tokens'=>$receipt['usage']['output_tokens'] ?? null,
        'cost_nano_usd'=>$receipt['cost_nano_usd'] ?? null, 'total_nano_usd'=>$summary['estimated_cost_nano_usd'],
        'budget_micro_usd'=>$summary['budget_micro_usd'], 'remaining_micro_usd'=>$summary['remaining_micro_usd'],
        'provider_ms'=>isset($generated['duration_ms']) ? (int) round($generated['duration_ms']) : null,
        'retrieved_feature_ids'=>$retrieved, 'requested_operations'=>array_values(array_unique($requested)),
        'editorial_available'=>$catalog['revision'] !== 'unavailable'];
    $diagnostics['prompt_version']=$receipt['prompt_version']??null;
    $base = ['schema_version'=>1, 'request_id'=>$id, 'diagnostics'=>$diagnostics];
    if ($generated['status'] === 'replayed_receipt') {
        return $base + ['error'=>'replayed_receipt', 'status'=>'error'];
    }

    if ($raw === null) return $base + ['error'=>$generated['status'], 'status'=>'error'];
    try { $composed = assistantCompose($raw, $question, $context, $catalog, androidClient: $client, occurrences:true); }
    catch (Throwable) { return $base + ['error'=>'presentation_failed', 'status'=>'error']; }
    $tasks = []; $occurrence=null;
    foreach ($composed['plan']['local_tasks'] ?? [] as $task) {
        $arguments = $task['arguments'];
        if (in_array($arguments['time_basis'],ASSISTANT_OCCURRENCE_BASES,true)) {
            $occurrence=assistantOccurrence($arguments,$context,$owner);
            continue;
        }
        $tasks[] = ['task_id'=>$task['task_id'], 'operation_id'=>$task['operation_id'],
            'operation_version'=>$task['operation_version'], 'fallback_allowed'=>false, 'time_basis'=>$arguments['time_basis'],
            'requested_fields'=>$arguments['requested_fields'], 'instant'=>$arguments['instant'], 'date'=>$arguments['date']];
    }

    // Web-prototype links are never executable URLs in Android. Derive native actions from validated intent and references.
    $ids = array_column($composed['references']['actions'], 'action_id');
    foreach ($composed['references']['features'] as $feature) {
        $featureId = $feature['id'] ?? $feature['feature_id'] ?? null;
        if ($featureId === 'settings.location') $ids[] = 'settings.open';
        elseif (in_array($featureId, assistantMobileActions(), true)) $ids[] = $featureId;
    }
    if ($tasks || isset($occurrence['date'])) $ids[] = 'sky.day.open';
    $actions = [];
    foreach (array_slice(array_values(array_intersect(array_unique($ids), $client['actions'], assistantMobileActions())), 0, 4) as $action) {
        $parameters = [];
        if ($action === 'sky.day.open') {
            if (isset($occurrence['date'])) $parameters['date']=$occurrence['date'];
            foreach ($tasks as $task) if ($task['date'] !== null) { $parameters['date'] = $task['date']; break; }
        }
        $actions[] = ['action_id'=>$action, 'action_version'=>1, 'parameters'=>(object) $parameters];
    }
    $articles = array_map(static fn(array $article): array => array_intersect_key($article, array_flip([
        'article_id', 'title', 'catalog_revision', 'selection_source',
    ])), $composed['references']['articles']);
    $text = $occurrence['text']??$composed['final_text'];
    if (!$tasks && (!is_string($text) || trim($text) === '')) $text = 'Reformulá la consulta con el dato que querés conocer.';
    return $base + ['status'=>$tasks ? 'plan' : $composed['status'], 'text'=>$text, 'tasks'=>$tasks, 'actions'=>$actions,
        'articles'=>$articles, 'options'=>$composed['interpretation']['clarification']['options'] ?? []];
}
