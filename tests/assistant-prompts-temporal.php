<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/assistant/mobile.php';
function verify(bool $ok,string $test):void { if (!$ok) throw new RuntimeException($test); }
function contextAt(string $instant,string $zone='America/Argentina/Buenos_Aires'):array
{
    return assistantContext(['reference_instant'=>$instant,'observer'=>[
        'latitude'=>-34.6,'longitude'=>-58.4,'elevation_meters'=>0,'timezone'=>$zone]]);
}
function crossingTask(string $basis):array
{
    return ['operation_id'=>'sun_moon.daily_events','time_basis'=>$basis,'instant'=>null,'date'=>null,
        'day_offset'=>0,'bodies'=>['moon'],'requested_fields'=>['moon.rise']];
}
function intentFor(array $task):array
{
    return ['schema_version'=>3,'kind'=>'calculation','explanation'=>'','article_search_terms'=>[],'article_ids'=>[],
        'action_ids'=>[],'feature_ids'=>[],'unavailable_reason'=>'none','tasks'=>[$task],
        'clarification'=>['question'=>'','options'=>[]]];
}
function ownerData(array $crossings,array &$dates):Closure
{
    return static function(array $r) use ($crossings,&$dates):array {
        $dates[]=$r['date'];
        [$start,$end]=assistantCivilDate($r['date'],$r['observer']['timezone']);
        $rise=$crossings[$r['date']]??null;
        return ['operation'=>'daily','version'=>1,'model'=>'AL-specialized-preserved-v1','engine'=>'1.0.0','data'=>[
            'date'=>$r['date'],'moon'=>['rise'=>$rise,'set'=>null,'visibility_intervals'=>$rise===null?[]:[[
                'start'=>$rise,'end'=>$end->format(DATE_ATOM)]]]]];
    };
}
$dates=[];
$owner=ownerData(['2026-12-05'=>'2026-12-05T06:00:00Z','2026-12-07'=>'2026-12-07T07:30:00Z'],$dates);
$early=contextAt('2026-12-05T05:00:00Z');
$late=contextAt('2026-12-06T00:00:00Z'); // 21:00 local on the fifth.
verify(assistantOccurrence(crossingTask('next'),$early,$owner)['date']==='2026-12-05','next later today');
verify(assistantOccurrence(crossingTask('previous'),$late,$owner)['date']==='2026-12-05','previous earlier today');
$dates=[];
$until=assistantOccurrence(crossingTask('time_until'),$late,$owner);
verify($until['date']==='2026-12-07' && str_contains($until['text'],'31 h 30 min') &&
    $dates===['2026-12-05','2026-12-06','2026-12-07'],'strict next skips empty local dates');
verify(assistantOccurrence(crossingTask('next'),contextAt('2026-12-05T06:00:00Z'),$owner)['date']==='2026-12-07','equal crossing excluded');
$set=crossingTask('next');$set['requested_fields']=['moon.set'];
$setOwner=static fn(array $r):array=>['operation'=>'daily','version'=>1,'model'=>'AL-specialized-preserved-v1','engine'=>'1.0.0',
    'data'=>['date'=>$r['date'],'moon'=>['rise'=>null,'set'=>'2026-12-05T09:30:00Z','visibility_intervals'=>[[
        'start'=>'2026-12-05T00:00:00-03:00','end'=>'2026-12-05T09:30:00Z']]]]];
verify(assistantOccurrence($set,$early,$setOwner)['instant']==='2026-12-05T09:30:00Z','set chooses the parsed end');
$set['time_basis']='previous';
verify(assistantOccurrence($set,$late,$setOwner)['instant']==='2026-12-05T09:30:00Z','previous set');
[$springStart,$springEnd]=assistantCivilDate('2026-03-08','America/New_York');
[$fallStart,$fallEnd]=assistantCivilDate('2026-11-01','America/New_York');
verify($springEnd->getTimestamp()-$springStart->getTimestamp()===82800,'23 hours');
verify($fallEnd->getTimestamp()-$fallStart->getTimestamp()===90000,'25 hours');
$dates=[];
$dstOwner=ownerData(['2026-03-08'=>'2026-03-08T07:30:00Z','2026-11-01'=>'2026-11-01T06:30:00Z'],$dates);
verify(str_contains(assistantOccurrence(crossingTask('time_until'),contextAt('2026-03-08T06:30:00Z','America/New_York'),$dstOwner)['text'],'1 h 0 min'),'elapsed spring');
verify(str_contains(assistantOccurrence(crossingTask('time_until'),contextAt('2026-11-01T05:30:00Z','America/New_York'),$dstOwner)['text'],'1 h 0 min'),'elapsed repeated time');
$dates=[];
$apiaOwner=ownerData(['2011-12-31'=>'2011-12-30T18:00:00Z'],$dates);
verify(assistantOccurrence(crossingTask('next'),contextAt('2011-12-30T06:00:00Z','Pacific/Apia'),$apiaOwner)['date']==='2011-12-31'
    && $dates===['2011-12-29','2011-12-31'],'skipped civil date');
$unverified=static fn(array $r):array=>['operation'=>'daily','version'=>1,'model'=>'unknown',
    'data'=>['date'=>$r['date'],'moon'=>['rise'=>null,'set'=>null]]];
