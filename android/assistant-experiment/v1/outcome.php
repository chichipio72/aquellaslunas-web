<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once dirname(__DIR__,3).'/includes/assistant/registry-http.php';
try {
    [$mobile,$repo,$installation,$ledger]=assistantRegistryHttp('POST');
    if($installation===null)throw new InvalidArgumentException('installation_required');
    if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]))!=='application/json')throw new InvalidArgumentException('invalid_registration');
    $bytes=file_get_contents('php://input',false,null,0,65537);
    if($bytes===false||strlen($bytes)>65536){http_response_code(413);echo '{"schema_version":1,"error":"invalid_registration"}';exit;}
    $input=json_decode($bytes,true,16,JSON_THROW_ON_ERROR);if(!is_array($input))throw new InvalidArgumentException('invalid_registration');
    $reply=$repo->outcome($input,$installation);
    $row=$repo->find($input['request_id']);$meta=json_decode($row['metadata_json'],true);
    if(in_array('daily_quota.v1',$meta['client']['extensions']??[],true)) {
        $state=assistantRegistryQuotaResponse($repo,$installation,$mobile,$ledger);$reply['quota']=$state['quota'];$reply['availability']=$state['availability'];
    }
    echo assistantJson($reply);
}catch(Throwable $error){assistantRegistryHttpError($error);}
