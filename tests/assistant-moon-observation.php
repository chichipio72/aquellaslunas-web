<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/assistant/mobile.php';
$checks=0;
function moCheck(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function moContext(string $instant='2026-12-06T12:00:00Z',string $zone='UTC'):array {
    return assistantContext(['reference_instant'=>$instant,'observer'=>['latitude'=>-34.6037,'longitude'=>-58.3816,'elevation_meters'=>25,'timezone'=>$zone]]);
}
function moTask(string $basis='current_and_next'):array {
    return ['operation_id'=>'moon.observation','time_basis'=>$basis,'instant'=>null,'date'=>null,'day_offset'=>0,'bodies'=>['moon'],
        'requested_fields'=>assistantOperationCatalog(true)['moon.observation']['requested_fields'][$basis]];
}
function moIntent(array $task):array {
    return ['schema_version'=>4,'kind'=>'calculation','explanation'=>'','unavailable_reason'=>'none','feature_ids'=>[],
        'article_ids'=>[],'article_search_terms'=>[],'action_ids'=>[],'tasks'=>[$task],'clarification'=>['question'=>'','options'=>[]]];
}
function moNano(string $iso):int {return (new DateTimeImmutable($iso))->getTimestamp()*1_000_000_000;}
/** Explicit synthetic intervals, not an ephemeris implementation. */
function moOwner(array $days,array $context,string $category='VISIBLE',?string $opStart=null,array &$calls=[]):Closure {
    return static function(array $r) use($days,$context,$category,$opStart,&$calls):array {
        $calls[]=$r;
        moCheck($r['observer']===$context['observer'],'Original observer preserved');
        if($r['operation']==='daily') {
            [$start,$end]=assistantCivilDate($r['date'],$r['observer']['timezone']);
            $m=$days[$r['date']]??['rise'=>null,'set'=>null,'visibility_intervals'=>[]];
            $data=['date'=>$r['date'],'moon'=>$m];
        } else {
            moCheck($r['instant']===$context['reference_instant'],'Visibility uses exact reference');
            $current=['instant'=>moNano($r['instant']),'visibility'=>$category,'moonAltitudeDegrees'=>$category==='NO_VISIBLE'?12.:20.];
            $data=['current'=>$current,'opportunity'=>null,'model_fingerprint'=>'fixture-contrast'];
            if($r['operation']==='visibility-reading') {
                $limit=(new DateTimeImmutable($r['instant']))->modify('+7 days')->getTimestamp()*1_000_000_000;
                $data['searchLimitExclusive']=$limit;
                if($opStart!==null) $data['opportunity']=['startInclusive'=>moNano($opStart),'endExclusive'=>moNano($opStart)+7200_000_000_000,
                    'atStart'=>['instant'=>moNano($opStart),'visibility'=>'VISIBLE_EXPERIMENTADOS'],'endLimitedBySearch'=>false];
            } else moCheck($r['operation']==='visibility-evaluate','Closed owner operation selection');
        }
        return ['version'=>1,'operation'=>$r['operation'],'engine'=>'1.0.0','model'=>'AL-specialized-preserved-v1','data'=>$data];
    };
}
function moDay(?string $rise,?string $set,array $intervals):array {
    return ['rise'=>$rise,'set'=>$set,'visibility_intervals'=>array_map(static fn($i)=>['start'=>$i[0],'end'=>$i[1]],$intervals)];
}
function moReply(array $intent,string $question,array $context,Closure $owner,string $registry=ASSISTANT_MOBILE_REGISTRY,bool $admin=false):array {
    return assistantMobileResponse(['request_id'=>str_repeat('d',32),'question'=>$question,'history'=>[],'context'=>$context,
        'client'=>['actions'=>assistantMobileActions($registry),'registry_revision'=>$registry]],['articles'=>[],'revision'=>'fixture','topics'=>[]],
        ['status'=>'interpreted','raw_interpretation'=>$intent,'receipt'=>['prompt_version'=>1]],
        ['estimated_cost_nano_usd'=>0,'budget_micro_usd'=>5000000,'remaining_micro_usd'=>5000000],$owner,$admin);
}
$days=[
 '2026-12-06'=>moDay('2026-12-06T09:00:00Z','2026-12-06T21:00:00Z',[['2026-12-06T09:00:00Z','2026-12-06T21:00:00Z']]),
 '2026-12-07'=>moDay('2026-12-07T10:00:00Z','2026-12-07T22:00:00Z',[['2026-12-07T10:00:00Z','2026-12-07T22:00:00Z']]),
];
foreach(['before'=>'2026-12-06T08:00:00Z','above'=>'2026-12-06T12:00:00Z','after'=>'2026-12-06T23:00:00Z'] as $scenario=>$instant) {
    $context=moContext($instant);$calls=[];$owner=moOwner($days,$context,calls:$calls);
    $r=moReply(moIntent(moTask()),'¿Cuándo sale la Luna?',$context,$owner);
    moCheck($r['status']==='answer'&&$r['tasks']===[],'Generic query returns evaluated text');
    $data=$r['diagnostics']['hosting_results'][0]['data'];
    moCheck(($data['horizon']==='above')===($scenario==='above'),'Horizon from intervals');
    moCheck($data['next_rise']['instant']===($scenario==='before'?'2026-12-06T09:00:00Z':'2026-12-07T10:00:00Z'),'Strict next from original clock');
    moCheck(str_contains($r['text'],$scenario==='before'?'hoy a las 09:00':'mañana a las 10:00'),'Relative local date presentation');
    if($scenario==='above') {
        moCheck(str_contains($r['text'],'ya salió hoy a las 09:00')&&str_contains($r['text'],'puesta de la Luna es hoy a las 21:00'),'Already above: previous rise, next set, next rise');
        moCheck(!str_contains($r['text'],'próxima salida de la Luna es hoy a las 09:00'),'Original error cannot recur');
    }
    $keys=array_map('assistantJson',$calls);moCheck(count($keys)===count(array_unique($keys)),'Daily results reused exactly within execution');
    moCheck(!isset($r['feature_refs']),'Installed .1 keeps legacy envelope');
    moCheck($r['diagnostics']['backend_revision']===ASSISTANT_MOON_BEHAVIOR_REVISION,'Backend revision exposed for verification');
}
$overnight=[
 '2026-12-05'=>moDay('2026-12-05T20:00:00Z',null,[['2026-12-05T20:00:00Z','2026-12-06T00:00:00Z']]),
 '2026-12-06'=>moDay('2026-12-06T23:00:00Z','2026-12-06T06:00:00Z',[
     ['2026-12-06T00:00:00Z','2026-12-06T06:00:00Z'],['2026-12-06T23:00:00Z','2026-12-07T00:00:00Z']]),
];
$context=moContext('2026-12-06T03:00:00Z');$calls=[];
$r=assistantMoonObservation(moTask(),$context,moOwner($overnight,$context,calls:$calls));
moCheck($r['data']['horizon']==='above'&&$r['data']['last_rise']['instant']==='2026-12-05T20:00:00Z','Last rise can be yesterday');
moCheck(str_contains($r['text'],'ya salió ayer a las 20:00')&&str_contains($r['text'],'hoy a las 06:00'),'Overnight formatted without comparing two first daily events');

$context=moContext('2026-12-06T09:00:00Z');$calls=[];$r=assistantMoonObservation(moTask(),$context,moOwner($days,$context,calls:$calls));
moCheck($r['data']['horizon']==='above'&&$r['data']['last_rise']['instant']==='2026-12-06T09:00:00Z','Inclusive current rise at boundary');
moCheck($r['data']['next_rise']['instant']==='2026-12-07T10:00:00Z','Next remains strictly later at equality');
$context=moContext('2026-12-06T21:00:00Z');$calls=[];$r=assistantMoonObservation(moTask(),$context,moOwner($days,$context,calls:$calls));
moCheck($r['data']['horizon']==='below','At setting endpoint horizon interval is closed on the right');

$ba=moContext('2026-12-07T01:00:00Z','America/Argentina/Buenos_Aires');$calls=[];
$baDays=[
 '2026-12-06'=>moDay('2026-12-06T07:00:00Z','2026-12-06T18:00:00Z',[['2026-12-06T07:00:00Z','2026-12-06T18:00:00Z']]),
 '2026-12-07'=>moDay('2026-12-07T08:00:00Z','2026-12-07T19:00:00Z',[['2026-12-07T08:00:00Z','2026-12-07T19:00:00Z']]),
];
$r=assistantMoonObservation(moTask(),$ba,moOwner($baDays,$ba,calls:$calls));
moCheck($r['data']['next_rise']['instant']==='2026-12-07T08:00:00Z'&&str_contains($r['text'],'mañana a las 05:00'),'UTC date cannot replace observer date');
$dst=moContext('2026-11-01T05:30:00Z','America/New_York');
moCheck(assistantEventWhen(new DateTimeImmutable('2026-11-01T06:30:00Z'),$dst)==='hoy a las 01:30 (UTC-05:00)','Repeated civil hour has explicit changed offset');
moCheck(assistantEventWhen(new DateTimeImmutable('2011-12-30T18:00:00Z'),moContext('2011-12-30T06:00:00Z','Pacific/Apia'))==='el 31/12/2011 a las 08:00 (UTC+14:00)','Omitted local date is not mislabeled tomorrow');

$delayed=['2026-12-09'=>moDay('2026-12-09T11:00:00Z',null,[['2026-12-09T11:00:00Z','2026-12-10T00:00:00Z']])];
$context=moContext();$calls=[];$r=assistantMoonObservation(moTask(),$context,moOwner($delayed,$context,calls:$calls));
moCheck($r['data']['next_rise']['date']==='2026-12-09'&&str_contains($r['text'],'el 09/12/2026'),'Skips multiple no-crossing days');
foreach(['creciente fino','menguante fino','cerca de Luna nueva'] as $phase) {
    $calls=[];$owner=moOwner($days,$context,'NO_VISIBLE','2026-12-09T18:30:00Z',$calls);
    $r=assistantMoonObservation(moTask(),$context,$owner);
    moCheck($r['data']['horizon']==='above'&&$r['data']['visibility']['category']==='NO_VISIBLE',$phase.' above is not favorable');
    moCheck(str_contains($r['text'],'desfavorables ahora')&&str_contains($r['text'],'el 09/12/2026, alrededor de las 18:30'),$phase.' several-day opportunity from existing service');
    moCheck(str_contains($r['text'],'mañana a las 10:00')&&str_contains($r['text'],'observadores')===false,'Next rise differs from observation opportunity');
    moCheck(str_contains($r['text'],'no contempla nubes ni obstáculos'),'No weather or horizon guarantee');
    moCheck($r['data']['opportunity']['category']==='VISIBLE_EXPERIMENTADOS'&&str_contains($r['text'],'al principio puede ser difícil'),'Difficulty comes from atStart category');
}
foreach(['visibility_now','next_visibility'] as $mode) {
    $calls=[];$owner=moOwner($days,$context,'NO_VISIBLE','2026-12-09T18:30:00Z',$calls);
    $question=$mode==='visibility_now'?'¿Puedo ver la Luna ahora?':'¿Cuándo podré ver la Luna?';
    $r=moReply(moIntent(moTask($mode)),$question,$context,$owner,ASSISTANT_MOBILE_REFERENCE_REGISTRY);
    moCheck($r['tasks']===[]&&str_contains($r['text'],'el 09/12/2026'),'Visibility intent evaluated without daily rise substitution');
    moCheck(!str_contains($r['text'],'próxima salida'),'Do not add unrelated rise to visibility-only query');
    moCheck($r['feature_refs'][0]['feature_id']==='sky.day.open','New .2 references retained');
    moCheck($r['diagnostics']['selected_tasks'][0]['arguments']['time_basis']===$mode,'Interpretation inspectable');
}
$calls=[];$r=assistantMoonObservation(moTask('next_visibility'),$context,moOwner($days,$context,'VISIBLE',null,$calls));
moCheck($r['data']['opportunity']['status']==='visible_now'&&str_contains($r['text'],'favorables'),'Next opportunity may be now');
moCheck(count($calls)===1&&$calls[0]['operation']==='visibility-evaluate','Visible now does not launch a forecast');
$calls=[];$r=assistantMoonObservation(moTask('next_visibility'),$context,moOwner([],$context,'NO_VISIBLE',null,$calls));
moCheck($r['data']['opportunity']['status']==='not_found'&&str_contains($r['text'],'próximos siete días'),'Complete no-opportunity distinct from error');

foreach(['above','below'] as $state) {
    $polar=[];
    for($i=-7;$i<8;$i++) {
        $day=(new DateTimeImmutable('2026-12-06',new DateTimeZone('UTC')))->modify(sprintf('%+d days',$i));
        $polar[$day->format('Y-m-d')]=moDay(null,null,$state==='above'?[[$day->format(DATE_ATOM),$day->modify('+1 day')->format(DATE_ATOM)]]:[]);
    }
    $calls=[];$r=assistantMoonObservation(moTask(),$context,moOwner($polar,$context,calls:$calls));
    moCheck($r['data']['horizon']===$state&&$r['data']['next_rise']['status']==='not_found','Continuous '.$state.' horizon during search');
    moCheck(str_contains($r['text'],'ocho fechas civiles')&&!str_contains($r['text'],'mañana'),'Polar query never invents tomorrow');
}
$calls=[];$good=moOwner($days,$context,'NO_VISIBLE','2026-12-09T18:30:00Z',$calls);
$broken=static function($r) use($good):array {if($r['operation']==='visibility-reading')throw new RuntimeException('offline');return $good($r);};
$r=assistantMoonObservation(moTask(),$context,$broken);
moCheck($r['status']==='partial'&&$r['data']['visibility']['category']==='NO_VISIBLE'&&str_contains($r['text'],'No pude confirmar cuándo'),'Forecast failure retains current contrast and rise');
$unregistered=static function($r) use($good):array {$reply=$good($r);$reply['model']='other';return $reply;};
$r=assistantMoonObservation(moTask(),$context,$unregistered);
moCheck($r['status']==='partial'&&$r['data']['horizon']==='unknown'&&$r['data']['next_rise']['status']==='unavailable','Unknown model is not empty or a guessed horizon');
moCheck(!str_contains($r['text'],'No hay salida')&&!str_contains($r['text'],'próximos siete días'),'No absence from failures');
$badTime=static function($r) use($good):array {$reply=$good($r);if($r['operation']!=='daily')$reply['data']['current']['instant']+=1_000_000_000;return $reply;};
$r=assistantMoonObservation(moTask('visibility_now'),$context,$badTime);
moCheck($r['data']['visibility']['status']==='unavailable'&&!str_contains($r['text'],'son favorables'),'Wrong reference time never applied');
$badWindow=static function($r) use($good):array {$reply=$good($r);if($r['operation']==='visibility-reading')unset($reply['data']['searchLimitExclusive']);return $reply;};
$r=assistantMoonObservation(moTask('next_visibility'),$context,$badWindow);
moCheck($r['data']['opportunity']['status']==='unavailable'&&!str_contains($r['text'],'próximos siete días'),'Missing search coverage is not a valid empty window');

$civil=['operation_id'=>'sun_moon.daily_events','time_basis'=>'civil_day','date'=>null,'instant'=>null,'day_offset'=>0,'bodies'=>['moon'],'requested_fields'=>['moon.rise']];
$calls=[];$owner=moOwner($days,$context,calls:$calls);
$rejected=moReply(moIntent($civil),'¿Cuándo sale la Luna?',$context,static fn()=>throw new RuntimeException('must not run'));
moCheck($rejected['status']==='clarification'&&$rejected['tasks']===[]&&!str_contains($rejected['text'],'09:00'),'Legacy misinterpretation cannot display past rise as future');
foreach([
    ['¿Puedo ver la Luna ahora?',$civil],['¿Cuándo podré ver la Luna?',$civil],
    ['¿Cuándo es la próxima salida de la Luna?',moTask()],['¿Podré ver la Luna mañana?',moTask('visibility_now')],
    ['¿A qué hora sale la Luna hoy?',moTask()],
] as [$question,$wrongTask]) {
    $bad=moReply(moIntent($wrongTask),$question,$context,static fn()=>throw new RuntimeException('must not run'));
    moCheck($bad['status']==='clarification'&&$bad['tasks']===[],'Contradictory interpretation blocked: '.$question);
}
$r=moReply(moIntent($civil),'¿A qué hora sale la Luna hoy?',$context,$owner);
moCheck($r['status']==='answer'&&$r['tasks']===[]&&str_contains($r['text'],'fue hoy a las 09:00 (ya ocurrió)'),'Explicit today annotates past in hosting for installed APK');
moCheck(!str_contains($r['text'],'puesta'),'Today only requests rise');
$civil['day_offset']=1;
$r=moReply(moIntent($civil),'¿A qué hora sale la Luna mañana?',$context,static fn()=>throw new RuntimeException('Android first'));
moCheck($r['status']==='plan'&&$r['tasks'][0]['date']==='2026-12-07'&&$r['tasks'][0]['operation_version']===2,'Future day keeps registered Android priority');
$r=moReply(moIntent($civil),'¿A qué hora sale la Luna mañana?',$context,$owner,admin:true);
moCheck($r['status']==='answer'&&$r['tasks']===[]&&str_contains($r['text'],'es mañana a las 10:00'),'Administration resolves future day with same owner');
$civil['time_basis']='explicit';$civil['day_offset']=0;$civil['date']='2026-12-06';
$r=moReply(moIntent($civil),'¿A qué hora sale la Luna el 6 de diciembre de 2026?',$context,$owner);
moCheck(str_contains($r['text'],'ya ocurrió'),'Explicit past date remains past');
$next=$civil;$next['time_basis']='next';$next['date']=null;
$r=moReply(moIntent($next),'¿Cuándo es la próxima salida de la Luna?',$context,$owner);
moCheck(str_contains($r['text'],'mañana a las 10:00')&&!str_contains($r['text'],'ya salió'),'Explicit next remains only next');

foreach(['¿Cuándo sale la Luna?','¿Puedo ver la Luna ahora?','¿Cuándo podré ver la Luna?'] as $question) {
    $history=[['question'=>'¿A qué hora sale la Luna hoy?','answer'=>'A las 09:00.']];
    $req=assistantBuildRequest($question,$context,ASSISTANT_DEFAULT_MODEL,[],[], $history,['id'=>55,'text'=>'Texto guardado de prueba.']);
    $wire=json_decode($req['input'][0]['content'][0]['text'],true,32,JSON_THROW_ON_ERROR);
    moCheck($req['text']['format']['name']==='al_assistant_intent_v4'&&isset($wire['available_operations']['moon.observation']),'Schema and operation sent together');
    moCheck(str_contains($req['instructions'],'Texto guardado de prueba.')&&str_contains($req['instructions'],'No deduzcas una fecha civil por defecto'),'Saved prompt preserved with mandatory correction');
    moCheck($wire['prior_turns']===$history&&!isset($wire['observer']),'Follow-up context without coordinates');
}
foreach(['¿Y mañana?'=>$civil,'¿Y ahora?'=>moTask('visibility_now'),'¿Y la próxima?'=>$next] as $followup=>$task) {
    if($followup==='¿Y mañana?') {$task['time_basis']='civil_day';$task['day_offset']=1;$task['date']=null;}
    $r=moReply(moIntent($task),$followup,$context,$owner);
    moCheck($r['status']===($followup==='¿Y mañana?'?'plan':'answer'),'Simulated follow-up '.$followup);
}
foreach([2,3] as $version) {
    $raw=moIntent(moTask());$raw['schema_version']=$version;
    try {assistantValidateIntent($raw,$context,[],[],true);moCheck(false,'Old private schema cannot execute new operation');}catch(InvalidArgumentException){moCheck(true,'Old schema rejected');}
}
$raw=moIntent(moTask());$raw['tasks'][0]['instant']=$context['reference_instant'];
try {assistantValidateIntent($raw,$context,[],[],true);moCheck(false,'Model cannot replace observation reference');}catch(InvalidArgumentException){moCheck(true,'Explicit instant rejected for current observation');}
moCheck(assistantVisibilityInstant(-500_000_000)->format('U.u')==='-1.500000','Negative nanoseconds decode without floats');
try {
    assistantObservationOwner(static fn()=>throw new RuntimeException('should not dispatch'),hrtime(true)-1)(['operation'=>'daily']);
    moCheck(false,'Expired deadline dispatched');
} catch(RuntimeException $e) {moCheck($e->getMessage()==='search_time_limit','Deadline checked before any owner request');}
$recorded=json_decode(file_get_contents(__DIR__.'/../docs/asistente-astronomico/salida-visibilidad-2026-12-06/servicios-verificados.json'),true,32,JSON_THROW_ON_ERROR);
$recordedContext=moContext($recorded['reference_instant'],'America/Argentina/Buenos_Aires');
foreach($recorded['rows'] as $row) if($row['operation']!=='daily') {
    moCheck($row['reply']['model']==='AL-specialized-preserved-v1','Recorded service has registered profile');
    $current=assistantVisibilityCurrent($row['reply']['data'],$recordedContext);
    moCheck($current['category']==='NO_VISIBLE','Actual thin-Moon contrast reading replayed');
    if($row['operation']==='visibility-reading') {
        $op=assistantVisibilityOpportunity($row['reply']['data'],$recordedContext);
        moCheck($op['status']==='complete'&&new DateTimeImmutable($op['start'])>assistantInstant($recordedContext['reference_instant'])->modify('+1 day'),'Recorded future window is not the next rise');
    }
}
echo "assistant moon observation: $checks checks passed\n";
