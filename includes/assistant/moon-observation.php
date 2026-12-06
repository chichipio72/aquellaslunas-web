<?php
declare(strict_types=1);
require_once __DIR__.'/occurrences.php';

const ASSISTANT_MOON_BEHAVIOR_REVISION='moon-observation.1';

/** One frozen observer; reuse exact responses during this execution only, with a shared deadline. */
function assistantObservationOwner(?Closure $owner,int $deadline): Closure
{
    $cache=[];$failures=[];
    return static function(array $request) use ($owner,$deadline,&$cache,&$failures):array {
        if (!in_array($request['operation']??null,['daily','visibility-evaluate','visibility-reading','moon-instant'],true)) throw new RuntimeException('invalid_owner_operation');
        $key=assistantJson($request);
        if (isset($cache[$key])) return $cache[$key];
        if (isset($failures[$key])) throw $failures[$key];
        $remaining=intdiv($deadline-hrtime(true),1_000_000_000);
        if ($remaining<1) throw new RuntimeException('search_time_limit');
        try {$reply=$owner!==null?$owner($request):assistantOwnerRequest($request,min($remaining,6));}
        catch (Throwable $error) {$failures[$key]=$error;throw $error;}
        if (hrtime(true)>$deadline) throw new RuntimeException('search_time_limit');
        if (($reply['version']??null)!==1||($reply['operation']??null)!==$request['operation']||!is_array($reply['data']??null)
            ||($request['operation']!=='moon-instant'&&(($reply['model']??null)!=='AL-specialized-preserved-v1'||($reply['engine']??null)!=='1.0.0'))) throw new RuntimeException('invalid_owner_result');
        return $cache[$key]=$reply;
    };
}

/** Decode the owner's integer nanoseconds without float epoch arithmetic or new astronomical criteria. */
function assistantVisibilityInstant(mixed $nano): DateTimeImmutable
{
    if (!is_int($nano)) throw new RuntimeException('invalid_visibility_instant');
    $seconds=intdiv($nano,1_000_000_000);
    if ($nano<0&&$nano%1_000_000_000!==0) $seconds--;
    $micro=intdiv($nano-$seconds*1_000_000_000,1000);
    $date=DateTimeImmutable::createFromFormat('U.u',sprintf('%d.%06d',$seconds,$micro));
    if ($date===false) throw new RuntimeException('invalid_visibility_instant');
    return $date->setTimezone(new DateTimeZone('UTC'));
}

function assistantVisibilityCurrent(array $data,array $context): array
{
    $current=$data['current']??null;
    $reference=assistantInstant($context['reference_instant']);
    if (!is_array($current)||assistantVisibilityInstant($current['instant']??null)!=$reference
        ||!in_array($current['visibility']??null,['NO_VISIBLE','VISIBLE_EXPERIMENTADOS','VISIBLE'],true)
        ||!is_numeric($current['moonAltitudeDegrees']??null)||!is_finite((float)$current['moonAltitudeDegrees'])
        ||$current['moonAltitudeDegrees'] < -90||$current['moonAltitudeDegrees']>90) throw new RuntimeException('invalid_visibility_current');
    return ['instant'=>$reference->format('Y-m-d\TH:i:s\Z'),'category'=>$current['visibility'],
        'moon_altitude_degrees'=>(float)$current['moonAltitudeDegrees'],
        'model_fingerprint'=>is_string($data['model_fingerprint']??null)?$data['model_fingerprint']:null];
}

function assistantVisibilityOpportunity(array $data,array $context): array
{
    if (!array_key_exists('opportunity',$data)) throw new RuntimeException('missing_visibility_opportunity');
    $reference=assistantInstant($context['reference_instant']);$limit=$reference->modify('+7 days');
    if (assistantVisibilityInstant($data['searchLimitExclusive']??null)!=$limit) throw new RuntimeException('invalid_visibility_coverage');
    $op=$data['opportunity'];
    if ($op===null) return ['status'=>'not_found','start'=>null,'end'=>null,'search_end'=>$limit->format('Y-m-d\TH:i:s\Z')];
    if (!is_array($op)) throw new RuntimeException('invalid_visibility_opportunity');
    $start=assistantVisibilityInstant($op['startInclusive']??null);$end=assistantVisibilityInstant($op['endExclusive']??null);
    $category=$op['atStart']['visibility']??null;
    if ($start<$reference||$end<=$start||$end>$limit||!is_bool($op['endLimitedBySearch']??null)
        ||!in_array($category,['VISIBLE','VISIBLE_EXPERIMENTADOS'],true)
        ||assistantVisibilityInstant($op['atStart']['instant']??null)!=$start) throw new RuntimeException('invalid_visibility_opportunity');
    return ['status'=>$op['endLimitedBySearch']?'partial':'complete',
        'start'=>$start->format('Y-m-d\TH:i:s.u\Z'),'end'=>$end->format('Y-m-d\TH:i:s.u\Z'),
        'category'=>$category,'search_end'=>$limit->format('Y-m-d\TH:i:s\Z')];
}

