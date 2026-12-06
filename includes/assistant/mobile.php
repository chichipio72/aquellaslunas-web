<?php
declare(strict_types=1);

require_once __DIR__ . '/prototype.php';
require_once __DIR__ . '/occurrences.php';
require_once __DIR__ . '/moon-observation.php';
require_once __DIR__ . '/capabilities.php';
require_once __DIR__ . '/continuations.php';
require_once __DIR__ . '/registry-contracts.php';

const ASSISTANT_MOBILE_REGISTRY = 'android-debug.1';
const ASSISTANT_MOBILE_REFERENCE_REGISTRY = 'android-debug.2';
const ASSISTANT_MOBILE_VERSION_CODE = 27;
const ASSISTANT_MOBILE_PRIOR_NANO_USD = 40977775; // Closed campaign of 2026-12-05, 40 settled receipts.
const ASSISTANT_MOBILE_CONFIG = '/home/aquellaslunascom/config/assistant-mobile.json';
const ASSISTANT_MOBILE_LEDGER = '/home/aquellaslunascom/config/assistant-mobile-ledger';

function assistantMobileNavigationRegistry(): array
{
    $navigation=assistantAndroidKnowledge()['navigation_catalog']??[];
    if (($navigation['schema_version']??null)!==1
        || ($navigation['compatible_android']['package']??null)!=='com.aquellaslunas.app.debug'
        || ($navigation['compatible_android']['version_code']??null)!==ASSISTANT_MOBILE_VERSION_CODE
        || !is_array($navigation['actions']??null)) return [];
    return array_filter($navigation['actions'],static fn($definition,$id):bool=>is_string($id)
        && preg_match('/\A[a-z0-9_.-]{1,96}\z/',$id) && is_array($definition)
        && ($definition['version']??null)===1 && is_array($definition['parameters']??null),ARRAY_FILTER_USE_BOTH);
}

