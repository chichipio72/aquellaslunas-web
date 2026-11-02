<?php

declare(strict_types=1);
require_once __DIR__.'/repository.php';
require_once dirname(__DIR__).'/android/runtime.php';
require_once dirname(__DIR__).'/api-config.php';

function commentsFcmPath():?string
{
    $path=getenv('ANDROID_COMMENTS_FCM_CREDENTIALS_PATH');
    if(!is_string($path)||trim($path)==='')$path=loadAstronomyProductionConfig()['android_comments_fcm_credentials_path']??null;
    if($path===null||$path==='')return null;
    if(!is_string($path))throw new RuntimeException('Configuración FCM inválida.');
    $real=realpath($path);$publicRoot=realpath(dirname(__DIR__,2));
    $documentRoot=is_string($_SERVER['DOCUMENT_ROOT']??null)&&$_SERVER['DOCUMENT_ROOT']!==''?realpath($_SERVER['DOCUMENT_ROOT']):false;
    if($real===false||!is_file($real)||!is_readable($real)||str_contains($real,'/public_html/')
        ||($publicRoot!==false&&str_starts_with($real,$publicRoot.DIRECTORY_SEPARATOR))
        ||($documentRoot!==false&&str_starts_with($real,$documentRoot.DIRECTORY_SEPARATOR))
        ||filesize($real)>32768)throw new RuntimeException('Credenciales FCM no disponibles fuera del directorio público.');
    $permissions=@fileperms($real);
    if($permissions===false||($permissions&0077)!==0)throw new RuntimeException('Credenciales FCM requieren permisos privados 0600 o 0400.');
    return $real;
}

function commentsFcmPayload(string $token):array
{
    return ['message'=>['token'=>$token,
        // Data-only: Android comprueba su preferencia antes de mostrar un aviso.
        // Un push ya en tránsito no debe saltarse un opt-out local posterior.
        'data'=>['type'=>'comment_reply','screen'=>'comments','schema_version'=>'1',
            'title'=>'Aquellas Lunas','body'=>'Tenés una nueva respuesta.'],
        'android'=>['priority'=>'normal','ttl'=>'3600s','collapse_key'=>'comment_reply']]];
}

final class CommentsFcmSender
{
    private readonly Closure $transport;
    public function __construct(private readonly array $credentials,private readonly AndroidRuntime $runtime,?callable $transport=null)
    {
        if(($credentials['type']??'')!=='service_account'||!is_string($credentials['project_id']??null)
            ||!preg_match('/^[a-z][a-z0-9-]{4,61}[a-z0-9]$/D',$credentials['project_id'])
            ||!filter_var($credentials['client_email']??'',FILTER_VALIDATE_EMAIL)||!is_string($credentials['private_key']??null))throw new RuntimeException('Credenciales FCM inválidas.');
        $this->transport=$transport===null?Closure::fromCallable([$this,'request']):Closure::fromCallable($transport);
    }

