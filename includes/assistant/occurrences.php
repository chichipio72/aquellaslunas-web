<?php
declare(strict_types=1);
require_once __DIR__.'/providers.php';

/** Locate one crossing using daily results supplied by the owning engine. */
function assistantOccurrence(array $task,array $context,?Closure $owner=null): array
{
    $owner ??= static fn(array $request):array=>assistantOwnerRequest($request,4);
    $reference=assistantInstant($context['reference_instant']);
    $zone=new DateTimeZone($context['observer']['timezone']);
    $labelDate=new DateTimeImmutable($reference->setTimezone($zone)->format('Y-m-d'), new DateTimeZone('UTC'));
    [$body,$field]=explode('.',$task['requested_fields'][0]);
    $before=$task['time_basis']==='previous';
    $label=($field==='rise'?'salida':'puesta').($body==='moon'?' de la Luna':' del Sol');
    $deadline=hrtime(true)+7_000_000_000;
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
                $local=$crossing->setTimezone($zone)->format('d/m/Y \a \l\a\s H:i (P)');
                $text='La '.($before?'última':'próxima').' '.$label.' es el '.$local.' según el motor web.';
                if ($before) $text='La última '.$label.' fue el '.$local.' según el motor web.';
                if ($task['time_basis']==='time_until') {
                    $seconds=$crossing->getTimestamp()-$reference->getTimestamp();
                    $minutes=intdiv($seconds,60);
                    $remaining=$minutes===0?'menos de un minuto':intdiv($minutes,60).' h '.($minutes%60).' min';
                    $text.=' Faltan '.$remaining.'.';
                }
                return ['status'=>'complete','date'=>$date,'instant'=>$value,'text'=>$text];
            }
        }
        return ['status'=>'not_found','date'=>null,'text'=>'No encontré una '.$label.' en los ocho días civiles de la búsqueda.'];
    } catch (Throwable) {
        return ['status'=>'unavailable','date'=>null,'text'=>'Por ahora no pude confirmar la '.($before?'última':'próxima').' '.$label.' desde ese lugar.'];
    }
}
