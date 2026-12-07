<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/widget-photo-api.php';
$n=0;
function apiCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function apiReject(Closure $f,?string $code=null):void{try{$f();}catch(Throwable $e){apiCheck($code===null||($e instanceof AndroidServiceError&&$e->errorCode===$code),'Unexpected rejection');return;}throw new RuntimeException('Invalid request accepted');}
$private=['widget_photo_api'=>['enabled'=>true,'active_key_id'=>'v1','keys'=>['v1'=>str_repeat('a',64)]]];$config=widgetPhotoApiConfig($private);
$now=strtotime('2026-12-07T12:05:00Z');
$row=['id'=>'24','photo_id'=>str_repeat('b',32),'optimized_sha256'=>str_repeat('c',64),'width'=>1080,'height'=>1620,'bytes'=>12345,'started_at_utc'=>'2026-12-07 12:00:00.000000','effective_end_utc'=>null];
$doc=widgetPhotoApiDocument($row,$config,$now);parse_str(parse_url($doc['photo']['url'],PHP_URL_QUERY),$fields);
apiCheck($doc['poll_interval_seconds']===3600&&$doc['publication']['id']==='24','Typed stable publication and poll interval');
apiCheck($doc['photo']['version']===str_repeat('c',64)&&$doc['photo']['mime_type']==='image/webp','Stable photo content version');
apiCheck(array_keys($doc)===['schema_version','status','publication','photo','poll_interval_seconds'],'No catalog, history or future publications');
apiCheck(!str_contains(androidJson($doc),'photo_name')&&!str_contains(androidJson($doc),'path'),'No private labels or paths');
apiCheck(widgetPhotoApiSignedInput($fields,$config,$now)===$fields,'Valid signature');widgetPhotoApiAssertCurrent($fields,$row);apiCheck(true,'Current authorized');
foreach(['publication_id'=>'25','photo_id'=>str_repeat('d',32),'version'=>str_repeat('e',64),'expires'=>(string)($now+900),'key_id'=>'v2','signature'=>str_repeat('0',64)] as $k=>$v){$bad=$fields;$bad[$k]=$v;apiReject(fn()=>widgetPhotoApiSignedInput($bad,$config,$now),'invalid_signature');}
foreach([['photo_id'=>'../x'],['expires'=>[]],['signature'=>'x'],['publication_id'=>'0']] as $change)apiReject(fn()=>widgetPhotoApiSignedInput(array_replace($fields,$change),$config,$now));
apiReject(fn()=>widgetPhotoApiSignedInput($fields+['variant'=>'thumb'],$config,$now));
apiReject(fn()=>widgetPhotoApiSignedInput($fields,$config,(int)$fields['expires']),'signature_expired');
$other=$row;$other['id']='25';apiReject(fn()=>widgetPhotoApiAssertCurrent($fields,$other),'image_not_current');
apiReject(fn()=>widgetPhotoApiAssertCurrent($fields,null),'image_not_current');
$a=androidJson(widgetPhotoApiDocument($row,$config,$now));$b=androidJson(widgetPhotoApiDocument($row,$config,$now+60));$c=androidJson(widgetPhotoApiDocument($row,$config,$now+3600));
apiCheck($a===$b&&$a!==$c,'Stable lease inside an hour; renew without photo change next hour');
apiCheck(json_decode($a,true)['photo']['version']===json_decode($c,true)['photo']['version'],'URL renewal never implies changed image pixels');
$etag='"'.hash('sha256',$a).'"';apiCheck(widgetPhotoApiEtagMatches('W/'.$etag,$etag)&&widgetPhotoApiEtagMatches('"other", '.$etag,$etag),'Weak and multiple If-None-Match validators');
apiCheck(!widgetPhotoApiEtagMatches('"different"',$etag),'Changed representation is 200');
$end=$row;$end['effective_end_utc']='2026-12-07 12:10:00.000000';$lease=widgetPhotoApiSignedFields($end,$config,$now);apiCheck((int)$lease['expires']===strtotime('2026-12-07T12:10:00Z'),'Lease capped by publication end');
$end['effective_end_utc']='2026-12-07 12:05:00.500000';$lease=widgetPhotoApiSignedFields($end,$config,$now);apiCheck((int)$lease['expires']===$now+1,'Subsecond boundary does not emit an already-expired lease');
$empty=widgetPhotoApiDocument(null,$config,$now);apiCheck($empty['status']==='empty'&&$empty['photo']===null&&$empty['publication']===null,'Empty is explicit, no substitute image');
apiReject(fn()=>widgetPhotoApiConfig([]),'service_unavailable');$bad=$private;$bad['widget_photo_api']['keys']['v1']='invalid';apiReject(fn()=>widgetPhotoApiConfig($bad));
$dir=sys_get_temp_dir().'/widget-api-rate-'.bin2hex(random_bytes(8));$runtime=new AndroidRuntime($dir);$limited=$config;$limited['limits']=['current_global'=>5,'current_per_address'=>1];
try{widgetPhotoApiLimit($runtime,$limited,'current','192.0.2.8',$now);apiReject(fn()=>widgetPhotoApiLimit($runtime,$limited,'current','192.0.2.8',$now),'rate_limited');widgetPhotoApiLimit($runtime,$limited,'current','192.0.2.9',$now);widgetPhotoApiLimit($runtime,$limited,'current','192.0.2.8',$now+60);apiCheck(true,'Rate windows renew and addresses remain separate');
foreach(glob($dir.'/*.json') as $f)apiCheck(!str_contains(file_get_contents($f),'192.0.2.'),'Rate state contains no IP in clear');}
finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
echo "PASS $n API signature/lease/ETag/minimization/rate/privacy checks; no network\n";
