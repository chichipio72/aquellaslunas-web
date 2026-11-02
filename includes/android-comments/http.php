<?php

declare(strict_types=1);
require_once __DIR__.'/repository.php';
require_once dirname(__DIR__).'/android/runtime.php';
require_once dirname(__DIR__).'/api-config.php';

function commentsHttp(?CommentsRepository $repository=null,?AndroidRuntime $runtime=null):void
{
    ini_set('display_errors','0');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Accel-Expires: 0');header('X-LiteSpeed-Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow, noarchive');
    try{
        if($repository===null){require_once dirname(__DIR__).'/web-database.php';$repository=new CommentsRepository(getWebDatabaseConnection());}
        $repository->requireEnabled();
        $https=isset($_SERVER['HTTPS'])&&!in_array(strtolower((string)$_SERVER['HTTPS']),['','off','0'],true);
        if(!isLocalEnvironment()&&!$https&&(int)($_SERVER['SERVER_PORT']??0)!==443)throw new AndroidServiceError(400,'https_required','Se requiere HTTPS');
        $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        $route=is_string($path)?basename($path):'';
        $methods=['identities'=>'POST','messages'=>'POST','conversation'=>'GET','unread'=>'GET','read'=>'POST','nickname'=>'POST','fcm'=>'POST'];
        if(!isset($methods[$route]))throw new AndroidServiceError(404,'not_found','Recurso no disponible');
        if(($_SERVER['REQUEST_METHOD']??'')!==$methods[$route]){header('Allow: '.$methods[$route]);throw new AndroidServiceError(405,'method_not_allowed','Método no permitido');}
        if(strlen($_SERVER['QUERY_STRING']??'')>1024)throw new InvalidArgumentException('Consulta demasiado grande.');
        commentsKeys($_GET,$route==='conversation'?['after_id','limit']:[]);
        $runtime??=commentsRuntime();$now=time();$ip=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
        $runtime->limit([['all-global',1000,60],['all-'.$ip,120,60]],$now);
        $token=$route==='identities'?null:commentsBearer($_SERVER);
        $input=[];
        if($methods[$route]==='POST'){
            if((int)($_SERVER['CONTENT_LENGTH']??0)>32768)throw new AndroidServiceError(413,'payload_too_large','Solicitud demasiado grande');
            if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json')throw new AndroidServiceError(415,'json_required','Se requiere application/json');
            $raw=file_get_contents('php://input',false,null,0,32769);
            if(!is_string($raw)||strlen($raw)>32768)throw new AndroidServiceError(413,'payload_too_large','Solicitud demasiado grande');
            try{$object=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!$object instanceof stdClass)throw new JsonException();$input=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}
            catch(JsonException){throw new AndroidServiceError(400,'invalid_json','JSON inválido');}
        }
        if($route==='identities'){
            commentsKeys($input,['nickname']);$nickname=commentsNickname($input['nickname']??null);
            $runtime->limit([['registration-'.$ip,5,3600],['registration-global',100,3600]],$now);
        }
        if($route==='identities'){$data=$repository->register($nickname);$status=201;}
        else{
            $id=$repository->authenticate($token);
            $runtime->limit([['identity-'.$id,120,60]],$now);
            $status=200;
            if($route==='conversation'){
                $after=commentsMessageId($_GET['after_id']??0,true);$limit=androidPositiveInt($_GET['limit']??50);
                if($limit>100)throw new InvalidArgumentException('Límite máximo: 100.');
                $data=['conversation'=>$repository->metadata($id)]+$repository->messages($id,$after,$limit);
            }elseif($route==='unread'){$meta=$repository->metadata($id);$data=['unread_replies'=>$meta['unread_replies'],'latest_message_id'=>$meta['latest_message_id']];}
            elseif($route==='messages'){$data=$repository->send($id,$input);$status=$data['duplicate']?200:201;}
            elseif($route==='read'){commentsKeys($input,['through_message_id']);$repository->readThrough($id,commentsMessageId($input['through_message_id']??null));$data=['conversation'=>$repository->metadata($id)];}
            elseif($route==='nickname'){commentsKeys($input,['nickname']);if(!array_key_exists('nickname',$input))throw new InvalidArgumentException('Falta nickname.');$repository->nickname($id,commentsNickname($input['nickname']));$data=['conversation'=>$repository->metadata($id)];}
            else{
                commentsKeys($input,['notifications_enabled','token']);$enabled=$input['notifications_enabled']??null;$fcmToken=$input['token']??null;
                if(!is_bool($enabled)||($fcmToken!==null&&!is_string($fcmToken)))throw new InvalidArgumentException('Preferencia FCM inválida.');
                $repository->fcm($id,$enabled,$fcmToken);$data=['conversation'=>$repository->metadata($id)];
            }
        }
        http_response_code($status);echo androidJson(['schema_version'=>1]+$data);
    }catch(Throwable $e){
        if($e instanceof InvalidArgumentException)$e=new AndroidServiceError(422,'invalid_fields',$e->getMessage());
        if(!$e instanceof AndroidServiceError){error_log('Android comments failed [type='.get_debug_type($e).'].');$e=new AndroidServiceError(503,'comments_unavailable','Conversación temporalmente no disponible',true,60);}
        http_response_code($e->status);if($e->status===401)header('WWW-Authenticate: Bearer realm="android-comments"');
        if($e->retryAfter!==null)header('Retry-After: '.$e->retryAfter);
        echo androidJson(['schema_version'=>1,'error'=>['code'=>$e->errorCode,'message'=>$e->getMessage(),'retryable'=>$e->retryable]]);
    }
}
