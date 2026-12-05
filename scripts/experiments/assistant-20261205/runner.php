<?php
declare(strict_types=1);
// Reviewed one-off code, inserted after the existing temporary transport's authentication guard.
// Never installed as a public service. A request can select only an index of the frozen manifest.
if (!defined('ASSISTANT_CAMPAIGN_GUARDED')) { http_response_code(404); exit; }

function campaignJson(array $a): string { return json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }
function campaignCost(array $usage, array $price): int
{
    $input=$usage['input_tokens']??null; $output=$usage['output_tokens']??null;
    $d=$usage['input_tokens_details']??[];
    $cached=$d['cached_tokens']??0; $written=$d['cache_write_tokens']??0;
    foreach ([$input,$output,$cached,$written] as $v) if (!is_int($v)||$v<0) throw new RuntimeException('invalid_usage');
    if ($cached+$written>$input) throw new RuntimeException('invalid_usage');
    $w=$d['cache_write_tokens_details']??['ttl_30m_tokens'=>$written,'ttl_12h_tokens'=>0];
    foreach (['ttl_30m_tokens','ttl_12h_tokens'] as $k) if (!is_int($w[$k]??null)||$w[$k]<0) throw new RuntimeException('invalid_usage');
    if (array_sum($w)!==$written) throw new RuntimeException('invalid_usage');
    return ($input-$cached-$written)*$price['input']+$cached*$price['cached_input']+
        $w['ttl_30m_tokens']*$price['cache_write_30m']+$w['ttl_12h_tokens']*$price['cache_write_12h']+$output*$price['output'];
}

