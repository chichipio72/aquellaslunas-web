<?php
declare(strict_types=1);
require_once __DIR__ . '/contracts.php';

/** Uses the existing consistent AL schema2 snapshot; SQL failure is not an empty catalog. */
function assistantEditorialSnapshot(): array
{
    require_once dirname(__DIR__) . '/web-database.php';
    require_once dirname(__DIR__) . '/content-export.php';
    $snapshot = astronomyContentExportRead(getWebDatabaseConnection(), isContentEnabled(), 2, CONTENT_PRODUCT_LUNAS);
    $data = astronomyContentExportData($snapshot);
    return ['revision' => astronomyContentExportRevision($snapshot), 'articles' => $data['articles']];
}

/** Existing search requires all terms; search bounded terms independently, never the whole conversational question. */
function assistantArticleCandidates(array $catalog, string $question, array $extraTerms = []): array
{
    require_once dirname(__DIR__) . '/content-system.php';
    $terms = preg_split('/[^\p{L}\p{N}]+/u', astronomyContentSearchNormalize($question), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stop = ['que','como','cuando','donde','para','sobre','tiene','puedo','quiero','hora','hoy','esta','cual','por','con','una','las','los','del','son','hay'];
    $terms = array_slice(array_values(array_unique(array_filter(array_merge($extraTerms, $terms), static fn($t) => strlen($t) >= 4 && !in_array($t, $stop, true)))), 0, 6);
    $search = [];
    foreach ($catalog['articles'] as $article) {
        $search[] = ['valid' => true, 'visible' => true, 'slug' => $article['slug'], 'reference' => $article,
            'raw' => ['titulo' => $article['title'], 'resumen' => $article['summary'], 'palabras_clave' => $article['keywords'] ?? [], 'articulo' => '']];
    }
    $ranked = [];
    foreach ($terms as $term) foreach (astronomyContentSearchArticles($search, $term) as $hit) {
        $id = $hit['reference']['id'];
        if (!isset($ranked[$id])) $ranked[$id] = ['matches' => 0, 'article' => $hit['reference']];
        $ranked[$id]['matches']++;
    }
    uasort($ranked, static fn($a, $b) => $b['matches'] <=> $a['matches'] ?: $a['article']['id'] <=> $b['article']['id']);
    return array_map(static fn($v) => $v['article'], array_slice(array_values($ranked), 0, 4));
}

/** Direct distributed AC client: bounded, fixed origin, no transition/Python fallback. */
function assistantOwnerRequest(array $request): array
{
    require_once dirname(__DIR__) . '/aquellos-cielos.php';
    $config = aquellosCielosEngineConfig();
    $client = new \AquellosCielos\Client\AstronomyClient('https://aquelloscielos.com.ar', 8, $config['resolve_ip'] ?? null);
    return $client->calculate($request);
}

function assistantPlan(array $intent): array
{
    $tasks = [];
    foreach ($intent['tasks'] as $i => $task) {
        $tasks[] = ['task_id' => 'task' . ($i + 1), 'operation_id' => $task['operation_id'], 'operation_version' => 1,
            'intended_executor' => 'android', 'selection_policy' => 'android_pure_calculation_when_registered',
            'compatibility_profile' => $task['operation_id'] === 'moon.phase_at' ? 'phase_basic_v1_candidate' : 'daily_upper_limb_v1_candidate',
            'fallback_allowed' => false, 'arguments' => $task];
    }
    return ['schema_version' => 1, 'prototype_only' => true, 'android_registry_verified' => false, 'local_tasks' => $tasks];
}

function assistantReferences(array $intent, array $catalog): array
{
    $articles = [];
    foreach ($intent['article_ids'] as $id) foreach ($catalog['articles'] as $article) {
        if ($article['id'] !== $id) continue;
        $articles[] = ['article_id' => $id, 'slug' => $article['slug'], 'catalog_revision' => $catalog['revision'],
            'title' => $article['title'], 'canonical_url' => 'https://aquellaslunas.com.ar/astro/contenido.php?slug=' . rawurlencode($article['slug'])];
    }
    // Article actions are derived by the client from these IDs, not duplicated in actions[].
    $actions = [];
    foreach (array_unique($intent['action_ids']) as $id) $actions[] = ['action_id' => $id] + assistantPrototypeActions()[$id];
    return ['articles' => $articles, 'actions' => $actions];
}

/** Diagnostic evaluation, not a certified Android continuation or a full daily-events DTO. */
function assistantEvaluateHosting(array $intent, array $context, ?Closure $owner = null): array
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
                $texts[] = 'El ' . $at->format('d/m/Y \a \l\a\s H:i') . ', la Luna está en ' . $name . ', con un ' . number_format((float)$fraction * 100, 0, ',', '.') . ' % iluminado.';
            } else {
                if (($d['date'] ?? null) !== $task['date']) throw new RuntimeException('invalid_daily_date');
                [$start, $end] = assistantCivilDate($task['date'], $zone->getName());
                $data = [];
                foreach ($task['bodies'] as $body) {
                    if (!isset($d[$body]) || !array_key_exists('rise', $d[$body]) || !array_key_exists('set', $d[$body])) throw new RuntimeException('invalid_daily_result');
                    $parts = [];
                    foreach (['rise' => 'primera salida', 'set' => 'primera puesta'] as $kind => $label) {
                        $raw = $d[$body][$kind];
                        if ($raw !== null) {
                            if (!is_string($raw) || !preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,6})?(?:Z|[+-]\d\d:\d\d)\z/', $raw)) throw new RuntimeException('invalid_crossing');
                            $at = new DateTimeImmutable($raw);
                            if ($at < $start || $at >= $end) throw new RuntimeException('crossing_outside_day');
                            $data[$body][$kind] = $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
                            $parts[] = $label . ' ' . $at->setTimezone($zone)->format('H:i');
                        } else { $data[$body][$kind] = null; $parts[] = 'sin ' . $label . ' informada en este resumen'; }
                    }
                    $texts[] = ($body === 'sun' ? 'Sol' : 'Luna') . ' · ' . $start->format('d/m/Y') . ': ' . implode('; ', $parts) . '.';
                }
                $row['status'] = 'partial'; $row['profile'] = 'ac_daily_first_crossings_diagnostic_v1';
                $row['reason_code'] = 'full_crossing_list_and_initial_state_unavailable'; $row['data'] = $data;
                $row['requested_coverage'] = ['start' => $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), 'end' => $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')];
                $row['effective_coverage'] = null;
            }
        } catch (Throwable) {
            $row['status'] = 'error'; $row['source'] = null; $row['effective_coverage'] = null;
            $row['reason_code'] = 'hosting_calculation_unavailable';
        }
        $results[] = $row;
    }
    return ['diagnostic_only' => true, 'results' => $results, 'text' => implode("\n", $texts),
        'timezone' => $zone->getName(), 'limitation' => 'No acredita paridad con Android. El resumen diario sólo informa primeros cruces; los nulos no certifican ausencia de cruces.'];
}
