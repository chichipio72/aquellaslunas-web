<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/android-comments/repository.php';
require_once __DIR__.'/fixtures/android-comments-db.php';
$count=0;
function checkEmpty(bool $ok,string $message):void {global $count;$count++;if(!$ok)throw new RuntimeException($message);}
$db=commentsTestDatabase();$r=new CommentsRepository($db);
$empty=$r->register('Vacía');$eid=$empty['conversation_id'];
$r->fcm($eid,true,'fixture-empty-token-1234567890');$before=$r->row($eid);
checkEmpty($r->search()===[],'Default incluye vacía');
checkEmpty(count($r->search('Vacía','empty'))===1,'No encuentra vacía por apodo');
checkEmpty(count($r->search($eid,'empty'))===1,'No encuentra vacía por referencia');
foreach(['pending','unread','unread_replies','resolved','blocked']as$filter)checkEmpty($r->search('',$filter)===[],'Filtro incluye vacía: '.$filter);
checkEmpty(!$r->metadata($eid)['pending_reply']&&$r->metadata($eid)['unread_replies']===0,'Vacía tiene pendientes');
try{$r->send($eid,['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'No permitido'],'admin');throw new RuntimeException('Permite respuesta vacía');}catch(InvalidArgumentException){$count++;}
checkEmpty($r->row($eid)===$before&&$r->messages($eid)['messages']===[],'Rechazo cambia identidad/token');
checkEmpty($r->authenticate($empty['access_token'])===$eid,'Se perdió credencial heredada');
$ids=[];
for($i=0;$i<55;$i++){
    $a=$r->register('Con mensajes');$id=$a['conversation_id'];$ids[]=$id;
    $r->send($id,['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'Pregunta buscable']);
    $r->register('Vacía adicional');
}
checkEmpty(count($r->search())===51&&count($r->search('','all',50))===5,'Paginación default incorrecta');
$first=array_column(array_slice($r->search(),0,50),'id');$second=array_column($r->search('','all',50),'id');
checkEmpty(count(array_unique(array_merge($first,$second)))===55,'Páginas duplican u omiten filas');
checkEmpty(count($r->search('','empty'))===51&&count($r->search('','empty',50))===6,'Paginación vacías incorrecta');
checkEmpty(count($r->search('buscable'))===51&&$r->search('buscable','empty')===[],'Búsqueda de texto incorrecta');
checkEmpty(count($r->search('','pending',50))===5,'Pendientes incorrectos');
$id=$ids[0];$m=$r->messages($id)['next_after_id'];$r->readThrough($id,$m,'admin');
checkEmpty(count($r->search($id,'unread'))===0&&count($r->search($id,'pending'))===1,'Lectura altera pendientes');
$r->send($id,['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'Respuesta'],'admin',$m);
checkEmpty($r->search($id,'pending')===[]&&count($r->search($id,'unread_replies'))===1,'Respuesta/contador incorrectos');
$r->moderate($id,'resolve');checkEmpty(count($r->search($id,'resolved'))===1,'Filtro resuelta incorrecto');
$r->moderate($id,'block');checkEmpty(count($r->search($id,'blocked'))===1,'Filtro bloqueada incorrecto');
// Historia heredada con sólo un mensaje administrativo: también cuenta como conversación.
$legacy=$r->register('Sólo admin')['conversation_id'];
$db->prepare("INSERT INTO android_comment_messages(conversation_id,client_message_id,author,body,created_at_utc) VALUES (?,?,'admin','Legado',?)")->execute([$legacy,'legacy',androidUtc(time())]);
$mid=(int)$db->lastInsertId();$db->prepare('UPDATE android_comment_conversations SET last_admin_id=?,last_message_id=? WHERE id=?')->execute([$mid,$mid,$legacy]);
checkEmpty(count($r->search($legacy))===1&&$r->search($legacy,'empty')===[],'Excluye historial sólo admin');
checkEmpty(!$r->metadata($legacy)['pending_reply'],'Sólo admin figura pendiente');
$r->send($eid,['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'Primer mensaje Android antiguo']);
checkEmpty(count($r->search($eid))===1&&$r->search($eid,'empty')===[],'Identidad heredada no pasa al listado');
$r->send($eid,['client_message_id'=>bin2hex(random_bytes(16)),'text'=>'Respuesta permitida'],'admin');
checkEmpty($r->metadata($eid)['unread_replies']===1,'No permite responder tras primer mensaje');
echo "android-comments-empty: $count comprobaciones OK; SQLite aislado\n";
