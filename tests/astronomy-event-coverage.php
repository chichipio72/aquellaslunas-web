<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/astronomy-events.php';

function coverageAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$success = ['status' => 'success', 'event_count' => 0, 'generator_version' => '1'];
coverageAssert(astronomyEventCoverageYearIsComplete('eclipse', ['Eclipses lunares' => $success, 'Eclipses solares' => $success], []), 'Zero-event successful year is valid');
coverageAssert(!astronomyEventCoverageYearIsComplete('eclipse', ['Eclipses lunares' => $success], []), 'Missing solar family accepted');
coverageAssert(!astronomyEventCoverageYearIsComplete('moon_phase', [], ['full_moon' => 12]), 'Rows alone prove no coverage');
coverageAssert(!astronomyEventCoverageYearIsComplete('moon_phase', ['Fases lunares' => array_replace($success, ['status' => 'failed'])], []), 'Failed run accepted');
coverageAssert(!astronomyEventCoverageYearIsComplete('moon_phase', ['Fases lunares' => array_replace($success, ['event_count' => 48])], ['full_moon' => 12]), 'Partial import accepted');
coverageAssert(!astronomyEventCoverageYearIsComplete('moon_phase', ['Fases lunares' => $success], ['full_moon' => 1]), 'Stale zero manifest accepted');

// PDO is legitimately required for the SQL adapter, not for the pure coverage rule.
if (class_exists('PDO')) {
    class CoverageStatement extends PDOStatement
    {
        public array $params = [];
        public function __construct(private CoverageConnection $connection, private bool $runs) {}
        public function execute(?array $params = null): bool { $this->params = $params ?? []; return true; }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            $year = (int) ($this->params['year'] ?? substr($this->params['start'], 0, 4));
            $this->connection->years[] = $year;
            if ($this->runs) return $this->connection->manifests[$year] ?? [];
            return $this->connection->counts[$year] ?? [];
        }
    }
    class CoverageConnection extends PDO
    {
        public array $years = [];
        public array $manifests = [];
        public array $counts = [];
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false
        { return new CoverageStatement($this, str_contains($query, 'generator_runs')); }
    }
    $connection = new CoverageConnection();
    $connection->manifests[2026] = [array_replace($success, ['generator' => 'Fases lunares', 'event_count' => 1])];
    $connection->counts[2026] = [['event_type' => 'full_moon', 'event_count' => 1]];
    $start = new DateTimeImmutable('2026-12-31T00:00:00Z');
    coverageAssert(astronomyEventDatabaseCovers($start, new DateTimeImmutable('2027-01-01T00:00:00Z'), 'moon_phase', $connection), 'Half-open year boundary failed');
    coverageAssert(!in_array(2027, $connection->years, true), 'Exclusive end requested next year');
    coverageAssert(!astronomyEventDatabaseCovers($start, new DateTimeImmutable('2027-01-01T00:00:00.000001Z'), 'moon_phase', $connection), 'Missing second year accepted');
    coverageAssert(!astronomyEventDatabaseCovers(new DateTimeImmutable('1899-12-31'), $start, 'moon_phase', $connection), 'Outside nominal coverage accepted');
    $connection->counts[2026] = [];
    coverageAssert(!astronomyEventDatabaseCovers($start, new DateTimeImmutable('2027-01-01T00:00:00Z'), 'moon_phase', $connection), 'SQL adapter accepted incomplete import');
}
if (in_array('--mysql', $argv ?? [], true)) {
    $mysql = getWebDatabaseConnection();
    // Session-local fixtures shadow real tables; no production data or schema is changed.
    $mysql->exec('CREATE TEMPORARY TABLE astronomical_event_generator_runs (generator VARCHAR(150), `year` INT, status VARCHAR(20), event_count INT, generator_version VARCHAR(80))');
    $mysql->exec('CREATE TEMPORARY TABLE astronomical_events (event_group VARCHAR(50), event_type VARCHAR(50), event_time DATETIME(6))');
    try {
        $mysql->exec("INSERT INTO astronomical_event_generator_runs VALUES ('Eclipses lunares',2026,'success',0,'1'),('Eclipses solares',2026,'success',0,'1')");
        $start = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $end = new DateTimeImmutable('2027-01-01T00:00:00Z');
        coverageAssert(astronomyEventDatabaseCovers($start, $end, 'eclipse', $mysql), 'MySQL zero-event coverage rejected');
        $mysql->exec("INSERT INTO astronomical_events VALUES ('eclipse','solar_eclipse','2026-08-12 12:00:00')");
        coverageAssert(!astronomyEventDatabaseCovers($start, $end, 'eclipse', $mysql), 'MySQL stale manifest accepted');
        $mysql->exec("UPDATE astronomical_event_generator_runs SET event_count=1 WHERE generator='Eclipses solares'");
        coverageAssert(astronomyEventDatabaseCovers($start, $end, 'eclipse', $mysql), 'MySQL complete import rejected');
        coverageAssert(!astronomyEventDatabaseCovers($start, new DateTimeImmutable('2027-01-01T00:00:00.000001Z'), 'eclipse', $mysql), 'MySQL missing year accepted');
        $mysql->exec("UPDATE astronomical_event_generator_runs SET status='failed' WHERE generator='Eclipses solares'");
        coverageAssert(!astronomyEventDatabaseCovers($start, $end, 'eclipse', $mysql), 'MySQL failed run accepted');
    } finally {
        $mysql->exec('DROP TEMPORARY TABLE astronomical_events');
        $mysql->exec('DROP TEMPORARY TABLE astronomical_event_generator_runs');
    }
    echo "MySQL temporary fixtures: OK\n";
}
echo "Astronomy event coverage: OK\n";
