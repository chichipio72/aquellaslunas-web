<?php
declare(strict_types=1);
require_once __DIR__.'/registry-contracts.php';

function assistantValidatePresentedOutcome(array $input,array $manifest,array $continued): void
{
    $refs=$input['references'];$articleIds=array_column($manifest['articles']??[],'article_id');
    $featureIds=array_column($manifest['feature_refs']??[],'feature_id');
    foreach($manifest['actions']??[] as $action) if(isset(assistantAndroidFeatureIndex()[$action['action_id']]))$featureIds[]=$action['action_id'];
    if(array_diff($refs['article_ids'],$articleIds)||array_diff($refs['feature_ids'],$featureIds))throw new InvalidArgumentException('unverified_presented_reference');
    $actions=$manifest['actions']??[];
    foreach($manifest['feature_refs']??[] as $f)$actions=array_merge($actions,$f['candidates']);
    if($featureIds)$actions[]=['action_id'=>'settings.usage','action_version'=>1,'parameters'=>[]];
    $registry=assistantAndroidKnowledge()['navigation_catalog']['actions']??[];
    foreach($refs['actions'] as $action) {
        $matched=false;
        foreach($actions as $allowed) {
            if($allowed['action_id']!==$action['action_id']||$allowed['action_version']!==$action['action_version'])continue;
            $params=(array)$action['parameters'];$original=(array)$allowed['parameters'];
            if(array_diff_key($params,$original))continue;
            $valid=true;foreach($params as $k=>$v)if($v!==$original[$k])$valid=false;
            foreach($registry[$action['action_id']]['parameters']??[] as $k=>$spec)if(($spec['required']??true)&&!array_key_exists($k,$params))$valid=false;
            if($valid){$matched=true;break;}
        }
        if(!$matched)throw new InvalidArgumentException('unverified_presented_reference');
    }
    $tasks=array_column($manifest['selected_tasks']??[],null,'task_id');$reported=[];
    foreach($input['executions'] as $execution) {
        $id=$execution['task_id'];$task=$tasks[$id]??null;
        if($task===null||$task['operation_id']!==$execution['operation_id']||(int)$task['operation_version']!==$execution['operation_version'])throw new InvalidArgumentException('unverified_execution');
        if($execution['provider']==='android'&&$task['executor']!=='android')throw new InvalidArgumentException('unverified_execution');
        if($execution['provider']==='hosting'&&$task['executor']!=='hosting') {
            $proof=$continued[$id]??null;
            if($proof===null||$proof['operation_id']!==$execution['operation_id']||(int)$proof['operation_version']!==$execution['operation_version'])throw new InvalidArgumentException('continuation_not_recorded');
        }
        $reported[$id]=true;
    }
    if($input['status']!=='failed')foreach($tasks as $id=>$task)if($task['executor']==='android'&&!isset($reported[$id]))throw new InvalidArgumentException('missing_execution');
}
function assistantRegistryCategory(array $response,string $question): string
{
    $kind=$response['diagnostics']['intent_kind']??null;
    if($kind==='out_of_scope')return 'out_of_scope';
    $operations=$response['diagnostics']['requested_operations']??[];
    if(in_array('moon.observation',$operations,true))return 'lunar_observation';
    if(in_array('sun_moon.daily_events',$operations,true))return 'horizon_events';
    if(in_array('moon.phase_at',$operations,true))return 'lunar_phase';
    if($kind==='app_help')return 'app_usage';
    if($kind==='editorial')return 'editorial';
    if($kind==='clarification')return 'clarification';
    $q=assistantSearchNormalize($question);
    foreach(['eclipse'=>'eclipses','libracion'=>'libration','marea'=>'tides','estrella'=>'stars','planeta'=>'planets','atmosfera'=>'atmosphere','satelite'=>'satellites'] as $term=>$category)if(str_contains($q,$term))return $category;
    return $kind==='conceptual'?'conceptual':'unclassified';
}
function assistantRegistrySummary(array $request,array $response,?array $receipt,int $serverMs,string $channel): array
{
    $diag=$response['diagnostics']??[];$hasTasks=!empty($response['tasks']);
    $manifest=['tasks'=>$response['tasks']??[],'selected_tasks'=>$diag['selected_tasks']??[],
        'articles'=>$response['articles']??[],'feature_refs'=>$response['feature_refs']??[],'actions'=>$response['actions']??[]];
    $manifest['status']=$response['status']??'error';$manifest['options']=$response['options']??[];
    $manifest['had_plan']=isset($response['plan']);$manifest['had_feature_refs']=array_key_exists('feature_refs',$response);
    $manifest['diagnostics']=array_intersect_key($diag,array_flip(['model','input_tokens','output_tokens','cost_nano_usd','total_nano_usd','budget_micro_usd','remaining_micro_usd','provider_ms','retrieved_feature_ids','requested_operations','editorial_available','prompt_version','backend_revision','capabilities_revision','intent_schema_version','effective_instructions_sha256','intent_kind','interpretation_reason']));
    // Operation arguments have dates/fields, never duplicate the observer or private plan token.
    foreach($manifest['selected_tasks'] as &$task)if(isset($task['arguments']))$task['arguments']=array_intersect_key($task['arguments'],array_flip(['operation_id','time_basis','instant','date','day_offset','bodies','requested_fields']));
    unset($task);
    $providers=[];$limitations=[];$errors=[];
    $hostingTasks=array_values(array_filter($manifest['selected_tasks'],static fn($t)=>$t['executor']==='hosting'));
    foreach($diag['hosting_results']??[] as $index=>$result) {
        $task=$hostingTasks[$index]??[];
        $result+=array_intersect_key($task,array_flip(['task_id','operation_id','operation_version']));
        $result+=['provider'=>'hosting'];
        $providers[]=array_intersect_key($result,array_flip(['task_id','operation_id','operation_version','provider','source','status','profile','model','engine','equivalence_validated','reason_code']));
        foreach($result['limitations']??[] as $code)if(is_string($code)&&preg_match('/\A[a-z0-9_.-]{1,96}\z/',$code))$limitations[]=$code;
        foreach($result['failures']??[] as $code)if(is_string($code)&&preg_match('/\A[a-z0-9_.-]{1,96}\z/',$code))$errors[]=$code;
    }
    if(isset($response['error']))$errors[]=$response['error'];
    if(isset($diag['interpretation_reason']))$limitations[]=$diag['interpretation_reason'];
    $technical=($response['status']??null)==='error';
    if(!$hasTasks&&$providers&&count(array_filter($providers,static fn($r)=>in_array($r['status']??null,['error','unavailable'],true)))===count($providers))$technical=true;
    $partial=!$technical&&count(array_filter($providers,static fn($r)=>($r['status']??null)==='partial'))>0;
    $tokens=$receipt['usage']??[];
    $tokens['reasoning_tokens']=$tokens['output_tokens_details']['reasoning_tokens']??null;
    $client=$channel==='admin'?['surface'=>'admin']:array_intersect_key($request['client'],array_flip(['product','package','version_code','version_name','registry_revision','extensions']));
    return ['pending'=>$hasTasks,'server_text'=>assistantRegistryText($response['text']??null,12000,true),
        'category'=>assistantRegistryCategory($response,$request['question']),'result_status'=>$response['status']??'error',
        'materialization_status'=>$hasTasks?'pending':($technical?'failed':($partial?'partial':'complete')),
        'technical_failure'=>$technical,'manifest'=>$manifest,
        'metadata'=>['classification_source'=>'backend_rules.v1','intent_kind'=>$diag['intent_kind']??null,'client'=>$client,
            'astronomical_context'=>['reference_instant'=>$request['context']['reference_instant'],'timezone'=>$request['context']['observer']['timezone']],
            'providers'=>$providers,'limitations'=>array_values(array_unique($limitations)),'errors'=>array_values(array_unique($errors)),
            'tokens'=>$tokens,'accounting_source'=>'existing_ledger','accounting_state'=>$receipt['state']??null,'pricing_revision'=>$receipt['pricing_revision']??null,
            'backend_revision'=>$diag['backend_revision']??null,'capabilities_revision'=>$diag['capabilities_revision']??null],
        'tokens'=>$tokens,'model'=>$receipt['model']??$diag['model']??null,'prompt_version'=>$receipt['prompt_version']??$diag['prompt_version']??null,
        'cost_nano_usd'=>$receipt['cost_nano_usd']??$receipt['exact_cost_nano_usd']??null,
        'provider_ms'=>isset($diag['provider_ms'])?(int)$diag['provider_ms']:null,'server_ms'=>$serverMs];
}
