<?php
declare(strict_types=1);
require_once __DIR__.'/contracts.php';
require_once __DIR__.'/capabilities.php';
require_once __DIR__.'/moon-observation.php';

/** Pure-calculation replacement only. This module never constructs an OpenAI client or reserves tokens. */
function assistantHostingReplacement(array $arguments,int $version,array $context,?Closure $owner=null): array
{
    $deadline=hrtime(true)+9_000_000_000;$fetch=assistantObservationOwner($owner,$deadline);
    if ($arguments['operation_id']==='moon.observation') $result=assistantMoonObservation($arguments,$context,$fetch);
    elseif (in_array($arguments['time_basis'],ASSISTANT_OCCURRENCE_BASES,true)) {
        $result=assistantOccurrence($arguments,$context,$fetch,$deadline);
        $result['text'].=' '.assistantFeatureGuidance(['sky.day.open'],true);
    } else {
        $evaluated=assistantEvaluateHosting(['tasks'=>[$arguments],'feature_ids'=>[]],$context,$fetch,true);
        $result=$evaluated['results'][0];$result['text']=$evaluated['text'];
    }
    return $result+['operation_id'=>$arguments['operation_id'],'operation_version'=>$version,
        'provider'=>'hosting','source'=>'ac_engine','equivalence_validated'=>false];
}

function assistantContinuationInput(array $input): array
{
    assistantKeys($input,['schema_version','request_id','continuation_id','plan_id','plan_revision','context_id','continuation_token','failed_tasks']);
    if ($input['schema_version']!==1||$input['plan_revision']!==1) throw new InvalidArgumentException('invalid_continuation');
    foreach (['request_id','continuation_id','plan_id','context_id'] as $field) {
        if (!is_string($input[$field])||!preg_match('/\A[a-f0-9]{32}\z/',$input[$field])) throw new InvalidArgumentException('invalid_continuation');
    }
    if (!is_string($input['continuation_token'])||!preg_match('/\A[a-f0-9]{64}\z/',$input['continuation_token'])
        ||!is_array($input['failed_tasks'])||!array_is_list($input['failed_tasks'])||!$input['failed_tasks']||count($input['failed_tasks'])>2) throw new InvalidArgumentException('invalid_continuation');
    $seen=[];
    foreach ($input['failed_tasks'] as $item) {
        if (!is_array($item)) throw new InvalidArgumentException('invalid_continuation');
        assistantKeys($item,['task_id','reason']);
        if (!is_string($item['task_id'])||!preg_match('/\Atask[12]\z/',$item['task_id'])||isset($seen[$item['task_id']])
            ||!in_array($item['reason'],['calculation_failed','deadline_exceeded','data_missing','data_became_stale','unsupported_runtime'],true)) throw new InvalidArgumentException('invalid_continuation');
        $seen[$item['task_id']]=true;
    }
    return $input;
}