    private function request(string $url,string $body,array $headers):array
    {
        if(!extension_loaded('curl'))throw new RuntimeException('Transporte FCM no disponible.');
        $curl=curl_init($url);$response='';
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT_MS=>2000,CURLOPT_TIMEOUT_MS=>5000,
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response):int{if(strlen($response)+strlen($chunk)>65536)return 0;$response.=$chunk;return strlen($chunk);}]);
        $ok=curl_exec($curl);$code=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
        if($ok===false||curl_errno($curl)!==0)throw new RuntimeException('Transporte FCM temporalmente no disponible.');
        try{$json=json_decode($response,true,20,JSON_THROW_ON_ERROR);}catch(JsonException){throw new RuntimeException('Respuesta FCM inválida.');}
        return ['status'=>$code,'json'=>is_array($json)?$json:[]];
    }

    private static function base64(string $value):string{return rtrim(strtr(base64_encode($value),'+/','-_'),'=');}

    private function accessToken():string
    {
        $key='fcm-oauth-'.hash('sha256',$this->credentials['client_email'].'|'.$this->credentials['private_key']);
        return $this->runtime->locked('fcm-oauth',function()use($key):string{
            $cached=$this->runtime->read($key);$now=time();
            if(is_string($cached['token']??null)&&($cached['expires_at']??0)>$now+60)return $cached['token'];
            $header=['alg'=>'RS256','typ'=>'JWT'];
            $jwt=self::base64(androidJson($header)).'.'.self::base64(androidJson(['iss'=>$this->credentials['client_email'],
                'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3600]));
            if(!function_exists('openssl_sign')||!@openssl_sign($jwt,$signature,$this->credentials['private_key'],OPENSSL_ALGO_SHA256))throw new RuntimeException('Firma OAuth FCM no disponible.');
            $jwt.='.'.self::base64($signature);
            $response=($this->transport)('https://oauth2.googleapis.com/token',http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt],'','&',PHP_QUERY_RFC3986),['Content-Type: application/x-www-form-urlencoded']);
            $token=$response['json']['access_token']??null;$expiry=$response['json']['expires_in']??null;
            if($response['status']!==200||!is_string($token)||$token===''||strlen($token)>8192||!is_int($expiry)||$expiry<120)throw new RuntimeException('Autorización FCM no disponible.');
            $this->runtime->write($key,['token'=>$token,'expires_at'=>$now+min(3600,$expiry)]);
            return $token;
        });
    }

    public function send(string $token):string
    {
        $access=$this->accessToken();
        $response=($this->transport)('https://fcm.googleapis.com/v1/projects/'.$this->credentials['project_id'].'/messages:send',
            androidJson(commentsFcmPayload($token)),['Content-Type: application/json','Authorization: Bearer '.$access]);
        if($response['status']===200&&is_string($response['json']['name']??null))return 'sent';
        foreach($response['json']['error']['details']??[]as$detail)if(($detail['errorCode']??null)==='UNREGISTERED')return 'unregistered';
        return in_array($response['status'],[401,429,500,502,503,504],true)?'retry':'failed';
    }
}

function commentsRunFcm(PDO $db):array
{
    try { (new CommentsRepository($db))->requireEnabled(); }
    catch (AndroidServiceError $e) {
        if ($e->errorCode !== 'comments_disabled') throw $e;
        return ['configured'=>false,'disabled'=>true,'sent'=>0,'failed'=>0,'skipped'=>0];
    }
    $path=commentsFcmPath();
    if($path===null)return ['configured'=>false,'sent'=>0,'failed'=>0,'skipped'=>0];
    $contents=@file_get_contents($path);
    if(!is_string($contents))throw new RuntimeException('Credenciales FCM no disponibles.');
    $credentials=json_decode($contents,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($credentials))throw new RuntimeException('Credenciales FCM inválidas.');
    $sender=new CommentsFcmSender($credentials,commentsRuntime());
    // Una respuesta por ciclo: OAuth + envío tienen como máximo 10 segundos de red.
    return ['configured'=>true]+(new CommentsRepository($db))->dispatchPush([$sender,'send'],1);
}

/** Registro propio dentro del scheduler común, independiente de otras migraciones. */
function commentsScheduledFcmCycle(PDO $db):array
{
    $started=gmdate('Y-m-d H:i:s');$error=null;
    try{
        $result=commentsRunFcm($db);
        $status=($result['disabled']??false)?'disabled':(!$result['configured']?'not_configured':($result['failed']>0?'warning':'success'));
    }catch(Throwable $failure){
        error_log('Comments FCM cycle failed [type='.get_debug_type($failure).'].');
        $result=['error'=>'unavailable'];$status='failed';$error='FCM temporalmente no disponible.';
    }
    $success=$status==='success'?gmdate('Y-m-d H:i:s'):null;
    $db->prepare('INSERT INTO scheduled_task_status '
        .'(task_name,last_started_at,last_finished_at,last_success_at,last_status,last_error) VALUES (?,?,?,?,?,?) '
        .'ON DUPLICATE KEY UPDATE last_started_at=VALUES(last_started_at),last_finished_at=VALUES(last_finished_at),'
        .'last_success_at=COALESCE(VALUES(last_success_at),last_success_at),last_status=VALUES(last_status),last_error=VALUES(last_error)')
        ->execute(['android_comments_fcm',$started,gmdate('Y-m-d H:i:s'),$success,$status,$error]);
    return $result;
}