/** Orchestration and presentation only: daily intervals, contrast and opportunity come from AC. */
function assistantMoonObservation(array $task,array $context,?Closure $owner=null): array
{
    $deadline=hrtime(true)+9_000_000_000;$fetch=assistantObservationOwner($owner,$deadline);
    $reference=assistantInstant($context['reference_instant']);$zone=new DateTimeZone($context['observer']['timezone']);
    $today=$reference->setTimezone($zone)->format('Y-m-d');
    $mode=$task['time_basis'];$parts=[];$details=['horizon'=>'unknown','visibility'=>['status'=>'unavailable'],'opportunity'=>['status'=>'unavailable']];
    $failures=[];$selectedDate=null;$todayRises=[];
    $crossTask=static fn(string $basis,string $field):array=>['operation_id'=>'sun_moon.daily_events','time_basis'=>$basis,
        'date'=>null,'instant'=>null,'day_offset'=>0,'bodies'=>['moon'],'requested_fields'=>[$field]];
    if ($mode!=='next_visibility') {
        try {
            $reply=$fetch(['operation'=>'daily','observer'=>$context['observer'],'date'=>$today]);
            $daily=assistantDailyData($reply['data'],array_replace($crossTask('civil_day','moon.rise'),['date'=>$today]),$context,$reply['model'],$reply['engine'],true);
            $intervals=$daily['horizon_intervals']['moon']??null;
            if ($intervals===null) throw new RuntimeException('missing_horizon_intervals');
            $details['horizon']='below';
            foreach ($intervals as $interval) if ($reference>=new DateTimeImmutable($interval['start'])&&$reference<new DateTimeImmutable($interval['end'])) $details['horizon']='above';
            $details['horizon_coverage']=$daily['effective_coverage'];
            $todayRises=$daily['data']['moon']['rise'];
        } catch (Throwable) {$failures[]='horizon_unavailable';}
    }
    // Current contrast is kept even if the more expensive seven-day forecast cannot finish.
    $request=['operation'=>'visibility-evaluate','observer'=>$context['observer'],'instant'=>$context['reference_instant']];
    try {$details['visibility']=['status'=>'complete']+assistantVisibilityCurrent($fetch($request)['data'],$context);}
    catch (Throwable) {$failures[]='visibility_unavailable';}

    if ($mode==='current_and_next') {
        // Chronology is selected before formatting and never from a model-proposed date.
        $details['next_rise']=assistantOccurrence($crossTask('next','moon.rise'),$context,$fetch,$deadline);
        $selectedDate=$details['next_rise']['date'];
        if ($details['horizon']==='above') {
            $lastToday=array_values(array_filter($todayRises,static fn($iso)=>(new DateTimeImmutable($iso))<=$reference));
            $details['last_rise']=$lastToday?['status'=>'complete','instant'=>$lastToday[count($lastToday)-1],
                'date'=>$today,'source'=>'ac_engine','model'=>'AL-specialized-preserved-v1','engine'=>'1.0.0']
                :assistantOccurrence($crossTask('previous','moon.rise'),$context,$fetch,$deadline);
            $details['next_set']=assistantOccurrence($crossTask('next','moon.set'),$context,$fetch,$deadline);
            $last=$details['last_rise'];
            $parts[]=$last['status']==='complete'?'La Luna ya salió '.assistantEventWhen(new DateTimeImmutable($last['instant']),$context).' y sigue sobre el horizonte.'
                :'La Luna está sobre el horizonte. '.$last['text'];
            $parts[]=$details['next_set']['text'];
        } elseif ($details['horizon']==='below') $parts[]='La Luna está bajo el horizonte ahora.';
        else $parts[]='No pude confirmar si la Luna está sobre el horizonte ahora.';
        $parts[]=$details['next_rise']['text'];
        foreach (['next_rise','last_rise','next_set'] as $field) if (isset($details[$field])&&$details[$field]['status']!=='complete') $failures[]=$field.'_'.$details[$field]['status'];
    } elseif ($mode==='visibility_now') {
        $parts[]=match($details['horizon']) {
            'above'=>'La Luna está sobre el horizonte ahora.',
            'below'=>'La Luna está bajo el horizonte ahora.',
            default=>'No pude confirmar si la Luna está sobre el horizonte ahora.'};
    }

    $category=$details['visibility']['category']??null;
    if ($category==='VISIBLE') $parts[]='Las condiciones astronómicas son favorables para verla a simple vista ahora.';
    elseif ($category==='VISIBLE_EXPERIMENTADOS') $parts[]='Puede distinguirse a simple vista ahora, con dificultad; favorece a observadores experimentados.';
    elseif ($category==='NO_VISIBLE') $parts[]=$details['horizon']==='above'
        ?'Aunque está sobre el horizonte, las condiciones para distinguirla a simple vista son desfavorables ahora.'
        :'Las condiciones para verla a simple vista no son favorables ahora.';
    else $parts[]='No pude evaluar las condiciones de observación a simple vista.';

    if ($category==='NO_VISIBLE') {
        try {
            $request['operation']='visibility-reading';$reading=$fetch($request)['data'];
            if (assistantVisibilityCurrent($reading,$context)!==array_intersect_key($details['visibility'],array_flip(['instant','category','moon_altitude_degrees','model_fingerprint']))) throw new RuntimeException('visibility_current_mismatch');
            $op=assistantVisibilityOpportunity($reading,$context);$details['opportunity']=$op;
            if ($op['status']==='not_found') $parts[]='El servicio no encontró una oportunidad favorable en los próximos siete días.';
            else {
                $start=new DateTimeImmutable($op['start']);$selectedDate??=$start->setTimezone($zone)->format('Y-m-d');
                $parts[]='La próxima oportunidad se espera '.assistantEventWhen($start,$context,true)
                    .($op['category']==='VISIBLE_EXPERIMENTADOS'?'; al principio puede ser difícil distinguirla.':'.');
                if ($op['status']==='partial') $parts[]='El final de esa ventana queda fuera del período consultado.';
            }
        } catch (Throwable) {$failures[]='opportunity_unavailable';$parts[]='No pude confirmar cuándo mejorarán esas condiciones.';}
    } elseif ($category!==null) $details['opportunity']=['status'=>'visible_now','start'=>$context['reference_instant']];
    if ($category!==null) $parts[]='Esto no contempla nubes ni obstáculos locales.';
    $guide=assistantFeatureGuidance(['sky.day.open'],true);if ($guide!=='') $parts[]=$guide;
    return ['status'=>$failures?'partial':'complete','date'=>$selectedDate,'text'=>implode(' ',$parts),
        'operation_id'=>'moon.observation','operation_version'=>1,'time_basis'=>$mode,'reference_instant'=>$context['reference_instant'],
        'data'=>$details,'failures'=>$failures,'provider'=>'hosting','source'=>'ac_engine',
        'model'=>'AL-specialized-preserved-v1','engine'=>'1.0.0','equivalence_validated'=>false,
        'profile'=>'ac_moon_observation_v1','weather_available'=>false];
}

