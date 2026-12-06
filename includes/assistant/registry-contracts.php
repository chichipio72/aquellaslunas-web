<?php
declare(strict_types=1);
require_once __DIR__.'/contracts.php';

const ASSISTANT_REGISTRY_EXTENSIONS=['daily_quota.v1','final_response.v1'];
const ASSISTANT_OUTCOME_ERRORS=['local_calculation_failed','local_deadline_exceeded','data_missing','presentation_failed','cancelled'];
const ASSISTANT_OUTCOME_LIMITATIONS=['partial_data','outside_coverage','data_missing','weather_unavailable','article_unavailable','feature_unavailable','unverified_android','cancelled'];

function assistantInstallationHash(mixed $id): ?string
{
    if ($id===null||$id==='') return null;
    if (!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id)) throw new InvalidArgumentException('invalid_installation');
    return hash('sha256','aquellas-lunas-assistant-installation-v1:'.$id);
}
function assistantRegistryExtensions(array $client): array
{
    $extensions=array_key_exists('extensions',$client)?$client['extensions']:[];
    if (!is_array($extensions)||!array_is_list($extensions)||count($extensions)>2) throw new InvalidArgumentException('invalid_extensions');
    foreach($extensions as $e) if(!is_string($e)||!in_array($e,ASSISTANT_REGISTRY_EXTENSIONS,true))throw new InvalidArgumentException('invalid_extensions');
    if(count(array_unique($extensions))!==count($extensions))throw new InvalidArgumentException('invalid_extensions');
    return $extensions;
}
function assistantRegistryId(mixed $value): string
{
    if(!is_string($value)||!preg_match('/\A[a-f0-9]{32}\z/',$value))throw new InvalidArgumentException('invalid_registration');
    return $value;
}
function assistantRegistryText(mixed $text,int $max=12000,bool $nullable=false): ?string
{
    if($text===null&&$nullable)return null;
    $text=assistantText($text,$max,true);
    $text=preg_replace('/\bsk-[A-Za-z0-9_-]{16,}\b/u','[credencial omitida]',$text);
    return preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/=\-]{16,}/iu','Bearer [omitido]',$text);
}
function assistantRegistryUtc(?string $value): ?string
{
    if($value===null)return null;
    if(!preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?Z\z/',$value))throw new InvalidArgumentException('invalid_registration');
    $at=new DateTimeImmutable($value);$errors=DateTimeImmutable::getLastErrors();
    if($errors!==false&&($errors['warning_count']||$errors['error_count']))throw new InvalidArgumentException('invalid_registration');
    return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
}
function assistantRegistryMilliseconds(mixed $value): ?int
{
    if($value!==null&&(!is_int($value)||$value<0||$value>180000))throw new InvalidArgumentException('invalid_registration');
    return $value;
}
function assistantRegistryCodes(mixed $values,array $allowed,int $max=8): array
{
    if(!is_array($values)||!array_is_list($values)||count($values)>$max)throw new InvalidArgumentException('invalid_registration');
    foreach($values as $v)if(!is_string($v)||!in_array($v,$allowed,true))throw new InvalidArgumentException('invalid_registration');
    if(count(array_unique($values))!==count($values))throw new InvalidArgumentException('invalid_registration');
    return $values;
}
function assistantOutcomeInput(array $input): array
{
    assistantKeys($input,['schema_version','request_id','report_id','revision','status','final_text','presented_at','references','executions','duration_ms','error_code','limitations']);
    if($input['schema_version']!==1||!is_int($input['revision'])||$input['revision']<1||$input['revision']>32
        ||!in_array($input['status'],['complete','partial','failed'],true))throw new InvalidArgumentException('invalid_registration');
    foreach(['request_id','report_id'] as $key)$input[$key]=assistantRegistryId($input[$key]);
    $input['final_text']=assistantRegistryText($input['final_text'],12000,true);
    if($input['status']!=='failed'&&($input['final_text']===null||trim($input['final_text'])===''))throw new InvalidArgumentException('invalid_registration');
    if($input['error_code']!==null&&!in_array($input['error_code'],ASSISTANT_OUTCOME_ERRORS,true))throw new InvalidArgumentException('invalid_registration');
    if(($input['status']==='failed'&&$input['error_code']===null)||($input['status']==='complete'&&$input['error_code']!==null))throw new InvalidArgumentException('invalid_registration');
    $input['presented_at']=assistantRegistryUtc($input['presented_at']);
    $input['duration_ms']=assistantRegistryMilliseconds($input['duration_ms']);
    $input['limitations']=assistantRegistryCodes($input['limitations'],ASSISTANT_OUTCOME_LIMITATIONS);
    $r=$input['references'];if(!is_array($r))throw new InvalidArgumentException('invalid_registration');
    assistantKeys($r,['article_ids','feature_ids','actions']);
    foreach(['article_ids'=>2,'feature_ids'=>3,'actions'=>10] as $key=>$max) {
        if(!is_array($r[$key])||!array_is_list($r[$key])||count($r[$key])>$max)throw new InvalidArgumentException('invalid_registration');
    }
    foreach($r['article_ids'] as $id)if(!is_int($id)||$id<1)throw new InvalidArgumentException('invalid_registration');
    foreach($r['feature_ids'] as $id)if(!is_string($id)||!preg_match('/\A[a-z0-9_.-]{1,96}\z/',$id))throw new InvalidArgumentException('invalid_registration');
    foreach($r['actions'] as &$action) {
        if(!is_array($action))throw new InvalidArgumentException('invalid_registration');
        assistantKeys($action,['action_id','action_version','parameters']);
        if(!is_string($action['action_id'])||!preg_match('/\A[a-z0-9_.-]{1,96}\z/',$action['action_id'])||$action['action_version']!==1
            ||!is_array($action['parameters'])||($action['parameters']!==[]&&array_is_list($action['parameters']))||strlen(assistantJson($action['parameters']))>2048)throw new InvalidArgumentException('invalid_registration');
    }unset($action);
    foreach(['article_ids','feature_ids'] as $key)if(count(array_unique($r[$key],SORT_REGULAR))!==count($r[$key]))throw new InvalidArgumentException('invalid_registration');
    $input['references']=$r;
    if(!is_array($input['executions'])||!array_is_list($input['executions'])||count($input['executions'])>4)throw new InvalidArgumentException('invalid_registration');
    $seen=[];
    foreach($input['executions'] as &$execution) {
        if(!is_array($execution))throw new InvalidArgumentException('invalid_registration');
        assistantKeys($execution,['task_id','operation_id','operation_version','provider','status','duration_ms','error_code','limitations']);
        if(!is_string($execution['task_id'])||!preg_match('/\Atask[12]\z/',$execution['task_id'])||!is_string($execution['operation_id'])
            ||!in_array($execution['operation_id'],array_keys(assistantOperationCatalog(true)),true)||!is_int($execution['operation_version'])||$execution['operation_version']<1||$execution['operation_version']>3
            ||!in_array($execution['provider'],['android','hosting'],true)||!in_array($execution['status'],['complete','partial','failed','unavailable','empty'],true))throw new InvalidArgumentException('invalid_registration');
        $key=$execution['task_id'].':'.$execution['provider'];if(isset($seen[$key]))throw new InvalidArgumentException('invalid_registration');$seen[$key]=true;
        $execution['duration_ms']=assistantRegistryMilliseconds($execution['duration_ms']);
        $execution['limitations']=assistantRegistryCodes($execution['limitations'],ASSISTANT_OUTCOME_LIMITATIONS);
        if($execution['error_code']!==null&&!in_array($execution['error_code'],ASSISTANT_OUTCOME_ERRORS,true))throw new InvalidArgumentException('invalid_registration');
    }unset($execution);
    return $input;
}
function assistantQuotaSettings(array $settings): array
{
    assistantKeys($settings,['daily_limit','draft_daily_limit','renewal_zone']);
    if(($settings['daily_limit']!==null&&(!is_int($settings['daily_limit'])||$settings['daily_limit']<1||$settings['daily_limit']>10000))
        ||!is_int($settings['draft_daily_limit'])||$settings['draft_daily_limit']<1||$settings['draft_daily_limit']>10000
        ||!in_array($settings['renewal_zone'],[null,'UTC','America/Argentina/Buenos_Aires'],true)
        ||($settings['daily_limit']!==null&&$settings['renewal_zone']===null))throw new InvalidArgumentException('quota_renewal_pending');
    return $settings;
}
function assistantQuotaWindow(int $now,?string $zone): ?array
{
    if($zone===null)return null;
    $local=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone($zone));$start=$local->setTime(0,0);$end=$start->modify('+1 day');
    return ['start'=>$start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
        'end'=>$end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u')];
}
function assistantRegistryUsd(int $nano): string {return intdiv($nano,1000000000).'.'.str_pad((string)($nano%1000000000),9,'0',STR_PAD_LEFT);}
function assistantRegistryParseUsd(string $text): int
{
    if(!preg_match('/\A([0-9]{1,8})(?:[.,]([0-9]{1,9}))?\z/',$text,$m))throw new InvalidArgumentException('Costo no válido.');
    return (int)$m[1]*1000000000+(int)str_pad($m[2]??'',9,'0');
}
