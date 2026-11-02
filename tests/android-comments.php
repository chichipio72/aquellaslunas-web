<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/includes/android-comments/repository.php';
require_once dirname(__DIR__).'/includes/android-comments/fcm.php';
$count=0;
function cc(bool $value,string $message):void{global$count;if(!$value)throw new RuntimeException($message);$count++;}
function cr(callable $call,?int $status=null):void{try{$call();}catch(InvalidArgumentException){cc($status===null,'Estado de rechazo inesperado');return;}catch(AndroidServiceError$e){cc($e->status===$status,'Código HTTP inesperado: '.$e->status);return;}throw new RuntimeException('Se aceptó una operación inválida.');}
require_once __DIR__.'/fixtures/android-comments-db.php';

function cm(string $key,string $text='Mensaje de prueba'):array{return ['client_message_id'=>str_pad($key,16,'x'),'text'=>$text];}

cc(commentsMessageId('2147483648')===2147483648,'ID Long truncado a 32 bits');
cr(fn()=>commentsMessageId(-1));
cc(commentsBearer(['HTTP_AUTHORIZATION'=>'','REDIRECT_HTTP_AUTHORIZATION'=>'Bearer alcm_'.str_repeat('a',32).'.'.str_repeat('b',64)])==='alcm_'.str_repeat('a',32).'.'.str_repeat('b',64),'No admite forwarding CGI de Authorization');
cr(fn()=>commentsBearer([]),401);
cr(fn()=>commentsBearer(['HTTP_AUTHORIZATION'=>'Bearer shared-apk-key']),401);
cr(fn()=>commentsMessage(cm('key')+['technical_data'=>['android_version'=>'15']]));
cr(fn()=>commentsMessage(cm('key')+['include_technical_data'=>true]));
cr(fn()=>commentsMessage(cm('key')+['unknown'=>'x']));
cr(fn()=>commentsMessage(cm('key',str_repeat('á',4001))));
cr(fn()=>commentsTechnical(['device_id'=>'not-allowed']));
cr(fn()=>commentsTechnical(['location'=>['latitude'=>91,'longitude'=>0,'timezone'=>'UTC']]));
cr(fn()=>commentsTechnical(['screen'=>['name'=>'https://personal.example/name'] ]));
cc(commentsMessage(cm('plain'))['technical_data']===null,'Adjuntos no están desactivados por defecto');
$technical=['android_version'=>'15','app_version_name'=>'1.0','app_version_code'=>20,'device_model'=>'Modelo de prueba','observation_time'=>'2026-11-01T00:00:00Z','screen'=>['name'=>'home','width_px'=>1080,'height_px'=>2400,'density_dpi'=>420],'location'=>['latitude'=>-34.6,'longitude'=>-58.4,'elevation_m'=>25,'timezone'=>'America/Argentina/Buenos_Aires','name'=>'Ubicación de prueba']];
cc(commentsTechnical($technical)['location']['latitude']===-34.6,'Se alteró la ubicación explícita');
cc(!str_contains(androidJson(commentsFcmPayload('fixture-token-1234567890')),'Mensaje de prueba'),'Se filtró el texto a FCM');
cc(commentsFcmPayload('fixture-token-1234567890')['message']['data']['screen']==='comments','Falta destino de conversación');