final class CampaignLedger
{
    public function __construct(private string $path, private array $manifest) {}
    public function transaction(Closure $f): array
    {
        $lock=fopen($this->path.'.lock','c');
        if ($lock===false || !chmod($this->path.'.lock',0600) || !flock($lock,LOCK_EX)) throw new RuntimeException('ledger_unavailable');
        try {
            $hash=hash('sha256',campaignJson($this->manifest));
            $s=is_file($this->path)?json_decode(file_get_contents($this->path),true,64,JSON_THROW_ON_ERROR):
                ['campaign_id'=>$this->manifest['campaign_id'],'manifest_sha256'=>$hash,'closed'=>false,'preflight'=>null,'counts'=>[], 'calls'=>[], 'created_at'=>gmdate('c')];
            if (($s['campaign_id']??null)!==$this->manifest['campaign_id'] || ($s['manifest_sha256']??null)!==$hash) throw new RuntimeException('manifest_mismatch');
            $before=$s; $result=$f($s);
            if ($s!==$before || !is_file($this->path)) {
                $tmp=tempnam(dirname($this->path),'.assistant-campaign-');
                if ($tmp===false) throw new RuntimeException('ledger_unavailable');
                try {
                    if (!chmod($tmp,0600) || file_put_contents($tmp,campaignJson($s))===false || !rename($tmp,$this->path)) throw new RuntimeException('ledger_unavailable');
                } finally { if (is_file($tmp)) unlink($tmp); }
            }
            return $result;
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    public function begin(int $index): array
    {
        return $this->transaction(function (&$s) use ($index): array {
            if (isset($s['calls'][$index])) return ['dispatch'=>false,'receipt'=>$s['calls'][$index]];
            if ($s['closed'] || ($s['preflight']['ok']??false)!==true) throw new RuntimeException('campaign_not_open');
            $row=$this->manifest['requests'][$index]??null;
            if (!is_array($row)) throw new RuntimeException('invalid_index');
            $n=$s['counts'][$index]['input_tokens']??null;
            if (!is_int($n)||$n<1||$n>$this->manifest['reserved_input_tokens']) throw new RuntimeException('input_not_verified');
            // Full original 32768-token reserve, priced at the most expensive supported cache TTL.
            // No long-context, tools, regional endpoint, Fast tier or additional inference calls.
            $p=$this->manifest['prices'][$row['model']];
            $reserve=$this->manifest['reserved_input_tokens']*$p['cache_write_12h']+$this->manifest['maximum_output_tokens']*$p['output'];
            $committed=0;
            foreach ($s['calls'] as $r) {
                $committed+=$r['cost_nano_usd']??$r['reserved_nano_usd'];
                if (in_array($r['state'],['dispatching','uncertain'],true)) throw new RuntimeException('inflight_or_uncertain_request');
            }
            if (count($s['calls'])>=40) throw new RuntimeException('generation_limit');
            if ($committed+$reserve>$this->manifest['campaign_budget_nano_usd'] ||
                $this->manifest['experiment_prior_cost_nano_usd']+$committed+$reserve>$this->manifest['experiment_budget_nano_usd']) throw new RuntimeException('budget_exhausted');
            $s['calls'][$index]=['index'=>$index,'case_id'=>$row['case_id'],'model'=>$row['model'],'request_sha256'=>$row['request_sha256'],
                'state'=>'dispatching','reserved_nano_usd'=>$reserve,'committed_before_nano_usd'=>$committed,
                'created_at'=>gmdate('c')];
            return ['dispatch'=>true,'receipt'=>$s['calls'][$index]];
        });
    }
    public function finish(int $index,array $result): array
    {
        return $this->transaction(function (&$s) use($index,$result): array {
            $r=&$s['calls'][$index];
            if (($r['state']??null)!=='dispatching') throw new RuntimeException('invalid_receipt_state');
            $r['result']=$result; $r['finished_at']=gmdate('c'); $r['state']='uncertain';
            if (is_array($result['reply']['usage']??null)) {
                try {
                    $cost=campaignCost($result['reply']['usage'],$this->manifest['prices'][$r['model']]);
                    $u=$result['reply']['usage'];
                    if ($u['input_tokens']>$this->manifest['reserved_input_tokens'] || $u['output_tokens']>2048 || $cost>$r['reserved_nano_usd']) throw new RuntimeException('usage_bound_exceeded');
                    $r['state']='settled'; $r['cost_nano_usd']=$cost;
                } catch (Throwable) { $r['accounting_error']='usage_invalid_or_bound_exceeded'; }
            }
            // No usage (including timeout / HTTP error): keep the FULL reservation and stop.
            return $r;
        });
    }
    public function snapshot(): array { return $this->transaction(static fn(&$s)=>$s); }
}

/** Fixed upstream origin and allowlist. No retry, redirect, raw headers or credential-bearing errors. */
function campaignHttp(string $key,string $method,string $resource,?array $body=null): array
{
    if (!in_array([$method,$resource],[['GET','models'],['POST','responses/input_tokens'],['POST','responses']],true)) throw new RuntimeException('resource_forbidden');
    $raw=''; $c=curl_init('https://api.openai.com/v1/'.$resource); $started=hrtime(true);
    curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>18,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],
        CURLOPT_WRITEFUNCTION=>static function($h,string $chunk) use (&$raw):int { if (strlen($raw)+strlen($chunk)>1048576) return 0; $raw.=$chunk; return strlen($chunk); }]);
    if ($body!==null) curl_setopt($c,CURLOPT_POSTFIELDS,campaignJson($body));
    $ok=curl_exec($c); $http=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);
    $result=['http_status'=>$http,'duration_ms'=>round((hrtime(true)-$started)/1000000,1), 'tls_verify_result'=>(int)curl_getinfo($c,CURLINFO_SSL_VERIFYRESULT)];
    if ($ok===false) return $result+['transport_error'=>'openai_transport_failed'];
    // Defense in depth: the only secret ever read is excluded even from an upstream error body.
    $redacted=str_replace($key,'[REDACTED]',$raw);
    if ($redacted!==$raw) $result['secret_redacted']=true;
    try { $decoded=json_decode($redacted,true,64,JSON_THROW_ON_ERROR); }
    catch (Throwable) { return $result+['transport_error'=>'openai_invalid_json']; }
    if (!is_array($decoded)) return $result+['transport_error'=>'openai_invalid_json'];
    if ($http===200) $result['reply']=$decoded;
    else $result['error']=array_intersect_key($decoded['error']??[],array_flip(['type','code','param','message']));
    return $result;
}

