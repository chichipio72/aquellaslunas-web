<?php
declare(strict_types=1);
require_once __DIR__.'/registry-contracts.php';
require_once __DIR__.'/registry-summary.php';

final class AssistantRegistryRepository
{
    public function __construct(private readonly PDO $db,private readonly ?Closure $clock=null,private readonly ?string $approvedRenewalZone=null)
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')throw new RuntimeException('assistant_registry_requires_mariadb');
        if(!in_array($approvedRenewalZone,[null,'UTC','America/Argentina/Buenos_Aires'],true))throw new RuntimeException('quota_renewal_pending');
    }
    private function now(): int {return $this->clock!==null?($this->clock)():time();}
    private function utc(?int $at=null): string {return gmdate('Y-m-d H:i:s',$at??$this->now()).'.000000';}
    private function transaction(Closure $run): mixed
    {
        $this->db->beginTransaction();
        try{$r=$run();$this->db->commit();return $r;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function row(string $id,bool $lock=false): ?array
    {
        assistantRegistryId($id);$q=$this->db->prepare('SELECT * FROM assistant_queries WHERE request_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);
        $r=$q->fetch(PDO::FETCH_ASSOC);return is_array($r)?$r:null;
    }
    public function find(string $id): ?array {return $this->row($id);}
    public function settings(bool $lock=false): array
    {
        $r=$this->db->query('SELECT * FROM assistant_service_state WHERE id=1'.($lock?' FOR UPDATE':''))->fetch(PDO::FETCH_ASSOC);
        if(!is_array($r))throw new RuntimeException('registry_unavailable');
        if($r['daily_limit']!==null&&($this->approvedRenewalZone===null||$r['renewal_zone']!==$this->approvedRenewalZone))throw new RuntimeException('quota_renewal_pending');
        return ['revision'=>(int)$r['revision'],'daily_limit'=>$r['daily_limit']===null?null:(int)$r['daily_limit'],
            'draft_daily_limit'=>(int)$r['draft_daily_limit'],'renewal_zone'=>$r['renewal_zone'],'renewal_approved'=>$this->approvedRenewalZone!==null,
            'approved_renewal_zone'=>$this->approvedRenewalZone];
    }
    public function saveSettings(array $settings,int $expected): void
    {
        $settings=assistantQuotaSettings($settings);
        if($settings['daily_limit']!==null&&($this->approvedRenewalZone===null||$settings['renewal_zone']!==$this->approvedRenewalZone))throw new InvalidArgumentException('quota_renewal_pending');
        $this->transaction(function()use($settings,$expected):void {
            if($this->settings(true)['revision']!==$expected)throw new InvalidArgumentException('configuration_conflict');
            $this->db->prepare('UPDATE assistant_service_state SET revision=revision+1,daily_limit=?,draft_daily_limit=?,renewal_zone=?,updated_at_utc=? WHERE id=1')
                ->execute([$settings['daily_limit'],$settings['draft_daily_limit'],$settings['renewal_zone'],$this->utc()]);
        });
    }
    private function bucket(string $installation,array $window): array
    {
        $this->db->prepare('INSERT INTO assistant_daily_quotas (installation_hash,period_start_utc,period_end_utc) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')
            ->execute([$installation,$window['start'],$window['end']]);
        $q=$this->db->prepare('SELECT * FROM assistant_daily_quotas WHERE installation_hash=? AND period_start_utc=? FOR UPDATE');$q->execute([$installation,$window['start']]);
        return $q->fetch(PDO::FETCH_ASSOC);
    }
    private function moveQuota(array $row,string $next): void
    {
        $old=$row['quota_state'];if($old===$next)return;
        if($row['quota_bucket_id']!==null) {
            $q=$this->db->prepare('SELECT used_count,reserved_count FROM assistant_daily_quotas WHERE id=? FOR UPDATE');$q->execute([$row['quota_bucket_id']]);$b=$q->fetch(PDO::FETCH_ASSOC);
            if(!is_array($b))throw new RuntimeException('quota_state_invalid');
            $used=(int)$b['used_count']+($next==='used'?1:0)-($old==='used'?1:0);
            $reserved=(int)$b['reserved_count']+($next==='reserved'?1:0)-($old==='reserved'?1:0);
            if($used<0||$reserved<0)throw new RuntimeException('quota_state_invalid');
            $this->db->prepare('UPDATE assistant_daily_quotas SET used_count=?,reserved_count=? WHERE id=?')->execute([$used,$reserved,$row['quota_bucket_id']]);
        }
        $this->db->prepare('UPDATE assistant_queries SET quota_state=? WHERE request_id=?')->execute([$next,$row['request_id']]);
    }
    /** Operational lease only; does not delete a message or alter the economic ledger. */
    public function expireReservations(): void
    {
        $this->transaction(function():void {
            $q=$this->db->prepare("SELECT * FROM assistant_queries WHERE result_status='processing' AND reservation_expires_at_utc<=? ORDER BY request_id LIMIT 100 FOR UPDATE");$q->execute([$this->utc()]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $this->moveQuota($r,'waived');
                $this->db->prepare("UPDATE assistant_queries SET result_status='technical_timeout',materialization_status='failed',updated_at_utc=?,metadata_json=? WHERE request_id=?")
                    ->execute([$this->utc(),assistantJson(['errors'=>['processing_lease_expired']]),$r['request_id']]);
            }
        });
    }
    public function admit(array $request,string $channel='android',bool $retryBeforeDispatch=false): array
    {
        $this->expireReservations();
        return $this->transaction(function()use($request,$channel,$retryBeforeDispatch):array {
            $s=$this->settings(true);$old=$this->row($request['request_id'],true);$installation=$request['installation_hash']??null;
            if($old!==null) {
                if($old['redacted_at_utc']!==null)throw new RuntimeException('record_redacted');
                if(!hash_equals($old['request_hash'],$request['body_hash'])||$old['installation_hash']!==$installation)throw new InvalidArgumentException('idempotency_conflict');
                if(!$retryBeforeDispatch||$old['quota_state']!=='waived'||!in_array($old['result_status'],['generation_disabled','request_already_in_progress','experimental_budget_exhausted','price_or_model_not_approved'],true))return ['dispatch'=>false,'record'=>$old];
            }
            $window=assistantQuotaWindow($this->now(),$s['renewal_zone']);$b=null;$rejection=null;
            if($channel==='android'&&$s['daily_limit']!==null&&$installation===null)$rejection='installation_required';
            if($channel==='android'&&$installation!==null&&$window!==null) {
                $b=$this->bucket($installation,$window);
                if($s['daily_limit']!==null&&(int)$b['used_count']+(int)$b['reserved_count']>=$s['daily_limit'])$rejection='daily_quota_exhausted';
            }
            if($rejection!==null)return ['dispatch'=>false,'error'=>$rejection,'record'=>null];
            if($old!==null) {
                $this->db->prepare("UPDATE assistant_queries SET result_status='processing',materialization_status='pending',quota_bucket_id=?,quota_state=?,reservation_expires_at_utc=?,updated_at_utc=? WHERE request_id=?")
                    ->execute([$b['id']??null,$b===null?'none':'reserved',$this->utc($this->now()+120),$this->utc(),$request['request_id']]);
                if($b!==null)$this->db->prepare('UPDATE assistant_daily_quotas SET reserved_count=reserved_count+1 WHERE id=?')->execute([$b['id']]);
                return ['dispatch'=>true,'record'=>$this->row($request['request_id'])];
            }
            $question=assistantRegistryText($request['question'],2000);$key=hash('sha256',assistantSearchNormalize($question));
            $expected=in_array('final_response.v1',assistantRegistryExtensions($request['client']),true)&&$installation!==null;
            $client=$channel==='admin'?['surface'=>'admin']:array_intersect_key($request['client'],array_flip(['product','package','version_code','version_name','registry_revision','extensions']));
            $this->db->prepare('INSERT INTO assistant_queries (request_id,request_hash,installation_hash,channel,created_at_utc,updated_at_utc,question,question_key,report_expected,manifest_json,metadata_json,continuation_json,quota_bucket_id,quota_state,reservation_expires_at_utc,result_status,materialization_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$request['request_id'],$request['body_hash'],$installation,$channel,$this->utc(),$this->utc(),$question,$key,$expected?1:0,'{}',assistantJson(['client'=>$client,'astronomical_context'=>['reference_instant'=>$request['context']['reference_instant'],'timezone'=>$request['context']['observer']['timezone']]]),'[]',$b['id']??null,$rejection===null&&$b!==null?'reserved':'none',$this->utc($this->now()+120),$rejection??'processing',$rejection===null?'pending':'failed']);
            if($rejection===null&&$b!==null)$this->db->prepare('UPDATE assistant_daily_quotas SET reserved_count=reserved_count+1 WHERE id=?')->execute([$b['id']]);
            return ['dispatch'=>$rejection===null,'error'=>$rejection,'record'=>$this->row($request['request_id'])];
        });
    }
    public function finish(string $id,array $summary): void
    {
        $this->transaction(function()use($id,$summary):void {
            $r=$this->row($id,true);if($r===null||$r['redacted_at_utc']!==null)return;
            if($r['result_status']!=='processing'&&$r['result_status']!=='technical_timeout')return;
            $next=$summary['technical_failure']?'waived':($r['quota_state']==='waived'?'waived':($r['quota_bucket_id']===null?'none':'used'));
            $this->moveQuota($r,$next);
            $this->db->prepare('UPDATE assistant_queries SET updated_at_utc=?,server_text=?,final_text=?,final_source=?,category=?,result_status=?,materialization_status=?,manifest_json=?,metadata_json=?,model_id=?,prompt_version=?,input_tokens=?,output_tokens=?,reasoning_tokens=?,cost_nano_usd=?,provider_ms=?,server_ms=? WHERE request_id=?')
                ->execute([$this->utc(),$summary['server_text'],$summary['pending']?null:$summary['server_text'],$summary['pending']?null:'server',$summary['category'],$summary['result_status'],$summary['materialization_status'],assistantJson($summary['manifest']),assistantJson($summary['metadata']),$summary['model'],$summary['prompt_version'],$summary['tokens']['input_tokens']??null,$summary['tokens']['output_tokens']??null,$summary['tokens']['reasoning_tokens']??null,$summary['cost_nano_usd'],$summary['provider_ms'],$summary['server_ms'],$id]);
        });
    }
    public function failed(string $id,string $code,?array $receipt=null,?int $serverMs=null): void
    {
        $this->transaction(function()use($id,$code,$receipt,$serverMs):void {
            $r=$this->row($id,true);if($r===null||$r['redacted_at_utc']!==null||$r['result_status']!=='processing')return;
            $this->moveQuota($r,'waived');
            $meta=json_decode($r['metadata_json'],true,32,JSON_THROW_ON_ERROR);$meta['errors']=[$code];$meta['tokens']=$receipt['usage']??[];
            $meta['accounting_state']=$receipt['state']??null;$meta['pricing_revision']=$receipt['pricing_revision']??null;
            $this->db->prepare("UPDATE assistant_queries SET result_status=?,materialization_status='failed',updated_at_utc=?,metadata_json=?,cost_nano_usd=?,model_id=?,prompt_version=?,input_tokens=?,output_tokens=?,reasoning_tokens=?,server_ms=? WHERE request_id=?")
                ->execute([$code,$this->utc(),assistantJson($meta),$receipt['cost_nano_usd']??null,$receipt['model']??null,$receipt['prompt_version']??null,
                    $receipt['usage']['input_tokens']??null,$receipt['usage']['output_tokens']??null,$receipt['usage']['output_tokens_details']['reasoning_tokens']??null,$serverMs,$id]);
        });
    }
    public function quota(?string $installation): array
    {
        $this->expireReservations();$s=$this->settings();$window=assistantQuotaWindow($this->now(),$s['renewal_zone']);$used=$window===null?null:0;$reserved=0;
        if($installation!==null&&$window!==null) {
            $q=$this->db->prepare('SELECT used_count,reserved_count FROM assistant_daily_quotas WHERE installation_hash=? AND period_start_utc=?');$q->execute([$installation,$window['start']]);$b=$q->fetch(PDO::FETCH_ASSOC);
            if(is_array($b)){$used=(int)$b['used_count'];$reserved=(int)$b['reserved_count'];}
        }
        $limit=$s['daily_limit'];$remaining=$limit===null?null:max(0,$limit-($used??0)-$reserved);
        return ['limited'=>$limit!==null,'daily_limit'=>$limit,'used'=>$used,'reserved'=>$reserved,'remaining'=>$remaining,
            'resets_at'=>$window===null?null:str_replace(' ','T',substr($window['end'],0,19)).'Z','period_zone'=>$s['renewal_zone'],
            'state'=>$limit===null?'unlimited':($installation===null?'identity_required':($remaining===0?'exhausted':'available')),'config_revision'=>$s['revision']];
    }
    public function continuation(string $id,array $patch): void
    {
        if(($patch['message_type']??null)!=='task_replacements')return;
        $this->transaction(function()use($id,$patch):void {
            $r=$this->row($id,true);if($r===null||$r['redacted_at_utc']!==null)return;
            $known=json_decode($r['continuation_json'],true,16,JSON_THROW_ON_ERROR);
            $tasks=array_column(json_decode($r['manifest_json'],true,32,JSON_THROW_ON_ERROR)['selected_tasks']??[],null,'task_id');
            foreach($patch['replacements'] as $replacement) {
                $task=$tasks[$replacement['task_id']]??null;
                if($task===null||$task['executor']!=='android'||$task['operation_id']!==$replacement['operation_id']||(int)$task['operation_version']!==(int)$replacement['operation_version'])throw new InvalidArgumentException('unverified_execution');
                $known[$replacement['task_id']]=[
                'operation_id'=>$replacement['operation_id'],'operation_version'=>$replacement['operation_version'],
                'status'=>$replacement['result']['status']??'error','provider'=>'hosting','verified_by_server'=>true];
            }
            $this->db->prepare('UPDATE assistant_queries SET continuation_json=?,updated_at_utc=? WHERE request_id=?')->execute([assistantJson($known),$this->utc(),$id]);
        });
    }
    public function outcome(array $input,string $installation): array
    {
        $input=assistantOutcomeInput($input);$hash=hash('sha256',assistantJson($input));
        return $this->transaction(function()use($input,$installation,$hash):array {
            $r=$this->row($input['request_id'],true);
            if($r===null)throw new RuntimeException('record_not_found');
            if($r['redacted_at_utc']!==null)throw new RuntimeException('record_redacted');
            if($r['installation_hash']!==$installation)throw new RuntimeException('record_not_found');
            if(!(bool)$r['report_expected'])throw new InvalidArgumentException('outcome_not_expected');
            if($r['result_status']==='processing')throw new InvalidArgumentException('materialization_not_ready');
            $q=$this->db->prepare('SELECT request_id,payload_hash,ack_json FROM assistant_materializations WHERE report_id=?');$q->execute([$input['report_id']]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if(is_array($old)) {
                if($old['request_id']!==$input['request_id']||!hash_equals($old['payload_hash'],$hash))throw new InvalidArgumentException('idempotency_conflict');
                $ack=json_decode($old['ack_json'],true,16,JSON_THROW_ON_ERROR);$ack['duplicate']=true;return $ack;
            }
            if($input['revision']!==(int)$r['materialization_revision']+1)throw new InvalidArgumentException('outcome_revision_conflict');
            $manifest=json_decode($r['manifest_json'],true,32,JSON_THROW_ON_ERROR);$continued=json_decode($r['continuation_json'],true,16,JSON_THROW_ON_ERROR);
            assistantValidatePresentedOutcome($input,$manifest,$continued);
            if($input['status']==='failed'&&in_array($input['error_code'],['local_calculation_failed','local_deadline_exceeded','data_missing','presentation_failed'],true))$this->moveQuota($r,'waived');
            $ack=['schema_version'=>1,'request_id'=>$input['request_id'],'report_id'=>$input['report_id'],'revision'=>$input['revision'],
                'materialization_status'=>$input['status'],'source'=>'android_reported','duplicate'=>false];
            $this->db->prepare('INSERT INTO assistant_materializations (report_id,request_id,revision,payload_hash,received_at_utc,presented_at_utc,status,final_text,report_json,ack_json) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$input['report_id'],$input['request_id'],$input['revision'],$hash,$this->utc(),$input['presented_at'],$input['status'],$input['final_text'],assistantJson($input),assistantJson($ack)]);
            $this->db->prepare("UPDATE assistant_queries SET updated_at_utc=?,final_text=?,final_source='android_reported',materialization_status=?,materialization_revision=?,android_ms=? WHERE request_id=?")
                ->execute([$this->utc(),$input['final_text'],$input['status'],$input['revision'],$input['duration_ms'],$input['request_id']]);
            return $ack;
        });
    }
    public function redact(string $id): void
    {
        $this->transaction(function()use($id):void {
            $r=$this->row($id,true);if($r===null)throw new RuntimeException('record_not_found');
            if($r['quota_state']==='reserved')$this->moveQuota($r,'waived');
            $this->db->prepare('DELETE FROM assistant_materializations WHERE request_id=?')->execute([$id]);
            $this->db->prepare("UPDATE assistant_queries SET question=NULL,question_key=NULL,server_text=NULL,final_text=NULL,installation_hash=NULL,manifest_json='{}',metadata_json='{}',continuation_json='[]',quota_bucket_id=NULL,redacted_at_utc=?,updated_at_utc=? WHERE request_id=?")
                ->execute([$this->utc(),$this->utc(),$id]);
        });
    }
    public function detail(string $id): ?array
    {
        $r=$this->row($id);if($r===null)return null;
        $q=$this->db->prepare('SELECT * FROM assistant_materializations WHERE request_id=? ORDER BY revision');$q->execute([$id]);$r['reports']=$q->fetchAll(PDO::FETCH_ASSOC);return $r;
    }
    /** Reconcile only an existing ledger receipt. Never reconstruct messages or alter quotas. */
    public function reconcileReceipt(string $id,array $receipt): void
    {
        $this->transaction(function()use($id,$receipt):void {
            $r=$this->row($id,true);if($r===null)throw new RuntimeException('record_not_found');
            $meta=json_decode($r['metadata_json'],true,32,JSON_THROW_ON_ERROR);
            if($r['redacted_at_utc']===null){$meta['tokens']=$receipt['usage']??[];$meta['accounting_state']=$receipt['state']??null;}
            $this->db->prepare('UPDATE assistant_queries SET cost_nano_usd=?,model_id=?,prompt_version=?,input_tokens=?,output_tokens=?,reasoning_tokens=?,metadata_json=?,updated_at_utc=? WHERE request_id=?')
                ->execute([$receipt['cost_nano_usd']??null,$receipt['model']??null,$receipt['prompt_version']??null,$receipt['usage']['input_tokens']??null,$receipt['usage']['output_tokens']??null,$receipt['usage']['output_tokens_details']['reasoning_tokens']??null,assistantJson($meta),$this->utc(),$id]);
        });
    }
    public function database(): PDO {return $this->db;}
}
