<?php
declare(strict_types=1);
require_once __DIR__.'/providers.php';

/** Locate one crossing using daily results supplied by the owning engine. */
function assistantOccurrence(array $task,array $context,?Closure $owner=null,?int $searchDeadline=null): array
{
    $owner ??= static fn(array $request):array=>assistantOwnerRequest($request,4);
    $reference=assistantInstant($context['reference_instant']);
    $zone=new DateTimeZone($context['observer']['timezone']);
    $labelDate=new DateTimeImmutable($reference->setTimezone($zone)->format('Y-m-d'), new DateTimeZone('UTC'));
    [$body,$field]=explode('.',$task['requested_fields'][0]);
    $before=$task['time_basis']==='previous';
    $label=($field==='rise'?'salida':'puesta').($body==='moon'?' de la Luna':' del Sol');
    $deadline=$searchDeadline??hrtime(true)+7_000_000_000;
    $coverage=[];
    try {
        for ($step=0;$step<8;$step++) {
            if (hrtime(true)>=$deadline) throw new RuntimeException('search_time_limit');
            $date=$labelDate->modify(sprintf('%+d days',$before?-$step:$step))->format('Y-m-d');
            try { assistantCivilDate($date,$zone->getName()); }
            catch (InvalidArgumentException $e) {
                if ($e->getMessage()!=='civil_day_skipped') throw $e;
                continue;
            }
            $reply=$owner(['operation'=>'daily','observer'=>$context['observer'],'date'=>$date]);
            if (($reply['version']??null)!==1 || ($reply['operation']??null)!=='daily'
                || !is_array($reply['data']??null) || ($reply['model']??null)!=='AL-specialized-preserved-v1'
                || ($reply['engine']??null)!=='1.0.0') throw new RuntimeException('invalid_owner_result');
            $daily=assistantDailyData($reply['data'],array_replace($task,['date'=>$date]),$context,$reply['model'],$reply['engine']??null,true);
            $coverage[]=$daily['effective_coverage'];
            $state=$daily['field_states'][$body.'.'.$field];
            $crossings=$daily['data'][$body][$field];
            if ($state==='confirmed_absent') continue;
            if ($state==='unavailable') throw new RuntimeException('missing_coverage');
            // The owner exposes the FIRST solar crossing. A partial list only proves a next event
            // if that first crossing itself is strictly after the reference.
            if ($state==='available_partial' && ($before || new DateTimeImmutable($crossings[0])<=$reference)) {
                throw new RuntimeException('partial_coverage');
            }
            foreach ($before?array_reverse($crossings):$crossings as $value) {
                $crossing=new DateTimeImmutable($value);
                if ($before?$crossing>=$reference:$crossing<=$reference) continue;
                $local=assistantEventWhen($crossing,$context);
                $text='La '.($before?'última':'próxima').' '.$label.($before?' fue ':' es ').$local.'.';
                if ($task['time_basis']==='time_until') {
                    $seconds=$crossing->getTimestamp()-$reference->getTimestamp();
                    $minutes=intdiv($seconds,60);
                    $remaining=$minutes===0?'menos de un minuto':intdiv($minutes,60).' h '.($minutes%60).' min';
                    $text.=' Faltan '.$remaining.'.';
                }
                return ['status'=>'complete','date'=>$date,'instant'=>$value,'text'=>$text,'coverage'=>$coverage,
                    'provider'=>'hosting','source'=>'ac_engine','model'=>$reply['model'],'engine'=>$reply['engine'],'equivalence_validated'=>false];
            }
        }
        return ['status'=>'not_found','date'=>null,'instant'=>null,'coverage'=>$coverage,
            'text'=>'No hay '.$label.' en las ocho fechas civiles consultadas'.($before?' hacia atrás.':' desde hoy.')];
    } catch (Throwable $error) {
        return ['status'=>'unavailable','date'=>null,'instant'=>null,'coverage'=>$coverage,
            'reason_code'=>in_array($error->getMessage(),['search_time_limit','missing_coverage','partial_coverage','instant_outside_domain'],true)?$error->getMessage():'owner_unavailable',
            'text'=>'Por ahora no pude confirmar la '.($before?'última':'próxima').' '.$label.' desde ese lugar.'];
    }
}

/** Labels are relative to the frozen observer clock, never the server day. */
function assistantEventWhen(DateTimeImmutable $event,array $context,bool $approximate=false): string
{
    $zone=new DateTimeZone($context['observer']['timezone']);
    $date=$event->setTimezone($zone)->format('Y-m-d');
    $today=assistantInstant($context['reference_instant'])->setTimezone($zone)->format('Y-m-d');
    $label=new DateTimeImmutable($today,new DateTimeZone('UTC'));
    $day=match($date) {
        $today=>'hoy', $label->modify('+1 day')->format('Y-m-d')=>'mañana',
        $label->modify('-1 day')->format('Y-m-d')=>'ayer',
        default=>'el '.$event->setTimezone($zone)->format('d/m/Y'),
    };
    $offset=$zone->getOffset($event)!==$zone->getOffset(assistantInstant($context['reference_instant']))
        ?' (UTC'.$event->setTimezone($zone)->format('P').')':'';
    return $day.($approximate?', alrededor de las ':' a las ').$event->setTimezone($zone)->format('H:i').$offset;
}
