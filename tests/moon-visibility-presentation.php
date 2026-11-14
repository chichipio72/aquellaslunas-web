<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/moon-visibility-presentation.php';
use AstronomyEngine\Facade\AstronomyObserver;
use AstronomyEngine\MoonVisibilityProvider as P;
use AstronomyEngine\MoonVisibilitySearch as S;
use AstronomyEngine\MoonVisibilityTime as T;

$cache = &astronomyEditorialCache();
$cache['parameters_loaded'] = $cache['texts_loaded'] = true;
$cache['parameters'] = $cache['texts'] = [];
function mvpAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$location = ['latitude' => -34.6037, 'longitude' => -58.3816, 'elevation_meters' => 25, 'timezone' => 'America/Argentina/Buenos_Aires'];
$path = tempnam(sys_get_temp_dir(), 'moon-visibility-test-');
try {
    $now = new DateTimeImmutable('2026-11-09T01:00:00-03:00');
    $r = moonVisibilityReading($now, $location, $path);
    mvpAssert($r['showBlock'] && $r['riseNote'] === 'NOT_THIS_PASS', 'Later-day opportunity must be shown');
    $view = moonVisibilityBlockPresentation($r, $location['timezone']);
    mvpAssert($view['interval'] === 'Mar 10 nov, de 19:30 a 20:55', 'Whole rounded local window');
    mvpAssert($view['detail'] === 'Difícil de distinguir al principio · Baja al oeste', 'Difficulty and real ephemeris position');
    $cost = $r['cost'];
    $hit = moonVisibilityReading($now->modify('+1 second'), $location, $path);
    mvpAssert($hit['cost']['cache'] === 'hit' && $hit['cost']['positions'] === 2, 'Refresh reuses prediction, reevaluating only now');
    mvpAssert($hit['current']['instant'] === T::fromDate($now->modify('+1 second')), 'Cache must not freeze the current state');
    mvpAssert($hit['opportunity'] === $r['opportunity'], 'No interpolated or rounded forecast');
    $secondPage = moonVisibilityReading($now->modify('+2 seconds'), $location, $path);
    mvpAssert(moonVisibilityBlockPresentation($secondPage, $location['timezone']) == $view, 'Home and Today share prediction/presentation');
    ob_start(); renderMoonVisibilityBlock($r, $location['timezone']); $html = ob_get_clean();
    mvpAssert(str_contains($html, 'PRÓXIMA VISIBILIDAD') && !str_contains($html, 'Observadores experimentados'), 'Shared renderer language');
    $summary = moonVisibilitySummary($r);
    mvpAssert(str_contains($summary, 'Su próxima salida no implica') && !preg_match('/\d{1,2}:\d{2}/', $summary), 'Upper rise warning is qualitative, without precise hours');
    $dusk = moonVisibilityReading(new DateTimeImmutable('2026-11-10T00:30:00-03:00'), $location, $path);
    mvpAssert($dusk['riseNote'] === 'DUSK' && $dusk['showBlock'], 'Same-day delayed visibility');
    $noon = moonVisibilityReading(new DateTimeImmutable('2026-11-10T12:30:00-03:00'), $location, $path);
    mvpAssert($noon['cost']['cache'] === 'hit' && $noon['showBlock'] && $noon['riseNote'] === null, 'Above-horizon wait remains visible without a stale rise note');
    $already = moonVisibilityReading(new DateTimeImmutable('2026-11-10T19:33:00-03:00'), $location, $path);
    mvpAssert(!$already['showBlock'] && moonVisibilityBlockPresentation($already, $location['timezone']) === null && $already['cost']['positions'] === 2, 'Already visible skips full search and block');
    $ordinaryRise = moonVisibilityReading(new DateTimeImmutable('2026-11-24T12:00:00-03:00'), $location, $path);
    mvpAssert(!$ordinaryRise['showBlock'], 'Normal climb to 2 degrees does not show the block');
    // Difficulty depends on the whole opportunity's categories, not phase or Odeh.
    $difficult = $r; $difficult['opportunity']['bestSample']['visibility'] = 'VISIBLE_EXPERIMENTADOS';
    mvpAssert(str_starts_with(moonVisibilityBlockPresentation($difficult, $location['timezone'])['detail'], 'Difícil de distinguir ·'), 'Entirely difficult window');
    $easy = $r; $easy['opportunity']['atStart']['visibility'] = 'VISIBLE';
    mvpAssert(moonVisibilityBlockPresentation($easy, $location['timezone'])['detail'] === 'Baja al oeste', 'Entirely ordinary window has no difficulty note');
    mvpAssert(moonVisibilityPosition(['moonAltitudeDegrees' => 10, 'moonAzimuthDegrees' => 45], ['moonAltitudeDegrees' => 12]) === 'Subiendo hacia noreste', 'Ascending real geometry');
    mvpAssert(moonVisibilityPosition(['moonAltitudeDegrees' => 65, 'moonAzimuthDegrees' => 90], ['moonAltitudeDegrees' => 64]) === 'Alta hacia este', 'High Moon toward east');
    mvpAssert(moonVisibilityPosition(['moonAltitudeDegrees' => 90, 'moonAzimuthDegrees' => null], ['moonAltitudeDegrees' => 89]) === 'Cerca del cenit', 'No undefined zenith direction');
    $brief = $r; $brief['opportunity']['endExclusive'] = $brief['opportunity']['startInclusive'] + 60 * T::SECOND;
    mvpAssert(str_contains(moonVisibilityBlockPresentation($brief, $location['timezone'])['interval'], 'Ventana breve'), 'Rounded equal times retain a short-window explanation');
    $cross = $r; $cross['opportunity']['startInclusive'] = T::fromDate(new DateTimeImmutable('2026-11-10T23:30:00-03:00'));
    $cross['opportunity']['endExclusive'] = T::fromDate(new DateTimeImmutable('2026-11-11T00:30:00-03:00'));
    mvpAssert(str_contains(moonVisibilityBlockPresentation($cross, $location['timezone'])['interval'], 'Mié 11 nov'), 'Cross-midnight window includes both dates');
    $tokyo = moonVisibilityBlockPresentation($r, 'Asia/Tokyo');
    mvpAssert(str_contains($tokyo['interval'], 'Mié 11 nov, de 07:30 a 08:55'), 'Presentation uses explicit IANA timezone');
    // Backwards simulation and every observer field invalidate the cache key.
    $back = moonVisibilityReading($now->modify('-1 second'), $location, $path);
    mvpAssert($back['cost']['cache'] === 'miss', 'Backwards time invalidates forecast');
    foreach ([['latitude' => -34.60370000001], ['longitude' => -58.38160000001], ['elevation_meters' => 26], ['timezone' => 'UTC']] as $change) {
        $different = moonVisibilityReading($now, array_replace($location, $change), $path);
        mvpAssert($different['cost']['cache'] === 'miss', 'Exact observer/elevation/zone cache identity');
    }
    file_put_contents($path, '{broken');
    $recovered = moonVisibilityReading($now, $location, $path);
    mvpAssert($recovered['cost']['cache'] === 'miss' && $recovered['showBlock'], 'Corrupt cache triggers a full, successful calculation');
    $degenerate = ['thresholdContrast' => INF];
    mvpAssert(moonVisibilityStorage(moonVisibilityStorage($degenerate), true) === $degenerate, 'Explicit JSON-safe infinite threshold');
    // Both actual templates use the same block, before the horizon component.
    foreach (['index.php', 'cielo-de-hoy.php'] as $file) {
        $source = file_get_contents(__DIR__ . '/../' . $file);
        mvpAssert(str_contains($source, 'astronomyMoonVisibilityReading($now, $location)'), 'Shared computation in ' . $file);
        mvpAssert(strpos($source, 'renderMoonVisibilityBlock(') < strpos($source, 'PRÓXIMA SALIDA Y PUESTA'), 'Block order in ' . $file);
    }
    printf("Moon visibility presentation/cache: OK; miss %.1f ms / %d positions, hit %.3f ms / %d positions\n", $cost['milliseconds'], $cost['positions'], $hit['cost']['milliseconds'], $hit['cost']['positions']);
} finally { unlink($path); }
