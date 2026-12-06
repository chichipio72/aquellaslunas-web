<?php
declare(strict_types=1);
require_once __DIR__.'/contracts.php';
function assistantErrorText(string $reason,?string $date=null,?string $zone=null): string
{
    if ($reason==='civil_day_skipped' && $date!==null && $zone!==null) {
        $choices=[];$base=new DateTimeImmutable($date,new DateTimeZone('UTC'));
        foreach ([-1,1] as $offset) {
            $d=$base->modify(sprintf('%+d days',$offset))->format('Y-m-d');
            try {assistantCivilDate($d,$zone);$choices[]=(new DateTimeImmutable($d))->format('d/m/Y');} catch (Throwable) {}
        }
        return 'El '.(new DateTimeImmutable($date))->format('d/m/Y').' no existió en la zona horaria de este lugar por un cambio de fecha.'
            .($choices?' Podés consultar el '.implode(' o el ',$choices).'.':' Elegí otra fecha.');
    }
    return match ($reason) {
        'instant_outside_domain','outside_coverage'=>'Los cálculos disponibles abarcan desde 1900 hasta 2100. El día o instante solicitado no queda completo dentro de esa cobertura.',
        'invalid_civil_date'=>'Esa fecha no es válida. Revisá el día, el mes y el año.',
        'invalid_utc_instant'=>'No pude reconocer la fecha y la hora indicadas. Revisá esos datos.',
        'phase_day_policy_pending'=>'La fase varía durante el día. Para consultar un instante preciso necesitás indicar la hora.',
        'operation_unavailable'=>'Todavía no puedo calcular ese resultado en el asistente.',
        'temporal_intent_conflict'=>'¿Querés el próximo cruce desde ahora, el último que pasó o el horario de una fecha determinada?',
        'generation_disabled'=>'La generación del asistente está deshabilitada.',
        'experimental_budget_exhausted'=>'Por ahora no hay presupuesto disponible para otra consulta.',
        'request_already_in_progress','uncertain_request_pending'=>'Hay una consulta pendiente de confirmar. Esperá antes de enviar otra.',
        'replayed_receipt'=>'Esta prueba ya está registrada. El recibo se conserva.',
        'model_refused'=>'No pude responder esa consulta. Podés reformularla dentro de astronomía o el uso de la app.',
        'model_incomplete','invalid_structured_output','interpretation_rejected'=>'No pude interpretar la consulta con suficiente precisión. Probá reformularla.',
        'cancelled'=>'La consulta fue cancelada.',
        default=>'No pude obtener ese dato en este momento. Podés intentarlo más adelante.',
    };
}
function assistantFeatureGuidance(array $ids,bool $again=false): string
{
    $refs=assistantFeatureReferences($ids);
    if (!$refs) return '';
    $paths=array_column($refs,'location');
    return ($again?'Podés volver a consultar estos datos en ':'Podés consultarlo en ').implode(' o ',$paths).'.';
}
function assistantCompose(array $raw,string $question,array $context,array $catalog,bool $evaluate=false,?Closure $owner=null,array $androidClient=[],bool $occurrences=false): array
{
    $out=['status'=>'answer','raw_interpretation'=>$raw,'interpretation'=>null,'references'=>['articles'=>[],'actions'=>[],'features'=>[]],
        'article_selection'=>[],'final_text'=>null,'reason_code'=>null,'plan'=>null];
    try {$intent=assistantValidateIntent($raw,$context,array_column(assistantArticleCandidates($catalog,$question),'id'),array_column(assistantRetrieveFeatures($question,$androidClient),'id'),$occurrences);}
    catch (Throwable $e) {
        $code=in_array($e->getMessage(),['civil_day_skipped','instant_outside_domain','invalid_civil_date','invalid_utc_instant'],true)?$e->getMessage():'interpretation_rejected';
        $date=$raw['tasks'][0]['date']??null;
        $out['status']='unavailable';$out['reason_code']=$code;
        $out['final_text']=assistantErrorText($code,is_string($date)?$date:null,$context['observer']['timezone']);
        return $out;
    }
    if ($intent['kind']==='out_of_scope') {
        $out['interpretation']=$intent;$out['final_text']='Puedo ayudarte con astronomía y con el uso de Aquellas Lunas.';return $out;
    }
    // These checks explain data boundaries; they do not classify arbitrary questions or execute new operations.
    $q=assistantSearchNormalize(assistantQuestionSubject($question));
    // Reject clear contradictions in temporal plans. Only the interpreter assigns the mode.
    if ($occurrences && $intent['kind']==='calculation'
        && !preg_match('/\b(hoy|manana|ayer)\b/u',$q)) {
        $temporalMode=match(true) {
            (bool)preg_match('/\bcuanto (tiempo )?falta\b/u',$q)=>'time_until',
            (bool)preg_match('/\b(por ultima vez|ultima (salida|puesta))\b/u',$q)=>'previous',
            (bool)preg_match('/\b(proxima|siguiente) (salida|puesta)\b/u',$q)=>'next',
            default=>null,
        };
        $crossing=array_values(array_filter($intent['tasks'],static fn($task)=>$task['operation_id']==='sun_moon.daily_events'));
        if ($temporalMode!==null && $crossing && $crossing[0]['time_basis']!==$temporalMode) {
            $out['status']='clarification';
            $out['reason_code']='temporal_intent_conflict';
            $out['final_text']=assistantErrorText('temporal_intent_conflict');
            return $out;
        }
    }
    if (in_array($intent['kind'],['calculation','clarification'],true) && preg_match('/\b(fase|fases|iluminacion|salida|sale|puesta|pone)\b/u',$q)
        && preg_match_all('/\b(\d{4})\b/u',$q,$years)) {
        foreach ($years[1] as $year) if ((int)$year<1900||(int)$year>2100) {
            $intent['kind']='unavailable';$intent['unavailable_reason']='outside_coverage';$intent['tasks']=[];
            $intent['clarification']=['question'=>'','options'=>[]];break;
        }
    }
    $hasPhaseTask=count(array_filter($intent['tasks'],static fn($t)=>$t['operation_id']==='moon.phase_at'))>0;
    $mentionsDay=preg_match('/\b(?:\d{4}|manana|ayer|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\b/u',$q);
    $hasHour=preg_match('/\b(?:\d{1,2}:\d\d|a las? \d{1,2}|ahora|mediodia|medianoche|a esta hora)\b/u',$q);
    if (in_array($intent['kind'],['calculation','clarification'],true) && ($hasPhaseTask||preg_match('/\bfases?\b/u',$q)) && $mentionsDay && !$hasHour) {
        $intent['kind']='unavailable';$intent['unavailable_reason']='phase_day_policy_pending';$intent['tasks']=[];
        $intent['clarification']=['question'=>'','options'=>[]];$intent['feature_ids']=['sky.day.open'];
    }
    $matched=assistantMatchedFeatures($question);
    if (in_array('eclipses.open',$matched,true)) {
        $intent['kind']='unavailable';$intent['unavailable_reason']='operation_unavailable';$intent['tasks']=[];
        $intent['clarification']=['question'=>'','options'=>[]];
    }
    if ($intent['kind']!=='clarification') $intent['feature_ids']=array_values(array_unique(array_merge($intent['feature_ids'],$matched)));
    if ($intent['kind']==='calculation') $intent['feature_ids']=[];
    foreach ($intent['tasks'] as &$task) {
        $intent['feature_ids']=array_values(array_unique(array_merge($intent['feature_ids'],assistantOperationCatalog()[$task['operation_id']]['feature_ids'])));
        if ($task['operation_id']==='moon.phase_at') {
            $phase=preg_match('/\bfases?\b/u',$q);$light=preg_match('/ilumin|porcentaje|fraccion/u',$q);
            if ($phase xor $light) $task['requested_fields']=[$phase?'phase':'illumination'];
        }
        if ($task['operation_id']==='sun_moon.daily_events') {
            $rise=preg_match('/\b(sale|salen|salir|salida|salidas)\b/u',$q);$set=preg_match('/\b(pone|ponen|puesta|puestas)\b/u',$q);
            if ($rise xor $set) $task['requested_fields']=array_map(static fn($b)=>$b.($rise?'.rise':'.set'),$task['bodies']);
        }
    }
    unset($task);
    if ($intent['kind']==='app_help') {
        $targets=$matched?:($intent['feature_ids']?:array_slice(array_column(assistantRetrieveFeatures($question,$androidClient),'id'),0,1));
        if ($targets) {
            $intent['feature_ids']=$targets;
            $knownWorkflow=($targets[0]==='settings.notifications'&&preg_match('/\b(luna|lunar|lunares)\b/u',$q)&&preg_match('/\b(salidas?|sale)\b/u',$q)&&preg_match('/\b(activ\w*|configur\w*|como)\b/u',$q))
                ||($targets[0]==='settings.location'&&preg_match('/\b(cambi\w*|eleg\w*|guard\w*)\b/u',$q));
            if ($knownWorkflow) $intent['explanation']=assistantFeatureHelp($targets[0],$androidClient);
            $intent['action_ids']=[];
        }
    }
    $intent['feature_ids']=array_slice($intent['feature_ids'],0,3);
    $selected=in_array($intent['kind'],['clarification','unavailable'],true)?[]:assistantSelectArticles($intent,$catalog,$question);
    $intent['article_ids']=array_column($selected,'article_id');$out['article_selection']=$selected;
    $out['android_catalog_revision']=assistantAndroidKnowledge()['catalog_revision'];
    $out['android_catalog_sha256']=assistantAndroidCatalogSnapshot()['sha256'];
    $out['retrieved_feature_ids']=array_column(assistantRetrieveFeatures($question,$androidClient),'id');
    $out['discarded_article_ids']=array_values(array_diff($raw['article_ids'],array_column($selected,'article_id')));
    $out['references']=assistantReferences($intent,$catalog,$selected,$androidClient);$out['interpretation']=$intent;$out['plan']=assistantPlan($intent);
    $out['status']=$intent['kind']==='unavailable'?'unavailable':($intent['kind']==='clarification'?'clarification':'answer');
    $out['final_text']=match($intent['kind']) {
        'calculation'=>null,'clarification'=>$intent['clarification']['question'],
        'unavailable'=>assistantErrorText($intent['unavailable_reason']),default=>$intent['explanation']};
    if ($intent['kind']==='unavailable') $out['reason_code']=$intent['unavailable_reason'];
    if ($intent['kind']==='calculation' && $evaluate) {
        $out['hosting_evaluation']=assistantEvaluateHosting($intent,$context,$owner);$out['final_text']=$out['hosting_evaluation']['text'];
    } elseif ($intent['kind']!=='clarification' && $intent['kind']!=='app_help' && $out['final_text']!==null) {
        $guide=assistantFeatureGuidance($intent['feature_ids']);if ($guide) $out['final_text'].=' '.$guide;
    }
    return $out;
}