function assistantMobileActions(string $registry=ASSISTANT_MOBILE_REGISTRY): array
{
    if (in_array($registry,[ASSISTANT_MOBILE_REFERENCE_REGISTRY,ASSISTANT_MOBILE_LUNAR_REGISTRY],true)) return array_keys(assistantMobileNavigationRegistry());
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
    $required=['product','package','version_code','registry_revision','level','visibility','policy_revision','actions'];
    assistantKeys($client,array_merge($required,array_keys(array_intersect_key($client,array_flip(['extensions','version_name'])))));
    assistantRegistryExtensions($client);
    if(array_key_exists('version_name',$client))$client['version_name']=assistantText($client['version_name'],80);
    if ($client['product'] !== 'aquellas_lunas' || $client['package'] !== 'com.aquellaslunas.app.debug'
        || $client['version_code'] !== ASSISTANT_MOBILE_VERSION_CODE
        || !is_string($client['registry_revision']) || !isset(assistantMobileBuilds()[$client['registry_revision']])) {
        throw new InvalidArgumentException('client_unsupported');
    }
    $allowedActions=assistantMobileActions($client['registry_revision']);
    if (!$allowedActions) throw new InvalidArgumentException('client_unsupported');
    if (!in_array($client['level'], ['basic', 'photography', 'complete'], true)
        || !in_array($client['visibility'], ['NAKED_EYE', 'TELESCOPE'], true)
        || !is_int($client['policy_revision']) || $client['policy_revision'] < 0
        || !is_array($client['actions']) || !array_is_list($client['actions'])
        || count($client['actions']) > count($allowedActions)) throw new InvalidArgumentException('invalid_request');
    foreach ($client['actions'] as $idValue) {
        if (!is_string($idValue) || !in_array($idValue, $allowedActions, true)) throw new InvalidArgumentException('invalid_action');
    }
    if (count(array_unique($client['actions'])) !== count($client['actions'])) throw new InvalidArgumentException('invalid_action');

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

/** A reference may have zero destinations. Only concrete parameters generated by code are offered. */
function assistantMobileFeatureReferences(array $features,?string $dayDate,array $context): array
{
    $index=assistantAndroidFeatureIndex();
    $registry=assistantMobileNavigationRegistry();
    $refs=[];
    foreach (array_slice($features,0,3) as $reference) {
        $id=$reference['feature_id'];
        $actions=[];
        foreach ($index[$id]['navigation']['native_actions']??[] as $proposal) {
            $action=$proposal['action_id']??null;
            $params=$proposal['parameters']??null;
            if (!is_string($action) || !isset($registry[$action]) || ($proposal['action_version']??null)!==1
                || !is_array($params)) continue;
            if ($action==='sky.day.open' && $params===[] && $dayDate!==null) $params=['date'=>$dayDate];
            $keys=$registry[$action]['parameters'];
            if (array_diff_key($params,$keys) || array_filter(array_diff_key($keys,$params),
                static fn($spec):bool=>($spec['required']??true)!==false)) continue;
            if ($params!==[]) {
                if ($action==='sky.day.open' && $dayDate!==null && array_keys($params)===['date'] && $params['date']===$dayDate) {
                    assistantCivilDate($dayDate,$context['observer']['timezone']);
                } elseif (array_keys($params)!==['section'] || !in_array($params['section'],match($action) {
                    'settings.location'=>['automatic','manual'],
                    'sky_map.open'=>['references','locate','visualization','time','trails'],
                    default=>[],
                },true)) continue;
            }
            $candidate=['action_id'=>$action,'action_version'=>1,'parameters'=>(object)$params];
            $actions[assistantJson($candidate)]=$candidate;
        }
        $refs[]=['feature_id'=>$id,'label'=>$reference['label'],'candidates'=>array_slice(array_values($actions),0,2)];
    }
    return $refs;
}

function assistantMobileRun(array $request,array $mobile,array $prompt,?AssistantOpenAI $provider=null,
    ?AssistantLedger $ledger=null,?array $catalog=null,bool $hostingAll=false,?AssistantContinuationStore $continuations=null,?Closure $owner=null): array
{
    $budget=$mobile['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD;
    if (($mobile['enabled']??false)!==true || ($mobile['generation_enabled']??false)!==true
        || !is_int($mobile['access_expires_at']??null) || time()>=$mobile['access_expires_at'] || !is_int($budget)) {
        throw new RuntimeException('generation_disabled');
    }
    $binding=null;
    if (!$hostingAll&&$request['client']['registry_revision']===ASSISTANT_MOBILE_LUNAR_REGISTRY) {
        $continuations??=assistantMobileContinuations();$binding=assistantContinuationBinding($mobile);
        $continuations->prepare();
        $request['body_hash']??=hash('sha256',assistantJson($request));
        $replay=$continuations->replay($request['request_id'],$request['body_hash'],$binding);
        if ($replay!==null) return $replay;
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
    $response=assistantMobileResponse($request,$catalog,$generated,$ledger->summary(),$owner,$hostingAll);
    if ($binding!==null&&$response['status']==='plan') {
        $arguments=array_column($response['diagnostics']['selected_tasks'],'arguments','task_id');
        $response=$continuations->remember($request,$response,$arguments,$binding,$mobile['access_expires_at']);
    }
    return $response;
}

function assistantMobileResponse(array $request, array $catalog, array $generated, array $summary, ?Closure $owner=null,bool $hostingAll=false): array
{
    ['question'=>$question,'context'=>$context,'client'=>$client] = $request;
    $id = $request['request_id'];
    $retrieved = array_column(assistantRetrieveFeatures($question), 'id');
    $registry=$client['registry_revision']??ASSISTANT_MOBILE_REGISTRY;
    $withReferences=in_array($registry,[ASSISTANT_MOBILE_REFERENCE_REGISTRY,ASSISTANT_MOBILE_LUNAR_REGISTRY],true);
    $receipt = $generated['receipt'];
    $raw = $generated['raw_interpretation'] ?? null;
    $requested = [];
    foreach (array_slice(is_array($raw['tasks'] ?? null) ? $raw['tasks'] : [], 0, 2) as $task) {
        $operation = $task['operation_id'] ?? null;
        if (is_string($operation) && isset(assistantOperationCatalog(true)[$operation])) $requested[] = $operation;
    }
    $diagnostics = ['model'=>$generated['provider_model'] ?? $receipt['model'] ?? null,
        'input_tokens'=>$receipt['usage']['input_tokens'] ?? null, 'output_tokens'=>$receipt['usage']['output_tokens'] ?? null,
        'cost_nano_usd'=>$receipt['cost_nano_usd'] ?? null, 'total_nano_usd'=>$summary['estimated_cost_nano_usd'],
        'budget_micro_usd'=>$summary['budget_micro_usd'], 'remaining_micro_usd'=>$summary['remaining_micro_usd'],
        'provider_ms'=>isset($generated['duration_ms']) ? (int) round($generated['duration_ms']) : null,
        'retrieved_feature_ids'=>$retrieved, 'requested_operations'=>array_values(array_unique($requested)),
        'editorial_available'=>$catalog['revision'] !== 'unavailable'];
    $diagnostics['prompt_version']=$receipt['prompt_version']??null;
    $diagnostics['backend_revision']=ASSISTANT_MOON_BEHAVIOR_REVISION;
    $diagnostics['capabilities_revision']=ASSISTANT_CAPABILITIES_REVISION;
    $diagnostics['reference_instant']=$context['reference_instant'];
    $diagnostics['timezone']=$context['observer']['timezone'];
    $diagnostics['intent_schema_version']=$raw['schema_version']??null;
    $diagnostics['effective_instructions_sha256']=$generated['effective_instructions_sha256']??null;
    $base = ['schema_version'=>1, 'request_id'=>$id, 'diagnostics'=>$diagnostics];
    if ($generated['status'] === 'replayed_receipt') {
        return $base + ['error'=>'replayed_receipt', 'status'=>'error'];
    }

    if ($raw === null) return $base + ['error'=>$generated['status'], 'status'=>'error'];
    try { $composed = assistantCompose($raw,$question,$context,$catalog,occurrences:true,featureReferences:$withReferences); }
    catch (Throwable) { return $base + ['error'=>'presentation_failed', 'status'=>'error']; }
    $base['diagnostics']['intent_kind']=$composed['interpretation']['kind']??null;
    if($composed['reason_code']!==null)$base['diagnostics']['interpretation_reason']=$composed['reason_code'];
    $tasks = []; $occurrence=null;$hostingResults=[];$hostingTexts=[];
    $executionDeadline=hrtime(true)+9_000_000_000;
    $hostingOwner=assistantObservationOwner($owner,$executionDeadline);
    $today=assistantInstant($context['reference_instant'])->setTimezone(new DateTimeZone($context['observer']['timezone']))->format('Y-m-d');
    foreach ($composed['plan']['local_tasks'] ?? [] as $task) {
        $arguments = $task['arguments'];
        $localVersion=assistantMobileLocalVersion($client,$arguments,$hostingAll);
        if ($registry===ASSISTANT_MOBILE_LUNAR_REGISTRY&&$localVersion!==null) {
            $tasks[]=['task_id'=>$task['task_id'],'operation_id'=>$task['operation_id'],'operation_version'=>$localVersion,
                'fallback_allowed'=>false,'time_basis'=>$arguments['time_basis'],'requested_fields'=>$arguments['requested_fields'],
                'instant'=>$arguments['instant'],'date'=>$arguments['date']];
            continue;
        }
        if ($task['operation_id']==='moon.observation') {
            $occurrence=assistantMoonObservation($arguments,$context,$hostingOwner);
            $hostingResults[]=$occurrence;$hostingTexts[]=$occurrence['text'];
            continue;
        }
        if (in_array($arguments['time_basis'],ASSISTANT_OCCURRENCE_BASES,true)) {
            $occurrence=assistantOccurrence($arguments,$context,$hostingOwner,$executionDeadline);
            $hostingResults[]=$occurrence;
            $hostingTexts[]=$occurrence['text'].' '.assistantFeatureGuidance(['sky.day.open'],true);
            continue;
        }
        // Installed APKs cannot annotate past lunar crossings. Future civil days and phase keep local priority.
        if ($hostingAll || ($task['operation_id']==='sun_moon.daily_events'&&in_array('moon',$arguments['bodies'],true)&&$arguments['date']<=$today)) {
            $evaluated=assistantEvaluateHosting(['tasks'=>[$arguments],'feature_ids'=>[]],$context,$hostingOwner,true);
            $hostingResults=array_merge($hostingResults,$evaluated['results']);$hostingTexts[]=$evaluated['text'];
            if ($arguments['date']!==null) $occurrence=['date'=>$arguments['date']];
            continue;
        }
        $tasks[] = ['task_id'=>$task['task_id'], 'operation_id'=>$task['operation_id'],
            'operation_version'=>$task['operation_version'], 'fallback_allowed'=>false, 'time_basis'=>$arguments['time_basis'],
            'requested_fields'=>$arguments['requested_fields'], 'instant'=>$arguments['instant'], 'date'=>$arguments['date']];
    }

    // Web-prototype links are never executable URLs in Android. Derive native actions from validated intent and references.
    $ids = array_column($composed['references']['actions'], 'action_id');
    $features=$composed['references']['features'];
    $dayDate=$occurrence['date']??null;
    foreach ($tasks as $task) if ($task['date']!==null) { $dayDate=$task['date']; break; }
    $refs=[];
    if ($withReferences) {
        $refs=assistantMobileFeatureReferences($features,$dayDate,$context);
        foreach ($refs as $ref) $ids=array_diff($ids,array_column($ref['candidates'],'action_id'));
    } else {
        foreach ($features as $feature) {
            $featureId=$feature['feature_id'];
            if ($featureId==='settings.location') $ids[]='settings.open';
            elseif (in_array($featureId,assistantMobileActions(),true)) $ids[]=$featureId;
        }
        if ($tasks || $dayDate!==null) $ids[]='sky.day.open';
    }
    $actions = [];
    foreach (array_slice(array_values(array_intersect(array_unique($ids), $client['actions'], assistantMobileActions($registry))), 0, 4) as $action) {
        $parameters=$action==='sky.day.open' && $dayDate!==null ? ['date'=>$dayDate] : [];
        $actions[] = ['action_id'=>$action, 'action_version'=>1, 'parameters'=>(object) $parameters];
    }
    $articles = array_map(static fn(array $article): array => array_intersect_key($article, array_flip([
        'article_id', 'title', 'catalog_revision', 'selection_source',
    ])), $composed['references']['articles']);
    $localVersions=array_column($tasks,'operation_version','task_id');
    $base['diagnostics']['selected_tasks']=array_map(static fn($task)=>[
        'task_id'=>$task['task_id'],'operation_id'=>$task['operation_id'],'operation_version'=>$localVersions[$task['task_id']]??$task['operation_version'],
        'executor'=>isset($localVersions[$task['task_id']])?'android':'hosting','arguments'=>$task['arguments']],$composed['plan']['local_tasks']??[]);
    $base['diagnostics']['hosting_results']=$hostingResults;
    $text = $hostingTexts?implode("\n",$hostingTexts):$composed['final_text'];
    if (!$tasks && (!is_string($text) || trim($text) === '')) $text = 'Reformulá la consulta con el dato que querés conocer.';
    if ($withReferences) $base['feature_refs']=$refs;
    return $base + ['status'=>$tasks ? 'plan' : $composed['status'], 'text'=>$text, 'tasks'=>$tasks, 'actions'=>$actions,
        'articles'=>$articles, 'options'=>$composed['interpretation']['clarification']['options'] ?? []];
}
