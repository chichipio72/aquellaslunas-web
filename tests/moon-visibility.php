<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/moon-visibility-presentation.php';

use AstronomyEngine\Facade\AstronomyObserver;
use AstronomyEngine\MoonVisibilityContrast as C;
use AstronomyEngine\MoonVisibilityProvider as P;
use AstronomyEngine\MoonVisibilitySearch as S;
use AstronomyEngine\MoonVisibilityTime as T;

// Deterministic editorial defaults; no database reads/writes in these tests.
$cache = &astronomyEditorialCache();
$cache['parameters_loaded'] = $cache['texts_loaded'] = true;
$cache['parameters'] = $cache['texts'] = [];
function mvAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function mvNear(float $actual, float $expected, float $epsilon, string $message): void { mvAssert(abs($actual - $expected) <= $epsilon, "$message: $actual vs $expected"); }
function mvTime(string $date): int { return T::fromDate(new DateTimeImmutable($date)); }
function mvReject(callable $operation, string $message): void {
    try { $operation(); } catch (Throwable) { return; }
    throw new RuntimeException($message);
}
$started = hrtime(true);
$ba = new AstronomyObserver(-34.6037, -58.3816, 'America/Argentina/Buenos_Aires', 25);
$provider = new P($ba); $search = new S($provider);
$fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/moon-visibility-reference.json'), true, 512, JSON_THROW_ON_ERROR);
$android = [
    [14.228783400128563, -22.84321373807805, 171.36785025929788, 0.994363389707247, 5236071.306831982, C::VISIBLE],
    [40.612314474518236, 43.008279787677594, 94.04229324554319, 0.5365645758020954, 46.1847753067451, C::VISIBLE],
    [16.015174725112857, 31.160904498628554, 130.1624960415857, 0.8232216788326301, 24.632224481419357, C::VISIBLE],
    [74.11939496572843, 70.4926944693135, 6.122878928827042, 0.0028674139391398623, 0.011129889471298941, C::NO_VISIBLE],
    [8.446497988730812, -6.763529405659199, 22.28149235042099, 0.0375239428122231, 75.0988972633531, C::VISIBLE],
];
// First compare ephemerides independently of contrast. These bounds describe this truncated
// provider's observed discrepancy; they are not a correction or a photometric tolerance.
foreach (array_slice($fixture['positions'], 0, 5) as $i => $row) {
    $time = mvTime($row['utc']); $m = $provider->position('moon', $time); $s = $provider->position('sun', $time);
    mvNear($m['altitudeDegrees'], $android[$i][0], 0.04, 'PHP/Android lunar altitude');
    mvNear($s['altitudeDegrees'], $android[$i][1], 0.003, 'PHP/Android solar altitude');
    mvNear(C::separation($s, $m), $android[$i][2], 0.04, 'PHP/Android topocentric separation');
    foreach (['sun', 'moon'] as $body) {
        $p = $provider->position($body, $time); $ref = $row[$body];
        mvNear($p['rightAscensionHours'], $ref['rightAscensionHours'], 0.004, 'Topocentric RA');
        mvNear($p['declinationDegrees'], $ref['declinationDegrees'], 0.04, 'Topocentric declination');
        mvNear($p['distanceKm'] / $ref['distanceKm'], 1, 0.0003, 'Topocentric distance');
        mvNear($p['angularDiameterDegrees'] / $ref['angularDiameterDegrees'], 1, 0.0003, 'Topocentric diameter');
    }
}
// Then isolate equations: reference-provider coordinates reproduce Android's margins/fractions.
foreach (array_slice($fixture['positions'], 0, 5) as $i => $row) {
    $e = C::evaluate(mvTime($row['utc']), $row['sun'], $row['moon']);
    mvNear($e['illuminatedFraction'], $android[$i][3], 1e-13, 'Topocentric fraction from reference ephemerides');
    mvNear($e['contrastMargin'] / $android[$i][4], 1.0, 1e-11, 'Exact transferred contrast equations');
    mvAssert($e['visibility'] === $android[$i][5], 'Reference category');
    $local = $search->evaluate(mvTime($row['utc']));
    mvAssert($local['visibility'] === $android[$i][5], 'Local category day/night/twilight');
}
foreach ([[1.999, 10, C::NO_VISIBLE], [2, .999, C::NO_VISIBLE], [2, 1, C::VISIBLE_EXPERIMENTADOS], [2, 1.999, C::VISIBLE_EXPERIMENTADOS], [2, 2, C::VISIBLE]] as [$height, $margin, $category]) mvAssert(C::category($height, $margin) === $category, 'Inclusive category boundary');
mvReject(fn() => C::category(NAN, 1), 'NaN must be an error');
$max = 0.0;
for ($second = 0; $second <= 7200; $second += 10) {
    $e = $search->evaluate(mvTime('2026-11-09T21:30:00Z') + $second * T::SECOND);
    mvAssert($e['visibility'] === C::NO_VISIBLE, 'No evening visibility on November 9');
    if ($e['moonAltitudeDegrees'] >= 2) $max = max($max, $e['contrastMargin']);
}
mvNear($max, 0.04102442846899723, 0.001, 'November 9 maximum margin');
$anchor = mvTime('2026-11-09T07:02:42.398Z');
$begin = hrtime(true); $result = $search->next($anchor); $cold = (hrtime(true) - $begin) / 1e6;
$op = $result['opportunity'];
mvAssert($op['startInclusive'] === mvTime('2026-11-10T22:30:42.398Z'), 'Android anchored opening');
mvAssert($op['endExclusive'] === mvTime('2026-11-10T23:57:12.398Z'), 'Android anchored closing');
mvAssert($op['atStart']['visibility'] === C::VISIBLE_EXPERIMENTADOS && $op['bestSample']['visibility'] === C::VISIBLE, 'Difficult first, then ordinary');
mvNear($op['bestSample']['contrastMargin'] / 368.98222556247663, 1, .005, 'Best margin discrepancy');
mvAssert($result['searchLimitExclusive'] === $anchor + 604800 * T::SECOND, 'Exact seven elapsed days');
$count = $provider->positionCalls; $search->next($anchor);
mvAssert($provider->positionCalls === $count, 'Repeated search reuses all positions');
$odeh9 = $search->crescentReference('2026-11-09');
mvAssert($odeh9['zone'] === 'C_OPTICAL_ONLY', 'November 9 Odeh C');
mvNear($odeh9['v'], 1.6304, .01, 'November 9 Odeh discrepancy');
mvAssert($op['odehReference']['zone'] === 'A_NAKED_EYE', 'November 10 Odeh A');
foreach (['2026-11-17', '2026-11-20'] as $day) mvAssert($search->crescentReference($day) === null, 'Odeh outside crescent domain');
$visible = $search->next(mvTime('2026-11-17T19:00:00Z'));
mvAssert($visible['opportunity']['startInclusive'] === $visible['current']['instant'] && $visible['opportunity']['atStart'] === $visible['current'], 'Already visible preserves exact now');
$changing = $search->next(mvTime('2026-11-10T22:33:00Z'));
mvAssert($changing['current']['visibility'] === C::VISIBLE_EXPERIMENTADOS, '19:33 difficult');
$change = $search->nextChange($changing);
mvAssert($change > mvTime('2026-11-10T22:33:00Z') && $change < mvTime('2026-11-10T22:40:00Z') && $search->evaluate($change)['visibility'] === C::VISIBLE, 'Full-category transition before 19:40');

