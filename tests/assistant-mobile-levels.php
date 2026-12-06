<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/assistant/mobile.php';

$checks=0;
function checkLevel(bool $condition,string $message):void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function rejectLevel(Closure $operation,string $error):void {
    try { $operation(); }
    catch (InvalidArgumentException $e) { checkLevel($e->getMessage()===$error,$error); return; }
    throw new RuntimeException('Expected rejection: '.$error);
}
function inputFor(string $question,string $level,int $revision,array $actions,string $registry=ASSISTANT_MOBILE_REFERENCE_REGISTRY):array {
    return ['schema_version'=>1,'request_id'=>str_repeat('a',32),'question'=>$question,'history'=>[],
        'context'=>['reference_instant'=>'2026-12-06T00:00:00Z','observer'=>[
            'latitude'=>-34.6,'longitude'=>-58.4,'elevation_meters'=>0,'timezone'=>'America/Argentina/Buenos_Aires']],
        'client'=>['product'=>'aquellas_lunas','package'=>'com.aquellaslunas.app.debug','version_code'=>27,
            'registry_revision'=>$registry,'level'=>$level,'visibility'=>'NAKED_EYE','policy_revision'=>$revision,'actions'=>$actions]];
}
function intentForLevel(string $kind,array $features=[],array $tasks=[],string $text=''):array {
    return ['schema_version'=>3,'kind'=>$kind,'feature_ids'=>$features,'unavailable_reason'=>'none','explanation'=>$text,
        'article_search_terms'=>[],'article_ids'=>[],'action_ids'=>[],'tasks'=>$tasks,
        'clarification'=>['question'=>'','options'=>[]]];
}
function replyForLevel(array $input,array $intent,?Closure $owner=null):array {
    $request=assistantMobileRequest($input);
    return assistantMobileResponse($request,['revision'=>'test','articles'=>[],'topics'=>[]],
        ['receipt'=>[],'raw_interpretation'=>$intent,'status'=>'interpreted'],[
            'estimated_cost_nano_usd'=>0,'budget_micro_usd'=>5000000,'remaining_micro_usd'=>5000000],$owner);
}
function firstCandidate(array $reply):array {
    return $reply['feature_refs'][0]['candidates'][0];
}

$task=['operation_id'=>'sun_moon.daily_events','time_basis'=>'civil_day','instant'=>null,'date'=>null,'day_offset'=>1,
    'bodies'=>['moon'],'requested_fields'=>['moon.rise']];
$phase=['operation_id'=>'moon.phase_at','time_basis'=>'reference','instant'=>null,'date'=>null,'day_offset'=>0,
    'bodies'=>[],'requested_fields'=>['phase']];
$intents=[
    '¿A qué hora sale la Luna mañana?'=>intentForLevel('calculation',[],[$task]),
    '¿Qué fase tiene la Luna ahora?'=>intentForLevel('calculation',[],[$phase]),
];
$owner=static fn(array $r):array=>['version'=>1,'engine'=>'1.0.0','model'=>'AL-specialized-preserved-v1','operation'=>'daily',
    'data'=>['date'=>$r['date'],'moon'=>['rise'=>'2026-12-06T01:00:00Z','set'=>null,
        'visibility_intervals'=>[['start'=>'2026-12-06T01:00:00Z','end'=>'2026-12-06T03:00:00Z']]]]];
