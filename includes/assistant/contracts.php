<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/knowledge.php';

const ASSISTANT_OCCURRENCE_BASES=['next','previous','time_until'];
const ASSISTANT_MOON_OBSERVATION_BASES=['current_and_next','visibility_now','next_visibility'];

function assistantIntentSchema(?array $featureIds=null,bool $occurrences=false): array
{
    $string = ['type' => 'string']; $nullableString = ['type' => ['string', 'null']];
    $object = static fn(array $properties): array => ['type' => 'object', 'properties' => $properties,
        'required' => array_keys($properties), 'additionalProperties' => false];
    return $object([
        'schema_version'=>['type'=>'integer','enum'=>[$occurrences?4:2]],
        'feature_ids'=>['type'=>'array','maxItems'=>$featureIds===[]?0:3,'items'=>($featureIds===[]?['type'=>'string']:['type'=>'string','enum'=>$featureIds??array_keys(assistantAndroidFeatureIndex())])],
        'unavailable_reason'=>['type'=>'string','enum'=>['none','outside_coverage','operation_unavailable','phase_day_policy_pending']],
        'kind' => ['type' => 'string', 'enum' => ['conceptual', 'editorial', 'app_help', 'calculation', 'clarification', 'out_of_scope','unavailable']],
        'explanation' => $string,
        'article_search_terms' => ['type' => 'array', 'items' => $string],
        'article_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
        'action_ids' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(assistantPrototypeActions())]],
        'tasks' => ['type' => 'array', 'items' => $object([
            'operation_id' => ['type' => 'string', 'enum' => array_keys(assistantOperationCatalog($occurrences))],
            'time_basis' => ['type' => 'string', 'enum' => array_merge(['reference','civil_day','explicit'],$occurrences?array_merge(ASSISTANT_OCCURRENCE_BASES,ASSISTANT_MOON_OBSERVATION_BASES):[])],
            'instant' => $nullableString, 'date' => $nullableString,
            'day_offset' => ['type' => 'integer'],
            'requested_fields'=>['type'=>'array','items'=>['type'=>'string','enum'=>array_merge(['phase','illumination','sun.rise','sun.set','moon.rise','moon.set'],$occurrences?['horizon','last_rise','next_set','next_rise','visibility','next_opportunity']:[])]],
            'bodies' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['sun', 'moon']]],
        ])],
        'clarification' => $object(['question' => $string, 'options' => ['type' => 'array', 'items' => $string]]),
    ]);
}

function assistantPrototypeActions(): array
{
    return ['sky.day.open' => ['platform'=>'web_prototype','label' => 'El cielo hoy', 'path' => 'cielo-de-hoy.php'],
        'settings.open' => ['platform'=>'web_prototype','label' => 'Ajustes y ubicación', 'path' => 'ubicacion.php'],
        'content.search' => ['platform'=>'web_prototype','label' => 'Contenidos', 'path' => 'contenidos.php'],
        'interactive_moon.open' => ['platform'=>'web_prototype','label' => 'Luna interactiva', 'path' => 'luna-interactiva.php'],
        'about.features' => ['platform'=>'web_prototype','label' => 'Qué ofrece Aquellas Lunas', 'path' => 'que-podes-hacer.php']];
}

