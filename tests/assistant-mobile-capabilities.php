<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/assistant/mobile.php';
$checks=0;
function cpCheck(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function cpReject(Closure $run,string $reason):void {
    try{$run();}catch(Throwable $e){cpCheck($e->getMessage()===$reason,'Expected '.$reason.', got '.$e->getMessage());return;}
    throw new RuntimeException('Expected rejection '.$reason);
}
function cpInput(string $registry,string $level='basic',string $question='¿Cuándo sale la Luna?'):array {
    return ['schema_version'=>1,'request_id'=>str_repeat('b',32),'question'=>$question,'history'=>[],
        'context'=>['reference_instant'=>'2026-12-06T12:00:00Z','observer'=>['latitude'=>-34.6,'longitude'=>-58.4,'elevation_meters'=>0,'timezone'=>'UTC']],
        'client'=>['product'=>'aquellas_lunas','package'=>'com.aquellaslunas.app.debug','version_code'=>27,'registry_revision'=>$registry,
            'level'=>$level,'visibility'=>'NAKED_EYE','policy_revision'=>0,'actions'=>assistantMobileActions($registry)]];
}
function cpTask(string $basis='current_and_next'):array {
    return ['operation_id'=>'moon.observation','time_basis'=>$basis,'date'=>null,'instant'=>null,'day_offset'=>0,'bodies'=>['moon'],
        'requested_fields'=>assistantOperationCatalog(true)['moon.observation']['requested_fields'][$basis]];
}
function cpIntent(array $tasks):array {
    return ['schema_version'=>4,'kind'=>'calculation','feature_ids'=>[],'unavailable_reason'=>'none','explanation'=>'','article_search_terms'=>[],
        'article_ids'=>[],'action_ids'=>[],'tasks'=>$tasks,'clarification'=>['question'=>'','options'=>[]]];
}
function cpOwner(array &$calls):Closure {
    return static function(array $r)use(&$calls):array {
        $calls[]=$r;
        if($r['operation']==='daily') {
            $date=$r['date'];$rise=$date.'T09:00:00Z';$set=$date.'T21:00:00Z';
            $data=['date'=>$date,'moon'=>['rise'=>$rise,'set'=>$set,'visibility_intervals'=>[['start'=>$rise,'end'=>$set]]],
                'sun'=>['rise'=>$date.'T07:00:00Z','set'=>$date.'T19:00:00Z','visibility_intervals'=>[['start'=>$date.'T07:00:00Z','end'=>$date.'T19:00:00Z']]]];
        } elseif($r['operation']==='moon-instant') {
            $data=['datetime'=>['utc'=>$r['instant']],'phase'=>['name'=>'menguante','illumination_fraction'=>0.3]];
        } else {
            cpCheck($r['operation']==='visibility-evaluate','Existing contrast service selected');
            $data=['current'=>['instant'=>(new DateTimeImmutable($r['instant']))->getTimestamp()*1_000_000_000,
                'visibility'=>'VISIBLE','moonAltitudeDegrees'=>20.],'opportunity'=>null,'model_fingerprint'=>'test'];
        }
        return ['version'=>1,'operation'=>$r['operation'],'engine'=>'1.0.0','model'=>'AL-specialized-preserved-v1','data'=>$data];
    };
}
function cpReply(array $input,array $intent,?Closure $owner=null,bool $admin=false):array {
    return assistantMobileResponse(assistantMobileRequest($input),['revision'=>'fixture','articles'=>[],'topics'=>[]],
        ['status'=>'interpreted','raw_interpretation'=>$intent,'receipt'=>[]],
        ['estimated_cost_nano_usd'=>0,'budget_micro_usd'=>5000000,'remaining_micro_usd'=>5000000],$owner,$admin);
}
$daily=['operation_id'=>'sun_moon.daily_events','time_basis'=>'civil_day','instant'=>null,'date'=>null,'day_offset'=>0,'bodies'=>['moon'],'requested_fields'=>['moon.rise']];
$relative=$daily;$relative['time_basis']='next';
$phase=['operation_id'=>'moon.phase_at','time_basis'=>'reference','instant'=>null,'date'=>null,'day_offset'=>0,'bodies'=>[],'requested_fields'=>['phase']];
$noOwner=static fn()=>throw new RuntimeException('unexpected_owner');
$localPlans=[];$providerPrompts=[];
foreach(['android-debug.1','android-debug.2','android-debug.3'] as $registry) {
    foreach(['basic','photography','complete'] as $level) {
        $input=cpInput($registry,$level);$request=assistantMobileRequest($input);
        $prompt=assistantBuildRequest($input['question'],$request['context'],ASSISTANT_DEFAULT_MODEL,[],$request['client'],[]);
        $providerPrompts[$registry]??=$prompt;cpCheck($providerPrompts[$registry]===$prompt,'Provider instructions independent of level');
        $calls=[];$reply=cpReply($input,cpIntent([cpTask()]),$registry==='android-debug.3'?$noOwner:cpOwner($calls));
        if($registry==='android-debug.3') {
            cpCheck($reply['status']==='plan'&&$reply['tasks'][0]['operation_version']===1,'Observation v1 local preferred');
            cpCheck($reply['tasks'][0]['time_basis']==='current_and_next'&&$reply['tasks'][0]['instant']===null&&$reply['tasks'][0]['date']===null,'Frozen reference, no candidate event time');
            cpCheck($calls===[]&&$reply['diagnostics']['hosting_results']===[],'No redundant hosting calculation');
            $localPlans[]=$reply['tasks'];
        } else {
            cpCheck($reply['status']==='answer'&&$reply['tasks']===[]&&count($calls)>0,'Old registry uses hosting');
            cpCheck(str_contains($reply['text'],'ya salió hoy a las 09:00')&&str_contains($reply['text'],'mañana a las 09:00'),'No past event as future');
        }
        cpCheck(isset($reply['feature_refs'])===($registry!=='android-debug.1'),'Reference envelope compatibility');
        if($registry!=='android-debug.1') {
            $help=cpInput($registry,$level,'¿Por qué no veo Fotografía?');$help['client']['actions']=[];
            $intent=cpIntent([]);$intent['kind']='app_help';$intent['feature_ids']=['photography.open'];
            $r=cpReply($help,$intent,$noOwner);
            cpCheck($r['feature_refs'][0]['candidates'][0]['action_id']==='photography.open','Features of any level can be recommended without access assertions');
            cpCheck(!str_contains($r['text'],'nivel Completo')&&!str_contains($r['text'],'nivel Fotografía'),'Required access level stays in Android');
        }
        foreach([[$daily,'¿A qué hora sale la Luna hoy?'],[$relative,'¿Cuándo es la próxima salida de la Luna?']] as [$task,$question]) {
            $calls=[];$r=cpReply(cpInput($registry,$level,$question),cpIntent([$task]),$registry==='android-debug.3'?$noOwner:cpOwner($calls));
            cpCheck(($r['status']==='plan')===($registry==='android-debug.3'),'Lunar day and relative provider selection');
            if($registry==='android-debug.3') cpCheck($r['tasks'][0]['operation_version']===3,'Daily v3 explicitly negotiated');
        }
        $r=cpReply(cpInput($registry,$level,'¿Qué fase tiene la Luna ahora?'),cpIntent([$phase]),$noOwner);
        cpCheck($r['status']==='plan'&&$r['tasks'][0]['operation_version']===2,'Phase v2 preserved');
        $tomorrow=$daily;$tomorrow['day_offset']=1;
        $r=cpReply(cpInput($registry,$level,'¿A qué hora sale la Luna mañana?'),cpIntent([$tomorrow]),$noOwner);
        cpCheck($r['status']==='plan'&&$r['tasks'][0]['operation_version']===($registry==='android-debug.3'?3:2),'Future dates retain legacy compatibility');
    }
}
cpCheck($localPlans[0]===$localPlans[1]&&$localPlans[1]===$localPlans[2],'Identical local calculations in all levels');
foreach(['visibility_now'=>'¿Puedo ver la Luna ahora?','next_visibility'=>'¿Cuándo podré ver la Luna?'] as $mode=>$question) {
    $r=cpReply(cpInput('android-debug.3','basic',$question),cpIntent([cpTask($mode)]),$noOwner);
    cpCheck($r['status']==='plan'&&$r['tasks'][0]['requested_fields']===cpTask($mode)['requested_fields'],'Local visibility fields negotiated: '.$mode);
}
foreach(['previous'=>'¿Cuándo fue la última salida de la Luna?','time_until'=>'¿Cuánto falta para que salga la Luna?'] as $mode=>$question) {
    $t=$relative;$t['time_basis']=$mode;$r=cpReply(cpInput('android-debug.3','basic',$question),cpIntent([$t]),$noOwner);
    cpCheck($r['status']==='plan'&&$r['tasks'][0]['operation_version']===3&&$r['tasks'][0]['time_basis']===$mode,'Relative local mode: '.$mode);
}
$calls=[];$r=cpReply(cpInput('android-debug.3'),cpIntent([cpTask()]),cpOwner($calls),true);
cpCheck($r['status']==='answer'&&$r['tasks']===[]&&count($calls)>0,'Administration stays on hosting even with .3');
$bad=cpInput('android-debug.3');$bad['client']['version_code']=28;
cpReject(static fn()=>assistantMobileRequest($bad),'client_unsupported');
$bad=cpInput('android-debug.4');cpReject(static fn()=>assistantMobileRequest($bad),'client_unsupported');
$bad=cpInput('android-debug.3');$bad['client']['package']='com.aquellaslunas.app';cpReject(static fn()=>assistantMobileRequest($bad),'client_unsupported');
$sun=$relative;$sun['bodies']=['sun'];$sun['requested_fields']=['sun.rise'];
cpCheck(assistantMobileLocalVersion(cpInput('android-debug.3')['client'],$sun)===null,'Only lunar relative v3 registered');

$root=sys_get_temp_dir().'/assistant-capabilities-'.bin2hex(random_bytes(8));mkdir($root,0700);
$clock=2000000000;$store=new AssistantContinuationStore($root.'/plans',static function()use(&$clock):int{return $clock;});
$binding=str_repeat('c',64);$request=assistantMobileRequest(cpInput('android-debug.3'));
$request['body_hash']=hash('sha256',assistantJson($request));
$response=cpReply(cpInput('android-debug.3'),cpIntent([cpTask()]),$noOwner);
$arguments=array_column($response['diagnostics']['selected_tasks'],'arguments','task_id');
try {
    $issued=$store->remember($request,$response,$arguments,$binding,$clock+300);
    cpCheck($issued['tasks'][0]['fallback_allowed']&&isset($issued['plan']),'Recoverable plan issued without provider work');
    cpCheck($issued['plan']['expires_at']===gmdate('Y-m-d\TH:i:s\Z',$clock+300),'Never extends pilot expiry');
    cpCheck(assistantJson($store->replay($request['request_id'],$request['body_hash'],$binding))===assistantJson($issued),'Query replay returns identical wire plan and token');
    cpReject(static fn()=>$store->replay($request['request_id'],str_repeat('f',64),$binding),'idempotency_conflict');
    $saved=file_get_contents($root.'/plans/'.$request['request_id'].'.json');
    cpCheck(!str_contains($saved,'¿Cuándo')&&!str_contains($saved,'history')&&!str_contains($saved,$issued['plan']['continuation_token']),'No question, history or literal continuation token stored');
    cpCheck((fileperms($root.'/plans/'.$request['request_id'].'.json')&0777)===0600,'Private plan permissions');
    $input=['schema_version'=>1,'request_id'=>$request['request_id'],'continuation_id'=>str_repeat('d',32),
        'plan_id'=>$issued['plan']['plan_id'],'plan_revision'=>1,'context_id'=>$issued['plan']['context_id'],
        'continuation_token'=>$issued['plan']['continuation_token'],'failed_tasks'=>[['task_id'=>'task1','reason'=>'calculation_failed']]];
    foreach(['plan_id','context_id','continuation_token'] as $field) {
        $invalid=$input;$invalid[$field]=str_repeat('0',strlen($input[$field]));
        cpReject(static fn()=>$store->continue($invalid,$binding,$noOwner),'continuation_not_found');
    }
    cpReject(static fn()=>$store->continue($input,str_repeat('e',64),$noOwner),'continuation_not_found');
    foreach(['cancelled','invalid_parameters','empty','outside_coverage'] as $reason) {
        $invalid=$input;$invalid['failed_tasks'][0]['reason']=$reason;cpReject(static fn()=>$store->continue($invalid,$binding,$noOwner),'invalid_continuation');
    }
    $invalid=$input;$invalid['context']=$request['context'];cpReject(static fn()=>$store->continue($invalid,$binding,$noOwner),'Campos incompletos o desconocidos.');
    $invalid=$input;$invalid['failed_tasks'][0]['task_id']='task2';cpReject(static fn()=>$store->continue($invalid,$binding,$noOwner),'task_not_recoverable');
    $unknown=$input;$unknown['request_id']=str_repeat('0',32);$beforeFiles=glob($root.'/plans/*');
    cpReject(static fn()=>$store->continue($unknown,$binding,$noOwner),'continuation_not_found');
    cpCheck(glob($root.'/plans/*')===$beforeFiles,'Unknown plans create no lock files or execution state');
    $invalid=$input;$invalid['plan_revision']=2;cpReject(static fn()=>$store->continue($invalid,$binding,$noOwner),'invalid_continuation');
    $calls=[];$patch=$store->continue($input,$binding,cpOwner($calls));$count=count($calls);
    cpCheck($count>0&&$patch['message_type']==='task_replacements'&&count($patch['replacements'])===1,'Only failed task resolved by hosting');
    cpCheck(!isset($patch['text'],$patch['tasks'],$patch['actions'],$patch['articles']),'Replacement patch keeps successful local results and references intact');
    cpCheck($patch['context_id']===$issued['plan']['context_id']&&$patch['plan_id']===$issued['plan']['plan_id'],'Original plan/context bound');
    cpCheck($patch['replacements'][0]['result']['reference_instant']===$request['context']['reference_instant'],'Hosting uses original reference, not continuation time');
    cpCheck(str_contains($patch['replacements'][0]['result']['text'],'mañana a las 09:00'),'Chronology preserved in continuation');
    cpCheck($store->continue($input,$binding,$noOwner)===$patch,'Same continuation replay does not calculate');
    $another=$input;$another['continuation_id']=str_repeat('e',32);
    $other=$store->continue($another,$binding,$noOwner);
    cpCheck($other['replacements']===$patch['replacements'],'Different continuation ID cannot calculate task twice');
    $conflict=$input;$conflict['failed_tasks'][0]['reason']='data_missing';
    cpReject(static fn()=>$store->continue($conflict,$binding,$noOwner),'idempotency_conflict');
    $clock+=301;cpReject(static fn()=>$store->continue($input,$binding,$noOwner),'continuation_expired');
    cpCheck(!file_exists($root.'/plans/'.$request['request_id'].'.json'),'Expired precise context removed');
    $expired=json_decode(file_get_contents($root.'/plans/'.$request['request_id'].'.expired'),true);
    cpCheck(!isset($expired['context'],$expired['response'],$expired['token_seed'],$expired['tasks']),'Expired tombstone has no coordinates, results or seed');

    // Two concurrent continuation IDs: owner work starts once, outside the short plan lock.
    $clock+=1;$request['request_id']=str_repeat('f',32);$request['body_hash']=str_repeat('a',64);
    $response['request_id']=$request['request_id'];
    $race=$store->remember($request,$response,$arguments,$binding,$clock+600);
    $input['request_id']=$request['request_id'];$input['plan_id']=$race['plan']['plan_id'];$input['context_id']=$race['plan']['context_id'];$input['continuation_token']=$race['plan']['continuation_token'];
    $files=[];$processes=[];
    foreach(['1','2'] as $letter) {
        $child=$input;$child['continuation_id']=str_repeat($letter,32);
        $code='require '.var_export(__DIR__.'/../includes/assistant/mobile.php',true).';$store=new AssistantContinuationStore('.var_export($root.'/plans',true).',static fn()=>'.$clock.');$reply=$store->continue('.var_export($child,true).','.var_export($binding,true).',static function($r){file_put_contents('.var_export($root.'/owner-calls',true).',"x",FILE_APPEND|LOCK_EX);usleep(200000);throw new RuntimeException("fixture unavailable");});echo ($reply["status"]??$reply["message_type"]);';
        $proc=proc_open([PHP_BINARY,'-n','-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$proc,$pipes];
    }
    $out=[];foreach($processes as [$proc,$pipes]) {$out[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);cpCheck(proc_close($proc)===0,'Concurrent process completes '.$err);}
    cpCheck(strlen(file_get_contents($root.'/owner-calls'))===2,'One observation attempt: daily and current visibility fail once each, no duplicate computation');
    cpCheck(!array_diff($out,['pending','task_replacements'])&&in_array('task_replacements',$out,true),'Concurrent requests return a patch or an in-flight status: '.json_encode($out));

    $request['request_id']=str_repeat('a',32);$response['request_id']=$request['request_id'];
    $issued=$store->remember($request,$response,$arguments,$binding,$clock+600);
    $input['request_id']=$request['request_id'];$input['plan_id']=$issued['plan']['plan_id'];$input['context_id']=$issued['plan']['context_id'];$input['continuation_token']=$issued['plan']['continuation_token'];
    $pending=null;$calls=[];$engine=cpOwner($calls);$duplicate=$input;$duplicate['continuation_id']=str_repeat('0',32);
    $during=static function($r)use($store,$duplicate,$binding,$engine,&$pending):array {
        if($pending===null)$pending=$store->continue($duplicate,$binding,static fn()=>throw new RuntimeException('must not duplicate'));
        return $engine($r);
    };
    $patch=$store->continue($input,$binding,$during);
    cpCheck($pending['status']==='pending'&&$patch['message_type']==='task_replacements','In-flight continuation returns pending while owner runs outside lock');

    $mixedInput=cpInput('android-debug.3','basic','¿Qué fase tiene la Luna ahora y a qué hora sale hoy?');
    $mixedInput['request_id']=str_repeat('7',32);$mixedRequest=assistantMobileRequest($mixedInput);$mixedRequest['body_hash']=str_repeat('7',64);
    $mixed=cpReply($mixedInput,cpIntent([$phase,$daily]),$noOwner);
    $mixedArgs=array_column($mixed['diagnostics']['selected_tasks'],'arguments','task_id');
    $mixed=$store->remember($mixedRequest,$mixed,$mixedArgs,$binding,$clock+600);
    cpCheck(count($mixed['tasks'])===2&&!$mixed['tasks'][0]['fallback_allowed']&&$mixed['tasks'][1]['fallback_allowed'],'Mixed plan preserves independent successful phase task');
    $cont=$input;$cont['request_id']=$mixedRequest['request_id'];$cont['plan_id']=$mixed['plan']['plan_id'];$cont['context_id']=$mixed['plan']['context_id'];$cont['continuation_token']=$mixed['plan']['continuation_token'];
    $cont['failed_tasks']=[['task_id'=>'task2','reason'=>'data_missing']];$ownerCalls=[];
    $patch=$store->continue($cont,$binding,cpOwner($ownerCalls));
    cpCheck(count($patch['replacements'])===1&&$patch['replacements'][0]['task_id']==='task2'&&array_column($ownerCalls,'operation')===['daily'],'Only failed daily task recomputed; successful phase never requested');

    // End-to-end private service with a simulated Responses transport and an isolated real ledger.
    $roundtrip=new AssistantContinuationStore($root.'/roundtrip');$ledger=new AssistantLedger($root.'/ledger');
    $price=assistantPriceReferences()['models'][ASSISTANT_DEFAULT_MODEL]+['revision'=>'fixture','responses_structured_output_reviewed'=>true,'valid_until'=>'2099-12-31'];
    $mobile=['enabled'=>true,'generation_enabled'=>true,'access_expires_at'=>time()+3600,'access_sha256'=>str_repeat('e',64),
        'model'=>ASSISTANT_DEFAULT_MODEL,'approved_prices'=>[ASSISTANT_DEFAULT_MODEL=>$price],'budget_micro_usd'=>5000000];
    $calls=0;$history=[['question'=>'¿A qué hora sale la Luna hoy?','answer'=>'Ya salió hoy a las 09:00.']];
    $provider=new AssistantOpenAI('',static function($method,$resource,$body)use(&$calls,$history):array {
        $calls++;cpCheck($method==='POST'&&$resource==='responses','One interpretation dispatch only');
        $data=json_decode($body['input'][0]['content'][0]['text'],true);
        cpCheck($data['reference_instant']==='2026-12-06T12:00:00Z'&&$data['prior_turns']===$history,'Frozen temporal context in follow-up interpretation');
        return ['status'=>'completed','usage'=>['input_tokens'=>100,'output_tokens'=>100,
            'input_tokens_details'=>['cached_tokens'=>0,'cache_write_tokens'=>0],'output_tokens_details'=>['reasoning_tokens'=>0]],
            'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>assistantJson(cpIntent([cpTask()]))]]]]];
    });
    $request=assistantMobileRequest(cpInput('android-debug.3'));$request['request_id']=str_repeat('9',32);$request['history']=$history;
    $catalog=['revision'=>'fixture','articles'=>[],'topics'=>[]];$prompt=assistantBaselinePrompt();
    $issued=assistantMobileRun($request,$mobile,$prompt,$provider,$ledger,$catalog,continuations:$roundtrip,owner:$noOwner);
    cpCheck($issued['status']==='plan'&&$issued['tasks'][0]['fallback_allowed']&&isset($issued['plan']),'Private query service persists recoverable local plan');
    $again=assistantMobileRun($request,$mobile,$prompt,$provider,$ledger,$catalog,continuations:$roundtrip,owner:$noOwner);
    cpCheck($calls===1&&assistantJson($again)===assistantJson($issued),'Query retry reuses stored response without interpretation or calculation');
    $before=$ledger->summary();cpCheck($before['uncertain_calls']===0&&$before['calls']===1,'Simulated query settled once');
    $input['request_id']=$request['request_id'];$input['plan_id']=$issued['plan']['plan_id'];$input['context_id']=$issued['plan']['context_id'];$input['continuation_token']=$issued['plan']['continuation_token'];
    $ownerCalls=[];$patch=$roundtrip->continue($input,assistantContinuationBinding($mobile),cpOwner($ownerCalls));
    cpCheck($calls===1&&$ledger->summary()===$before&&count($ownerCalls)>0,'Technical continuation consumes no model call, tokens or budget');
    $modified=$request;$modified['question']='Una pregunta diferente.';
    cpReject(static fn()=>assistantMobileRun($modified,$mobile,$prompt,$provider,$ledger,$catalog,continuations:$roundtrip,owner:$noOwner),'idempotency_conflict');
    $admin=$request;$admin['request_id']=str_repeat('8',32);$ownerCalls=[];
    $adminReply=assistantMobileRun($admin,$mobile,$prompt,$provider,$ledger,$catalog,hostingAll:true,continuations:$roundtrip,owner:cpOwner($ownerCalls));
    cpCheck($adminReply['status']==='answer'&&$adminReply['tasks']===[]&&!isset($adminReply['plan'])&&count($ownerCalls)>0,'Administrative service resolves on hosting without issuing continuation');
} finally {
    foreach(['plans','roundtrip','ledger'] as $dir) {
        foreach(glob($root.'/'.$dir.'/*')?:[] as $p)unlink($p);
        if(is_dir($root.'/'.$dir))rmdir($root.'/'.$dir);
    }
    foreach(glob($root.'/*')?:[] as $p)unlink($p);rmdir($root);
}
echo "PASS $checks checks; capabilities, providers, continuation, context, levels and legacy, no OpenAI\n";
