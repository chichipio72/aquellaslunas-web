<?php
declare(strict_types=1);
require_once __DIR__ . '/contracts.php';
require_once __DIR__ . '/daily.php';
require_once __DIR__ . '/presentation.php';

/** Uses the existing consistent AL schema2 snapshot; SQL failure is not an empty catalog. */
function assistantEditorialSnapshot(): array
{
    require_once dirname(__DIR__) . '/web-database.php';
    require_once dirname(__DIR__) . '/content-export.php';
    $snapshot = astronomyContentExportRead(getWebDatabaseConnection(), isContentEnabled(), 2, CONTENT_PRODUCT_LUNAS);
    $data = astronomyContentExportData($snapshot);
    return ['revision' => astronomyContentExportRevision($snapshot), 'product'=>'lunas', 'topics'=>array_column($data['topics']??[],'label','id'), 'articles' => $data['articles']];
}

/** Direct distributed AC client: bounded, fixed origin, no transition/Python fallback. */
function assistantOwnerRequest(array $request,int $timeout=8): array
{
    require_once dirname(__DIR__) . '/aquellos-cielos.php';
    $config = aquellosCielosEngineConfig();
    $client = new \AquellosCielos\Client\AstronomyClient('https://aquelloscielos.com.ar', $timeout, $config['resolve_ip'] ?? null);
    return $client->calculate($request);
}

function assistantPlan(array $intent): array
{
    $tasks = [];
    foreach ($intent['tasks'] as $i => $task) {
        $hosting=$task['operation_id']==='moon.observation'||in_array($task['time_basis'],ASSISTANT_OCCURRENCE_BASES,true);
        $tasks[] = ['task_id' => 'task' . ($i + 1), 'operation_id' => $task['operation_id'], 'operation_version' => assistantOperationCatalog(true)[$task['operation_id']]['version'],
            'intended_executor' => $hosting?'hosting':'android', 'selection_policy' => $hosting?'hosting_until_compatible_android_capability':'android_pure_calculation_when_registered',
            'compatibility_profile' => $task['operation_id']==='moon.observation'?'ac_moon_observation_v1':($task['operation_id'] === 'moon.phase_at' ? 'phase_basic_v1_candidate' : 'daily_upper_limb_v1_candidate'),
            'fallback_allowed' => false, 'arguments' => $task];
    }
    return ['schema_version' => 1, 'prototype_only' => true, 'android_registry_verified' => false, 'local_tasks' => $tasks];
}

function assistantReferences(array $intent, array $catalog,array $selection=[]): array
{
    $articles = [];
    foreach ($intent['article_ids'] as $id) foreach ($catalog['articles'] as $article) {
        if ($article['id'] !== $id) continue;
        $articles[] = ['article_id' => $id, 'slug' => $article['slug'], 'catalog_revision' => $catalog['revision'],
            'selection_source'=>array_column($selection,'selection_source','article_id')[$id]??'model',
            'relevance'=>array_column($selection,'relevance','article_id')[$id]??'unreviewed',
            'title' => $article['title'], 'canonical_url' => 'https://aquellaslunas.com.ar/astro/contenido.php?slug=' . rawurlencode($article['slug'])];
    }
    // Article actions are derived by the client from these IDs, not duplicated in actions[].
    $actions = [];
    foreach (array_unique($intent['action_ids']) as $id) $actions[] = ['action_id' => $id] + assistantPrototypeActions()[$id];
    return ['articles' => $articles, 'actions' => $actions,'features'=>assistantFeatureReferences($intent['feature_ids']??[])];
}

/** Diagnostic evaluation, not a certified Android continuation or a full daily-events DTO. */
function assistantEvaluateHosting(array $intent, array $context, ?Closure $owner = null,bool $relativeLabels=false): array
{
    $owner ??= Closure::fromCallable('assistantOwnerRequest');
    $results = []; $texts = []; $zone = new DateTimeZone($context['observer']['timezone']);
    foreach ($intent['tasks'] as $i => $task) {
        $row = ['task_id' => 'task' . ($i + 1), 'operation_id' => $task['operation_id'], 'executor' => 'hosting',
            'source' => 'ac_engine', 'equivalence_validated' => false];
        try {
            $phase = $task['operation_id'] === 'moon.phase_at';
            $request = ['operation' => $phase ? 'moon-instant' : 'daily', 'observer' => $context['observer']];
            if ($phase) $request['instant'] = $task['instant']; else $request['date'] = $task['date'];
            $reply = $owner($request);
            if (($reply['version'] ?? null) !== 1 || ($reply['operation'] ?? null) !== $request['operation']
                || !is_array($reply['data'] ?? null) || !is_string($reply['model'] ?? null)) throw new RuntimeException('invalid_owner_result');
            $d = $reply['data'];
            $row['provenance'] = ['model' => $reply['model'], 'engine_version' => $reply['engine'] ?? null,
                'mode' => $reply['mode'] ?? null, 'mode_applied_to_model' => $reply['mode_applied_to_model'] ?? null,
                'conventions' => $reply['conventions'] ?? null];
            if ($phase) {
                $fraction = $d['phase']['illumination_fraction'] ?? null;
                $name = $d['phase']['name'] ?? null;
                $returnedInstant = $d['datetime']['utc'] ?? null;
                if (!is_string($returnedInstant) || new DateTimeImmutable($returnedInstant) != assistantInstant($task['instant'])
                    || (!is_float($fraction) && !is_int($fraction)) || !is_finite((float)$fraction)
                    || $fraction < 0 || $fraction > 1 || !is_string($name)) throw new RuntimeException('invalid_phase_result');
                $name = assistantText($name, 80);
                $row['status'] = 'complete'; $row['profile'] = 'ac_phase_instant_diagnostic_v1';
                $row['data'] = ['instant' => $task['instant'], 'name' => $name, 'illumination_fraction' => (float)$fraction];
                $at = assistantInstant($task['instant'])->setTimezone($zone);
                $fields=$task['requested_fields']??['phase','illumination'];$parts=[];
                if (in_array('phase',$fields,true)) $parts[]='la Luna está en '.$name;
                if (in_array('illumination',$fields,true)) $parts[]='tiene un '.number_format((float)$fraction*100,0,',','.').' % iluminado';
                $texts[]='El '.$at->format('d/m/Y \a \l\a\s H:i').', '.implode(' y ',$parts).'.';
            } else {
                $daily=assistantDailyData($d,$task,$context,$reply['model'],$reply['engine']??null);
                $texts[]=$relativeLabels?assistantDailyObservationText($daily,$context):$daily['text'];unset($daily['text']);$row=array_merge($row,$daily);
            }
        } catch (Throwable) {
            $row['status'] = 'error'; $row['source'] = null; $row['effective_coverage'] = null;
            $row['reason_code'] = 'hosting_calculation_unavailable';
            $texts[]=assistantErrorText('hosting_calculation_unavailable');
        }
        $results[] = $row;
    }
    $ids=array_values(array_unique(array_merge($intent['feature_ids']??[],...array_map(static fn($t)=>assistantOperationCatalog(true)[$t['operation_id']]['feature_ids'],$intent['tasks']))));
    $guide=assistantFeatureGuidance($ids,true);
    if ($guide && $intent['tasks']) $texts[]=$guide;
    return ['diagnostic_only' => true, 'results' => $results, 'text' => implode("\n", $texts),
        'timezone' => $zone->getName(), 'limitation' => 'No acredita paridad con Android. Los intervalos lunares provienen del motor; la lista solar completa no está expuesta. Sin evidencia de búsqueda completa, un nulo no acredita ausencia.'];
}