verify(assistantOccurrence(crossingTask('next'),$late,$unverified)['status']==='unavailable','missing is not empty');
$day=crossingTask('civil_day');
$validation=assistantValidateIntent(intentFor($day),$late,[],[],true);
verify($validation['tasks'][0]['date']==='2026-12-05','today remains today after the event');
$day['day_offset']=1;
verify(assistantValidateIntent(intentFor($day),$late,[],[],true)['tasks'][0]['date']==='2026-12-06','tomorrow means next civil date');
try {assistantValidateIntent(intentFor(crossingTask('next')),$late,[],[]);throw new RuntimeException('accepted v3 in legacy');}
catch (InvalidArgumentException) {}

$dir=sys_get_temp_dir().'/assistant-prompts-'.bin2hex(random_bytes(8));
$store=new AssistantPromptStore($dir);
try {
    verify($store->version()['text']===file_get_contents(__DIR__.'/../includes/assistant/instructions-v2.txt'),'seed exact');
    $draft=$store->change('draft',1,text:'Un borrador de prueba.');
    verify($store->version()['id']===1 && $draft===2,'draft stays inactive');
    $store->change('activate',1,$draft);
    verify((new AssistantPromptStore($dir))->version()['text']==='Un borrador de prueba.','persist active');
    $restored=$store->change('restore',2,1);
    verify($restored===3 && $store->version()['restored_from']===1 && $store->version()['text']===$store->version(1)['text'],'restore preserves originals');
    try {$store->change('activate',2,1);throw new RuntimeException('accepted stale active');}
    catch (InvalidArgumentException) {}
    $history=[['question'=>'¿A qué hora sale la Luna hoy?','answer'=>'Hoy a las 03:00.']];
    $question='¿Y cuándo vuelve a salir?';
    $price=assistantPriceReferences()['models'][ASSISTANT_DEFAULT_MODEL]+['responses_structured_output_reviewed'=>true,
        'valid_until'=>'2099-12-31','revision'=>'fixture'];
    $providerCalls=0;
    $provider=new AssistantOpenAI('',static function($method,$resource,$request) use (&$providerCalls,$history):array {
        $providerCalls++;
        $wire=json_decode($request['input'][0]['content'][0]['text'],true,32,JSON_THROW_ON_ERROR);
        verify($wire['prior_turns']===$history && $wire['observer_local_datetime']==='2026-12-05T21:00:00-03:00','follow-up uses local clock and prior turn');
        verify(!isset($wire['observer'],$wire['latitude']) && str_contains($request['instructions'],'Un borrador de prueba.')
            && str_contains($request['instructions'],'estrictamente después'),'editable plus fixed contract and no coordinates');
        return ['status'=>'completed','usage'=>['input_tokens'=>500,'output_tokens'=>100],
            'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>assistantJson(intentFor(crossingTask('next')))]]]]];
    });
    $config=['enabled'=>true,'generation_enabled'=>true,'approved_prices'=>[ASSISTANT_DEFAULT_MODEL=>$price]];
    $ledger=new AssistantLedger($dir);
    $id=str_repeat('a',32);$hash=str_repeat('b',64);
    $call=assistantGenerate($config,$provider,$ledger,$id,$question,$late,ASSISTANT_DEFAULT_MODEL,[],[],$history,$hash,$store->version(2));
    verify($call['receipt']['prompt_version']===2 && $store->version()['id']===3,'preview records draft, leaves active');
    $replay=assistantGenerate($config,$provider,$ledger,$id,$question,$late,ASSISTANT_DEFAULT_MODEL,[],[],$history,$hash,$store->version(3));
    verify($replay['receipt']['prompt_version']===2 && $providerCalls===1,'replay retains original version');
    $request=['request_id'=>$id,'question'=>$question,'context'=>$late,'client'=>['actions'=>assistantMobileActions()]];
    $catalog=['revision'=>'fixture','topics'=>[],'articles'=>[]];
    $reply=assistantMobileResponse($request,$catalog,$call,$ledger->summary(),$owner);
    verify($reply['status']==='answer' && $reply['tasks']===[] && str_contains($reply['text'],'07/12/2026') &&
        $reply['diagnostics']['prompt_version']===2,'legacy client receives deterministic answer and version');
    $call['raw_interpretation']=intentFor($day);
    $reply=assistantMobileResponse($request,$catalog,$call,$ledger->summary(),static fn()=>throw new RuntimeException('unexpected_owner'));
    verify($reply['status']==='plan' && $reply['tasks'][0]['date']==='2026-12-06' && $reply['tasks'][0]['operation_version']===2,'civil day still delegated to Android');
    $request['question']='¿Cuándo es la próxima salida de la Luna?';
    $reply=assistantMobileResponse($request,$catalog,$call,$ledger->summary());
    verify($reply['status']==='clarification' && $reply['tasks']===[],'explicit next cannot fall back to a civil day');
    try {
        assistantGenerate($config,$provider,new AssistantLedger($dir,0),str_repeat('c',32),$question,$late,ASSISTANT_DEFAULT_MODEL,[],[],$history,null,$store->version(2));
        throw new RuntimeException('accepted exhausted budget');
    } catch (RuntimeException $error) {verify($error->getMessage()==='experimental_budget_exhausted' && $providerCalls===1,'budget before test dispatch');}
} finally {
    foreach (glob($dir.'/*') as $file) unlink($file);
    if (is_dir($dir)) rmdir($dir);
}
echo "assistant prompt and temporal tests passed\n";