if(class_exists('PDO')&&in_array('sqlite',PDO::getAvailableDrivers(),true)){
    $db=commentsTestDatabase();$r=new CommentsRepository($db);
    $a=$r->register('Apodo A');$b=$r->register(null);$aid=$a['conversation_id'];$bid=$b['conversation_id'];
    cc($r->authenticate($a['access_token'])===$aid&&$r->authenticate($b['access_token'])===$bid,'Credenciales no individualizadas');
    cc($a['access_token']!==$b['access_token']&&!str_contains(json_encode($r->row($aid)),$a['access_token']),'Se guarda credencial sin hash');
    cc($r->metadata($aid)['notifications_enabled']===false&&!$r->metadata($aid)['fcm_token_registered'],'Notificaciones activadas por defecto');
    cr(fn()=>$r->authenticate('alcm_'.$bid.'.'.substr($a['access_token'],-64)),401);
    $m=$r->send($aid,cm('first','Pregunta A'));$duplicate=$r->send($aid,cm('first','Pregunta A'));
    cc($duplicate['duplicate']&&$duplicate['message_id']===$m['message_id'],'Reintento duplicó mensaje');
    cr(fn()=>$r->send($aid,cm('first','Texto cambiado')),409);
    cc($r->messages($bid)['messages']===[],'Se mezclaron conversaciones');
    cc($db->query('SELECT COUNT(*) FROM android_comment_technical')->fetchColumn()==0,'Se recopilaron datos automáticamente');
    $diag=$r->send($aid,cm('technical')+['include_technical_data'=>true,'technical_data'=>$technical]);
    cc($db->query('SELECT COUNT(*) FROM android_comment_technical')->fetchColumn()==1,'No separa datos técnicos');
    cc($r->metadata($aid)['pending_reply'],'No detecta pregunta pendiente');
    $reply=$r->send($aid,cm('reply','Respuesta administrativa'),'admin',$diag['message_id']);
    cc(!$r->metadata($aid)['pending_reply']&&$r->metadata($aid)['unread_replies']===1,'No distingue pendiente/respuesta sin leer');
    cc($r->messages($aid)['messages'][0]['read'],'Respuesta no registra lectura administrativa de página');
    $foreign=$r->send($bid,cm('foreign'));
    cr(fn()=>$r->readThrough($aid,$foreign['message_id']),404);
    cc($r->metadata($aid)['unread_replies']===1,'Mensaje ajeno modificó lectura');
    $r->readThrough($aid,$reply['message_id']);$r->readThrough($aid,$m['message_id']);
    cc($r->metadata($aid)['unread_replies']===0,'Lectura retrocede o no marca respuestas');
    $r->nickname($aid,'Apodo nuevo');cc($r->metadata($aid)['nickname']==='Apodo nuevo','No actualiza apodo');
    $r->moderate($aid,'resolve');cc($r->metadata($aid)['status']==='resolved','No resuelve');
    $r->send($aid,cm('reopen'));cc($r->metadata($aid)['status']==='open','No reabre al recibir mensaje');
    $token='fixture-fcm-token-1234567890';$r->fcm($aid,true,$token);
    cr(fn()=>$r->fcm($bid,true,$token),409);
    $r->send($aid,cm('push-reply'),'admin');
    $r->fcm($aid,true,$token); // OnNewToken repetido no cancela la cola.
    $configRepository=new AndroidRepository($db);$config=$configRepository->config();
    $paused=androidConfigSettings($config);$paused['comments']['enabled']=false;
    $configRepository->publishConfig($paused,$config['revision']);
    $before=$db->query('SELECT * FROM android_comment_messages')->fetchAll(PDO::FETCH_ASSOC);
    $pausedResult=$r->dispatchPush(static fn()=>throw new RuntimeException('Envío durante pausa'));
    cc($pausedResult['disabled']===true&&$db->query('SELECT * FROM android_comment_messages')->fetchAll(PDO::FETCH_ASSOC)===$before,'Pausa consume o modifica cola FCM');
    cc(commentsRunFcm($db)['disabled']===true,'Ciclo no respeta pausa antes de credenciales');
    $configRepository->publishConfig(androidConfigSettings($config),$configRepository->state()['config_revision']);
    $called=[];$out=$r->dispatchPush(function(string$t)use(&$called){$called[]=$t;return 'sent';});
    cc($out['sent']===1&&$called===[$token],'No procesa FCM o repite/cancela token idempotente');
    $r->send($aid,cm('push-next'),'admin');$newToken='fixture-fcm-token-rotated-1234567890';$r->fcm($aid,true,$newToken);
    $called=[];$r->dispatchPush(function(string$t)use(&$called){$called[]=$t;return 'sent';});
    cc($called===[$newToken],'Rotación usa token anterior');
    $r->send($aid,cm('cancel-push'),'admin');$r->fcm($aid,false,null);
    cc($r->row($aid)['fcm_token']===null&&$r->row($aid)['fcm_token_hash']===null,'Conserva FCM sin consentimiento');
    $out=$r->dispatchPush(static fn(string$t)=>throw new RuntimeException('No debía enviar'));
    cc($out['sent']===0,'Se envió con preferencia desactivada');
    $r->fcm($aid,true,$newToken);$r->send($aid,cm('unregistered'),'admin');$r->dispatchPush(static fn(string$t)=>'unregistered');
    cc($r->row($aid)['fcm_token']===null&&$r->metadata($aid)['notifications_enabled'],'Token inválido no debe borrar consentimiento');
    $r->moderate($aid,'block');
    cr(fn()=>$r->send($aid,cm('blocked')),403);cr(fn()=>$r->nickname($aid,'otro'),403);cr(fn()=>$r->fcm($aid,true,$token),403);
    cc(count($r->messages($aid)['messages'])>0,'Bloqueo destruyó lectura o historial');
    $r->fcm($aid,false,null);$r->moderate($aid,'unblock');
    $r->redact($aid,$diag['message_id']);$rows=$r->messages($aid)['messages'];$redacted=array_values(array_filter($rows,fn($m)=>$m['id']===$diag['message_id']))[0];
    cc($redacted['redacted']&&array_intersect(array_keys($redacted['technical_data']),['location','device_model','observation_time'])===[],'Redacción retiene datos personales');
    cc($redacted['technical_data']['app_version_code']===20,'Redacción destruye antecedentes técnicos');
    cc($r->metadata($aid)['history_revision']===1,'Android no puede detectar redacción de mensajes antiguos');
    $r->moderate($aid,'anonymize');cr(fn()=>$r->authenticate($a['access_token']),401);
    cc($r->metadata($aid)['nickname']===null&&$r->row($aid)['fcm_token']===null,'Anonimización incompleta');
    cr(fn()=>$r->moderate($aid,'unblock'));
    foreach($r->messages($aid)['messages']as$record)cc($record['redacted'],'Quedó texto tras anonimizar');
    cc($r->search('Apodo nuevo')===[],'Apodo sigue indexado');
    $r->moderate($bid,'delete');cc($db->query("SELECT COUNT(*) FROM android_comment_messages WHERE conversation_id='$bid'")->fetchColumn()==0,'Borrado no elimina mensajes asociados');
    cc($db->query('SELECT COUNT(*) FROM android_comment_conversations')->fetchColumn()==1,'Borrado afectó otras conversaciones');
    $c=$r->register('Límites');$cid=$c['conversation_id'];for($i=0;$i<5;$i++)$r->send($cid,cm('limit'.$i));
    cr(fn()=>$r->send($cid,cm('limit6')),429);
    cc($r->send($cid,cm('limit0'))['duplicate'],'Límite impide recuperar resultado idempotente');
    cc(count($r->messages($cid,0,2)['messages'])===2&&$r->messages($cid,0,2)['has_more'],'Paginación incorrecta');
    echo "Repositorio SQLite aislado: OK\n";
}else echo "Repositorio omitido: PDO SQLite no disponible\n";

