<?php
declare(strict_types=1);
require_once __DIR__.'/contracts.php';
/** Validate and translate already-calculated intervals. No altitude sampling, searches or ephemerides. */
function assistantDailyData(array $d,array $task,array $context,string $model,?string $engine,bool $precise=false): array
{
    if (($d['date']??null)!==$task['date']) throw new RuntimeException('invalid_daily_date');
    [$start,$end]=assistantCivilDate($task['date'],$context['observer']['timezone']);
    $iso=static fn(DateTimeImmutable $at)=>$at->setTimezone(new DateTimeZone('UTC'))->format(
        $precise && $at->format('u')!=='000000'?'Y-m-d\TH:i:s.u\Z':'Y-m-d\TH:i:s\Z');
    $parse=static function(mixed $s) use ($start,$end):DateTimeImmutable {
        if (!is_string($s)||!preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)\z/',$s)) throw new RuntimeException('invalid_crossing');
        $at=new DateTimeImmutable($s);if ($at<$start||$at>$end) throw new RuntimeException('crossing_outside_day');return $at;
    };
    $registered=$model==='AL-specialized-preserved-v1'&&$engine==='1.0.0';
    $data=[];$states=[];$fieldStates=[];$complete=[];$texts=[];$horizonIntervals=[];
    $fields=$task['requested_fields']??array_merge(...array_map(static fn($b)=>[$b.'.rise',$b.'.set'],$task['bodies']));
    foreach ($task['bodies'] as $body) {
        $b=$d[$body]??null;
        if (!is_array($b)||!array_key_exists('rise',$b)||!array_key_exists('set',$b)) throw new RuntimeException('invalid_daily_result');
        $cross=['rise'=>[],'set'=>[]];
        foreach (['rise','set'] as $kind) if ($b[$kind]!==null) {
            $at=$parse($b[$kind]);if ($at>=$end) throw new RuntimeException('crossing_outside_day');$cross[$kind][]=$iso($at);
        }
        $intervals=null;
        if ($registered && array_key_exists('visibility_intervals',$b)) {
            if (!is_array($b['visibility_intervals'])||!array_is_list($b['visibility_intervals'])||count($b['visibility_intervals'])>64) throw new RuntimeException('invalid_intervals');
            $intervals=[];$last=$start;
            foreach ($b['visibility_intervals'] as $i) {
                if (!is_array($i)||array_keys($i)!==['start','end']) throw new RuntimeException('invalid_interval');
                $a=$parse($i['start']);$z=$parse($i['end']);
                if ($a>=$z||$a<$last) throw new RuntimeException('invalid_interval');
                $intervals[]=[$a,$z];$last=$z;
            }
        }
        if ($body==='sun' && $intervals!==null) {
            foreach (['rise'=>0,'set'=>1] as $kind=>$side) {
                $boundaries=array_map(static fn($i)=>$iso($i[$side]),$intervals);
                if ($b[$kind]!==null&&!in_array($iso($parse($b[$kind])),$boundaries,true)) throw new RuntimeException('daily_interval_mismatch');
            }
        }
        $initial=$intervals===null?null:($intervals!==[]&&$intervals[0][0]==$start?'above':'below');
        $state='unknown';
        $allAbove=$intervals!==null&&count($intervals)===1&&$intervals[0][0]==$start&&$intervals[0][1]==$end;
        $allBelow=$intervals===[];
        if ($body==='moon'&&$intervals!==null) {
            $derived=['rise'=>[],'set'=>[]];
            foreach ($intervals as [$a,$z]) {
                if ($a>$start) $derived['rise'][]=$iso($a);
                if ($z<$end) $derived['set'][]=$iso($z);
            }
            foreach (['rise','set'] as $kind) {
                // The first crossing agrees with the intervals; a clipped boundary is not an event.
                $all=array_values(array_unique(array_merge($cross[$kind],$derived[$kind])));
                usort($all,static fn($a,$b)=>(new DateTimeImmutable($a))<=>(new DateTimeImmutable($b)));
                if (($b[$kind]===null&&$all)||($b[$kind]!==null&&$all[0]!==$iso($parse($b[$kind])))) throw new RuntimeException('daily_interval_mismatch');
                $cross[$kind]=$all;
            }
            $complete[$body]=true;
        } else $complete[$body]=false;
        if ($intervals!==null && $b['rise']===null&&$b['set']===null && ($allAbove||$allBelow)) {
            $state=$allAbove?'all_day_above':'all_day_below';
        } elseif ($intervals!==null) $state='changes_or_partial_intervals';
        $states[$body]=['initial_state'=>$initial,'day_state'=>$state,'all_crossings_available'=>$complete[$body]];
        $horizonIntervals[$body]=$intervals===null?null:array_map(static fn($i)=>['start'=>$iso($i[0]),'end'=>$iso($i[1])],$intervals);
        $parts=[];$name=$body==='sun'?'El Sol':'La Luna';$date=$start->format('d/m/Y');
        foreach (['rise'=>'salida','set'=>'puesta'] as $kind=>$label) {
            if (!in_array($body.'.'.$kind,$fields,true)) continue;
            $data[$body][$kind]=$cross[$kind];
            $fieldStates[$body.'.'.$kind]=$cross[$kind]?($complete[$body]?'available':'available_partial'):(($complete[$body]||in_array($state,['all_day_above','all_day_below'],true))?'confirmed_absent':'unavailable');
            if ($cross[$kind]) {
                $hours=array_map(static fn($s)=>(new DateTimeImmutable($s))->setTimezone($start->getTimezone())->format('H:i'),$cross[$kind]);
                $parts[]=$label.(count($hours)>1?'s ':' ').implode(' y ',$hours);
            } elseif ($complete[$body]||in_array($state,['all_day_above','all_day_below'],true)) $parts[]='no hay '.$label;
            else $parts[]='no tengo una hora de '.$label.' confirmada';
        }
        $text=$name.' · '.$date.': '.implode('; ',$parts).'.';
        if (in_array($state,['all_day_above','all_day_below'],true)) $text.=' Permanece '.($state==='all_day_above'?'sobre':'bajo').' el horizonte durante todo el día.';
        $texts[]=$text;
    }
    $seconds=$end->getTimestamp()-$start->getTimestamp();
    if ($seconds!==86400) $texts[]='Ese día dura '.rtrim(rtrim(number_format($seconds/3600,2,',',''),'0'),',').' horas por el cambio de hora del lugar.';
    return ['status'=>'partial','profile'=>'ac_daily_intervals_diagnostic_v2','reason_code'=>'android_daily_equivalence_unvalidated',
        'data'=>$data,'field_states'=>$fieldStates,'horizon_states'=>$states,'horizon_intervals'=>$horizonIntervals,'requested_fields'=>$fields,
        'requested_coverage'=>['start'=>$iso($start),'end'=>$iso($end)],
        'effective_coverage'=>$registered&& !in_array(null,array_column($states,'initial_state'),true)?['start'=>$iso($start),'end'=>$iso($end)]:null,
        'civil_day_duration_seconds'=>$seconds,'text'=>implode("\n",$texts),
        'limitations'=>['android_equivalence_unvalidated','solar_full_crossing_list_not_exposed']];
}
