<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 3);
require $root . '/includes/assistant/prototype.php';
$corpus = json_decode(file_get_contents($root . '/docs/asistente-astronomico/preguntas-prototipo.json'), true, 16, JSON_THROW_ON_ERROR);
if (count($corpus['cases']) !== 20) throw new RuntimeException('Unexpected corpus');
$catalog = assistantEditorialSnapshot();
$catalog['articles'] = array_map(static fn($a) => array_intersect_key($a, array_flip(['id','slug','title','summary','keywords'])), $catalog['articles']);
$base = ['reference_instant' => '2026-12-05T18:00:00Z', 'observer' => ['latitude' => -34.6037, 'longitude' => -58.3816, 'elevation_meters' => 25, 'timezone' => 'America/Argentina/Buenos_Aires']];
$contexts = [
 'polar_day' => ['reference_instant' => '2026-06-21T10:00:00Z', 'observer' => ['latitude'=>69.6492,'longitude'=>18.9553,'elevation_meters'=>10,'timezone'=>'Europe/Oslo']],
 'dst' => ['reference_instant' => '2026-03-07T17:00:00Z', 'observer' => ['latitude'=>40.7128,'longitude'=>-74.006,'elevation_meters'=>10,'timezone'=>'America/New_York']],
 'skipped_day' => ['reference_instant' => '2011-12-29T12:00:00Z', 'observer' => ['latitude'=>-13.8333,'longitude'=>-171.75,'elevation_meters'=>5,'timezone'=>'Pacific/Apia']],
];
$manifest = ['campaign_id'=>'al-assistant-20261205-01','prototype_commit'=>'b8bfc4708e0afdac3cf3b111816308e6cbb6b129','contract_version'=>'0.2.0',
 'corpus_sha256'=>hash_file('sha256', $root . '/docs/asistente-astronomico/preguntas-prototipo.json'),
 'campaign_budget_nano_usd'=>500000000,'experiment_budget_nano_usd'=>5000000000,'experiment_prior_cost_nano_usd'=>0,
 'maximum_generation_calls'=>40, 'reserved_input_tokens'=>32768, 'maximum_output_tokens'=>2048,
 'prices_checked_on'=>'2026-12-05','prices'=>[
  'gpt-6-luna'=>['input'=>100,'cached_input'=>10,'cache_write_30m'=>125,'cache_write_12h'=>250,'output'=>500],
  'gpt-6.1-terra'=>['input'=>1000,'cached_input'=>50,'cache_write_30m'=>1250,'cache_write_12h'=>2500,'output'=>5000]],
 'price_unit'=>'nano_usd_per_token','catalog'=>$catalog,'actions'=>assistantPrototypeActions(),'cases'=>[], 'requests'=>[]];
foreach ($corpus['cases'] as $case) {
 $context = assistantContext($contexts[$case['id']] ?? $base);
 $candidates = assistantArticleCandidates($catalog, $case['question']);
 $manifest['cases'][] = $case + ['context'=>$context, 'candidate_ids'=>array_column($candidates,'id')];
 foreach (array_keys($manifest['prices']) as $model) {
  $request=assistantBuildRequest($case['question'],$context,$model,$candidates);
  $manifest['requests'][]=['case_id'=>$case['id'],'model'=>$model,'request'=>$request,'request_sha256'=>hash('sha256',assistantJson($request))];
 }
}
foreach (['config.php','contracts.php','prototype.php','providers.php','openai.php','ledger.php'] as $file) $manifest['prototype_source_sha256'][$file]=hash_file('sha256',$root.'/includes/assistant/'.$file);
echo assistantJson($manifest), "\n";