$unsafe=sys_get_temp_dir().'/comments-insecure-'.bin2hex(random_bytes(8));mkdir($unsafe,0700);chmod($unsafe,0777);
try{cr(fn()=>commentsRuntime($unsafe),503);}finally{rmdir($unsafe);}
$directory=sys_get_temp_dir().'/comments-fcm-test-'.bin2hex(random_bytes(8));$runtime=new AndroidRuntime($directory);
try{
    $runtime->limit([['fixture-registration',1,3600]],time());cr(fn()=>$runtime->limit([['fixture-registration',1,3600]],time()),429);
    if(function_exists('openssl_pkey_new')){
        $private=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);openssl_pkey_export($private,$pem);$public=openssl_pkey_get_details($private)['key'];$calls=[];$mode='sent';
        $transport=function(string$url,string$body,array$headers)use(&$calls,&$mode,$public):array{
            $calls[]=$url;
            if($url==='https://oauth2.googleapis.com/token'){
                parse_str($body,$form);$parts=explode('.',$form['assertion']);$decode=static fn($s)=>base64_decode(strtr($s,'-_','+/'));
                cc(openssl_verify($parts[0].'.'.$parts[1],$decode($parts[2]),$public,OPENSSL_ALGO_SHA256)===1,'JWT no firmado correctamente');
                $claims=json_decode($decode($parts[1]),true);cc($claims['scope']==='https://www.googleapis.com/auth/firebase.messaging'&&$claims['exp']-$claims['iat']===3600,'Claims OAuth incorrectos');
                return ['status'=>200,'json'=>['access_token'=>'fixture-oauth-token','expires_in'=>3600]];
            }
            $payload=json_decode($body,true);cc(!isset($payload['message']['notification'])&&$payload['message']['data']['body']==='Tenés una nueva respuesta.','Push no genérico o con visualización automática que omite el opt-out local');
            return $mode==='sent'?['status'=>200,'json'=>['name'=>'projects/test-project/messages/fixture']]:['status'=>404,'json'=>['error'=>['details'=>[['errorCode'=>'UNREGISTERED']]]]];
        };
        $sender=new CommentsFcmSender(['type'=>'service_account','project_id'=>'test-project','client_email'=>'fixture@example.test','private_key'=>$pem],$runtime,$transport);
        cc($sender->send('fixture-fcm-token-1234567890')==='sent','No interpreta éxito FCM');$mode='unregistered';
        cc($sender->send('fixture-fcm-token-1234567890')==='unregistered','No identifica token retirado');
        cc(count(array_filter($calls,fn($u)=>$u==='https://oauth2.googleapis.com/token'))===1,'No reutiliza OAuth seguro');
    }else echo "Firma FCM omitida: OpenSSL no disponible\n";
}finally{foreach(glob($directory.'/*')as$file)unlink($file);rmdir($directory);}
echo "android-comments: $count comprobaciones OK; sin DB de producción ni red externa\n";