class SyntheticVisibilityProvider extends P
{
    public int $lastTime = PHP_INT_MIN;
    public function __construct(AstronomyObserver $o, public int $origin, public float $halfWidth = 65, public bool $alwaysBelow = false) { parent::__construct($o); }
    public function position(string $body, int $time): array {
        $this->lastTime = max($this->lastTime, $time);
        $p = parent::position($body, $time);
        $p['rightAscensionHours'] = $body === 'sun' ? 0.0 : 6.0;
        $p['declinationDegrees'] = 0.0;
        $s = intdiv($time - $this->origin, 1_000_000) / 1000.0;
        $p['altitudeDegrees'] = $body === 'sun' ? -30.0 : ($this->alwaysBelow ? 1.99 : max(-80.0, 2 + ($this->halfWidth ** 2 - ($s - 155) ** 2) / 10000));
        return $p;
    }
    public function dailyEvents(string $date): array { return []; }
}
$origin = mvTime('2026-11-01T00:00:00Z');
foreach (range(0, 56, 7) as $offset) {
    $synthetic = new S(new SyntheticVisibilityProvider($ba, $origin));
    $r = $synthetic->next($origin + $offset * T::SECOND); $window = $r['opportunity'];
    mvAssert(abs($window['startInclusive'] - ($origin + 90 * T::SECOND)) <= 15 * T::SECOND, 'Short window starts inside invisible five-minute endpoints');
    mvAssert(abs($window['endExclusive'] - ($origin + 220 * T::SECOND)) <= 15 * T::SECOND, 'Short window end');
    $duration = ($window['endExclusive'] - $window['startInclusive']) / T::SECOND;
    mvAssert($duration >= 100 && $duration <= 150, 'Short window duration');
}
$base = $fixture['positions'][1]; $base['sun']['altitudeDegrees'] = -30.0; $previous = -INF;
for ($i = 0; $i <= 300; $i++) {
    $base['moon']['altitudeDegrees'] = 2 + $i / 100;
    $e = C::evaluate($origin, $base['sun'], $base['moon']);
    mvAssert($e['visibility'] === C::VISIBLE && $e['contrastMargin'] >= $previous, 'No additional penalty at low altitude');
    $previous = $e['contrastMargin'];
}
$below = new SyntheticVisibilityProvider($ba, $origin, 65, true);
$begin = hrtime(true); $none = (new S($below))->next($origin); $worst = (hrtime(true) - $begin) / 1e6;
mvAssert($none['opportunity'] === null && $below->lastTime === $origin + 604800 * T::SECOND - 1, 'Seven-day exhaustion samples end−1 ns');
$broken = new class($ba) extends P { public function position(string $body, int $time): array { throw new RuntimeException('provider unavailable'); } };
mvReject(fn() => (new S($broken))->next($origin), 'Provider errors must propagate');
mvReject(fn() => $search->next(T::MAX - 604800 * T::SECOND + 1), 'Do not silently shorten domain');
mvAssert(T::rounded(mvTime('2026-11-01T23:58:00Z')) === mvTime('2026-11-02T00:00:00Z'), 'Rounding crosses midnight');
mvAssert(T::rounded(-151 * T::SECOND) === -300 * T::SECOND && T::rounded(-150 * T::SECOND) === 0, 'Negative epoch rounding');
$ny = new DateTimeZone('America/New_York');
mvAssert(T::civil('2026-11-01', '01:30:00', $ny)->format('P') === '-04:00', 'Overlap chooses first occurrence');
mvAssert(T::civil('2026-03-08', '02:30:00', $ny)->format('H:i P') === '03:30 -04:00', 'Gap shifts local time forward');
$apia = new P(new AstronomyObserver(-13.8, -171.75, 'Pacific/Apia'));
mvAssert($apia->dailyEvents('2011-12-30') === [], 'Skipped civil day has no events');
$polar = new S(new P(new AstronomyObserver(89, 0, 'UTC')));
mvAssert($polar->crescentReference('2026-06-16') === null, 'Polar day has no invented Odeh events');
// Degenerate zero-width crescent retains infinite threshold logically and is not an error.
$zeroMoon = $fixture['positions'][1]['moon']; $zeroSun = $fixture['positions'][1]['sun'];
$zeroSun['rightAscensionHours'] = $zeroMoon['rightAscensionHours'] = 0.0;
$zeroSun['declinationDegrees'] = $zeroMoon['declinationDegrees'] = 0.0;
$zero = C::evaluate($origin, $zeroSun, $zeroMoon);
mvAssert($zero['contrastMargin'] === 0.0 && is_infinite($zero['thresholdContrast']) && $zero['visibility'] === C::NO_VISIBLE, 'Degenerate contrast');
// Reference's marginal Pacific window disappears with the existing truncated ephemerides.
// Preserve this diagnosed discrepancy, rather than adjusting contrast or switching providers.
$pacific = $fixture['positions'][5]; $pt = mvTime($pacific['utc']);
$pacSearch = new S(new P(new AstronomyObserver(-40, -155, 'Etc/GMT+10')));
mvNear(C::evaluate($pt, $pacific['sun'], $pacific['moon'])['contrastMargin'], 1.0060143525852, 1e-10, 'Reference marginal detection');
mvNear($pacSearch->evaluate($pt)['contrastMargin'], .9978796856060702, 1e-10, 'PHP marginal non-detection');
mvAssert($pacSearch->evaluate($pt)['visibility'] === C::NO_VISIBLE, 'Do not force a marginal window');
foreach ([[-34.6037,-58.3816,25,'America/Argentina/Buenos_Aires'],[51.4779,0,0,'Europe/London'],[-33.8688,151.2093,50,'Australia/Sydney'],[-.1807,-78.4678,2850,'America/Guayaquil']] as [$lat,$lon,$el,$zone]) {
    $s = new S(new P(new AstronomyObserver($lat,$lon,$zone,$el))); $seen = false;
    $start = mvTime('2026-11-20T00:00:00' . (new DateTimeImmutable('2026-11-20', new DateTimeZone($zone)))->format('P'));
    for ($hour = 0; $hour < 24; $hour++) {
        $e = $s->evaluate($start + $hour * 3600 * T::SECOND);
        mvAssert(is_finite($e['contrastMargin']) && $e['skyLuminanceCdPerSquareMeter'] > 0, 'Finite hemisphere results');
        if (S::visible($e)) { $seen = true; mvAssert($e['moonAltitudeDegrees'] >= 2, 'All visible above 2°'); }
    }
    mvAssert($seen, 'Each hemisphere has a visible sample');
}
printf("Moon visibility model: OK; anchored cold %.1f ms, full empty scan %.1f ms / %d position calls, total %.1f ms, peak %.1f MiB\n", $cold, $worst, $below->positionCalls, (hrtime(true)-$started)/1e6, memory_get_peak_usage(true)/1048576);
