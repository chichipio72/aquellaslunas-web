<?php

declare(strict_types=1);
require_once __DIR__.'/contracts.php';
require_once dirname(__DIR__).'/android/repository.php';

final class CommentsRepository
{
    public function __construct(private readonly PDO $db) {}

    public function requireEnabled(bool $lock = false): void
    {
        $config = new AndroidRepository($this->db);
        $revision = $config->state($lock)['config_revision'];
        if (!$config->config($revision)['comments']['enabled']) {
            throw new AndroidServiceError(503, 'comments_disabled', 'Los comentarios están deshabilitados', false);
        }
    }

    public function register(?string $nickname): array
    {
        $id=bin2hex(random_bytes(16));
        $token='alcm_'.$id.'.'.bin2hex(random_bytes(32));
        $now=androidUtc(time());
        $this->db->prepare('INSERT INTO android_comment_conversations (id,credential_hash,nickname,created_at_utc,updated_at_utc) VALUES (?,?,?,?,?)')
            ->execute([$id,hash('sha256',$token),commentsNickname($nickname),$now,$now]);
        return ['conversation_id'=>$id,'access_token'=>$token,'token_type'=>'Bearer','notifications_enabled'=>false];
    }

    public function authenticate(string $token): string
    {
        if (!preg_match('/^alcm_([a-f0-9]{32})\.[a-f0-9]{64}$/D',$token,$match)) throw new AndroidServiceError(401,'unauthorized','Credenciales inválidas');
        $q=$this->db->prepare('SELECT credential_hash FROM android_comment_conversations WHERE id=?');$q->execute([$match[1]]);
        $hash=$q->fetchColumn();
        if (!hash_equals(is_string($hash)?$hash:str_repeat('0',64),hash('sha256',$token))) throw new AndroidServiceError(401,'unauthorized','Credenciales inválidas');
        return $match[1];
    }

