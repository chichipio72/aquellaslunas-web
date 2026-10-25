<?php

declare(strict_types=1);

/** Families used by the existing offline generator registry, including zero-result years. */
function astronomyEventCoverageGenerators(string $group): array
{
    return match ($group) {
        'moon_phase' => ['Fases lunares' => ['new_moon', 'first_quarter', 'full_moon', 'last_quarter']],
        'lunar_apsis' => ['Ápsides lunares' => ['perigee', 'apogee']],
        'lunar_orbit' => ['Cruces de nodos lunares' => ['ascending_node', 'descending_node']],
        'lunar_libration' => ['Extremos de libración lunar' => ['libration_east', 'libration_west', 'libration_north', 'libration_south']],
        'eclipse' => ['Eclipses lunares' => ['lunar_eclipse'], 'Eclipses solares' => ['solar_eclipse']],
        'lunar_conjunction' => [
            'Conjunciones lunares' => array_map(static fn($id) => 'moon_' . $id . '_conjunction', ['mercury', 'venus', 'mars', 'jupiter', 'saturn']),
            'Conjunciones con estrellas y cúmulos' => array_map(static fn($id) => 'moon_' . $id . '_conjunction', ['aldebaran', 'elnath', 'alhena', 'pollux', 'regulus', 'zubenelgenubi', 'spica', 'antares', 'nunki', 'deneb_algedi', 'pleiades', 'hyades', 'm44']),
        ],
        default => throw new InvalidArgumentException('El grupo de cobertura no está soportado.'),
    };
}

/** A successful manifest alone is insufficient if the event import is incomplete. */
function astronomyEventCoverageYearIsComplete(string $group, array $runs, array $counts): bool
{
    foreach (astronomyEventCoverageGenerators($group) as $generator => $types) {
        $run = $runs[$generator] ?? null;
        $expected = is_array($run) ? filter_var($run['event_count'] ?? null, FILTER_VALIDATE_INT) : false;
        if (!is_array($run) || ($run['status'] ?? null) !== 'success' || $expected === false || $expected < 0
            || trim((string) ($run['generator_version'] ?? '')) === '') return false;
        $actual = 0;
        foreach ($types as $type) $actual += (int) ($counts[$type] ?? 0);
        if ($actual !== $expected) return false;
    }
    return true;
}

/**
 * Reuses the offline generator coverage contract; never creates or backfills coverage.
 * A legacy import without manifests is unverified and must use the portable engine.
 */
function astronomyEventDatabaseCovers(DateTimeImmutable $startUtc, DateTimeImmutable $endUtc,
    string $group, ?PDO $connection = null): bool
{
    if ($endUtc <= $startUtc || $startUtc < new DateTimeImmutable(ASTRONOMY_EVENT_DATABASE_START)
        || $endUtc > new DateTimeImmutable(ASTRONOMY_EVENT_DATABASE_END)) return false;
    $zone = new DateTimeZone('UTC');
    $first = (int) $startUtc->setTimezone($zone)->format('Y');
    // The interval is half-open: midnight on January 1 belongs only to the previous year.
    $last = (int) $endUtc->setTimezone($zone)->modify('-1 microsecond')->format('Y');
    $connection ??= getWebDatabaseConnection();
    $runsStatement = $connection->prepare(
        'SELECT generator, status, event_count, generator_version FROM astronomical_event_generator_runs WHERE `year`=:year'
    );
    $countsStatement = $connection->prepare(
        'SELECT event_type, COUNT(*) AS event_count FROM astronomical_events '
        . 'WHERE event_group=:group AND event_time>=:start AND event_time<:end GROUP BY event_type'
    );
    for ($year = $first; $year <= $last; $year++) {
        $runsStatement->execute(['year' => $year]);
        $runs = [];
        foreach ($runsStatement->fetchAll(PDO::FETCH_ASSOC) as $run) $runs[$run['generator']] = $run;
        // Counts validate that the successful manifest was imported with its event rows.
        $countsStatement->execute(['group' => $group, 'start' => "$year-01-01 00:00:00", 'end' => ($year + 1) . '-01-01 00:00:00']);
        $counts = [];
        foreach ($countsStatement->fetchAll(PDO::FETCH_ASSOC) as $row) $counts[$row['event_type']] = (int) $row['event_count'];
        if (!astronomyEventCoverageYearIsComplete($group, $runs, $counts)) return false;
    }
    return true;
}
