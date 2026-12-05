<?php
declare(strict_types=1);
define('ASSISTANT_CAMPAIGN_GUARDED',true);
require dirname(__DIR__).'/scripts/experiments/assistant-20261205/runner.php';
$m=json_decode(file_get_contents(dirname(__DIR__).'/docs/asistente-astronomico/evaluacion-2026-12-05/manifest.json'),true,64,JSON_THROW_ON_ERROR);
$dir=sys_get_temp_dir().'/assistant-campaign-test-'.bin2hex(random_bytes(6)); mkdir($dir,0700);
$l=new CampaignLedger($dir.'/state.json',$m); $checks=0;
function check(bool $v):void { global $checks; if (!$v) throw new RuntimeException('Failed check '.($checks+1)); $checks++; }
function rejects(Closure $f,string $code):void { try {$f();}catch(Throwable $e){check($e->getMessage()===$code); return;} throw new RuntimeException('Expected '.$code); }
try {
 rejects(fn()=>$l->begin(0),'campaign_not_open');
 $l->transaction(static function(&$s):array {$s['preflight']=['ok'=>true]; $s['counts'][0]=['input_tokens'=>2000]; $s['counts'][1]=['input_tokens'=>2000]; return [];});
 check($l->begin(0)['dispatch']===true);
 check($l->begin(0)['dispatch']===false);
 rejects(fn()=>$l->begin(1),'inflight_or_uncertain_request');
 $r=$l->finish(0,['reply'=>['usage'=>['input_tokens'=>2000,'output_tokens'=>2048,'input_tokens_details'=>['cached_tokens'=>1000,'cache_write_tokens'=>500]]]]);
 check($r['state']==='settled'); check($r['cost_nano_usd']===1146500);
 check($l->begin(1)['dispatch']===true);
 $l->finish(1,['transport_error'=>'openai_transport_failed']);
 $l->transaction(static function(&$s):array {$s['counts'][2]=['input_tokens'=>2000]; return [];});
 rejects(fn()=>$l->begin(2),'inflight_or_uncertain_request');
 $l->transaction(static function(&$s):array {$s['calls']=[['state'=>'settled','cost_nano_usd'=>499999999]]; return [];});
 rejects(fn()=>$l->begin(2),'budget_exhausted');
 $l->transaction(static function(&$s):array {$s['calls']=[]; $s['counts'][2]['input_tokens']=32769; return [];});
 rejects(fn()=>$l->begin(2),'input_not_verified');
 $l->transaction(static function(&$s):array {$s['closed']=true; return [];});
 rejects(fn()=>$l->begin(2),'campaign_not_open');
 check(campaignCost(['input_tokens'=>100,'output_tokens'=>10,'input_tokens_details'=>['cache_write_tokens'=>100,'cache_write_tokens_details'=>['ttl_30m_tokens'=>0,'ttl_12h_tokens'=>100]]],$m['prices']['gpt-6.1-terra'])===300000);
 rejects(fn()=>campaignCost(['input_tokens'=>1,'output_tokens'=>0,'input_tokens_details'=>['cached_tokens'=>2]],$m['prices']['gpt-6-luna']),'invalid_usage');
 $changed=$m; $changed['campaign_id']='different'; $other=new CampaignLedger($dir.'/state.json',$changed);
 rejects(fn()=>$other->snapshot(),'manifest_mismatch');
 foreach (array_chunk($m['requests'],2) as [$a,$b]) {unset($a['request']['model'],$b['request']['model']);check($a['request']===$b['request']);}
 echo $checks," checks; no network or generation.\n";
} finally {foreach(glob($dir.'/*') as $p) unlink($p); rmdir($dir);}
