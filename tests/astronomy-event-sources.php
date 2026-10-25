<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/astronomy-events.php';

function sourcesAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function sourceEvent(string $type, string $subtype = 'full_moon', string $time = '2026-10-22T12:00:00+00:00'): array
{
    return ['type' => $type, 'subtype' => $subtype, 'datetime' => $time, 'title' => $subtype, 'details' => []];
}

$request = ['start_date' => '2026-10-22', 'days' => 2, 'latitude' => -34.6, 'longitude' => -58.4,
    'timezone' => 'America/Argentina/Buenos_Aires', 'types' => 'moon_phase', 'max_difference_minutes' => 77];
[$start, $end] = astronomyEventsUtcRange($request);
$calls = [];
$apiRequest = null;
$mode = 'database';
$providers = [
    'sources' => static fn($groups) => array_fill_keys($groups, 'auto'),
    'coverage' => static function () use (&$calls, &$mode): bool {
        $calls[] = 'coverage';
        if ($mode === 'coverage_error') throw new RuntimeException('Coverage unavailable');
        return !in_array($mode, ['uncovered', 'all_failed'], true);
    },
    'database' => static function () use (&$calls, &$mode): array {
        $calls[] = 'database';
        if (in_array($mode, ['database_error', 'api', 'all_failed'], true)) throw new RuntimeException('DB unavailable');
        if ($mode === 'invalid_database') return [['type' => 'moon_phase']];
        return $mode === 'empty_database' ? [] : [sourceEvent('moon_phase')];
    },
    'php' => static function () use (&$calls, &$mode): array {
        $calls[] = 'php';
        if (in_array($mode, ['api', 'all_failed'], true)) throw new RuntimeException('PHP unavailable');
        return $mode === 'empty_php' ? [] : [sourceEvent('moon_phase')];
    },
    'api' => static function ($request, $context, $timeout) use (&$calls, &$apiRequest, &$mode): array {
        $calls[] = 'api';
        $apiRequest = $request;
        sourcesAssert($timeout === 9, 'API fallback lost the caller timeout');
        if ($mode === 'all_failed') throw new RuntimeException('API unavailable');
        return [sourceEvent('moon_phase')];
    },
];

foreach ([
    'database' => ['coverage', 'database'],
    'empty_database' => ['coverage', 'database'],
    'uncovered' => ['coverage', 'php'],
    'coverage_error' => ['coverage', 'php'],
    'database_error' => ['coverage', 'database', 'php'],
    'invalid_database' => ['coverage', 'database', 'php'],
    'api' => ['coverage', 'database', 'php', 'api'],
] as $scenario => $expected) {
    $mode = $scenario;
    $calls = [];
    $result = astronomyEventsUntraced($request, 'test ' . $mode, 9, $providers);
    sourcesAssert($calls === $expected, 'Wrong source order: ' . $mode);
    sourcesAssert(count($result['items']) === ($mode === 'empty_database' ? 0 : 1), 'Wrong result: ' . $mode);
}
sourcesAssert($apiRequest['start_date'] === $request['start_date'] && $apiRequest['days'] === 2
    && $apiRequest['timezone'] === $request['timezone'] && $apiRequest['max_difference_minutes'] === 77
    && $apiRequest['types'] === 'moon_phase', 'Fallback changed observation window/options');

$mode = 'empty_php';
$calls = [];
$empty = $providers;
$empty['coverage'] = static function () use (&$calls): bool { $calls[] = 'coverage'; return false; };
sourcesAssert(astronomyEventsUntraced($request, 'empty PHP', 9, $empty)['items'] === [], 'Empty PHP must be valid');
sourcesAssert($calls === ['coverage', 'php'], 'Empty PHP called API');

$mode = 'all_failed';
$calls = [];
try {
    astronomyEventsUntraced($request, 'all failed', 9, $providers);
    throw new LogicException('All failures were silently accepted');
} catch (RuntimeException $error) {
    sourcesAssert($error->getMessage() === 'API unavailable', 'Final failure was lost');
}
sourcesAssert($calls === ['coverage', 'php', 'api'], 'Final failure order');
sourcesAssert(count($GLOBALS['astronomy_event_diagnostics']['all failed']['transitions'] ?? []) === 2, 'Transitions missing');

