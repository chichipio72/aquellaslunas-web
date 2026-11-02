<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/includes/api-config.php';
require_once __DIR__.'/fixtures/android-comments-db.php';
require_once dirname(__DIR__).'/includes/store-admin-auth.php';
if(!isLocalEnvironment())throw new RuntimeException('Prueba exclusiva de desarrollo local.');
$directory=sys_get_temp_dir().'/comments-http-'.bin2hex(random_bytes(8));mkdir($directory,0700);
$db=commentsTestDatabase('sqlite:'.$directory.'/test.sqlite');$db=null;
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if($socket===false)throw new RuntimeException('No se pudo reservar puerto local.');
$address=stream_socket_get_name($socket,false);fclose($socket);
$router=$directory.'/router.php';$module=dirname(__DIR__).'/includes/android-comments/http.php';
file_put_contents($router,"<?php\nputenv('APP_ENV=local');\nrequire ".var_export($module,true).";\n\$db=new PDO(".var_export('sqlite:'.$directory.'/test.sqlite',true).",null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);\n\$db->exec('PRAGMA foreign_keys=ON');\ncommentsHttp(new CommentsRepository(\$db),new AndroidRuntime(".var_export($directory.'/runtime',true)."));\n");
$process=proc_open([PHP_BINARY,'-d','display_errors=0','-S',$address,$router],[0=>['pipe','r'],1=>['file',$directory.'/server.log','a'],2=>['file',$directory.'/server.log','a']],$pipes,$directory);
if(!is_resource($process))throw new RuntimeException('No se pudo iniciar servidor de pruebas.');
fclose($pipes[0]);$checks=0;
function commentsHttpRequest(string$url,string$method='GET',?array$body=null,?string$token=null):array
{
    $curl=curl_init($url);$headers=['Accept: application/json'];$responseHeaders=[];
    if($body!==null)$headers[]='Content-Type: application/json';if($token!==null)$headers[]='Authorization: Bearer '.$token;
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>3,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_HEADERFUNCTION=>static function($h,string$line)use(&$responseHeaders):int{$p=explode(':',$line,2);if(count($p)===2)$responseHeaders[strtolower(trim($p[0]))]=trim($p[1]);return strlen($line);}]);
    if($body!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($body));$raw=curl_exec($curl);
    if($raw===false)throw new RuntimeException('Petición HTTP local fallida.');
    $data=json_decode($raw,true);return [(int)curl_getinfo($curl,CURLINFO_HTTP_CODE),$data,$responseHeaders,$raw];
}
function hc(bool$v,string$message):void{global$checks;if(!$v)throw new RuntimeException($message);$checks++;}
$sessionId=null;
try{
    $ready=false;for($i=0;$i<30;$i++){$s=@stream_socket_client('tcp://'.$address,$err,$msg,.1);if($s!==false){fclose($s);$ready=true;break;}usleep(50000);}hc($ready,'Servidor local no inició');
    $base='http://'.$address.'/astro/android/comments/v1/';
    [$status,,$headers]=commentsHttpRequest($base.'conversation');hc($status===401&&str_contains($headers['cache-control']??'','no-store'),'Lectura anónima permitida o cacheable');
    [$status,, $headers]=commentsHttpRequest($base.'identities');hc($status===405&&($headers['allow']??'')==='POST','Registro acepta GET');
    [$status,$a]=commentsHttpRequest($base.'identities','POST',['nickname'=>'HTTP A']);hc($status===201&&isset($a['access_token']),'No registra A');
    [$status,$b]=commentsHttpRequest($base.'identities','POST',[]); // JSON [] se rechaza; el contrato exige objeto.
    hc($status===400,'Acepta array JSON como objeto');
    [$status,$b]=commentsHttpRequest($base.'identities','POST',['nickname'=>null]);hc($status===201,'No registra B');
    $ta=$a['access_token'];$tb=$b['access_token'];
    $input=['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'Pregunta HTTP'];
    [$status,$message]=commentsHttpRequest($base.'messages','POST',$input,$ta);hc($status===201,'No guarda mensaje');
    [$status,$duplicate]=commentsHttpRequest($base.'messages','POST',$input,$ta);hc($status===200&&$duplicate['duplicate']&&$duplicate['message_id']===$message['message_id'],'No deduplica reintento HTTP');
    [$status,$own]=commentsHttpRequest($base.'conversation','GET',null,$ta);hc($status===200&&count($own['messages'])===1,'No lee conversación propia');
    [$status,$other]=commentsHttpRequest($base.'conversation','GET',null,$tb);hc($status===200&&$other['messages']===[],'Filtra mensajes de A a B');
    [$status]=commentsHttpRequest($base.'conversation?conversation_id='.$b['conversation_id'],'GET',null,$ta);hc($status===422,'Permite seleccionar conversación ajena');
    $forged='alcm_'.$b['conversation_id'].'.'.substr($ta,-64);
    [$status]=commentsHttpRequest($base.'conversation','GET',null,$forged);hc($status===401,'Credencial mezclada acepta ID ajeno');
    [$status]=commentsHttpRequest($base.'read','POST',['through_message_id'=>$message['message_id']],$tb);hc($status===404,'B marca leído mensaje de A');
    [$status]=commentsHttpRequest($base.'messages','POST',['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'Sin permiso técnico','technical_data'=>['android_version'=>'15']],$ta);hc($status===422,'Recopila datos sin consentimiento');
    [$status,$unread]=commentsHttpRequest($base.'unread','GET',null,$ta);hc($status===200&&$unread['unread_replies']===0,'Contador incorrecto');
    [$status,$meta]=commentsHttpRequest($base.'fcm','POST',['notifications_enabled'=>false],$ta);hc($status===200&&!$meta['conversation']['fcm_token_registered'],'FCM no respeta opt-out');
    // Moderación se aplica sobre la DB aislada usada por el servidor HTTP.
    require_once $module;$db=new PDO('sqlite:'.$directory.'/test.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$r=new CommentsRepository($db);
    $r->moderate($a['conversation_id'],'block');[$status]=commentsHttpRequest($base.'messages','POST',['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'bloqueado'],$ta);hc($status===403,'Bloqueo no se aplica en HTTP');
    [$status,$meta]=commentsHttpRequest($base.'conversation','GET',null,$ta);hc($status===200&&$meta['conversation']['blocked'],'Bloqueo impide consultar historial');
    $configRepository=new AndroidRepository($db);$original=$configRepository->config();
    hc($original['comments']['enabled']===true,'Revisión heredada no habilita por defecto');
    $disabled=androidConfigSettings($original);$disabled['comments']['enabled']=false;
    $configRepository->publishConfig($disabled,$original['revision']);
    hc((new AndroidRepository($db))->config()['comments']['enabled']===false,'Estado no persiste');
    foreach(['identities'=>'POST','messages'=>'POST','conversation'=>'GET','unread'=>'GET','read'=>'POST','nickname'=>'POST','fcm'=>'POST'] as $route=>$method){
        [$status,$error,$headers]=commentsHttpRequest($base.$route,$method,$method==='POST'?['nickname'=>null]:null);
        hc($status===503&&$error['error']['code']==='comments_disabled'&&$error['error']['retryable']===false&&str_contains($headers['cache-control'],'no-store'),'No bloquea '.$route.' antes de autenticación');
    }
    hc(count($r->messages($a['conversation_id'],0,100)['messages'])===1,'Pausa borra historial administrativo');
    require_once dirname(__DIR__).'/includes/android-comments/fcm.php';
    $called=0;$out=$r->dispatchPush(function()use(&$called){$called++;return 'sent';});
    hc($called===0&&$out['disabled']===true&&commentsRunFcm($db)['disabled']===true,'Pausa no suprime FCM');
    $configRepository->publishConfig(androidConfigSettings($original),$configRepository->state()['config_revision']);
    [$status,$restored]=commentsHttpRequest($base.'conversation','GET',null,$ta);
    hc($status===200&&$restored['messages']===$own['messages'],'Reactivar pierde identidad o historial');
    hc($configRepository->config()['weather']===$original['weather']&&$configRepository->state()['notices_revision']===0,'Interruptor modifica otros servicios');
    for($i=0;$i<4;$i++)commentsHttpRequest($base.'identities','POST',['nickname'=>null]);
    [$status,,$headers]=commentsHttpRequest($base.'identities','POST',['nickname'=>null]);hc($status===429&&isset($headers['retry-after']),'Registro no limita abuso');
    // Admin real local: no se consulta DB al rechazar acceso o CSRF.
    [$status]=commentsHttpRequest('http://127.0.0.1/astro/admin/comentarios/');hc($status===303,'Admin accesible sin autenticar');
    $sessionId=bin2hex(random_bytes(16));session_name('aquellas_lunas_admin');session_id($sessionId);session_start();$_SESSION[STORE_ADMIN_SESSION_KEY]=true;storeAdminCsrfToken();session_write_close();
    $curl=curl_init('http://127.0.0.1/astro/admin/comentarios/');curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'action=reply',CURLOPT_COOKIE=>'aquellas_lunas_admin='.$sessionId,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5]);$body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    hc($status===403&&is_string($body)&&str_contains($body,'token CSRF no es válido'),'Admin no rechaza CSRF ausente');
    $output="android-comments-http: $checks comprobaciones OK; API con SQLite aislado, sin red externa\n";
}finally{
    if($sessionId!==null){session_id($sessionId);session_start();$_SESSION=[];session_destroy();}
    proc_terminate($process);proc_close($process);
    if(is_dir($directory.'/runtime')){foreach(glob($directory.'/runtime/*')as$file)unlink($file);rmdir($directory.'/runtime');}
    foreach(glob($directory.'/*')as$file)unlink($file);rmdir($directory);
}

echo $output;