/** Existing daily data, with tense and civil labels added outside the astronomical engine. */
function assistantDailyObservationText(array $daily,array $context): string
{
    $parts=[];$reference=assistantInstant($context['reference_instant']);
    foreach ($daily['data'] as $body=>$fields) foreach ($fields as $field=>$events) {
        $name=($field==='rise'?'salida':'puesta').($body==='moon'?' de la Luna':' del Sol');
        foreach ($events as $iso) {
            $event=new DateTimeImmutable($iso);
            $parts[]='La '.$name.($event<$reference?' fue ':($event==$reference?' ocurre ahora, ':' es ')).assistantEventWhen($event,$context)
                .($event<$reference?' (ya ocurrió).':'.');
        }
        if (!$events) $parts[]=($daily['field_states'][$body.'.'.$field]==='confirmed_absent'?'No hay ':'No pude confirmar una ').$name.' el '.(new DateTimeImmutable($daily['requested_coverage']['start']))->setTimezone(new DateTimeZone($context['observer']['timezone']))->format('d/m/Y').'.';
    }
    foreach ($daily['horizon_states'] as $body=>$state) {
        if (in_array($state['day_state'],['all_day_above','all_day_below'],true)) $parts[]=($body==='moon'?'La Luna':'El Sol').' permanece '.($state['day_state']==='all_day_above'?'sobre':'bajo').' el horizonte todo ese día.';
    }
    if ($daily['civil_day_duration_seconds']!==86400) $parts[]='Ese día dura '.rtrim(rtrim(number_format($daily['civil_day_duration_seconds']/3600,2,',',''),'0'),',').' horas por el cambio de hora del lugar.';
    return implode(' ',$parts);
}
