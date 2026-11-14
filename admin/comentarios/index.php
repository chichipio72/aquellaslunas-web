<?php

declare(strict_types=1);
define('STORE_ADMIN_LOGIN_PATH','../login.php');
require_once __DIR__.'/../../includes/store-admin-auth.php';
require_once __DIR__.'/../../includes/store-admin-navigation.php';
require_once __DIR__.'/../../includes/asset-url.php';
require_once __DIR__.'/../../includes/favicon-links.php';
sendStoreAdminHeaders();startStoreAdminSession();requireStoreAdminAuthentication();
require_once __DIR__.'/../../includes/android-comments/repository.php';
require_once __DIR__.'/../../includes/android-comments/fcm.php';
require_once __DIR__.'/../../includes/web-database.php';
$html=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$scalar=static fn(array $data,string $key,string $default=''):string=>is_string($data[$key]??null)?$data[$key]:$default;
$zone=new DateTimeZone('America/Argentina/Buenos_Aires');
$date=static fn(string $v):string=>(new DateTimeImmutable($v))->setTimezone($zone)->format('d/m/Y H:i');
$previews=[];
$errors=[];$repository=null;$conversation=null;$page=null;$rows=[];$fcmReady=false;
$id=$scalar($_GET,'id');$term=$scalar($_GET,'q');$filter=$scalar($_GET,'filter','all');
$offset=0;$after=0;$replyDraft='';$clientKey=bin2hex(random_bytes(16));
try{
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='POST'){
        if((int)($_SERVER['CONTENT_LENGTH']??0)>65536)throw new InvalidArgumentException('Formulario demasiado grande.');
        if(!storeAdminCsrfIsValid($_POST['csrf_token']??null)){http_response_code(403);throw new InvalidArgumentException('La sesión expiró o el token CSRF no es válido.');}
    }elseif($method!=='GET'){header('Allow: GET, POST');http_response_code(405);throw new InvalidArgumentException('Método no permitido.');}
    $offset=androidPositiveInt($_GET['offset']??0,true);$after=commentsMessageId($_GET['after_id']??0,true);
    $repository=new CommentsRepository(getWebDatabaseConnection());
    if($method==='POST'){
        $id=$scalar($_POST,'id');$action=$scalar($_POST,'action');
        if($action==='reply'){
            $replyDraft=$scalar($_POST,'text');$clientKey=$scalar($_POST,'client_message_id');
            $repository->send($id,['client_message_id'=>$clientKey,'text'=>$replyDraft],'admin',commentsMessageId($_POST['read_through']??0,true));
        }elseif($action==='read')$repository->readThrough($id,commentsMessageId($_POST['through_message_id']??null),'admin');
        elseif($action==='redact'){
            if($scalar($_POST,'confirm')!=='1')throw new InvalidArgumentException('Confirmá el retiro del contenido.');
            $repository->redact($id,commentsMessageId($_POST['message_id']??null));
        }else{
            if(in_array($action,['anonymize','delete'],true)&&$scalar($_POST,'confirm')!=='1')throw new InvalidArgumentException('Confirmá la operación de privacidad.');
            $repository->moderate($id,$action);
        }
        header('Location: index.php?'.http_build_query(['q'=>$term,'filter'=>$filter,'offset'=>$offset,'saved'=>1]+($action==='delete'?[]:['id'=>$id])).($action==='delete'?'':'#conversation-'.$id),true,303);exit;
    }
    try{$fcmReady=commentsFcmPath()!==null;}catch(Throwable){$fcmReady=false;}
    $rows=$repository->search($term,$filter,$offset);
    // Sólo presentación: una lectura por lote para las vistas previas, sin tocar el repositorio.
    $latestIds=array_values(array_filter(array_map(static fn(array $row):int=>max((int)$row['last_user_id'],(int)$row['last_admin_id']),array_slice($rows,0,50))));
    if($latestIds!==[]){
        $query=getWebDatabaseConnection()->prepare('SELECT id,author,body FROM android_comment_messages WHERE id IN ('.implode(',',array_fill(0,count($latestIds),'?')).')');
        $query->execute($latestIds);
        foreach($query->fetchAll(PDO::FETCH_ASSOC)as$preview)$previews[(int)$preview['id']]=$preview;
    }
    if($id!==''){$conversation=$repository->metadata($id);$page=$repository->messages($id,$after,100);}
}catch(InvalidArgumentException|AndroidServiceError $e){if(http_response_code()!==403&&http_response_code()!==405)http_response_code($e instanceof AndroidServiceError?$e->status:422);$errors[]=$e->getMessage();}
catch(Throwable $e){error_log('Comments admin failed [type='.get_debug_type($e).'].');http_response_code(503);$errors[]='No se pudo cargar Comentarios. Comprobá su conexión y migración.';}
// Tras una validación de respuesta fallida, conservar lo escrito sin efectuar más cambios.
if($repository!==null&&$id!==''&&$conversation===null)try{$conversation=$repository->metadata($id);$page=$repository->messages($id,$after,100);}catch(Throwable){}
$csrf=storeAdminCsrfToken();
$listQuery=['q'=>$term,'filter'=>$filter,'offset'=>$offset];
$selectedRendered=false;
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title>Comentarios · Aquellas Lunas</title>
<?php renderFaviconLinks('../../'); ?>
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/styles.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/comments-admin.css')) ?>">
<script defer src="<?= $html('../../'.versionedAssetUrl('assets/js/comments-admin.js')) ?>"></script>
</head><body class="store-admin">
<?php renderStoreAdminNavigation('comments','Comentarios Android'); ?>
<main class="store-admin-main comments-admin">
<?php if($errors!==[]||isset($_GET['saved'])): ?><section class="card" aria-label="Resultado"><?php foreach($errors as$error): ?><p class="api-error-notice" role="alert"><?= $html($error) ?></p><?php endforeach; ?><?php if($errors===[]): ?><p class="status-info" role="status">Cambios guardados.</p><?php endif; ?></section><?php endif; ?>
<section class="card"><h2>Conversaciones</h2><p><a class="button compact-secondary-button" href="../android/#comentarios">Configurar habilitación de comentarios</a></p><p>Una conversación por instalación. Fechas en Buenos Aires. El historial no vence por inactividad.</p>
<p class="status-info"><?= $fcmReady?'Credenciales FCM presentes: el cron común procesa los avisos genéricos pendientes; el envío requiere configuración válida.':'FCM pendiente de credenciales: las conversaciones funcionan y las respuestas pueden consultarse sin notificaciones.' ?></p>
<form method="get" class="store-admin-form comments-admin__search">
<label>Buscar por apodo, referencia o texto<input name="q" maxlength="120" value="<?= $html($term) ?>"></label>
<label>Mostrar<select name="filter"><?php foreach(['all'=>'Con mensajes','empty'=>'Sin mensajes','pending'=>'Pendientes de respuesta','unread'=>'Mensajes sin leer por administración','unread_replies'=>'Respuestas sin leer por Android','resolved'=>'Resueltas','blocked'=>'Bloqueadas']as$key=>$label): ?><option value="<?= $key ?>"<?= $filter===$key?' selected':'' ?>><?= $html($label) ?></option><?php endforeach; ?></select></label>
<button class="button" type="submit">Buscar</button></form>
<div class="comments-admin__list">
<?php foreach(array_slice($rows,0,50)as$row):
    $rowId=$row['id'];$selected=$rowId===$id&&$conversation!==null&&$page!==null;
    $unread=(int)$row['last_user_id']>(int)$row['admin_read_through'];
    $pending=$row['status']==='open'&&(int)$row['last_user_id']>(int)$row['last_admin_id'];
    $preview=$previews[max((int)$row['last_user_id'],(int)$row['last_admin_id'])]??null;
    $previewText=$preview['body']??'Sin mensajes';preg_match('/^.{0,140}/us',$previewText,$excerpt);
    $previewText=($excerpt[0]??'').(strlen($previewText)>strlen($excerpt[0]??'')?'…':'');
    $url='?'.http_build_query($listQuery+['id'=>$rowId]).'#conversation-'.$rowId;
