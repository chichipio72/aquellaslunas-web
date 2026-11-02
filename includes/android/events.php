<?php
declare(strict_types=1);
require_once __DIR__.'/runtime.php';

function androidEventsCatalog(): array {
    static $catalog=null;
    if ($catalog===null) $catalog=json_decode(file_get_contents(dirname(__DIR__,2).'/content-data/android-events-catalog.json'),true,512,JSON_THROW_ON_ERROR);
    return $catalog;
}
function androidEventsRequest(array $input,array $catalog): array {
    if(array_diff(array_keys($input),['family','start','end','subtype','object','page_size','cursor','revision']))throw new InvalidArgumentException('Unknown parameter');
    $family=$input['family']??null;
    if(!is_string($family)||!isset($catalog['families'][$family]))throw new InvalidArgumentException('Unknown family');
    $a=androidUtcTimestamp($input['start']??null);$b=androidUtcTimestamp($input['end']??null);
    if($a >= $b || $a < -5364662400 || $b > 7258118400)throw new InvalidArgumentException('Invalid interval');
    $subtype=$input['subtype']??null;$object=$input['object']??null;
    if($subtype!==null&&(!is_string($subtype)||!in_array($subtype,$catalog['families'][$family]['types'],true)))throw new InvalidArgumentException('Unknown subtype');
    if($object!==null&&($family!=='lunar_conjunction'||!is_string($object)||!in_array($object,$catalog['families'][$family]['objects'],true)))throw new InvalidArgumentException('Unknown object');
    $size=isset($input['page_size'])?androidPositiveInt($input['page_size']):200;
    if($size>200)throw new InvalidArgumentException('Page too large');
    $query=['family'=>$family,'start'=>androidUtc($a),'end'=>androidUtc($b),'subtype'=>$subtype,'object'=>$object,'page_size'=>$size];
    $fingerprint=hash('sha256',androidJson($query));$offset=0;
    if(isset($input['revision'])&&$input['revision']!==$catalog['revision'])throw new AndroidServiceError(409,'revision_changed','El catálogo cambió; reiniciá la consulta',true);
    if(isset($input['cursor'])) {
        if(!is_string($input['cursor'])||strlen($input['cursor'])>768||!preg_match('/^[A-Za-z0-9_-]+$/D',$input['cursor']))throw new InvalidArgumentException('Invalid cursor');
        $raw=base64_decode(strtr($input['cursor'],'-_','+/'),true);
        try{$cursor=json_decode($raw===false?'':$raw,true,8,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new InvalidArgumentException('Invalid cursor');}
        if(!is_array($cursor)||($cursor['revision']??null)!==$catalog['revision']||($cursor['query']??null)!==$fingerprint||!is_int($cursor['offset']??null)||$cursor['offset']<1||$cursor['offset']>$catalog['total'])throw new InvalidArgumentException('Cursor mismatch');
        $offset=$cursor['offset'];
    }
    return $query+['offset'=>$offset,'query_hash'=>$fingerprint];
}
function androidEventsPage(array $q,array $catalog,int $total,array $rows): array {
    $a=max($q['start'],$catalog['start']);$b=min($q['end'],$catalog['end']);
    $overlap=$a<$b;$complete=$q['start']>=$catalog['start']&&$q['end']<=$catalog['end'];
    $status=$complete?'complete':($overlap?'partial':'outside_coverage');
    if($q['offset']>$total)throw new InvalidArgumentException('Cursor beyond query');
    $events=[];$bytes=0;
    foreach($rows as $r){
        $entry=$catalog['records'][(string)$r['id']]??null;
        $fields=[(string)$r['id'],$r['event_group'],$r['event_type'],$r['event_key']??'',$r['event_time'],$r['title'],$r['description']??'',$r['data'],(string)$r['importance']];
        if($entry===null||!hash_equals($entry[2],hash('sha256',implode(chr(0),$fields))))throw new AndroidServiceError(503,'catalog_changed','Catalog updating',true,60);
        $data=json_decode($r['data'],true,512,JSON_THROW_ON_ERROR);
        $event=['id'=>$entry[0],'source_id'=>(string)$r['id'],'event_key'=>$r['event_key'],'family'=>$r['event_group'],'subtype'=>$r['event_type'],'object'=>$r['event_group']==='lunar_conjunction'?($data['body']??'moon'):'moon','instant'=>(new DateTimeImmutable($r['event_time'],new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),'title'=>$r['title'],'description'=>$r['description'],'importance'=>(int)$r['importance'],'model_id'=>$entry[1],'data'=>$data];
        $length=strlen(androidJson($event));if($length>400000)throw new AndroidServiceError(503,'record_too_large','Evento no disponible',true,60);
        if($bytes+$length>410000)break;$bytes+=$length;$events[]=$event;
    }
    if($q['offset']<$total && $events===[])throw new AndroidServiceError(503,'incomplete_page','Consulta incompleta',true,60);
    $nextOffset=$q['offset']+count($events);$next=$nextOffset<$total?rtrim(strtr(base64_encode(androidJson(['revision'=>$catalog['revision'],'query'=>$q['query_hash'],'offset'=>$nextOffset])),'+/','-_'),'='):null;
    $missing=[];if($q['start']<$catalog['start'])$missing[]=['start'=>$q['start'],'end'=>min($q['end'],$catalog['start'])];
    if($q['end']>$catalog['end'])$missing[]=['start'=>max($q['start'],$catalog['end']),'end'=>$q['end']];
    $modelIds=array_unique(array_column($events,'model_id'));$models=[];foreach($modelIds as $id)$models[$id]=$catalog['models'][$id];
    return ['schema_version'=>1,'revision'=>$catalog['revision'],'catalog_root'=>$catalog['root'],'catalog_version'=>$catalog['catalog_version'],'source'=>'mariadb:hosting:aquellaslunascom_web:astronomical_events','status'=>$status,'query'=>array_intersect_key($q,array_flip(['family','start','end','subtype','object','page_size'])),'query_hash'=>$q['query_hash'],'coverage'=>['start'=>$catalog['start'],'end'=>$catalog['end'],'basis'=>'published-web-catalog','missing'=>$missing],'catalog_models'=>$catalog['families'][$q['family']]['models'],'models'=>(object)$models,'page'=>['offset'=>$q['offset'],'count'=>count($events),'total'=>$total,'next_cursor'=>$next,'last'=>$next===null],'events'=>$events];
}
function androidEventsFromDatabase(PDO $db,array $q,array $catalog): array {
    $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
    try {
        $inventory=$db->query('SELECT COUNT(*) AS n,MAX(id) AS last_id FROM astronomical_events')->fetch();
        if((int)$inventory['n']!==$catalog['total']||(int)$inventory['last_id']!==$catalog['max_id'])throw new AndroidServiceError(503,'catalog_changed','Catálogo en actualización',true,60);
        $start=max($q['start'],$catalog['start']);$end=min($q['end'],$catalog['end']);
        if($start>=$end)return androidEventsPage($q,$catalog,0,[]);
        $where='event_group=:family AND event_time>=:start AND event_time<:end';
        $params=['family'=>$q['family'],'start'=>str_replace(['T','Z'],[' ',''],$start),'end'=>str_replace(['T','Z'],[' ',''],$end)];
        if($q['subtype']!==null){$where.=' AND event_type=:subtype';$params['subtype']=$q['subtype'];}
        if($q['object']!==null){$where.=" AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.body'))=:object";$params['object']=$q['object'];}
        $count=$db->prepare('SELECT COUNT(*) FROM astronomical_events WHERE '.$where);$count->execute($params);$total=(int)$count->fetchColumn();
        $statement=$db->prepare('SELECT * FROM astronomical_events WHERE '.$where.' ORDER BY event_time,id LIMIT '.(int)$q['page_size'].' OFFSET '.(int)$q['offset']);$statement->execute($params);
        return androidEventsPage($q,$catalog,$total,$statement->fetchAll());
    }finally{$db->rollBack();}
}
function androidRunEventsEndpoint(): void {
    header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: no-store');
    try{
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');throw new AndroidServiceError(405,'method_not_allowed','Método no permitido');}
        if(strlen($_SERVER['QUERY_STRING']??'')>2048||strlen($_SERVER['HTTP_IF_NONE_MATCH']??'')>1024)throw new InvalidArgumentException('Request too large');
        (new AndroidRuntime())->clientLimit('events',(string)($_SERVER['REMOTE_ADDR']??'unknown'),time());
        $catalog=androidEventsCatalog();$q=androidEventsRequest($_GET,$catalog);
        require_once dirname(__DIR__).'/web-database.php';$document=androidEventsFromDatabase(getWebDatabaseConnection(),$q,$catalog);
        $body=androidJson($document);if(strlen($body)>524288)throw new AndroidServiceError(503,'page_too_large','Consulta no disponible',true,60);
        $etag='"'.hash('sha256',$body).'"';header('ETag: '.$etag);header('Cache-Control: public, max-age=300, must-revalidate');
        if(($_SERVER['HTTP_IF_NONE_MATCH']??'')===$etag){http_response_code(304);return;}echo $body;
    }catch(Throwable $e){
        if($e instanceof InvalidArgumentException)$e=new AndroidServiceError(400,'invalid_parameters','Los parámetros no son válidos');
        if(!$e instanceof AndroidServiceError){error_log('Historical events failed ['.get_debug_type($e).']');$e=new AndroidServiceError(503,'service_unavailable','No se pudo completar la consulta',true,60);}
        http_response_code($e->status);header('Cache-Control: no-store');if($e->retryAfter!==null)header('Retry-After: '.$e->retryAfter);
        echo androidJson(['schema_version'=>1,'status'=>'error','error'=>['code'=>$e->errorCode,'message'=>$e->getMessage(),'retryable'=>$e->retryable]]);
    }
}
