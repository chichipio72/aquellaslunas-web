<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404); exit;}
$root=dirname(__DIR__,3); require $root.'/includes/assistant/prototype.php';
$dir=$root.'/docs/asistente-astronomico/evaluacion-2026-12-05';
$state=json_decode(file_get_contents($dir.'/hosting-state.json'),true,64,JSON_THROW_ON_ERROR);
if ($state['campaign_id']!=='al-assistant-20261205-01'||$state['closed']!==true||count($state['calls'])!==40) throw new RuntimeException('Invalid closed campaign');
$ledger=new AssistantLedger($root.'/storage/assistant-prototype');
$before=$ledger->summary();
$ledger->transaction(static function (&$s) use ($state):array {
    foreach ($state['calls'] as $r) {
        if ($r['state']!=='settled') throw new RuntimeException('Unsettled campaign');
        $id=substr(hash('sha256',$state['campaign_id'].':'.$r['index']),0,32);
        if (isset($s['requests'][$id])) {
            if (($s['requests'][$id]['exact_cost_nano_usd']??null)!==$r['cost_nano_usd']) throw new RuntimeException('Receipt conflict');
            continue;
        }
        $s['requests'][$id]=['hash'=>$r['request_sha256'],'model'=>$r['model'],'state'=>'completed',
            'status'=>'authorized_campaign_accounted','source_campaign'=>$state['campaign_id'],
            'reserved_micro_usd'=>intdiv($r['reserved_nano_usd']+999,1000),
            'cost_micro_usd'=>intdiv($r['cost_nano_usd']+999,1000),'exact_cost_nano_usd'=>$r['cost_nano_usd'],
            'usage'=>assistantUsage($r['result']['reply']),'pricing_revision'=>'2026-12-05-standard-cache-aware',
            'created_at'=>$r['created_at'],'finished_at'=>$r['finished_at']];
    }
    return [];
});
$report=['before'=>$before,'after'=>$ledger->summary(),'exact_campaign_cost_nano_usd'=>array_sum(array_column($state['calls'],'cost_nano_usd')),
    'rounding'=>'Each receipt rounded upwards to integer micro-USD in the existing local ledger. No generation or enabling change.'];
echo assistantJson($report),"\n";