function assistantCampaignRun(array $input,array $manifest): array
{
    ini_set('display_errors','0'); ini_set('log_errors','0');
    if (array_diff(array_keys($input),['action','index'])) throw new RuntimeException('invalid_request');
    $action=$input['action']??'';
    if (!in_array($action,['preflight','count','generate','snapshot','close'],true)) throw new RuntimeException('invalid_action');
    if ($manifest['campaign_id']!=='al-assistant-20261205-01' || count($manifest['requests'])!==40 || array_keys($manifest['prices'])!==['gpt-6-luna','gpt-6.1-terra']) throw new RuntimeException('invalid_manifest');
    foreach ($manifest['requests'] as $row) {
        $r=$row['request'];
        if (!in_array($r['model'],['gpt-6-luna','gpt-6.1-terra'],true) || $r['model']!==$row['model'] ||
            $r['max_output_tokens']!==2048 || $r['store']!==false || $r['service_tier']!=='default' || $r['stream']!==false ||
            ($r['text']['format']['strict']??false)!==true || isset($r['tools']) || strlen(campaignJson($r))>16384 ||
            !hash_equals($row['request_sha256'],hash('sha256',campaignJson($r)))) throw new RuntimeException('invalid_frozen_request');
    }
    $ledger=new CampaignLedger('/home/aquellaslunascom/config/assistant-campaign-20261205-01.json',$manifest);
    if ($action==='snapshot') return $ledger->snapshot();
    if ($action==='close') {
        require_once __DIR__.'/includes/api-config.php';
        try { $private=loadAstronomyProductionConfig('/home/aquellaslunascom/config/asistente-astronomico.php'); }
        catch (Throwable) { throw new RuntimeException('private_config_invalid'); }
        $environment=['checked_at'=>gmdate('c'),'general_enabled'=>($private['enabled']??false)===true,
            'general_generation_enabled'=>($private['generation_enabled']??false)===true,
            'private_receipt_mode'=>decoct(fileperms('/home/aquellaslunascom/config/assistant-campaign-20261205-01.json')&0777)];
        unset($private);
        $omit=static function(array $a) use (&$omit):array {
            if (array_key_exists('encrypted_content',$a)) {unset($a['encrypted_content']); $a['opaque_reasoning_omitted']=true;}
            foreach ($a as &$v) if (is_array($v)) $v=$omit($v);
            return $a;
        };
        return $ledger->transaction(static function (&$s) use ($environment,$omit):array {
            $s=$omit($s); $s['closed']=true; $s['closed_at']=gmdate('c'); $s['final_environment']=$environment; return $s;
        });
    }
    require_once __DIR__.'/includes/api-config.php';
    try { $config=loadAstronomyProductionConfig('/home/aquellaslunascom/config/asistente-astronomico.php'); }
    catch (Throwable) { throw new RuntimeException('private_config_invalid'); }
    if (($config['enabled']??false)!==false || ($config['generation_enabled']??false)!==false || !is_string($config['openai_api_key']??null) || trim($config['openai_api_key'])==='') throw new RuntimeException('general_generation_must_remain_disabled');
    $key=trim($config['openai_api_key']); unset($config);
    if ($action==='preflight') {
        $result=campaignHttp($key,'GET','models'); $ids=array_column($result['reply']['data']??[],'id');
        $report=['checked_at'=>gmdate('c'),'http_status'=>$result['http_status'],'tls_verify_result'=>$result['tls_verify_result'],
            'available_models'=>array_values(array_intersect(['gpt-6-luna','gpt-6.1-terra'],$ids)), 'general_enabled'=>false,'general_generation_enabled'=>false,
            'project_spend_limit_verified'=>false,'php_version'=>PHP_VERSION,'php_max_execution_time'=>ini_get('max_execution_time')];
        $report['ok']=$report['available_models']===['gpt-6-luna','gpt-6.1-terra'] && $report['http_status']===200 && $report['tls_verify_result']===0;
        return $ledger->transaction(static function (&$s) use ($report):array { if ($s['closed']) throw new RuntimeException('campaign_closed'); $s['preflight']=$report; return $report; });
    }
    $index=$input['index']??null;
    if (!is_int($index)||$index<0||$index>=40) throw new RuntimeException('invalid_index');
    $request=$manifest['requests'][$index]['request'];
    if ($action==='count') {
        $s=$ledger->snapshot();
        if ($s['closed'] || ($s['preflight']['ok']??false)!==true) throw new RuntimeException('campaign_not_open');
        if (isset($s['counts'][$index])) return $s['counts'][$index];
        $body=array_intersect_key($request,array_flip(['model','instructions','input','text']));
        $result=campaignHttp($key,'POST','responses/input_tokens',$body);
        if ($result['http_status']!==200 || ($result['reply']['object']??null)!=='response.input_tokens' || !is_int($result['reply']['input_tokens']??null)) return ['error'=>'input_count_failed','diagnostic'=>$result];
        $count=['input_tokens'=>$result['reply']['input_tokens'],'counted_at'=>gmdate('c'),'request_sha256'=>$manifest['requests'][$index]['request_sha256']];
        return $ledger->transaction(static function (&$s) use ($index,$count):array { $s['counts'][$index]=$count; return $count; });
    }
    $begin=$ledger->begin($index);
    if (!$begin['dispatch']) return ['replayed'=>true,'receipt'=>$begin['receipt']];
    $result=campaignHttp($key,'POST','responses',$request); // The only billable dispatch; exactly once per frozen index.
    return ['replayed'=>false,'receipt'=>$ledger->finish($index,$result)];
}