$relative=$task;
$relative['time_basis']='next';
$relative['day_offset']=0;
$plans=$prompts=$answers=[];
foreach (['basic'=>0,'photography'=>1,'complete'=>51] as $level=>$revision) {
    $actions=$level==='basic'?['sky.day.open']:[];
    foreach ($intents as $question=>$intent) {
        $input=inputFor($question,$level,$revision,$actions);
        $request=assistantMobileRequest($input);
        checkLevel(!array_key_exists('policy',$request['client']),'No inferred policy');
        $prompt=assistantBuildRequest($question,$request['context'],ASSISTANT_DEFAULT_MODEL,[],$request['client'],[]);
        $prompts[$question]??=$prompt;
        checkLevel($prompts[$question]===$prompt,'Provider context independent of level, policy revision and actions');
        $response=replyForLevel($input,$intent);
        $plans[$question]??=$response['tasks'];
        checkLevel($response['status']==='plan'&&$response['tasks']===$plans[$question]&&count($response['tasks'])===1,'Identical local plan');
        checkLevel($response['actions']===[]&&firstCandidate($response)['action_id']==='sky.day.open','Candidate independent of route announcement');
        if ($intent['tasks'][0]['operation_id']==='sun_moon.daily_events') {
            checkLevel(firstCandidate($response)['parameters']->date==='2026-12-06','Exact civil date always sent for Android to classify');
        }
    }
    $r=replyForLevel(inputFor('¿Cuándo es la próxima salida de la Luna?',$level,$revision,$actions),
        intentForLevel('calculation',[],[$relative]),$owner);
    $answers[]=$r['text'];
    checkLevel($r['status']==='answer'&&$r['tasks']===[]&&str_contains($r['text'],'22:00'),'Identical resolver result');
    foreach ([['¿Por qué no veo Fotografía?','photography.open','photography.open',[]],
        ['Trayectorias de planetas en el mapa del cielo','map.planet-trails','sky_map.open',['section'=>'trails']],
        ['¿Cómo cambio a Completo?','settings.usage','settings.usage',[]]] as [$q,$feature,$action,$params]) {
        $reply=replyForLevel(inputFor($q,$level,$revision,[]),intentForLevel('app_help',[$feature],[],
            'La herramienta está oculta en el dispositivo. Sólo se habilita en nivel Completo.'));
        checkLevel($reply['actions']===[]&&$reply['feature_refs'][0]['feature_id']===$feature,'Relevant inaccessible feature');
        checkLevel(firstCandidate($reply)===['action_id'=>$action,'action_version'=>1,'parameters'=>firstCandidate($reply)['parameters']]
            && (array)firstCandidate($reply)['parameters']===$params,'Concrete registered candidate');
        checkLevel(!str_contains($reply['text'],'oculta en el dispositivo')&&!str_contains($reply['text'],'habilita en nivel Completo'),'No model access claims');
    }
}
checkLevel(count(array_unique($answers))===1,'Same scientific presentation');
$photo=assistantFeatureReferences(['photography.open']);
$opinion=assistantMobileFeatureReferences($photo,null,assistantContext(inputFor('Fotografía','basic',0,[])['context']));
checkLevel(array_keys($opinion[0])===['feature_id','label','candidates'],'No hidden, required level or eligibility from hosting');
$withoutContext=assistantMobileFeatureReferences(assistantFeatureReferences(['eclipses.open.geometry','help.widgets.solar_lunar']),null,
    assistantContext(inputFor('Eclipses','basic',0,[])['context']));
checkLevel($withoutContext[0]['candidates']===[]&&$withoutContext[1]['candidates']===[],'No placeholder or non-navigable action');
$hidden=assistantMobileFeatureReferences(assistantFeatureReferences(['night.details']),null,
    assistantContext(inputFor('Detalles de la noche','complete',51,[])['context']));
checkLevel($hidden[0]['feature_id']==='night.details'&&$hidden[0]['candidates']===[]
    && !isset($hidden[0]['minimum_level']),'A hidden-by-default feature can be described without inventing access');

$q='¿A qué hora sale la Luna mañana?';
$legacy=inputFor($q,'basic',0,['settings.open','sky.day.open'],ASSISTANT_MOBILE_REGISTRY);
$response=replyForLevel($legacy,$intents[$q]);
checkLevel(!array_key_exists('feature_refs',$response)&&$response['actions'][0]['action_id']==='sky.day.open'
    && $response['actions'][0]['parameters']->date==='2026-12-06','Unchanged old-client projection');
$legacy['client']['actions'][]='settings.usage';
rejectLevel(fn()=>assistantMobileRequest($legacy),'invalid_action');
$unknown=inputFor('Fotografía','basic',0,['unknown.open']);
rejectLevel(fn()=>assistantMobileRequest($unknown),'invalid_action');
$unknown['client']['actions']=[];
$unknown['client']['registry_revision']='android-debug.99';
rejectLevel(fn()=>assistantMobileRequest($unknown),'client_unsupported');
$claimed=assistantCompose(intentForLevel('conceptual',[],[],
    'La Luna refleja la luz del Sol. Fotografía requiere el nivel Completo. El mapa está deshabilitado en Android.'),
    $q,assistantMobileRequest(inputFor($q,'complete',999,[]))['context'],['revision'=>'test','articles'=>[],'topics'=>[]],occurrences:true);
checkLevel($claimed['final_text']==='La Luna refleja la luz del Sol.','Explicit access assertions removed from model prose');
checkLevel(count(assistantMobileActions(ASSISTANT_MOBILE_REFERENCE_REGISTRY))===36,'Transferred native action registry');
echo "PASS $checks checks; Android levels, navigation references and legacy contract, no OpenAI\n";