// Explicit PHP/DB selections must neither check coverage nor call other providers.
foreach (['php', 'database'] as $manual) {
    $mode = 'database'; $calls = [];
    $manualProviders = $providers;
    $manualProviders['sources'] = static fn($groups) => array_fill_keys($groups, $manual);
    astronomyEventsUntraced($request, 'manual ' . $manual, 9, $manualProviders);
    sourcesAssert($calls === [$manual], 'Manual source changed: ' . $manual);
}
$calls = [];
$manualProviders['sources'] = static fn($groups) => array_fill_keys($groups, 'compare');
astronomyEventsUntraced($request, 'compare', 9, $manualProviders);
sourcesAssert($calls === ['php', 'database'], 'Compare no longer compares local providers');

// Mixed PHP-derived + API + local groups: preserve every type and deduplicate exact instants.
$mixed = $providers;
$mixed['sources'] = static fn($groups) => ['moon_phase' => 'api', 'lunar_apsis' => 'database'];
$mixed['derived'] = static fn() => [sourceEvent('earthshine', 'evening'), sourceEvent('full_moon_observation', 'evening')];
$mixed['database'] = static fn() => [sourceEvent('apsis', 'perigee')];
$mixed['api'] = static fn() => [sourceEvent('moon_phase'), sourceEvent('moon_phase', 'full_moon', '2026-10-22T09:00:00-03:00')];
$result = astronomyEventsUntraced(array_replace($request, ['types' => 'moon_phase,apsis,earthshine,full_moon_observation']), 'mixed', 9, $mixed);
$types = array_column($result['items'], 'type'); sort($types);
sourcesAssert($types === ['apsis', 'earthshine', 'full_moon_observation', 'moon_phase'], 'Mixed request lost types or retained duplicates');
$distinct = astronomyEventsUniqueItems([sourceEvent('conjunction', 'mars'), sourceEvent('conjunction', 'venus'),
    sourceEvent('moon_phase'), sourceEvent('moon_phase', 'full_moon', '2026-10-22T12:00:00.000001Z')]);
sourcesAssert(count($distinct) === 4, 'Dedup merged distinct subtypes or microsecond instants');

$emptyApi = $providers;
$emptyApi['sources'] = static fn($groups) => array_fill_keys($groups, 'api');
$emptyApi['api'] = static function () use (&$calls): array { $calls[] = 'api'; return []; };
$calls = [];
sourcesAssert(astronomyEventsUntraced($request, 'empty API', 9, $emptyApi)['items'] === [], 'Empty API is not valid');
sourcesAssert($calls === ['api'], 'Empty API triggered local fallback');

$derivedFallback = $providers;
$derivedFallback['sources'] = static fn($groups) => array_fill_keys($groups, 'database');
$derivedFallback['derived'] = static function (): array { throw new RuntimeException('Derived engine unavailable'); };
$derivedFallback['api'] = static fn() => [sourceEvent('earthshine', 'evening')];
$derivedFallback['database'] = static fn() => [sourceEvent('moon_phase')];
$result = astronomyEventsUntraced(array_replace($request, ['types' => 'moon_phase,earthshine']), 'derived fallback', 9, $derivedFallback);
sourcesAssert(count($result['items']) === 2, 'Derived fallback lost the local group');

// Manual API still supports local fallback, but must never retry the same failed API.
$manualApi = $providers;
$manualApi['sources'] = static fn($groups) => array_fill_keys($groups, 'api');
$manualApi['api'] = static function () use (&$calls): array { $calls[] = 'api'; throw new RuntimeException('API down'); };
$mode = 'database'; $calls = [];
astronomyEventsUntraced($request, 'manual API fallback', 9, $manualApi);
sourcesAssert($calls === ['api', 'coverage', 'database'], 'Manual API fallback order');

foreach (astronomyEventSourceCatalog() as $definition) {
    $name = $definition['environment'];
    $old = getenv($name);
    putenv($name);
    sourcesAssert(astronomyEventSourceFallback($definition) === 'auto', 'Default is not automatic');
    foreach ($definition['sources'] as $source) {
        putenv($name . '=' . $source);
        sourcesAssert(astronomyEventSourceFallback($definition) === $source, 'Legacy environment selection lost');
    }
    $old === false ? putenv($name) : putenv($name . '=' . $old);
}
echo "Astronomy event sources: OK\n";
