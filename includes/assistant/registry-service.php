<?php
declare(strict_types=1);
require_once __DIR__.'/mobile.php';
require_once __DIR__.'/registry-repository.php';

final class AssistantRegistryError extends RuntimeException
{
    public function __construct(string $code,public readonly int $httpStatus=503){parent::__construct($code);}
}
function assistantRegistryRuntime(array $mobile): ?AssistantRegistryRepository
{
    if(($mobile['registry_enabled']??false)!==true)return null;
    require_once dirname(__DIR__).'/web-database.php';
    return new AssistantRegistryRepository(getWebDatabaseConnection(),approvedRenewalZone:$mobile['quota_renewal_zone']??null);
}
function assistantRegistryReceipt(AssistantLedger $ledger,string $id): ?array
{
    $receipt=$ledger->transaction(static fn(&$state)=>$state['requests'][$id]??[]);
    return $receipt?:null;
}
function assistantRegistryReplay(array $row): array
{
    $manifest=json_decode($row['manifest_json'],true,32,JSON_THROW_ON_ERROR);
    $reply=['schema_version'=>1,'request_id'=>$row['request_id'],'status'=>$manifest['status']??'error','text'=>$row['server_text'],
        'tasks'=>$manifest['tasks']??[],'actions'=>$manifest['actions']??[],'articles'=>$manifest['articles']??[],
        'options'=>$manifest['options']??[],'diagnostics'=>$manifest['diagnostics']??[]];
    if($reply['status']==='error')$reply['error']='temporarily_unavailable';
    foreach($reply['actions'] as &$action)$action['parameters']=(object)$action['parameters'];unset($action);
    if($manifest['had_feature_refs']??false) {
        $reply['feature_refs']=$manifest['feature_refs'];
        foreach($reply['feature_refs'] as &$f)foreach($f['candidates'] as &$candidate)$candidate['parameters']=(object)$candidate['parameters'];unset($f,$candidate);
    }
    return $reply;
}
function assistantRegistryQuotaResponse(AssistantRegistryRepository $repo,?string $installation,array $mobile,AssistantLedger $ledger): array
{
    $quota=$repo->quota($installation);$global=$ledger->summary();$reason='available';$scope=null;
    if(($mobile['enabled']??false)!==true){$reason='pilot_disabled';$scope='pilot';}
    elseif(time()>=($mobile['access_expires_at']??0)){$reason='pilot_expired';$scope='pilot';}
    elseif(($mobile['generation_enabled']??false)!==true){$reason='generation_disabled';$scope='pilot';}
    elseif($global['inflight_calls']>0||$global['uncertain_calls']>0){$reason='request_pending';$scope='budget';}
    else {
        try {
            $model=$mobile['model']??ASSISTANT_DEFAULT_MODEL;$price=$mobile['approved_prices'][$model]??assistantPrivateConfig()['approved_prices'][$model]??null;
            if(!is_array($price))throw new RuntimeException('prices_unavailable');
            $reserve=assistantReservationNano(ASSISTANT_RESERVED_INPUT_TOKENS,ASSISTANT_MAX_OUTPUT_TOKENS,$price);
            if($global['budget_micro_usd']*1000-$global['committed_nano_usd']<$reserve){$reason='global_budget_exhausted';$scope='budget';}
        }catch(Throwable){$reason='service_unavailable';$scope='service';}
    }
    if($reason==='available'&&$quota['state']==='exhausted'){$reason='daily_quota_exhausted';$scope='quota';}
    if($reason==='available'&&$quota['state']==='identity_required'){$reason='installation_required';$scope='quota';}
    return ['schema_version'=>1,'quota'=>$quota,'availability'=>['can_query'=>$reason==='available','reason'=>$reason,'scope'=>$scope,'history_access'=>true]];
}
function assistantRegistryDecorate(array $reply,array $request,array $mobile,AssistantRegistryRepository $repo,AssistantLedger $ledger): array
{
    $extensions=assistantRegistryExtensions($request['client']);
    if(in_array('daily_quota.v1',$extensions,true)) {
        $state=assistantRegistryQuotaResponse($repo,$request['installation_hash']??null,$mobile,$ledger);
        $reply['quota']=$state['quota'];$reply['availability']=$state['availability'];
    }
    if(in_array('final_response.v1',$extensions,true)) {
        $r=$repo->find($request['request_id']);
        $reply['registration']=['schema_version'=>1,'request_id'=>$request['request_id'],
            'materialization_status'=>$r['materialization_status']??'pending','can_report_final'=>$r!==null&&(bool)$r['report_expected']&&$r['redacted_at_utc']===null&&(int)$r['materialization_revision']<32,
            'next_revision'=>$r===null?1:(int)$r['materialization_revision']+1];
    }
    return $reply;
}
/** Optional additive service; no schema flag means the existing pilot remains untouched. */
function assistantRegisteredRun(array $request,array $mobile,array $prompt,?AssistantRegistryRepository $repo=null,
    ?AssistantLedger $ledger=null,?Closure $runner=null,bool $hostingAll=false): array
{
    $repo??=assistantRegistryRuntime($mobile);$extensions=assistantRegistryExtensions($request['client']);
    if($extensions&&($request['installation_hash']??null)===null)throw new AssistantRegistryError('installation_required',422);
    $ledger??=new AssistantLedger(ASSISTANT_MOBILE_LEDGER,$mobile['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD,ASSISTANT_MOBILE_PRIOR_NANO_USD);
    $run=$runner??static fn($r,$m,$p,$l,$h)=>assistantMobileRun($r,$m,$p,ledger:$l,hostingAll:$h);
    if($repo===null) {
        if($extensions)throw new AssistantRegistryError('registry_unavailable');
        return $run($request,$mobile,$prompt,$ledger,$hostingAll);
    }
    $request['body_hash']??=hash('sha256',assistantJson($request));$channel=$hostingAll?'admin':'android';
    $receipt=assistantRegistryReceipt($ledger,$request['request_id']);
    // A deleted/old economic receipt is never reconstructed as another recorded question.
    if($repo->find($request['request_id'])===null&&$receipt!==null)return $run($request,$mobile,$prompt,$ledger,$hostingAll);
    // Retry only a proven pre-dispatch rejection with no economic receipt. Never retry an uncertain provider call.
    $admission=$repo->admit($request,$channel,$receipt===null);
    if(($admission['error']??null)!==null)throw new AssistantRegistryError($admission['error'],$admission['error']==='daily_quota_exhausted'?429:428);
    if(!$admission['dispatch']) {
        $record=$admission['record'];$manifest=json_decode($record['manifest_json'],true);
        if($record['result_status']!=='processing'&&!($manifest['had_plan']??false))
            return assistantRegistryDecorate(assistantRegistryReplay($record),$request,$mobile,$repo,$ledger);
        if($receipt===null||in_array($receipt['state'],['dispatching','uncertain'],true))throw new AssistantRegistryError('request_already_in_progress',429);
    }
    $started=hrtime(true);
    try {
        $reply=$run($request,$mobile,$prompt,$ledger,$hostingAll);
        if(($reply['error']??null)!=='replayed_receipt') {
            $receipt=assistantRegistryReceipt($ledger,$request['request_id']);
            $summary=assistantRegistrySummary($request,$reply,$receipt,(int)round((hrtime(true)-$started)/1000000),$channel);
            $repo->finish($request['request_id'],$summary);
        }
        return assistantRegistryDecorate($reply,$request,$mobile,$repo,$ledger);
    } catch(Throwable $error) {
        $code=$error->getMessage();
        if(!preg_match('/\A[a-z0-9_.-]{1,96}\z/',$code))$code='registry_processing_failed';
        $receipt=assistantRegistryReceipt($ledger,$request['request_id'])??['model'=>$mobile['model']??null,'prompt_version'=>$prompt['id']??null];
        $repo->failed($request['request_id'],$code,$receipt,(int)round((hrtime(true)-$started)/1000000));
        throw $error;
    }
}