    public function row(string $id, bool $lock=false): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new AndroidServiceError(404,'not_found','Conversación no disponible');
        $q=$this->db->prepare('SELECT * FROM android_comment_conversations WHERE id=?'.($lock&&$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
        $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new AndroidServiceError(404,'not_found','Conversación no disponible');
        return $row;
    }

    public function transaction(string $id, callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {$result=$operation($this->row($id,true));$this->db->commit();return $result;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    private function writable(array $row): void
    {
        if ($row['credential_hash']===null || (bool)$row['blocked']) throw new AndroidServiceError(403,'sender_blocked','El envío no está habilitado');
    }

    public function metadata(string $id): array
    {
        $c=$this->row($id);
        $q=$this->db->prepare("SELECT COUNT(*) FROM android_comment_messages WHERE conversation_id=? AND author='admin' AND id>?");
        $q->execute([$id,$c['user_read_through']]);
        return ['id'=>$id,'nickname'=>$c['nickname'],'status'=>$c['status'],'blocked'=>(bool)$c['blocked'],
            'created_at'=>$c['created_at_utc'],'updated_at'=>$c['updated_at_utc'],'latest_message_id'=>(int)$c['last_message_id'],
            'user_read_through'=>(int)$c['user_read_through'],'admin_read_through'=>(int)$c['admin_read_through'],'history_revision'=>(int)$c['history_revision'],
            'notifications_enabled'=>(bool)$c['notifications_enabled'],'fcm_token_registered'=>$c['fcm_token']!==null,'unread_replies'=>(int)$q->fetchColumn(),
            'pending_reply'=>$c['status']==='open'&&(int)$c['last_user_id']>(int)$c['last_admin_id']];
    }

    public function messages(string $id,int $after=0,int $limit=50): array
    {
        $c=$this->row($id);$limit=max(1,min(100,$limit));
        $q=$this->db->prepare('SELECT m.*,t.technical_json FROM android_comment_messages m LEFT JOIN android_comment_technical t ON t.message_id=m.id WHERE m.conversation_id=? AND m.id>? ORDER BY m.id LIMIT '.($limit+1));
        $q->execute([$id,$after]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>$limit;$rows=array_slice($rows,0,$limit);
        $messages=[];
        foreach($rows as $r){$messages[]=['id'=>(int)$r['id'],'client_message_id'=>$r['client_message_id'],'author'=>$r['author'],
            'text'=>$r['body'],'created_at'=>$r['created_at_utc'],'read'=>(int)$r['id']<=(int)$c[$r['author']==='admin'?'user_read_through':'admin_read_through'],
            'redacted'=>(bool)$r['redacted'],'technical_data'=>$r['technical_json']===null?null:json_decode($r['technical_json'],true,16,JSON_THROW_ON_ERROR)];}
        return ['messages'=>$messages,'next_after_id'=>$messages===[]?$after:$messages[array_key_last($messages)]['id'],'has_more'=>$more];
    }

    public function send(string $id,array $input,string $author='user',int $adminReadThrough=0): array
    {
        $message=commentsMessage($input);
        if (!in_array($author,['user','admin'],true)||($author==='admin'&&$message['technical_data']!==null)) throw new InvalidArgumentException('Autor o adjunto no admitido.');
        $hash=hash('sha256',androidJson([$message['text'],$message['technical_data']]));
        return $this->transaction($id,function(array $c)use($id,$message,$author,$hash,$adminReadThrough):array{
            if($author==='user')$this->writable($c);
            elseif((bool)$c['blocked']||$c['credential_hash']===null)throw new AndroidServiceError(403,'sender_blocked','La conversación está bloqueada o anonimizada');
            if($author==='admin'){
                $existing=$this->db->prepare('SELECT 1 FROM android_comment_messages WHERE conversation_id=? LIMIT 1');$existing->execute([$id]);
                if($existing->fetchColumn()===false)throw new InvalidArgumentException('No se puede responder a una conversación sin mensajes.');
            }
            $q=$this->db->prepare('SELECT id,author,payload_hash FROM android_comment_messages WHERE conversation_id=? AND client_message_id=?');
            $q->execute([$id,$message['client_message_id']]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if(is_array($old)){
                if($old['author']!==$author||!is_string($old['payload_hash'])||!hash_equals($old['payload_hash'],$hash))throw new AndroidServiceError(409,'idempotency_conflict','La clave ya identifica otro mensaje');
                return ['message_id'=>(int)$old['id'],'duplicate'=>true];
            }
            if($author==='user'){
                $q=$this->db->prepare("SELECT COUNT(*) FROM android_comment_messages WHERE conversation_id=? AND author='user' AND created_at_utc>=?");
                foreach([[60,5],[3600,30],[86400,100]]as[$seconds,$maximum]){
                    $q->execute([$id,androidUtc(time()-$seconds)]);
                    if((int)$q->fetchColumn()>=$maximum)throw new AndroidServiceError(429,'message_rate_limited','Esperá antes de enviar otro mensaje',true,60);
                }
            }
            $now=androidUtc(time());$push=$author==='admin'&&(bool)$c['notifications_enabled']&&$c['fcm_token']!==null?'pending':null;
            $this->db->prepare('INSERT INTO android_comment_messages (conversation_id,client_message_id,author,body,payload_hash,created_at_utc,fcm_status) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id,$message['client_message_id'],$author,$message['text'],$hash,$now,$push]);
            $messageId=(int)$this->db->lastInsertId();
            if($message['technical_data']!==null)$this->db->prepare('INSERT INTO android_comment_technical (message_id,technical_json) VALUES (?,?)')->execute([$messageId,androidJson($message['technical_data'])]);
            $column=$author==='user'?'last_user_id':'last_admin_id';
            $this->db->prepare("UPDATE android_comment_conversations SET $column=?,last_message_id=?,updated_at_utc=?,status='open' WHERE id=?")->execute([$messageId,$messageId,$now,$id]);
            if($author==='admin')$this->db->prepare('UPDATE android_comment_conversations SET admin_read_through=? WHERE id=?')
                ->execute([max((int)$c['admin_read_through'],min($adminReadThrough,(int)$c['last_message_id'])),$id]);
            return ['message_id'=>$messageId,'duplicate'=>false];
        });
    }

    public function readThrough(string $id,int $through,string $reader='user'): void
    {
        if(!in_array($reader,['user','admin'],true))throw new InvalidArgumentException('Lector inválido.');
        $this->transaction($id,function(array $c)use($id,$through,$reader):void{
            $q=$this->db->prepare('SELECT id FROM android_comment_messages WHERE conversation_id=? AND id=?');$q->execute([$id,$through]);
            if($q->fetchColumn()===false)throw new AndroidServiceError(404,'not_found','Mensaje no disponible');
            $column=$reader==='user'?'user_read_through':'admin_read_through';
            $this->db->prepare("UPDATE android_comment_conversations SET $column=? WHERE id=?")->execute([max((int)$c[$column],$through),$id]);
        });
    }

    public function nickname(string $id,?string $name): void
    {
        $name=commentsNickname($name);
        $this->transaction($id,function(array $c)use($id,$name):void{$this->writable($c);$this->db->prepare('UPDATE android_comment_conversations SET nickname=? WHERE id=?')->execute([$name,$id]);});
    }

    public function fcm(string $id,bool $enabled,?string $token): void
    {
        if(($enabled&&($token===null||strlen($token)<20||strlen($token)>4096||preg_match('/[^\x21-\x7E]/',$token)))||(!$enabled&&$token!==null))throw new InvalidArgumentException('Token o preferencia FCM inválidos.');
        $this->transaction($id,function(array $c)use($id,$enabled,$token):void{
            if($enabled)$this->writable($c);
            if($enabled){$q=$this->db->prepare('SELECT id FROM android_comment_conversations WHERE fcm_token_hash=? AND id<>?');$q->execute([hash('sha256',$token),$id]);if($q->fetchColumn()!==false)throw new AndroidServiceError(409,'token_in_use','El token ya está asignado');}
            $this->db->prepare('UPDATE android_comment_conversations SET notifications_enabled=?,fcm_token=?,fcm_token_hash=? WHERE id=?')->execute([$enabled?1:0,$token,$enabled?hash('sha256',$token):null,$id]);
            // Retirar consentimiento cancela pendientes; la rotación usa el token actual.
            if(!$enabled)$this->cancelPush($id);
        });
    }

    private function cancelPush(string $id):void
    {
        $this->db->prepare("UPDATE android_comment_messages SET fcm_status='cancelled' WHERE conversation_id=? AND fcm_status IN ('pending','retry')")->execute([$id]);
    }

    public function moderate(string $id,string $action):void
    {
        $this->transaction($id,function(array $c)use($id,$action):void{
            if(in_array($action,['block','unblock'],true)){
                if($action==='unblock'&&$c['credential_hash']===null)throw new InvalidArgumentException('Una conversación anonimizada no puede recuperar su credencial.');
                $this->db->prepare('UPDATE android_comment_conversations SET blocked=? WHERE id=?')->execute([$action==='block'?1:0,$id]);
                if($action==='block'){$this->db->prepare('UPDATE android_comment_conversations SET notifications_enabled=0,fcm_token=NULL,fcm_token_hash=NULL WHERE id=?')->execute([$id]);$this->cancelPush($id);}
            }elseif(in_array($action,['resolve','reopen'],true))$this->db->prepare('UPDATE android_comment_conversations SET status=? WHERE id=?')->execute([$action==='resolve'?'resolved':'open',$id]);
            elseif($action==='anonymize'){
                $this->db->prepare("UPDATE android_comment_conversations SET credential_hash=NULL,nickname=NULL,blocked=1,notifications_enabled=0,fcm_token=NULL,fcm_token_hash=NULL,status='resolved',history_revision=history_revision+1 WHERE id=?")->execute([$id]);
                $q=$this->db->prepare('SELECT id FROM android_comment_messages WHERE conversation_id=?');$q->execute([$id]);
                foreach($q->fetchAll(PDO::FETCH_COLUMN)as$messageId)$this->redactInside($id,(int)$messageId);
                $this->cancelPush($id);
            }elseif($action==='delete')$this->db->prepare('DELETE FROM android_comment_conversations WHERE id=?')->execute([$id]);
            else throw new InvalidArgumentException('Acción inválida.');
        });
    }

    private function redactInside(string $id,int $messageId):void
    {
        $q=$this->db->prepare('SELECT m.id,t.technical_json FROM android_comment_messages m LEFT JOIN android_comment_technical t ON t.message_id=m.id WHERE m.conversation_id=? AND m.id=?');$q->execute([$id,$messageId]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!is_array($row))throw new AndroidServiceError(404,'not_found','Mensaje no disponible');
        $this->db->prepare("UPDATE android_comment_messages SET body='[Contenido retirado por privacidad]',payload_hash=NULL,redacted=1,fcm_status='cancelled' WHERE id=?")->execute([$messageId]);
        if($row['technical_json']!==null){$data=json_decode($row['technical_json'],true,16,JSON_THROW_ON_ERROR);$safe=array_intersect_key($data,array_flip(['android_version','app_version_name','app_version_code','screen']));
            if($safe===[])$this->db->prepare('DELETE FROM android_comment_technical WHERE message_id=?')->execute([$messageId]);
            else $this->db->prepare('UPDATE android_comment_technical SET technical_json=? WHERE message_id=?')->execute([androidJson($safe),$messageId]);}
    }

    public function redact(string $id,int $messageId):void
    {
        $this->transaction($id,function(array $c)use($id,$messageId):void{
            $this->redactInside($id,$messageId);
            $this->db->prepare('UPDATE android_comment_conversations SET history_revision=history_revision+1 WHERE id=?')->execute([$id]);
        });
    }

    public function search(string $term='',string $filter='all',int $offset=0):array
    {
        $term=androidText($term,120,false);$where=[];$params=[];
        if($term!==''){$like='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$where[]="(c.nickname LIKE ? ESCAPE '!' OR c.id LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM android_comment_messages s WHERE s.conversation_id=c.id AND s.body LIKE ? ESCAPE '!'))";$params=[$like,$like,$like];}
        $condition=match($filter){'pending'=>"c.status='open' AND c.last_user_id>c.last_admin_id",'unread'=>"c.last_user_id>c.admin_read_through",'unread_replies'=>"c.last_admin_id>c.user_read_through",'blocked'=>'c.blocked=1','resolved'=>"c.status='resolved'",'all','empty'=>'1=1',default=>throw new InvalidArgumentException('Filtro inválido.')};
        $where[]=($filter==='empty'?'NOT EXISTS':'EXISTS').' (SELECT 1 FROM android_comment_messages m WHERE m.conversation_id=c.id)';
        $where[]=$condition;
        $q=$this->db->prepare('SELECT c.id,c.nickname,c.blocked,c.status,c.updated_at_utc,c.last_user_id,c.last_admin_id,c.admin_read_through,c.user_read_through FROM android_comment_conversations c WHERE '.implode(' AND ',$where).' ORDER BY c.updated_at_utc DESC,c.id DESC LIMIT 51 OFFSET '.max(0,min(100000,$offset)));
        $q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function dispatchPush(callable $sender,int $maximum=2):array
    {
        try { $this->requireEnabled(); }
        catch (AndroidServiceError $e) {
            if ($e->errorCode !== 'comments_disabled') throw $e;
            return ['sent'=>0,'failed'=>0,'skipped'=>0,'disabled'=>true];
        }
        $now=time();$q=$this->db->prepare("SELECT id,conversation_id FROM android_comment_messages WHERE fcm_status IN ('pending','retry') AND fcm_next_attempt<=? ORDER BY id LIMIT ".max(1,min(5,$maximum)));$q->execute([$now]);$items=$q->fetchAll(PDO::FETCH_ASSOC);$result=['sent'=>0,'failed'=>0,'skipped'=>0];
        foreach($items as$item){$outcome=$this->transaction($item['conversation_id'],function(array$c)use($item,$sender):string{
            // Serializa el envío con la publicación del interruptor. No consume la cola al pausar.
            try { $this->requireEnabled(true); }
            catch (AndroidServiceError $e) { if ($e->errorCode !== 'comments_disabled') throw $e; return 'skipped'; }
            $q=$this->db->prepare('SELECT * FROM android_comment_messages WHERE id=?');$q->execute([$item['id']]);$m=$q->fetch(PDO::FETCH_ASSOC);
            if(!is_array($m)||!in_array($m['fcm_status'],['pending','retry'],true))return 'skipped';
            if(!(bool)$c['notifications_enabled']||$c['fcm_token']===null||(bool)$c['blocked']||(int)$m['id']<=(int)$c['user_read_through']||androidUtcTimestamp($m['created_at_utc'])<time()-86400){$this->db->prepare("UPDATE android_comment_messages SET fcm_status='cancelled' WHERE id=?")->execute([$m['id']]);return 'skipped';}
            try{$response=$sender($c['fcm_token']);}catch(Throwable){$response='retry';}
            if(!in_array($response,['sent','unregistered','retry','failed'],true))$response='failed';
            if($response==='unregistered'){$this->db->prepare('UPDATE android_comment_conversations SET fcm_token=NULL,fcm_token_hash=NULL WHERE id=?')->execute([$c['id']]);$this->cancelPush($c['id']);$response='failed';}
            $attempts=(int)$m['fcm_attempts']+1;$status=$response==='retry'&&$attempts<5?'retry':($response==='sent'?'sent':'failed');
            $this->db->prepare('UPDATE android_comment_messages SET fcm_status=?,fcm_attempts=?,fcm_next_attempt=? WHERE id=?')->execute([$status,$attempts,time()+min(3600,60*(2**$attempts)),$m['id']]);
            return $status==='sent'?'sent':'failed';
        });$result[$outcome]++;}
        return $result;
    }
}
