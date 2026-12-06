<?php
declare(strict_types=1);
define('STORE_ADMIN_LOGIN_PATH','../login.php');
require_once __DIR__.'/../../includes/store-admin-auth.php';
require_once __DIR__.'/../../includes/store-admin-navigation.php';
require_once __DIR__.'/../../includes/asset-url.php';
require_once __DIR__.'/../../includes/favicon-links.php';
sendStoreAdminHeaders();startStoreAdminSession();requireStoreAdminAuthentication();
require_once __DIR__.'/../../includes/assistant/registry-service.php';
require_once __DIR__.'/../../includes/assistant/registry-admin.php';
$html=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$pretty=static fn(string $v):string=>json_encode(json_decode($v,true,32,JSON_THROW_ON_ERROR),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
$money=static fn(mixed $v):string=>$v===null?'sin confirmar':'USD '.assistantRegistryUsd((int)round((float)$v));
$error=null;$data=$state=$detail=$global=null;$fields=[];$repo=null;
try {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit;}
    if($method==='POST'&&!storeAdminCsrfIsValid($_POST['csrf_token']??null)){http_response_code(403);exit;}
    if($method==='POST'&&(int)($_SERVER['CONTENT_LENGTH']??0)>8192)throw new InvalidArgumentException('El formulario es demasiado extenso.');
    $mobile=assistantMobileConfig();$repo=assistantRegistryRuntime($mobile);
    if($repo===null)throw new RuntimeException('registry_unavailable');
    $state=$repo->settings();
    if($method==='POST') {
        $action=$_POST['action']??null;
        if($action==='settings') {
            $revision=$_POST['revision']??'';if(!is_string($revision)||!preg_match('/\A[1-9][0-9]{0,9}\z/',$revision))throw new InvalidArgumentException('Revisión no válida.');
            $repo->saveSettings(assistantRegistryAdminSettings($_POST,$state),(int)$revision);
            header('Location: registro.php?saved=1',true,303);exit;
        }
        $id=assistantRegistryId($_POST['request_id']??null);
        if($action==='redact') {
            if(($_POST['confirm_erasure']??null)!=='yes')throw new InvalidArgumentException('Confirmá expresamente la supresión del contenido.');
            $repo->redact($id);
        } elseif($action==='reconcile') {
            $ledger=new AssistantLedger(ASSISTANT_MOBILE_LEDGER,$mobile['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD,ASSISTANT_MOBILE_PRIOR_NANO_USD);
            $receipt=assistantRegistryReceipt($ledger,$id);if($receipt===null)throw new InvalidArgumentException('No hay recibo económico disponible para esa consulta.');
            $repo->reconcileReceipt($id,$receipt);
        } else throw new InvalidArgumentException('Acción no válida.');
        header('Location: registro.php?id='.$id.'&saved=1',true,303);exit;
    }
    $filters=assistantRegistryFilters($_GET);$fields=$filters['fields'];$data=assistantRegistryAdminData($repo->database(),$filters);
    if(isset($_GET['id'])){$detail=$repo->detail(assistantRegistryId($_GET['id']));if($detail===null)throw new InvalidArgumentException('La consulta no existe.');}
    $global=(new AssistantLedger(ASSISTANT_MOBILE_LEDGER,$mobile['budget_micro_usd']??ASSISTANT_BUDGET_MICRO_USD,ASSISTANT_MOBILE_PRIOR_NANO_USD))->summary();
} catch(InvalidArgumentException $e) {
    http_response_code(422);$error=match($e->getMessage()){'quota_renewal_pending'=>'La renovación está pendiente de acuerdo. Se mantienen las consultas ilimitadas.','configuration_conflict'=>'La configuración cambió. Recargá antes de guardar.',default=>$e->getMessage()};
} catch(Throwable) {http_response_code(503);$error='El registro no está habilitado o no está disponible. Requiere la migración y activación privadas; el piloto conserva su contrato actual.';}
$csrf=storeAdminCsrfToken();
require __DIR__.'/../../includes/assistant/registry-admin-view.php';