/** Exact UTC seconds for this cut; no timezone duplicated inside observer. */
function assistantContext(array $input): array
{
    assistantKeys($input, ['reference_instant', 'observer']);
    $instant = assistantInstant($input['reference_instant']);
    $o = $input['observer'];
    if (!is_array($o)) throw new InvalidArgumentException('observer_required');
    assistantKeys($o, ['latitude', 'longitude', 'elevation_meters', 'timezone']);
    foreach (['latitude' => [-90, 90], 'longitude' => [-180, 180], 'elevation_meters' => [-500, 10000]] as $k => [$min, $max]) {
        if ((!is_float($o[$k]) && !is_int($o[$k])) || !is_finite((float)$o[$k]) || $o[$k] < $min || $o[$k] > $max) {
            throw new InvalidArgumentException('invalid_observer');
        }
        $o[$k] = (float)$o[$k];
    }
    if (!is_string($o['timezone']) || !in_array($o['timezone'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new InvalidArgumentException('invalid_timezone');
    }
    return ['reference_instant' => $instant->format('Y-m-d\TH:i:s\Z'), 'observer' => $o];
}

function assistantInstant(mixed $value): DateTimeImmutable
{
    if (!is_string($value) || !preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $value)) {
        throw new InvalidArgumentException('invalid_utc_instant');
    }
    $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
    if ($at === false || $at->format('Y-m-d\TH:i:s\Z') !== $value || $value < '1900-01-01T00:00:00Z' || $value >= '2101-01-01T00:00:00Z') {
        throw new InvalidArgumentException('instant_outside_domain');
    }
    return $at;
}

function assistantCivilDate(string $date, string $zone): array
{
    if (!preg_match('/\A\d{4}-\d\d-\d\d\z/', $date)) throw new InvalidArgumentException('invalid_civil_date');
    $utc = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
    if ($utc === false || $utc->format('Y-m-d') !== $date) throw new InvalidArgumentException('invalid_civil_date');
    $tz = new DateTimeZone($zone);
    $start = new DateTimeImmutable($date . ' 00:00:00', $tz);
    $next = $utc->modify('+1 day')->format('Y-m-d');
    $end = new DateTimeImmutable($next . ' 00:00:00', $tz);
    if ($start->format('Y-m-d') !== $date || $end <= $start) throw new InvalidArgumentException('civil_day_skipped');
    assistantInstant($start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    assistantInstant($end->modify('-1 second')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    return [$start, $end];
}

/** Dedicated business validation, including consistency beyond JSON Schema. */
function assistantValidateIntent(array $intent, array $context, array $candidateIds,?array $featureIds=null,bool $occurrences=false): array
{
    // Explicit compatibility with stored v1 intents; the model receives only strict v2.
    if (!isset($intent['schema_version'])) $intent=assistantUpgradeIntentV1($intent);
    assistantKeys($intent, array_keys(assistantIntentSchema()['properties']));
    if ($intent['schema_version']!==2 && !($occurrences && in_array($intent['schema_version'],[3,4],true))) throw new InvalidArgumentException('unsupported_intent_version');
    $bases=['reference','civil_day','explicit'];
    if ($intent['schema_version']>=3) $bases=array_merge($bases,ASSISTANT_OCCURRENCE_BASES);
    if ($intent['schema_version']===4) $bases=array_merge($bases,ASSISTANT_MOON_OBSERVATION_BASES);
    if (!is_array($intent['feature_ids'])||!array_is_list($intent['feature_ids'])||count($intent['feature_ids'])>3
        ||count(array_unique($intent['feature_ids'],SORT_REGULAR))!==count($intent['feature_ids'])) throw new InvalidArgumentException('invalid_feature_list');
    foreach ($intent['feature_ids'] as $id) if (!is_string($id)||!isset(assistantAndroidFeatureIndex()[$id])||($featureIds!==null&&!in_array($id,$featureIds,true))) throw new InvalidArgumentException('unverified_feature');
    if (!in_array($intent['unavailable_reason'],['none','outside_coverage','operation_unavailable','phase_day_policy_pending'],true)
        || (($intent['kind']==='unavailable')!==($intent['unavailable_reason']!=='none'))) throw new InvalidArgumentException('invalid_unavailable_reason');

    assistantKeys($intent, array_keys(assistantIntentSchema()['properties']));
    if (!in_array($intent['kind'], assistantIntentSchema()['properties']['kind']['enum'], true)) throw new InvalidArgumentException('invalid_intent_kind');
    $intent['explanation'] = assistantText($intent['explanation'], 1600, true);
    foreach (['article_search_terms' => 6, 'article_ids' => 2, 'action_ids' => 3, 'tasks' => 2] as $field => $max) {
        if (!is_array($intent[$field]) || !array_is_list($intent[$field]) || count($intent[$field]) > $max) throw new InvalidArgumentException('invalid_intent_list');
    }
    foreach ($intent['article_search_terms'] as $term) assistantText($term, 60);
    foreach (['article_ids', 'action_ids'] as $field) {
        if (count(array_unique($intent[$field], SORT_REGULAR)) !== count($intent[$field])) throw new InvalidArgumentException('duplicate_reference');
    }
    foreach ($intent['article_ids'] as $id) if (!is_int($id) || !in_array($id, $candidateIds, true)) throw new InvalidArgumentException('unverified_article_reference');
    foreach ($intent['action_ids'] as $id) if (!is_string($id) || !isset(assistantPrototypeActions()[$id])) throw new InvalidArgumentException('unverified_action');
    if (!is_array($intent['clarification'])) throw new InvalidArgumentException('invalid_clarification');
    assistantKeys($intent['clarification'], ['question', 'options']);
    assistantText($intent['clarification']['question'], 240, true);
    if (!is_array($intent['clarification']['options']) || !array_is_list($intent['clarification']['options']) || count($intent['clarification']['options']) > 3) throw new InvalidArgumentException('invalid_clarification');
    foreach ($intent['clarification']['options'] as $option) assistantText($option, 100);
    if ($intent['kind'] === 'clarification') {
        assistantText($intent['clarification']['question'], 240);
        if ($intent['tasks'] || $intent['article_ids'] || $intent['action_ids']) throw new InvalidArgumentException('clarification_has_side_effects');
    } elseif ($intent['clarification']['question'] !== '' || $intent['clarification']['options']) throw new InvalidArgumentException('unexpected_clarification');
    if ($intent['kind']==='unavailable' && $intent['tasks']) throw new InvalidArgumentException('unavailable_has_tasks');
    if (in_array($intent['kind'],['clarification','out_of_scope'],true) && $intent['feature_ids']) throw new InvalidArgumentException('unexpected_feature');
    if ($intent['kind'] === 'out_of_scope' && ($intent['tasks'] || $intent['article_ids'] || $intent['action_ids'])) throw new InvalidArgumentException('out_of_scope_has_side_effects');
    if (($intent['kind'] === 'calculation') !== ($intent['tasks'] !== [])) throw new InvalidArgumentException('invalid_calculation_intent');
    if ($intent['kind'] === 'calculation' && $intent['explanation'] !== '') throw new InvalidArgumentException('calculation_text_must_be_deterministic');
    $seen = [];
    foreach ($intent['tasks'] as $i => $task) {
        if (!is_array($task)) throw new InvalidArgumentException('invalid_task');
        assistantKeys($task, ['operation_id', 'time_basis', 'instant', 'date', 'day_offset', 'bodies','requested_fields']);
        if (!in_array($task['operation_id'], array_keys(assistantOperationCatalog($occurrences&&$intent['schema_version']===4)), true)
            || !in_array($task['time_basis'], $bases, true)
            || !is_int($task['day_offset']) || abs($task['day_offset']) > 366) throw new InvalidArgumentException('invalid_task');
        if (!is_array($task['bodies'])||!array_is_list($task['bodies'])||count($task['bodies'])>2||array_diff($task['bodies'],['sun','moon'])) throw new InvalidArgumentException('invalid_bodies');
        if ($task['operation_id']==='moon.observation') {
            $expected=assistantOperationCatalog(true)['moon.observation']['requested_fields'][$task['time_basis']]??null;
            if ($expected===null||$task['requested_fields']!==$expected||$task['bodies']!==['moon']
                ||$task['instant']!==null||$task['date']!==null||$task['day_offset']!==0||count($intent['tasks'])!==1) {
                throw new InvalidArgumentException('invalid_observation_arguments');
            }
            $intent['tasks'][$i]=$task;
            continue;
        }
        $allowed=$task['operation_id']==='moon.phase_at'?['phase','illumination']:array_merge(...array_map(static fn($b)=>[$b.'.rise',$b.'.set'],$task['bodies']));
        if (!is_array($task['requested_fields'])||!array_is_list($task['requested_fields'])||!$task['requested_fields']
            ||count($task['requested_fields'])>4||array_diff($task['requested_fields'],$allowed)
            ||count(array_unique($task['requested_fields'],SORT_REGULAR))!==count($task['requested_fields'])) throw new InvalidArgumentException('invalid_requested_fields');
        foreach ($task['bodies'] as $body) if (!array_intersect($task['requested_fields'],[$body.'.rise',$body.'.set'])) throw new InvalidArgumentException('body_without_requested_field');
        if (isset($seen[$task['operation_id']])) throw new InvalidArgumentException('duplicate_operation');
        $seen[$task['operation_id']] = true;
        if ($task['operation_id'] === 'moon.phase_at') {
            if ($task['date'] !== null || $task['day_offset'] !== 0 || $task['bodies'] !== []) throw new InvalidArgumentException('invalid_phase_arguments');
            if ($task['time_basis'] === 'reference' && ($task['instant'] === null || $task['instant'] === $context['reference_instant'])) $task['instant'] = $context['reference_instant'];
            elseif ($task['time_basis'] !== 'explicit') throw new InvalidArgumentException('phase_requires_instant');
            assistantInstant($task['instant']);
        } elseif (in_array($task['time_basis'],ASSISTANT_OCCURRENCE_BASES,true)) {
            if ($task['date']!==null || $task['instant']!==null || $task['day_offset']!==0
                || count($task['bodies'])!==1 || count($task['requested_fields'])!==1 || count($intent['tasks'])!==1) {
                throw new InvalidArgumentException('invalid_occurrence_arguments');
            }
        } else {
            if ($task['instant'] !== null || !is_array($task['bodies']) || !array_is_list($task['bodies']) || !$task['bodies']
                || count($task['bodies']) > 2 || count(array_unique($task['bodies'], SORT_REGULAR)) !== count($task['bodies'])
                || array_diff($task['bodies'], ['sun', 'moon'])) throw new InvalidArgumentException('invalid_daily_arguments');
            if ($task['time_basis'] === 'civil_day') {
                $localDate = assistantInstant($context['reference_instant'])->setTimezone(new DateTimeZone($context['observer']['timezone']))->format('Y-m-d');
                $resolved = (new DateTimeImmutable($localDate, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $task['day_offset']))->format('Y-m-d');
                if ($task['date'] !== null && $task['date'] !== $resolved) throw new InvalidArgumentException('relative_date_mismatch');
                $task['date'] = $resolved;
            } elseif ($task['time_basis'] !== 'explicit' || $task['day_offset'] !== 0) throw new InvalidArgumentException('daily_requires_date');
            if (!is_string($task['date'])) throw new InvalidArgumentException('invalid_civil_date');
            assistantCivilDate($task['date'], $context['observer']['timezone']);
        }
        $intent['tasks'][$i] = $task;
    }
    return $intent;
}

/** Compatibility for recorded interpretations; no inferred date, feature or hidden parameter. */
function assistantUpgradeIntentV1(array $intent): array
{
    assistantKeys($intent,['kind','explanation','article_search_terms','article_ids','action_ids','tasks','clarification']);
    if (!is_array($intent['tasks'])||!array_is_list($intent['tasks'])||count($intent['tasks'])>2) throw new InvalidArgumentException('invalid_tasks');
    foreach ($intent['tasks'] as &$task) {
        if (!is_array($task)||!is_array($task['bodies']??null)||!array_is_list($task['bodies'])||count($task['bodies'])>2||array_diff($task['bodies'],['sun','moon'])) throw new InvalidArgumentException('invalid_bodies');
        assistantKeys($task,['operation_id','time_basis','instant','date','day_offset','bodies']);
        $task['requested_fields']=$task['operation_id']==='moon.phase_at'?['phase','illumination']:array_merge(...array_map(static fn($b)=>[$b.'.rise',$b.'.set'],$task['bodies']));
    }
    unset($task);
    return $intent+['schema_version'=>2,'feature_ids'=>[],'unavailable_reason'=>'none'];
}
