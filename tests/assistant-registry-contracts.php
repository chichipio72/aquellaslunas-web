<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/assistant/registry-contracts.php';
require_once __DIR__.'/../includes/assistant/registry-summary.php';
$n=0;function rc(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function rr(Closure $f):void{try{$f();}catch(InvalidArgumentException){rc(true,'rejected');return;}throw new RuntimeException('Invalid contract accepted');}
$id=str_repeat('a',32);$hash=assistantInstallationHash($id);rc(strlen($hash)===64&&$hash!==$id,'pseudonymous purpose hash');rc(assistantInstallationHash(null)===null,'legacy identity optional');
foreach(['bad',str_repeat('A',32),['id']] as $v)rr(fn()=>assistantInstallationHash($v));
rc(assistantRegistryExtensions([])===[],'legacy extensions optional');
foreach([null,'daily_quota.v1',[[]],['unknown'],['daily_quota.v1','daily_quota.v1']] as $v)rr(fn()=>assistantRegistryExtensions(['extensions'=>$v]));
rc(assistantRegistryExtensions(['extensions'=>ASSISTANT_REGISTRY_EXTENSIONS])===ASSISTANT_REGISTRY_EXTENSIONS,'registered additive extensions');
rc(assistantRegistryText('¿Qué fase tiene la Luna?')==='¿Qué fase tiene la Luna?','original question unchanged');
rc(!str_contains(assistantRegistryText('Bearer '.str_repeat('a',64).' sk-'.str_repeat('b',40)),str_repeat('a',64)),'recognizable credentials omitted');
rc(assistantRegistryParseUsd('0,000000001')===1&&assistantRegistryUsd(1)==='0.000000001','nano-USD exact');
rc(assistantRegistryParseUsd('5.12')===5120000000,'decimal input exact');
foreach(['-1','1e2','1.1234567890'] as $v)rr(fn()=>assistantRegistryParseUsd($v));
rr(fn()=>assistantQuotaSettings(['daily_limit'=>5,'draft_daily_limit'=>5,'renewal_zone'=>null]));
rc(assistantQuotaSettings(['daily_limit'=>null,'draft_daily_limit'=>5,'renewal_zone'=>null])['daily_limit']===null,'experimental unlimited');
rc(assistantQuotaWindow(1796558400,null)===null,'no implicit renewal policy');
$out=['schema_version'=>1,'request_id'=>$id,'report_id'=>str_repeat('b',32),'revision'=>1,'status'=>'complete','final_text'=>'Respuesta simulada.','presented_at'=>'2026-12-06T12:00:00Z',
 'references'=>['article_ids'=>[],'feature_ids'=>[],'actions'=>[]],'executions'=>[],'duration_ms'=>10,'error_code'=>null,'limitations'=>[]];
rc(assistantOutcomeInput($out)['presented_at']==='2026-12-06 12:00:00.000000','declared timestamp normalized independently of quota');
foreach([['tokens'=>123],['observer'=>['latitude'=>1]]] as $extra)rr(fn()=>assistantOutcomeInput($out+$extra));
foreach(['status'=>'unknown','revision'=>0,'final_text'=>'','presented_at'=>'2026-02-30T00:00:00Z','duration_ms'=>-1,'error_code'=>'stack trace','limitations'=>['unknown']] as $k=>$v){$bad=$out;$bad[$k]=$v;rr(fn()=>assistantOutcomeInput($bad));}
$manifest=['articles'=>[],'feature_refs'=>[['feature_id'=>'sky.day.open','candidates'=>[['action_id'=>'sky.day.open','action_version'=>1,'parameters'=>['date'=>'2026-12-06']]]]],'actions'=>[],'selected_tasks'=>[]];
$good=$out;$good['references']['feature_ids']=['sky.day.open'];$good['references']['actions']=[['action_id'=>'sky.day.open','action_version'=>1,'parameters'=>[]]];
assistantValidatePresentedOutcome(assistantOutcomeInput($good),$manifest,[]);rc(true,'general opening can omit optional date');
$good['references']['actions']=[['action_id'=>'settings.usage','action_version'=>1,'parameters'=>[]]];
assistantValidatePresentedOutcome(assistantOutcomeInput($good),$manifest,[]);rc(true,'native level alternative allowed');
$bad=$good;$bad['references']['article_ids']=[99999];rr(fn()=>assistantValidatePresentedOutcome(assistantOutcomeInput($bad),$manifest,[]));
$bad=$good;$bad['references']['actions'][0]['parameters']=['url'=>'https://example.invalid'];rr(fn()=>assistantValidatePresentedOutcome(assistantOutcomeInput($bad),$manifest,[]));
echo "PASS $n registry/extension/privacy/money contract checks; PHP base, no network\n";