?>
<details class="comments-admin__item<?= $unread?' comments-admin__item--unread':'' ?>" id="conversation-<?= $html($rowId) ?>" data-comments-conversation="<?= $html($rowId) ?>"<?= $selected?' open data-comments-loaded':'' ?>>
<summary class="comments-admin__summary">
<span class="comments-admin__identity"><strong><?= $html($row['nickname']??'Sin apodo') ?></strong><small>Inst. <?= $html(substr($rowId,0,8).'…'.substr($rowId,-4)) ?></small></span>
<span class="comments-admin__preview"><?= $preview!==null?($preview['author']==='admin'?'Administración: ':'Usuario: '):'' ?><?= $html($previewText) ?></span>
<time datetime="<?= $html($row['updated_at_utc']) ?>"><?= $html($date($row['updated_at_utc'])) ?></time>
<span class="comments-admin__indicators">
<?php if($unread): ?><span class="comments-admin__badge comments-admin__badge--unread">Sin leer</span><?php endif; ?>
<?php if($pending): ?><span class="comments-admin__badge comments-admin__badge--pending">Pendiente de respuesta</span><?php endif; ?>
<?php if((bool)$row['blocked']): ?><span class="comments-admin__badge">Bloqueada</span><?php elseif($row['status']==='resolved'): ?><span class="comments-admin__badge">Resuelta</span><?php endif; ?>
<?php if(!$unread&&!$pending&&!(bool)$row['blocked']&&$row['status']!=='resolved'): ?><span class="comments-admin__state">Al día</span><?php endif; ?>
</span></summary>
<div class="comments-admin__panel">
<?php if($selected): $selectedRendered=true;require __DIR__.'/conversation.php';else: ?>
<p class="comments-admin__load"><a class="button compact-secondary-button" data-comments-load href="<?= $html($url) ?>">Abrir historial y responder</a> <span role="status" data-comments-loading></span></p>
<?php endif; ?></div></details>
<?php endforeach; ?>
<?php if($rows===[]): ?><p>No hay conversaciones para esta búsqueda.</p><?php endif; ?></div>
<div class="comments-admin__actions"><?php if($offset>0): ?><a class="button compact-secondary-button" href="?<?= $html(http_build_query(['q'=>$term,'filter'=>$filter,'offset'=>max(0,$offset-50)])) ?>">Anteriores</a><?php endif; ?><?php if(count($rows)>50): ?><a class="button compact-secondary-button" href="?<?= $html(http_build_query(['q'=>$term,'filter'=>$filter,'offset'=>$offset+50])) ?>">Siguientes</a><?php endif; ?></div>
</section>
<?php if(!$selectedRendered&&$conversation!==null&&$page!==null): ?>
<section class="card"><details class="comments-admin__item" id="conversation-<?= $html($id) ?>" data-comments-conversation="<?= $html($id) ?>" data-comments-loaded open>
<summary><strong><?= $html($conversation['nickname']??'Sin apodo') ?></strong> · Inst. <?= $html(substr($id,0,8).'…'.substr($id,-4)) ?></summary>
<div class="comments-admin__panel"><?php require __DIR__.'/conversation.php'; ?></div></details></section>
<?php endif; ?>
</main></body></html>
