<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__,3); $dir=$root.'/docs/asistente-astronomico/evaluacion-2026-12-05';
require $root.'/includes/assistant/prototype.php';
// Load the unchanged distributed transport from the audited commit, supplied by git show.
require $root.'/storage/assistant-evaluation-b8bfc47/AstronomyClient.php';
$m=json_decode(file_get_contents($dir.'/manifest.json'),true,64,JSON_THROW_ON_ERROR);
foreach ($m['prototype_source_sha256'] as $file=>$hash) if (!hash_equals($hash,hash_file('sha256',$root.'/includes/assistant/'.$file))) throw new RuntimeException('Prototype changed');
$path=getenv('AC_ENGINE_CONFIG_FILE')?:'/home/aquellaslunascom/config/aquellos-cielos.php';
$config=is_file($path)?require $path:[];
$client=new \AssistantCampaignFrozen\Client\AstronomyClient('https://aquelloscielos.com.ar',8,$config['resolve_ip']??null); unset($config);
$engineCalls=[]; $memo=[];
$owner=static function(array $request) use ($client,&$memo,&$engineCalls):array {
    $hash=hash('sha256',assistantJson($request));
    if (isset($memo[$hash])) return $memo[$hash];
    $started=hrtime(true);
    try {
        $reply=$client->calculate($request);
        $engineCalls[]=['request'=>$request,'reply'=>$reply,'duration_ms'=>round((hrtime(true)-$started)/1000000,1)];
        return $memo[$hash]=$reply;
    } catch (Throwable) {
        $engineCalls[]=['request'=>$request,'error'=>'hosting_calculation_unavailable','duration_ms'=>round((hrtime(true)-$started)/1000000,1)];
        throw new RuntimeException('hosting_calculation_unavailable');
    }
};
$results=[];
foreach ($m['requests'] as $index=>$request) {
    $case=$m['cases'][intdiv($index,2)];
    $p=$dir.'/response-'.str_pad((string)$index,2,'0',STR_PAD_LEFT).'.json';
    $generated=is_file($p)?json_decode(file_get_contents($p),true,64,JSON_THROW_ON_ERROR):[];
    $receipt=$generated['receipt']??null; $reply=$receipt['result']['reply']??null;
    $row=['index'=>$index,'case_id'=>$case['id'],'question'=>$case['question'],'requested_model'=>$request['model'],'context'=>$case['context'],
        'candidate_ids'=>$case['candidate_ids'],'status'=>'not_executed','raw_interpretation'=>null,'interpretation'=>null,'plan'=>null,'references'=>null,
        'final_text'=>null,'clarification_options'=>[],'hosting_diagnostic'=>null,'assembly_duration_ms'=>null];
    if (is_array($reply)) {
        $started=hrtime(true);
        try {
            $raw=assistantParseResponse($reply); $row['raw_interpretation']=$raw;
            $intent=assistantValidateIntent($raw,$case['context'],$case['candidate_ids']);
            if (!$intent['article_ids'] && $intent['article_search_terms'] && !in_array($intent['kind'],['out_of_scope','clarification'],true)) {
                $more=assistantArticleCandidates($m['catalog'],'',$intent['article_search_terms']);
                if ($more) $intent['article_ids']=[$more[0]['id']];
                $row['editorial_post_search']=true;
            }
            $row['interpretation']=$intent; $row['plan']=assistantPlan($intent); $row['references']=assistantReferences($intent,$m['catalog']);
            $row['clarification_options']=$intent['clarification']['options'];
            $row['final_text']=match($intent['kind']) {
                'out_of_scope'=>'Puedo ayudarte con astronomía y con el uso de Aquellas Lunas.',
                'clarification'=>$intent['clarification']['question'],
                'calculation'=>null,
                default=>$intent['explanation']};
            if ($intent['kind']==='calculation') {
                $row['hosting_diagnostic']=assistantEvaluateHosting($intent,$case['context'],$owner);
                $row['final_text']=$row['hosting_diagnostic']['text'];
            }
            $row['status']='interpreted';
        } catch (Throwable $e) {
            $known=['model_refused','model_incomplete','invalid_structured_output','civil_day_skipped'];
            $row['status']=in_array($e->getMessage(),$known,true)?$e->getMessage():'interpretation_rejected';
        }
        $row['assembly_duration_ms']=round((hrtime(true)-$started)/1000000,1);
    } elseif ($receipt!==null) $row['status']='generation_failed';
    $row['provider_model']=$reply['model']??null;
    $row['api_status']=$reply['status']??null;
    $row['usage']=$reply['usage']??null;
    $row['cost_nano_usd']=$receipt['cost_nano_usd']??null;
    $row['generation_duration_ms']=$receipt['result']['duration_ms']??null;
    $row['provider_error']=$receipt['result']['error']??null;
    $results[]=$row;
    echo $index,': ',$row['status'],' ',$case['id'],' ',($row['hosting_diagnostic']['results'][0]['status']??''),"\n";
}
file_put_contents($dir.'/results.json',json_encode($results,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
file_put_contents($dir.'/hosting-engine-results.json',json_encode(['transport_commit'=>$m['prototype_commit'],'memoized_identical_requests'=>true,'calls'=>$engineCalls],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
