<?php
declare(strict_types=1);
require_once __DIR__.'/widget-photo-publications.php';
require_once __DIR__.'/android/runtime.php';

const WIDGET_PHOTO_API_BASE = 'https://aquellaslunas.com.ar/astro/android/widget-photos/v1/';
const WIDGET_PHOTO_POLL_SECONDS = 3600;
const WIDGET_PHOTO_LEASE_BUCKET = 3600;
const WIDGET_PHOTO_LEASE_SECONDS = 7200;

function widgetPhotoApiConfig(?array $private = null): array
{
    $config = ($private ?? loadAstronomyProductionConfig())['widget_photo_api'] ?? [];
    if (($config['enabled'] ?? false) !== true) throw new AndroidServiceError(503,'service_unavailable','Servicio temporalmente no disponible',true,60);
    $kid = $config['active_key_id'] ?? null; $keys = $config['keys'] ?? null;
    if (!is_string($kid) || !preg_match('/\A[a-z0-9_-]{1,16}\z/',$kid) || !is_array($keys) || !isset($keys[$kid])) throw new RuntimeException('Invalid widget API configuration');
    foreach ($keys as $id => $key) if (!is_string($id) || !preg_match('/\A[a-z0-9_-]{1,16}\z/',$id) || !is_string($key) || !preg_match('/\A[a-f0-9]{64}\z/',$key)) throw new RuntimeException('Invalid widget signing key');
    return $config;
}
function widgetPhotoApiSignature(array $fields, string $key): string
{
    return hash_hmac('sha256',implode('|',['aquellas-lunas-widget-photo-v1',$fields['publication_id'],$fields['photo_id'],$fields['version'],$fields['expires'],$fields['key_id']]),hex2bin($key));
}
function widgetPhotoApiSignedFields(array $row,array $config,int $now): array
{
    $expires = intdiv($now,WIDGET_PHOTO_LEASE_BUCKET)*WIDGET_PHOTO_LEASE_BUCKET+WIDGET_PHOTO_LEASE_SECONDS;
    if ($row['effective_end_utc'] !== null) {
        $end=widgetPublicationTime($row['effective_end_utc']);
        $expires=min($expires,$end->getTimestamp()+($end->format('u')==='000000'?0:1));
    }
    $fields = ['publication_id'=>(string)$row['id'],'photo_id'=>$row['photo_id'],'version'=>$row['optimized_sha256'],'expires'=>(string)$expires,'key_id'=>$config['active_key_id']];
    $fields['signature'] = widgetPhotoApiSignature($fields,$config['keys'][$fields['key_id']]);
    return $fields;
}
function widgetPhotoApiSignedInput(array $input,array $config,int $now): array
{
    $keys=['publication_id','photo_id','version','expires','key_id','signature'];
    if (array_diff(array_keys($input),$keys)||array_diff($keys,array_keys($input))) throw new InvalidArgumentException('Invalid image parameters');
    foreach($input as $value) if(!is_string($value)) throw new InvalidArgumentException('Invalid image parameter');
    if(!preg_match('/\A[1-9][0-9]{0,18}\z/',$input['publication_id'])||!preg_match('/\A[a-f0-9]{32}\z/',$input['photo_id'])||!preg_match('/\A[a-f0-9]{64}\z/',$input['version'])
        ||!preg_match('/\A[1-9][0-9]{0,10}\z/',$input['expires'])||!preg_match('/\A[a-z0-9_-]{1,16}\z/',$input['key_id'])||!preg_match('/\A[a-f0-9]{64}\z/',$input['signature'])) throw new InvalidArgumentException('Invalid image parameters');
    $key=$config['keys'][$input['key_id']]??null;
    if($key===null||!hash_equals(widgetPhotoApiSignature($input,$key),$input['signature'])) throw new AndroidServiceError(403,'invalid_signature','URL de imagen no válida');
    if((int)$input['expires']<=$now)throw new AndroidServiceError(403,'signature_expired','La URL de imagen venció',true);
    if((int)$input['expires']>$now+WIDGET_PHOTO_LEASE_SECONDS)throw new AndroidServiceError(403,'invalid_signature','URL de imagen no válida');
    return $input;
}
function widgetPhotoApiAssertCurrent(array $input,?array $row): void
{
    if($row===null||!hash_equals((string)$row['id'],$input['publication_id'])||!hash_equals($row['photo_id'],$input['photo_id'])||!hash_equals((string)$row['optimized_sha256'],$input['version'])) throw new AndroidServiceError(404,'image_not_current','La imagen ya no está publicada',true);
}
function widgetPhotoApiDocument(?array $row,array $config,int $now): array
{
    $document=['schema_version'=>1,'status'=>$row===null?'empty':'published','publication'=>null,'photo'=>null,'poll_interval_seconds'=>WIDGET_PHOTO_POLL_SECONDS];
    if($row===null)return $document;
    if(!is_string($row['optimized_sha256'])||!preg_match('/\A[a-f0-9]{64}\z/',$row['optimized_sha256']))throw new RuntimeException('Missing published image version');
    $fields=widgetPhotoApiSignedFields($row,$config,$now);
    $document['publication']=['id'=>(string)$row['id'],'starts_at'=>widgetPublicationTime($row['started_at_utc'])->format('Y-m-d\TH:i:s.u\Z'),'ends_at'=>$row['effective_end_utc']===null?null:widgetPublicationTime($row['effective_end_utc'])->format('Y-m-d\TH:i:s.u\Z')];
    $document['photo']=['id'=>$row['photo_id'],'version'=>$row['optimized_sha256'],'width'=>(int)$row['width'],'height'=>(int)$row['height'],'bytes'=>(int)$row['bytes'],'mime_type'=>'image/webp',
        'url'=>WIDGET_PHOTO_API_BASE.'image.php?'.http_build_query($fields,'','&',PHP_QUERY_RFC3986),'url_expires_at'=>gmdate('Y-m-d\TH:i:s\Z',(int)$fields['expires'])];
    return $document;
}
function widgetPhotoApiEtagMatches(?string $header,string $etag): bool
{
    foreach(explode(',',$header??'') as $candidate){$candidate=trim($candidate);if($candidate==='*'||preg_replace('/\AW\//','',$candidate)===$etag)return true;}
    return false;
}
function widgetPhotoApiLimit(AndroidRuntime $runtime,array $config,string $route,string $address,int $now): void
{
    $key=$config['keys'][$config['active_key_id']];$client=hash_hmac('sha256','widget-photo-rate-v1|'.$address,hex2bin($key));
    $global=$route==='image'?120:600;$perAddress=$route==='image'?20:60;
    $limits=$config['limits']??[];
    foreach(['global'=>&$global,'per_address'=>&$perAddress] as $suffix=>&$limit){
        $configured=$limits[$route.'_'.$suffix]??$limit;
        if(!is_int($configured)||$configured<1||$configured>10000)throw new RuntimeException('Invalid widget API limits');$limit=$configured;
    }unset($limit);
    $runtime->limit([['widget-'.$route,$global,60],['widget-'.$route.'-'.$client,$perAddress,60]],$now);
}
function widgetPhotoApiHeaders(): void
{
    header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cache-Control: public, no-cache, max-age=0, must-revalidate, no-transform');
    header('X-Accel-Expires: 0');header('X-LiteSpeed-Cache-Control: no-cache');
    header('CDN-Cache-Control: no-store');header('Cloudflare-CDN-Cache-Control: no-store');header('Surrogate-Control: no-store');
}
function widgetPhotoApiRun(string $route, ?array $privateConfig = null, ?AndroidRuntime $runtime = null): void
{
    widgetPhotoApiHeaders();header('Content-Type: application/json; charset=utf-8');$stream=null;
    try{
        if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)){header('Allow: GET, HEAD');throw new AndroidServiceError(405,'method_not_allowed','Método no permitido');}
        if(strlen($_SERVER['QUERY_STRING']??'')>2048||strlen($_SERVER['HTTP_IF_NONE_MATCH']??'')>1024)throw new InvalidArgumentException('Request too large');
        if($route==='current'&&$_GET!==[])throw new InvalidArgumentException('Unexpected metadata parameters');
        $now=time();$config=widgetPhotoApiConfig($privateConfig);
        $runtime??=new AndroidRuntime(sys_get_temp_dir().'/aquellas-lunas-widget-photo-api-'.substr(hash('sha256',dirname(__DIR__)),0,16));
        widgetPhotoApiLimit($runtime,$config,$route,(string)($_SERVER['REMOTE_ADDR']??'unknown'),$now);
        $fields=$route==='image'?widgetPhotoApiSignedInput($_GET,$config,$now):null;
        require_once __DIR__.'/web-database.php';$db=getWebDatabaseConnection();
        if(!widgetPublicationsReady($db))throw new RuntimeException('Widget publication schema unavailable');
        $service=new WidgetPhotoPublications($db);$row=$service->currentSnapshot();
        if($route==='current'){
            if($row!==null)(new WidgetPhotoLibrary($db,widgetPhotoStoragePath()))->image($row['photo_id'],'full');
            $body=androidJson(widgetPhotoApiDocument($row,$config,$now));$etag='"'.hash('sha256',$body).'"';header('ETag: '.$etag);
            if(widgetPhotoApiEtagMatches($_SERVER['HTTP_IF_NONE_MATCH']??null,$etag)){http_response_code(304);return;}
            if($_SERVER['REQUEST_METHOD']!=='HEAD')echo $body;return;
        }
        widgetPhotoApiAssertCurrent($fields,$row);
        $asset=(new WidgetPhotoLibrary($db,widgetPhotoStoragePath()))->image($row['photo_id'],'full');
        $stream=fopen($asset['path'],'rb');if($stream===false)throw new RuntimeException('Published image unavailable');
        // Revalidate after opening; do not retain a DB lock while transferring bytes to slow clients.
        widgetPhotoApiAssertCurrent($fields,$service->currentSnapshot());
        if((int)$fields['expires']<=time())throw new AndroidServiceError(403,'signature_expired','La URL de imagen venció',true);
        $etag='"widget-photo-'.$row['optimized_sha256'].'"';header('ETag: '.$etag);header('Content-Type: image/webp');
        header('Cache-Control: private, no-cache, max-age=0, must-revalidate, no-transform');
        if(widgetPhotoApiEtagMatches($_SERVER['HTTP_IF_NONE_MATCH']??null,$etag)){http_response_code(304);return;}
        header('Content-Length: '.fstat($stream)['size']);
        if($_SERVER['REQUEST_METHOD']!=='HEAD')fpassthru($stream);
    }catch(Throwable $error){
        if($error instanceof InvalidArgumentException)$error=new AndroidServiceError(400,'invalid_parameters','Los parámetros no son válidos');
        if(!$error instanceof AndroidServiceError){error_log('Widget public API failed [route='.$route.' type='.get_debug_type($error).'].');$error=new AndroidServiceError(503,'service_unavailable','Servicio temporalmente no disponible',true,60);}
        http_response_code($error->status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header_remove('ETag');header_remove('Content-Length');
        if($error->retryAfter!==null)header('Retry-After: '.$error->retryAfter);
        if(($_SERVER['REQUEST_METHOD']??'')!=='HEAD')echo androidJson(['schema_version'=>1,'error'=>['code'=>$error->errorCode,'message'=>$error->getMessage(),'retryable'=>$error->retryable]]);
    }finally{if(is_resource($stream))fclose($stream);}
}
