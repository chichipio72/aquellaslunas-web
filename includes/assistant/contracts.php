<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

function assistantIntentSchema(): array
{
    $string = ['type' => 'string']; $nullableString = ['type' => ['string', 'null']];
    $object = static fn(array $properties): array => ['type' => 'object', 'properties' => $properties,
        'required' => array_keys($properties), 'additionalProperties' => false];
    return $object([
        'kind' => ['type' => 'string', 'enum' => ['conceptual', 'editorial', 'app_help', 'calculation', 'clarification', 'out_of_scope']],
        'explanation' => $string,
        'article_search_terms' => ['type' => 'array', 'items' => $string],
        'article_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
        'action_ids' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(assistantPrototypeActions())]],
        'tasks' => ['type' => 'array', 'items' => $object([
            'operation_id' => ['type' => 'string', 'enum' => ['moon.phase_at', 'sun_moon.daily_events']],
            'time_basis' => ['type' => 'string', 'enum' => ['reference', 'civil_day', 'explicit']],
            'instant' => $nullableString, 'date' => $nullableString,
            'day_offset' => ['type' => 'integer'],
            'bodies' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['sun', 'moon']]],
        ])],
        'clarification' => $object(['question' => $string, 'options' => ['type' => 'array', 'items' => $string]]),
    ]);
}

function assistantPrototypeActions(): array
{
    return ['sky.day.open' => ['label' => 'El cielo hoy', 'path' => 'cielo-de-hoy.php'],
        'settings.open' => ['label' => 'Ajustes y ubicación', 'path' => 'ubicacion.php'],
        'content.search' => ['label' => 'Contenidos', 'path' => 'contenidos.php'],
        'interactive_moon.open' => ['label' => 'Luna interactiva', 'path' => 'luna-interactiva.php'],
        'about.features' => ['label' => 'Qué ofrece Aquellas Lunas', 'path' => 'que-podes-hacer.php']];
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
function assistantValidateIntent(array $intent, array $context, array $candidateIds): array
{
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
    if ($intent['kind'] === 'out_of_scope' && ($intent['tasks'] || $intent['article_ids'] || $intent['action_ids'])) throw new InvalidArgumentException('out_of_scope_has_side_effects');
    if (($intent['kind'] === 'calculation') !== ($intent['tasks'] !== [])) throw new InvalidArgumentException('invalid_calculation_intent');
    if ($intent['kind'] === 'calculation' && $intent['explanation'] !== '') throw new InvalidArgumentException('calculation_text_must_be_deterministic');
    $seen = [];
    foreach ($intent['tasks'] as $i => $task) {
        if (!is_array($task)) throw new InvalidArgumentException('invalid_task');
        assistantKeys($task, ['operation_id', 'time_basis', 'instant', 'date', 'day_offset', 'bodies']);
        if (!in_array($task['operation_id'], ['moon.phase_at', 'sun_moon.daily_events'], true)
            || !in_array($task['time_basis'], ['reference', 'civil_day', 'explicit'], true)
            || !is_int($task['day_offset']) || abs($task['day_offset']) > 366) throw new InvalidArgumentException('invalid_task');
        if (isset($seen[$task['operation_id']])) throw new InvalidArgumentException('duplicate_operation');
        $seen[$task['operation_id']] = true;
        if ($task['operation_id'] === 'moon.phase_at') {
            if ($task['date'] !== null || $task['day_offset'] !== 0 || $task['bodies'] !== []) throw new InvalidArgumentException('invalid_phase_arguments');
            if ($task['time_basis'] === 'reference' && ($task['instant'] === null || $task['instant'] === $context['reference_instant'])) $task['instant'] = $context['reference_instant'];
            elseif ($task['time_basis'] !== 'explicit') throw new InvalidArgumentException('phase_requires_instant');
            assistantInstant($task['instant']);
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
