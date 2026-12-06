<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/assistant/registry-service.php';
require_once __DIR__.'/../includes/assistant/registry-admin.php';
require_once __DIR__.'/../scripts/migrations/create-assistant-registry.php';
require_once __DIR__.'/../includes/store-admin-navigation.php';
require_once __DIR__.'/../includes/asset-url.php';
require_once __DIR__.'/../includes/favicon-links.php';
function arDb():PDO {
 $d=new PDO('mysql:host=127.0.0.1;port=13380;dbname=assistant_registry_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 if($d->query('SELECT DATABASE()')->fetchColumn()!=='assistant_registry_test')throw new RuntimeException('Not isolated');return $d;
}
$n=0;function acq(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function arReject(Closure $f,string $reason):void{try{$f();}catch(Throwable $e){acq($e->getMessage()===$reason,'Expected '.$reason.' got '.$e->getMessage());return;}throw new RuntimeException('Expected '.$reason);}
function arRequest(int $id,string $install='a',bool $extended=true):array {
 $client=['product'=>'aquellas_lunas','package'=>'com.aquellaslunas.app.debug','version_code'=>27,'registry_revision'=>'android-debug.3','level'=>'basic','visibility'=>'NAKED_EYE','policy_revision'=>0,'actions'=>assistantMobileActions('android-debug.3')];
 if($extended){$client['version_name']='1.1.2-fixture';$client['extensions']=ASSISTANT_REGISTRY_EXTENSIONS;}
 $r=assistantMobileRequest(['schema_version'=>1,'request_id'=>str_pad(dechex($id),32,'0',STR_PAD_LEFT),'question'=>'¿Por qué cambia la fase de la Luna?','history'=>[],
 'context'=>['reference_instant'=>'2026-12-06T12:00:00Z','observer'=>['latitude'=>-34.6,'longitude'=>-58.4,'elevation_meters'=>0,'timezone'=>'UTC']],'client'=>$client]);
 $r['installation_hash']=$install===''?null:assistantInstallationHash(str_repeat($install,32));$r['body_hash']=hash('sha256',assistantJson($r));return $r;
}
function arReply(array $r,bool $local=false):array {
 $task=['task_id'=>'task1','operation_id'=>'moon.observation','operation_version'=>1,'fallback_allowed'=>true,'time_basis'=>'current_and_next','requested_fields'=>['horizon','last_rise','next_set','next_rise','visibility','next_opportunity'],'instant'=>null,'date'=>null];
 return ['schema_version'=>1,'request_id'=>$r['request_id'],'status'=>$local?'plan':'answer','text'=>$local?null:'Respuesta simulada.',
 'tasks'=>$local?[$task]:[],'actions'=>[],'articles'=>[],'feature_refs'=>[['feature_id'=>'sky.day.open','label'=>'El cielo hoy','candidates'=>[['action_id'=>'sky.day.open','action_version'=>1,'parameters'=>(object)[]]]]],'options'=>[],
 'diagnostics'=>['intent_kind'=>$local?'calculation':'conceptual','requested_operations'=>$local?['moon.observation']:[],
 'selected_tasks'=>$local?[['task_id'=>'task1','operation_id'=>'moon.observation','operation_version'=>1,'executor'=>'android','arguments'=>['time_basis'=>'current_and_next']]]:[],
 'hosting_results'=>[],'model'=>'gpt-6-luna','prompt_version'=>1,'provider_ms'=>10]];
}
function arOutcome(array $r,int $report=1000,int $revision=1):array {
 return ['schema_version'=>1,'request_id'=>$r['request_id'],'report_id'=>str_pad(dechex($report),32,'0',STR_PAD_LEFT),'revision'=>$revision,'status'=>'complete','final_text'=>'Texto materializado en Android.',
 'presented_at'=>'2026-12-06T12:00:01Z','references'=>['article_ids'=>[],'feature_ids'=>['sky.day.open'],'actions'=>[]],
 'executions'=>[['task_id'=>'task1','operation_id'=>'moon.observation','operation_version'=>1,'provider'=>'android','status'=>'complete','duration_ms'=>20,'error_code'=>null,'limitations'=>[]]],
 'duration_ms'=>40,'error_code'=>null,'limitations'=>[]];
}
$db=arDb();foreach(['assistant_materializations','assistant_queries','assistant_daily_quotas','assistant_service_state'] as $t)$db->exec('DROP TABLE IF EXISTS '.$t);
runAssistantRegistryMigration($db);runAssistantRegistryMigration($db);
acq(count($db->query('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE="InnoDB"')->fetchAll())===4,'Four actual InnoDB tables');
$now=1796558400;$clock=static function()use(&$now):int{return $now;};$repo=new AssistantRegistryRepository($db,$clock);
acq($repo->settings()['daily_limit']===null&&$repo->settings()['renewal_zone']===null,'Unlimited and renewal pending');
arReject(fn()=>$repo->saveSettings(['daily_limit'=>5,'draft_daily_limit'=>5,'renewal_zone'=>'UTC'],1),'quota_renewal_pending');
$root=sys_get_temp_dir().'/assistant-registry-'.bin2hex(random_bytes(8));$ledger=new AssistantLedger($root.'/ledger');
$price=assistantPriceReferences()['models'][ASSISTANT_DEFAULT_MODEL]+['revision'=>'fixture'];
$mobile=['enabled'=>true,'generation_enabled'=>true,'model'=>ASSISTANT_DEFAULT_MODEL,'approved_prices'=>[ASSISTANT_DEFAULT_MODEL=>$price],'budget_micro_usd'=>5000000,'access_expires_at'=>time()+3600];
$calls=0;$local=false;$technical=false;
$runner=static function($r,$m,$p,$l,$h)use(&$calls,&$local,&$technical,$price):array {
 $calls++;$l->reserve($r['request_id'],$r['body_hash'],ASSISTANT_DEFAULT_MODEL,17408,17408000,1);
 $l->finish($r['request_id'],['input_tokens'=>100,'output_tokens'=>100,'input_tokens_details'=>['cached_tokens'=>0,'cache_write_tokens'=>0],'output_tokens_details'=>['reasoning_tokens'=>0]],$price,$technical?'openai_transport_failed':'interpreted');
 if($technical)throw new RuntimeException('openai_transport_failed');return arReply($r,$local);
};
try {
 $r=arRequest(1);$reply=assistantRegisteredRun($r,$mobile,assistantBaselinePrompt(),$repo,$ledger,$runner);
 $row=$repo->detail($r['request_id']);acq($row['question']===$r['question']&&$row['final_text']==='Respuesta simulada.','Question and server answer stored');
 acq($row['final_source']==='server'&&$row['materialization_status']==='complete','Server source distinguished');
 acq((int)$row['cost_nano_usd']>0&&(int)$row['input_tokens']===100,'Economic receipt copied, exact tokens/cost');
 acq(!str_contains($row['metadata_json'].$row['manifest_json'],'latitude')&&!str_contains($row['metadata_json'],str_repeat('a',32)),'No coordinates or clear installation identifier');
 acq(!$reply['quota']['limited']&&$reply['quota']['used']===null,'Unlimited counter hidden and no renewal invented');
 $before=$ledger->summary();$again=assistantRegisteredRun($r,$mobile,assistantBaselinePrompt(),$repo,$ledger,$runner);
 acq($calls===1&&$ledger->summary()===$before&&$again['text']===$reply['text'],'Duplicate query no new processing or quota');
 $bad=$r;$bad['installation_hash']=assistantInstallationHash(str_repeat('b',32));arReject(fn()=>assistantRegisteredRun($bad,$mobile,assistantBaselinePrompt(),$repo,$ledger,$runner),'idempotency_conflict');
 $legacy=arRequest(2,'',false);$legacy['client']['registry_revision']='android-debug.1';$legacy['body_hash']=hash('sha256',assistantJson($legacy));
 $legacyReply=assistantRegisteredRun($legacy,$mobile,assistantBaselinePrompt(),$repo,$ledger,$runner);
 acq(!isset($legacyReply['quota'],$legacyReply['registration']),'Legacy response has no required extension fields');
 acq($repo->find($legacy['request_id'])['installation_hash']===null,'Legacy anonymous record without invented installation');
 $missing=arRequest(3,'');arReject(fn()=>assistantRegisteredRun($missing,$mobile,assistantBaselinePrompt(),$repo,$ledger,$runner),'installation_required');
 acq($repo->find($missing['request_id'])===null,'Missing negotiated identity rejected before recording');

 // Explicit UTC policy is a fixture only. Runtime repository above still blocks activation.
 $finite=new AssistantRegistryRepository($db,$clock,'UTC');$finite->saveSettings(['daily_limit'=>5,'draft_daily_limit'=>5,'renewal_zone'=>'UTC'],$finite->settings()['revision']);
 for($i=10;$i<15;$i++)assistantRegisteredRun(arRequest($i,'b'),$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner);
 $quota=$finite->quota(assistantInstallationHash(str_repeat('b',32)));acq($quota['used']===5&&$quota['remaining']===0&&$quota['state']==='exhausted','Five daily queries enforced');
 $six=arRequest(15,'b');$count=$calls;arReject(fn()=>assistantRegisteredRun($six,$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner),'daily_quota_exhausted');
 acq($calls===$count&&$finite->find($six['request_id'])===null,'Quota rejection before model/record; no question duplication');
 $now+=86400;$reply=assistantRegisteredRun($six,$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner);
 acq($reply['quota']['used']===1&&$reply['quota']['remaining']===4,'Renewal uses server policy, independent of frozen astronomical date');

 $technical=true;$failed=arRequest(20,'c');$spent=$ledger->summary()['estimated_cost_nano_usd'];
 arReject(fn()=>assistantRegisteredRun($failed,$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner),'openai_transport_failed');$technical=false;
 acq($finite->quota($failed['installation_hash'])['used']===0&&$finite->quota($failed['installation_hash'])['reserved']===0,'Technical failure releases daily unit');
 acq($ledger->summary()['estimated_cost_nano_usd']>$spent&&(int)$finite->find($failed['request_id'])['cost_nano_usd']>0,'Economic cost independent of refunded quota');
 $preflight=arRequest(21,'c');$blocked=static function(){throw new RuntimeException('request_already_in_progress');};
 arReject(fn()=>assistantRegisteredRun($preflight,$mobile,assistantBaselinePrompt(),$finite,$ledger,$blocked),'request_already_in_progress');
 acq(assistantRegistryReceipt($ledger,$preflight['request_id'])===null&&$finite->quota($preflight['installation_hash'])['used']===0,'Pre-dispatch rejection no economic receipt or daily unit');
 assistantRegisteredRun($preflight,$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner);
 acq($finite->quota($preflight['installation_hash'])['used']===1,'Same id can recover after nonbillable pre-dispatch rejection, exactly one unit');

 $local=true;$r=arRequest(30,'d');$reply=assistantRegisteredRun($r,$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner);
 acq($reply['registration']['materialization_status']==='pending'&&$finite->find($r['request_id'])['final_text']===null,'Local answer pending, not fabricated');
 $report=arOutcome($r);$money=$ledger->summary();$ack=$finite->outcome($report,$r['installation_hash']);
 $row=$finite->detail($r['request_id']);acq($row['final_source']==='android_reported'&&$row['final_text']===$report['final_text'],'Android final text identified as reported');
 acq(count($row['reports'])===1&&$ledger->summary()===$money,'Outcome records no new query or expense');
 $duplicate=$finite->outcome($report,$r['installation_hash']);acq($duplicate['duplicate']&&count($finite->detail($r['request_id'])['reports'])===1,'Outcome idempotent');
 $bad=$report;$bad['final_text']='Different';arReject(fn()=>$finite->outcome($bad,$r['installation_hash']),'idempotency_conflict');
 arReject(fn()=>$finite->outcome($report,assistantInstallationHash(str_repeat('e',32))),'record_not_found');
 $bad=$report;$bad['report_id']=str_repeat('1',32);$bad['revision']=3;arReject(fn()=>$finite->outcome($bad,$r['installation_hash']),'outcome_revision_conflict');
 $partial=$report;$partial['report_id']=str_repeat('2',32);$partial['revision']=2;$partial['status']='partial';$partial['limitations']=['partial_data'];$finite->outcome($partial,$r['installation_hash']);
 $bad=$report;$bad['report_id']=str_repeat('3',32);$bad['revision']=3;$bad['references']['article_ids']=[99999];arReject(fn()=>$finite->outcome($bad,$r['installation_hash']),'unverified_presented_reference');
 $failure=$report;$failure['report_id']=str_repeat('4',32);$failure['revision']=3;$failure['status']='failed';$failure['error_code']='presentation_failed';$failure['final_text']=null;$finite->outcome($failure,$r['installation_hash']);
 acq($finite->quota($r['installation_hash'])['used']===0,'Reported technical presentation failure refunds at most one unit');
 $complete=$report;$complete['report_id']=str_repeat('5',32);$complete['revision']=4;$finite->outcome($complete,$r['installation_hash']);
 acq($finite->quota($r['installation_hash'])['used']===0&&$ledger->summary()===$money,'Late recovery never adds a second unit or financial cost');

 $c=arRequest(31,'e');assistantRegisteredRun($c,$mobile,assistantBaselinePrompt(),$finite,$ledger,$runner);$report=arOutcome($c,2000);$report['executions'][0]['provider']='hosting';
 arReject(fn()=>$finite->outcome($report,$c['installation_hash']),'continuation_not_recorded');
 $finite->continuation($c['request_id'],['message_type'=>'task_replacements','replacements'=>[['task_id'=>'task1','operation_id'=>'moon.observation','operation_version'=>1,'result'=>['status'=>'complete']]]]);
 $finite->outcome($report,$c['installation_hash']);acq($finite->detail($c['request_id'])['final_source']==='android_reported','Hosting continuation proof does not verify Android final text');
 $oldCount=(int)$db->query('SELECT COUNT(*) FROM assistant_queries')->fetchColumn();$now+=30*86400;$finite->expireReservations();
 acq((int)$db->query('SELECT COUNT(*) FROM assistant_queries')->fetchColumn()===$oldCount&&$finite->find($r['request_id'])['question']!==null,'No automatic message retention/deletion policy');
 $finite->redact($r['request_id']);$redacted=$finite->detail($r['request_id']);
 acq($redacted['question']===null&&$redacted['final_text']===null&&$redacted['installation_hash']===null&&$redacted['reports']===[],'Explicit content erasure removes texts/references/installation link');
 arReject(fn()=>$finite->outcome($complete,$r['installation_hash']),'record_redacted');
 arReject(fn()=>$finite->admit($r),'record_redacted');

 // Real separate processes reserve five slots atomically, no OpenAI or WEB_DB access.
 $local=false;$processes=[];
 for($i=100;$i<107;$i++) {
  $req=arRequest($i,'f');$code='require '.var_export(__DIR__.'/../includes/assistant/registry-service.php',true).';$d=new PDO("mysql:host=127.0.0.1;port=13380;dbname=assistant_registry_test;charset=utf8mb4","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$repo=new AssistantRegistryRepository($d,static fn()=>'.$now.',"UTC");$r=$repo->admit('.var_export($req,true).');echo $r["dispatch"]?"accepted":$r["error"];';
  $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$p,$pipes];
 }
 $outputs=[];foreach($processes as [$p,$pipes]){$outputs[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);acq(proc_close($p)===0,'Concurrent process finished '.$err);}
 acq(count(array_filter($outputs,fn($v)=>$v==='accepted'))===5&&count(array_filter($outputs,fn($v)=>$v==='daily_quota_exhausted'))===2,'Concurrent requests cannot overbook five daily slots');
 acq($finite->quota(assistantInstallationHash(str_repeat('f',32)))['reserved']===5,'Reserved count matches concurrent accepted requests');
 $now+=121;$finite->expireReservations();$q=$finite->quota(assistantInstallationHash(str_repeat('f',32)));
 acq($q['reserved']===0&&$q['used']===0,'Abandoned technical reservations expire without deleting messages or financial receipts');

 $state=$finite->settings();$finite->saveSettings(['daily_limit'=>null,'draft_daily_limit'=>5,'renewal_zone'=>null],$state['revision']);
 runAssistantRegistryMigration($db);acq($repo->settings()['daily_limit']===null,'Migration repeat preserves configuration');
 $stats=assistantRegistryAdminData($db,assistantRegistryFilters([]));
 acq((int)$stats['totals']['total']===(int)$db->query('SELECT COUNT(*) FROM assistant_queries')->fetchColumn(),'Admin totals match persistent rows, no AI');
 acq(count($stats['frequent'])>0&&count($stats['unresolved'])>0,'Admin frequent and unresolved signals');
 $noMatch=assistantRegistryAdminData($db,assistantRegistryFilters(['q'=>"%' OR 1=1 --"]));
 acq((int)$noMatch['totals']['total']===0,'Search is literal, prepared and injection resistant');
 $known=assistantRegistryAdminData($db,assistantRegistryFilters(['min_cost'=>'0.000000001','status'=>'complete','channel'=>'android']));
 acq((int)$known['totals']['total']>0&&(int)$known['totals']['known_costs']===(int)$known['totals']['total'],'Cost/status/channel filters');
 arReject(fn()=>assistantRegistryFilters(['from'=>'2026-02-30']),'Fecha no válida.');
 arReject(fn()=>assistantRegistryFilters(['min_cost'=>'2','max_cost'=>'1']),'El rango de costo no es válido.');
 arReject(fn()=>assistantRegistryAdminSettings(['quota_mode'=>'finite','draft_daily_limit'=>'5'],$repo->settings()),'quota_renewal_pending');
 $settings=assistantRegistryAdminSettings(['quota_mode'=>'unlimited','draft_daily_limit'=>'7'],$repo->settings());
 $repo->saveSettings($settings,$repo->settings()['revision']);acq($repo->settings()['daily_limit']===null&&$repo->settings()['draft_daily_limit']===7,'Admin saves draft without activating finite quota');
 $receipt=assistantRegistryReceipt($ledger,$failed['request_id']);$beforeQuota=$repo->quota($failed['installation_hash']);
 $repo->reconcileReceipt($failed['request_id'],$receipt);
 acq($repo->quota($failed['installation_hash'])===$beforeQuota&&(int)$repo->find($failed['request_id'])['input_tokens']===100,'Receipt reconciliation copies accounting only, not quota');
 // Quota and budget availability are independent, even with unlimited queries.
 $smallLedger=new AssistantLedger($root.'/empty-budget',0);
 $availability=assistantRegistryQuotaResponse($repo,$failed['installation_hash'],$mobile,$smallLedger);
 acq($availability['quota']['state']==='unlimited'&&!$availability['availability']['can_query']&&$availability['availability']['scope']==='budget'&&$availability['availability']['history_access'],'Unlimited quota never bypasses exhausted global budget or hides history');
 foreach(glob($root.'/empty-budget/*')?:[] as $p)unlink($p);rmdir($root.'/empty-budget');
 // Expired operational lease returns an idempotent failure, never another model call.
 $abandoned=arRequest(700,'a');$repo->admit($abandoned);$now+=121;$repo->expireReservations();$count=$calls;
 $reply=assistantRegisteredRun($abandoned,$mobile,assistantBaselinePrompt(),$repo,$ledger,$runner);
 acq($calls===$count&&$reply['status']==='error','Expired reservation replay cannot regenerate or consume twice');
 // Render the actual administration template against isolated SQL, including hostile free text.
 $render=arRequest(800,'a');$repo->admit($render);$response=arReply($render);$response['text']='<script>window.BAD=1</script>';
 $repo->finish($render['request_id'],assistantRegistrySummary($render,$response,null,10,'android'));
 $state=$repo->settings();$detail=$repo->detail($render['request_id']);$filters=assistantRegistryFilters([]);$fields=$filters['fields'];
 $data=assistantRegistryAdminData($db,$filters);$global=null;$error=null;$csrf='fixture';
 $html=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$money=static fn($v)=>$v===null?'sin confirmar':'USD '.assistantRegistryUsd((int)$v);
 $pretty=static fn($v)=>json_encode(json_decode($v,true),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
 ob_start();require __DIR__.'/../includes/assistant/registry-admin-view.php';$view=ob_get_clean();
 acq(str_contains($view,'&lt;script&gt;window.BAD=1&lt;/script&gt;')&&!str_contains($view,'<script>window.BAD=1'),'Actual admin template escapes stored messages');
 acq(str_contains($view,'value="finite"  disabled')&&str_contains($view,'Preguntas frecuentes')&&str_contains($view,'csrf_token'),'Admin template shows blocked finite activation, analytics and CSRF');
 echo "PASS $n isolated MariaDB registration/outcome/quota/transaction/concurrency/privacy checks; no OpenAI\n";
} finally {
 foreach(glob($root.'/ledger/*')?:[] as $p)unlink($p);if(is_dir($root.'/ledger'))rmdir($root.'/ledger');if(is_dir($root))rmdir($root);
}
