<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/includes/android/http.php';
require_once dirname(__DIR__,2).'/includes/android/usage-policy.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');throw new AndroidServiceError(405,'method_not_allowed','Método no permitido');}
    if (($_GET!==[] && $_GET!==['catalog'=>'2']) || strlen($_SERVER['HTTP_IF_NONE_MATCH']??'')>1024) throw new InvalidArgumentException('Solicitud inválida.');
    (new AndroidRuntime())->clientLimit('usage-policy',(string)($_SERVER['REMOTE_ADDR']??'unknown'),time());
    $catalog=isset($_GET['catalog'])?2:1;
    header('Vary: Accept-Encoding');
    $document=androidUsageProject(AndroidUsageStore::live()->read()['current'],$catalog);
    $response=androidHttpRepresentation($document,0,$_SERVER['HTTP_IF_NONE_MATCH']??null,true);
    http_response_code($response['status']);foreach ($response['headers'] as $key=>$value) header($key.': '.$value);
    echo $response['body'];
}catch(Throwable $error) {
    if ($error instanceof InvalidArgumentException) $error=new AndroidServiceError(400,'invalid_parameters','Los parámetros no son válidos');
    if (!$error instanceof AndroidServiceError) {$error=new AndroidServiceError(503,'service_unavailable','Política temporalmente no disponible',true,60);}
    http_response_code($error->status);header('Cache-Control: no-store');if ($error->retryAfter!==null) header('Retry-After: '.$error->retryAfter);
    echo androidJson(['schema_version'=>1,'error'=>['code'=>$error->errorCode,'message'=>$error->getMessage(),'retryable'=>$error->retryable]]);
}
