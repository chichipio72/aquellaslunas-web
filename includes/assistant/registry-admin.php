<?php
declare(strict_types=1);
require_once __DIR__.'/registry-contracts.php';

/** Prepared, literal-text filters shared by listing and aggregates; dates are explicitly UTC. */
function assistantRegistryFilters(array $input): array
{
    $where=[];$values=[];$clean=[];
    foreach(['from','to','q','category','status','min_cost','max_cost','channel','page'] as $key) {
        $v=$input[$key]??'';if(!is_string($v))throw new InvalidArgumentException('Filtro no válido.');$clean[$key]=trim($v);
    }
    foreach(['from'=>'>=','to'=>'<'] as $key=>$comparison)if($clean[$key]!=='') {
        $date=$clean[$key];if(!preg_match('/\A\d{4}-\d\d-\d\d\z/',$date))throw new InvalidArgumentException('Fecha no válida.');
        $at=new DateTimeImmutable($date.'T00:00:00Z');if($at->format('Y-m-d')!==$date)throw new InvalidArgumentException('Fecha no válida.');
        if($key==='to')$at=$at->modify('+1 day');$where[]='created_at_utc '.$comparison.' ?';$values[]=$at->format('Y-m-d H:i:s');
    }
    if($clean['from']!==''&&$clean['to']!==''&&$clean['from']>$clean['to'])throw new InvalidArgumentException('El período no es válido.');
    if($clean['q']!=='') {
        $clean['q']=assistantText($clean['q'],200);$literal='%'.str_replace(['!','%','_'],['!!','!%','!_'],$clean['q']).'%';
        $where[]="(question LIKE ? ESCAPE '!' OR server_text LIKE ? ESCAPE '!' OR final_text LIKE ? ESCAPE '!')";array_push($values,$literal,$literal,$literal);
    }
    foreach(['category'=>'category','status'=>'materialization_status','channel'=>'channel'] as $key=>$column)if($clean[$key]!=='') {
        if(!preg_match('/\A[a-z_]{1,40}\z/',$clean[$key]))throw new InvalidArgumentException('Filtro no válido.');
        $where[]=$column.'=?';$values[]=$clean[$key];
    }
    $costs=[];
    foreach(['min_cost'=>'>=','max_cost'=>'<='] as $key=>$operator)if($clean[$key]!=='') {
        $costs[$key]=assistantRegistryParseUsd($clean[$key]);$where[]='cost_nano_usd '.$operator.' ?';$values[]=$costs[$key];
    }
    if(isset($costs['min_cost'],$costs['max_cost'])&&$costs['min_cost']>$costs['max_cost'])throw new InvalidArgumentException('El rango de costo no es válido.');
    if($clean['page']!==''&&!preg_match('/\A[1-9][0-9]{0,5}\z/',$clean['page']))throw new InvalidArgumentException('Página no válida.');
    return ['sql'=>$where?implode(' AND ',$where):'1=1','values'=>$values,'fields'=>$clean,'page'=>$clean['page']===''?1:(int)$clean['page']];
}
function assistantRegistryAdminData(PDO $db,array $filters): array
{
    $sql=$filters['sql'];$values=$filters['values'];
    $read=static function(string $query)use($db,$values):array{$q=$db->prepare($query);$q->execute($values);return $q->fetchAll(PDO::FETCH_ASSOC);};
    $totals=$read("SELECT COUNT(*) AS total,COUNT(cost_nano_usd) AS known_costs,COALESCE(SUM(cost_nano_usd),0) AS total_nano,AVG(cost_nano_usd) AS average_nano,SUM(materialization_status='pending') AS pending,SUM(materialization_status='partial') AS partial,SUM(materialization_status='failed') AS failed,SUM(redacted_at_utc IS NOT NULL) AS redacted FROM assistant_queries WHERE $sql")[0];
    $offset=($filters['page']-1)*25;
    $rows=$read("SELECT request_id,created_at_utc,question,category,materialization_status,result_status,cost_nano_usd,final_source,channel,redacted_at_utc FROM assistant_queries WHERE $sql ORDER BY created_at_utc DESC,request_id DESC LIMIT 25 OFFSET $offset");
    $categories=$read("SELECT category,COUNT(*) AS total FROM assistant_queries WHERE $sql GROUP BY category ORDER BY total DESC,category LIMIT 30");
    $frequent=$read("SELECT MIN(question) AS question,COUNT(*) AS total,MAX(created_at_utc) AS last_at FROM assistant_queries WHERE ($sql) AND question_key IS NOT NULL AND redacted_at_utc IS NULL GROUP BY question_key HAVING COUNT(*)>1 ORDER BY total DESC,last_at DESC LIMIT 10");
    $unresolved=$read("SELECT request_id,question,materialization_status,result_status FROM assistant_queries WHERE ($sql) AND redacted_at_utc IS NULL AND materialization_status IN ('pending','partial','failed') ORDER BY created_at_utc DESC LIMIT 15");
    // These are review signals, not proof of missing editorial content or missing app functionality.
    $opportunities=$read("SELECT request_id,question,category,CASE WHEN category='editorial' AND COALESCE(JSON_LENGTH(JSON_EXTRACT(manifest_json,'$.articles')),0)=0 THEN 'editorial_without_reference' WHEN category='app_usage' AND COALESCE(JSON_LENGTH(JSON_EXTRACT(manifest_json,'$.feature_refs')),0)=0 AND COALESCE(JSON_LENGTH(JSON_EXTRACT(manifest_json,'$.actions')),0)=0 THEN 'app_help_without_reference' WHEN materialization_status IN ('partial','failed') THEN 'unresolved' ELSE 'limitation' END AS review_signal FROM assistant_queries WHERE ($sql) AND redacted_at_utc IS NULL AND category<>'out_of_scope' AND ((category='editorial' AND COALESCE(JSON_LENGTH(JSON_EXTRACT(manifest_json,'$.articles')),0)=0) OR (category='app_usage' AND COALESCE(JSON_LENGTH(JSON_EXTRACT(manifest_json,'$.feature_refs')),0)=0 AND COALESCE(JSON_LENGTH(JSON_EXTRACT(manifest_json,'$.actions')),0)=0) OR materialization_status IN ('partial','failed') OR COALESCE(JSON_LENGTH(JSON_EXTRACT(metadata_json,'$.limitations')),0)>0) ORDER BY created_at_utc DESC LIMIT 15");
    return compact('totals','rows','categories','frequent','unresolved','opportunities');
}
function assistantRegistryAdminSettings(array $post,array $state): array
{
    $draft=$post['draft_daily_limit']??null;$mode=$post['quota_mode']??null;
    if(!is_string($draft)||!preg_match('/\A[1-9][0-9]{0,4}\z/',$draft)||(int)$draft>10000||!in_array($mode,['unlimited','finite'],true))throw new InvalidArgumentException('Configuración de cuota no válida.');
    if($mode==='finite'&&!$state['renewal_approved'])throw new InvalidArgumentException('quota_renewal_pending');
    return ['daily_limit'=>$mode==='unlimited'?null:(int)$draft,'draft_daily_limit'=>(int)$draft,
        'renewal_zone'=>$mode==='unlimited'?$state['renewal_zone']:($state['renewal_zone']??$state['approved_renewal_zone'])];
}