/** Private, short-lived execution state; no question, history, OpenAI key or persistent conversation. */
final class AssistantContinuationStore
{
    public function __construct(private readonly string $directory,private readonly ?Closure $clock=null) {}
    private function now(): int {return $this->clock!==null?($this->clock)():time();}
    public function prepare(): void
    {
        if (is_link($this->directory)||(!is_dir($this->directory)&&!mkdir($this->directory,0700,true)&&!is_dir($this->directory))
            ||!is_writable($this->directory)||!is_readable($this->directory)) throw new RuntimeException('continuation_store_unavailable');
    }
    private static function tombstone(array $state): array
    {
        return array_intersect_key($state,array_flip(['version','request_id','query_hash','binding','expires_at']))+['expired'=>true];
    }
    /** Opportunistic bounded deletion of precise context; no daemon or new scheduler. */
    public function purgeExpired(): int
    {
        $count=0;
        foreach (array_slice(glob($this->directory.'/*.json')?:[],0,64) as $path) {
            $id=basename($path,'.json');
            if (!preg_match('/\A[a-f0-9]{32}\z/',$id)||is_link($path)) continue;
            $count+=$this->transaction($id,function(&$state):int {
                if ($state!==null&&!isset($state['expired'])&&is_int($state['expires_at']??null)&&$state['expires_at']<=$this->now()) {
                    $state=self::tombstone($state);return 1;
                }
                return 0;
            });
        }
        return $count;
    }
    public function inflight(): int
    {
        $count=0;
        foreach (glob($this->directory.'/*.json')?:[] as $path) {
            $id=basename($path,'.json');
            if (!preg_match('/\A[a-f0-9]{32}\z/',$id)||is_link($path)) continue;
            $count+=$this->transaction($id,function($state):int {
                if ($state===null||$this->now()>=$state['expires_at']) return 0;
                return count(array_filter($state['tasks'],static fn($task)=>$task['state']==='dispatching'));
            });
        }
        return $count;
    }
    private function identity(string $id): void {
        if (!preg_match('/\A[a-f0-9]{32}\z/',$id)) throw new InvalidArgumentException('invalid_continuation');
    }
    private function transaction(string $id,Closure $change): mixed
    {
        $this->identity($id);
        $this->prepare();
        $path=$this->directory.'/'.$id.'.json';$expiredPath=$this->directory.'/'.$id.'.expired';$lockPath=$this->directory.'/'.$id.'.lock';
        if (is_link($path)||is_link($expiredPath)||is_link($lockPath)) throw new RuntimeException('continuation_store_unavailable');
        $lock=fopen($lockPath,'c');
        if ($lock===false) throw new RuntimeException('continuation_store_unavailable');
        try {
            if (!flock($lock,LOCK_EX)||!chmod($lockPath,0600)) throw new RuntimeException('continuation_store_unavailable');
            if (!is_file($path)&&is_file($expiredPath)) $path=$expiredPath;
            if (is_file($path)&&filesize($path)>262144) throw new RuntimeException('continuation_store_invalid');
            $state=is_file($path)?json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR):null;
            if ($state!==null&&(!is_array($state)||($state['version']??null)!==1||($state['request_id']??null)!==$id)) throw new RuntimeException('continuation_store_invalid');
            $before=$state;$result=$change($state);
            if ($state!==$before) {
                $temp=tempnam($this->directory,'.plan-');
                if ($temp===false) throw new RuntimeException('continuation_store_unavailable');
                try {
                    $encoded=assistantJson($state);
                    $target=isset($state['expired'])?$expiredPath:$path;
                    if (!chmod($temp,0600)||file_put_contents($temp,$encoded)!==strlen($encoded)||!rename($temp,$target)) throw new RuntimeException('continuation_store_unavailable');
                    if ($target!==$path&&is_file($path)&&!unlink($path)) throw new RuntimeException('continuation_store_unavailable');
                } finally {if(is_file($temp))unlink($temp);}
            }
            return $result;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    private function valid(?array $state,string $binding): array
    {
        if ($state===null||!hash_equals($state['binding'],$binding)) throw new RuntimeException('continuation_not_found');
        if (isset($state['expired'])||$this->now()>=$state['expires_at']) throw new RuntimeException('continuation_expired');
        return $state;
    }
    private static function token(array $state): string
    {
        return hash_hmac('sha256',$state['request_id'].':'.$state['plan_id'].':'.$state['context_id'].':'.$state['expires_at'],$state['token_seed']);
    }
    private static function response(array $state): array
    {
        $reply=$state['response'];
        // JSON objects must stay objects after associative decoding of the private state.
        foreach ($reply['actions'] as &$action) $action['parameters']=(object)$action['parameters'];
        unset($action);
        foreach ($reply['feature_refs']??[] as $i=>$reference) {
            foreach ($reference['candidates'] as $j=>$candidate) $reply['feature_refs'][$i]['candidates'][$j]['parameters']=(object)$candidate['parameters'];
        }
        $reply['plan']=['plan_id'=>$state['plan_id'],'revision'=>1,'context_id'=>$state['context_id'],
            'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$state['expires_at']),'continuation_token'=>self::token($state)];
        return $reply;
    }
    public function replay(string $id,string $hash,string $binding): ?array
    {
        $this->purgeExpired();
        $this->identity($id);
        if (!is_file($this->directory.'/'.$id.'.json')&&!is_file($this->directory.'/'.$id.'.expired')) return null;
        return $this->transaction($id,function($state)use($hash,$binding):array {
            $state=$this->valid($state,$binding);
            if (!hash_equals($state['query_hash'],$hash)) throw new InvalidArgumentException('idempotency_conflict');
            return self::response($state);
        });
    }
    public function remember(array $request,array $response,array $arguments,string $binding,int $pilotExpires): array
    {
        $this->purgeExpired();
        if (!preg_match('/\A[a-f0-9]{64}\z/',$request['body_hash']??'')||!preg_match('/\A[a-f0-9]{64}\z/',$binding)) throw new InvalidArgumentException('invalid_continuation');
        if (($response['request_id']??null)!==$request['request_id']) throw new InvalidArgumentException('invalid_continuation');
        $eligible=[];
        foreach ($response['tasks'] as &$task) {
            if (!assistantMobileMayContinue($task)) continue;
            $task['fallback_allowed']=true;
            $eligible[$task['task_id']]=['operation_version'=>$task['operation_version'],'arguments'=>$arguments[$task['task_id']],
                'state'=>'local','result'=>null];
        }
        unset($task);
        if (!$eligible) return $response;
        $expires=min($this->now()+600,$pilotExpires);
        if ($expires<=$this->now()) throw new RuntimeException('continuation_expired');
        return $this->transaction($request['request_id'],function(&$state)use($request,$response,$eligible,$binding,$expires):array {
            if ($state!==null) {
                $state=$this->valid($state,$binding);
                if (!hash_equals($state['query_hash'],$request['body_hash'])) throw new InvalidArgumentException('idempotency_conflict');
                return self::response($state);
            }
            $state=['version'=>1,'request_id'=>$request['request_id'],'query_hash'=>$request['body_hash'],'binding'=>$binding,
                'plan_id'=>bin2hex(random_bytes(16)),'context_id'=>bin2hex(random_bytes(16)),'token_seed'=>bin2hex(random_bytes(32)),
                'expires_at'=>$expires,'context'=>$request['context'],'response'=>$response,'tasks'=>$eligible,'continuations'=>[]];
            return self::response($state);
        });
    }
    public function continue(array $input,string $binding,?Closure $owner=null): array
    {
        $this->purgeExpired();
        $input=assistantContinuationInput($input);
        $hash=hash('sha256',assistantJson($input));$id=$input['request_id'];$continuation=$input['continuation_id'];
        if (!is_file($this->directory.'/'.$id.'.json')&&!is_file($this->directory.'/'.$id.'.expired')) throw new RuntimeException('continuation_not_found');
        $begin=$this->transaction($id,function(&$state)use($input,$binding,$hash,$continuation,$id):array {
            $state=$this->valid($state,$binding);
            if (!hash_equals($state['plan_id'],$input['plan_id'])||!hash_equals($state['context_id'],$input['context_id'])
                ||!hash_equals(self::token($state),$input['continuation_token'])) throw new RuntimeException('continuation_not_found');
            $previous=$state['continuations'][$continuation]??null;
            if ($previous!==null&&!hash_equals($previous['hash'],$hash)) throw new InvalidArgumentException('idempotency_conflict');
            if (isset($previous['response'])) return ['response'=>$previous['response']];
            $todo=[];$pending=false;
            foreach ($input['failed_tasks'] as $failed) {
                $task=$state['tasks'][$failed['task_id']]??null;
                if ($task===null) throw new InvalidArgumentException('task_not_recoverable');
                if ($task['state']==='dispatching') $pending=true;
                elseif ($task['state']==='local') $todo[$failed['task_id']]=$task;
            }
            if (!isset($state['continuations'][$continuation])&&count($state['continuations'])>=16) throw new InvalidArgumentException('continuation_limit');
            $state['continuations'][$continuation]=['hash'=>$hash];
            if ($pending) return ['response'=>['schema_version'=>1,'request_id'=>$id,'continuation_id'=>$continuation,'status'=>'pending']];
            foreach ($todo as $taskId=>$task) $state['tasks'][$taskId]['state']='dispatching';
            return ['todo'=>$todo,'context'=>$state['context']];
        });
        if (isset($begin['response'])) return $begin['response'];
        foreach ($begin['todo'] as $taskId=>$task) {
            try {$result=assistantHostingReplacement($task['arguments'],$task['operation_version'],$begin['context'],$owner);}
            catch (Throwable) {$result=['status'=>'error','reason_code'=>'hosting_calculation_unavailable','text'=>assistantErrorText('hosting_calculation_unavailable')];}
            $this->transaction($id,function(&$state)use($taskId,$result):void {
                if (isset($state['expired'])||$this->now()>=$state['expires_at']) {$state=self::tombstone($state);return;}
                $state['tasks'][$taskId]['state']='finished';$state['tasks'][$taskId]['result']=$result;
            });
        }
        return $this->transaction($id,function(&$state)use($input,$binding,$continuation):array {
            $state=$this->valid($state,$binding);$replacements=[];
            foreach ($input['failed_tasks'] as $failed) {
                $task=$state['tasks'][$failed['task_id']];
                $replacements[]=['task_id'=>$failed['task_id'],'operation_id'=>$task['arguments']['operation_id'],
                    'operation_version'=>$task['operation_version'],'result'=>$task['result']];
            }
            $reply=['schema_version'=>1,'message_type'=>'task_replacements','request_id'=>$input['request_id'],
                'continuation_id'=>$continuation,'plan_id'=>$state['plan_id'],'plan_revision'=>1,'context_id'=>$state['context_id'],
                'replacements'=>$replacements];
            $state['continuations'][$continuation]['response']=$reply;
            return $reply;
        });
    }
}

function assistantMobileContinuations(): AssistantContinuationStore
{
    return new AssistantContinuationStore(isLocalEnvironment()?dirname(__DIR__,2).'/storage/assistant-mobile-continuations'
        :'/home/aquellaslunascom/config/assistant-mobile-continuations');
}
function assistantContinuationBinding(array $mobile): string
{
    if (!is_string($mobile['access_sha256']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$mobile['access_sha256'])) throw new RuntimeException('continuation_not_found');
    return hash('sha256','assistant-experiment-continuation:'.$mobile['access_sha256']);
}
