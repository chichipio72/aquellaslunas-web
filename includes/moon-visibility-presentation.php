<?php

declare(strict_types=1);

require_once __DIR__ . '/api-client.php';
require_once __DIR__ . '/editorial-configuration.php';
require_once __DIR__ . '/home-sky.php';

use AstronomyEngine\Facade\AstronomyObserver;
use AstronomyEngine\MoonVisibilityContrast as LunarContrast;
use AstronomyEngine\MoonVisibilityProvider as LunarProvider;
use AstronomyEngine\MoonVisibilitySearch as LunarSearch;
use AstronomyEngine\MoonVisibilityTime as LunarTime;

/** JSON-safe storage, with infinity represented explicitly only for the degenerate threshold. */
function moonVisibilityStorage(array $value, bool $restore = false): array
{
    foreach ($value as $key => $item) {
        if (is_array($item)) $value[$key] = moonVisibilityStorage($item, $restore);
        elseif ($key === 'thresholdContrast' && !$restore && is_float($item) && is_infinite($item)) {
            $value[$key] = null; $value['thresholdContrastInfinite'] = true;
        }
    }
    if ($restore && ($value['thresholdContrastInfinite'] ?? false)) {
        $value['thresholdContrast'] = INF; unset($value['thresholdContrastInfinite']);
    }
    return $value;
}

/**
 * Cache a forecast with its ORIGINAL grid anchor, not rounded ephemerides or a fabricated next(now).
 * Re-evaluate now on every request. Reuse only while still before its first opportunity and within
 * the same civil day; visible/current transitions and backwards simulated clocks invalidate reuse.
 * The raw Search::next remains exact for every supplied instant. The view reuses a prediction
 * (boundaries have the documented <=15s grid resolution), rather than running a new grid on refresh.
 */
function moonVisibilityReading(DateTimeImmutable $now, array $location, ?string $cachePath = null): array
{
    $started = hrtime(true);
    $observer = new AstronomyObserver((float) $location['latitude'], (float) $location['longitude'], $location['timezone'], (float) ($location['elevation_meters'] ?? 0));
    $provider = new LunarProvider($observer);
    $search = new LunarSearch($provider);
    $time = LunarTime::fromDate($now);
    if ($time < LunarTime::MIN || $time + 604800 * LunarTime::SECOND > LunarTime::MAX) throw new OutOfRangeException('Full visibility search outside supported range.');
    $ownerParameters=['instant'=>$now->format('Y-m-d\\TH:i:s.uP'),'observer'=>aquellosCielosObserverPayload($observer)];
    $ownerCurrent=aquellosCielosOwnerOperation('visibility-evaluate',$ownerParameters,12);
    $current=is_array($ownerCurrent['current']??null)?moonVisibilityStorage($ownerCurrent['current'],true):$search->evaluate($time);
    $ownerPositions=(int)($ownerCurrent['positions']??0);
    if (LunarSearch::visible($current)) {
        return ['current' => $current, 'opportunity' => null, 'riseNote' => null, 'showBlock' => false,
            'cost' => ['cache' => 'current_visible', 'positions' => $provider->positionCalls+$ownerPositions, 'milliseconds' => (hrtime(true) - $started) / 1e6]];
    }
    static $version;
    if ($version === null) {
        $files = [__FILE__];
        foreach (['MoonVisibilityTime', 'MoonVisibilityProvider', 'MoonVisibilityContrast', 'MoonVisibilitySearch', 'MeeusLunarCalculator', 'MeeusSolarPositionCalculator', 'LunarPosition', 'SolarPosition', 'Facade/AstronomyObserver'] as $class) $files[] = dirname(__DIR__) . '/astronomy-engine/src/' . $class . '.php';
        $version = hash('sha256', implode('', array_map('hash_file', array_fill(0, count($files), 'sha256'), $files)) . timezone_version_get());
    }
    $zoneRules = json_encode($observer->timezone->getTransitions(intdiv(LunarTime::MIN, LunarTime::SECOND), intdiv(LunarTime::MAX, LunarTime::SECOND)), JSON_THROW_ON_ERROR);
    $key = hash('sha256', $version . ($ownerCurrent['model_fingerprint']??'transition') . $zoneRules . bin2hex(pack('E3', $observer->latitudeDegrees, $observer->longitudeDegrees, $observer->elevationMeters)) . $observer->timezone->getName());
    $cachePath ??= sys_get_temp_dir() . '/aquellas-lunas-moon-visibility-' . substr(hash('sha256', dirname(__DIR__)), 0, 16) . '.json';
    $handle = is_link($cachePath) ? false : @fopen($cachePath, 'c+');
    $locked = $handle !== false && flock($handle, LOCK_EX);
    $entries = []; $cached = false;
    try {
        if ($locked) {
            @chmod($cachePath, 0600);
            $stat = fstat($handle);
            if ($stat['size'] <= 4 * 1024 * 1024) {
                $decoded = json_decode(stream_get_contents($handle), true);
                if (is_array($decoded)) $entries = $decoded;
            }
        }
        $entry = $entries[$key] ?? null;
        if (is_array($entry) && ($entry['computedAt'] ?? PHP_INT_MAX) <= $time
            && ($entry['validUntil'] ?? 0) > $time && ($entry['expiresAt'] ?? 0) > time()) {
            $reading = moonVisibilityStorage($entry['reading'], true);
            $cached = true;
        } else {
            $ownerReading=aquellosCielosOwnerOperation('visibility-reading',$ownerParameters,20);
            if(is_array($ownerReading)&&isset($ownerReading['current'])){
                $reading=moonVisibilityStorage($ownerReading,true);$ownerPositions+=(int)($reading['positions']??0);unset($reading['positions']);
                if($reading['opportunity']!==null&&isset($reading['positionProbe']))$reading['positionText']=moonVisibilityPosition($reading['opportunity']['atStart'],$reading['positionProbe']);unset($reading['positionProbe']);
            }else{
            $reading = $search->next($time);
            try { $reading['riseNote'] = $search->riseNote($reading); }
            catch (Exception) { $reading['riseNote'] = null; }
            $reading['showBlock'] = moonVisibilityShouldShow($reading, $search);
            if ($reading['opportunity'] !== null) {
                $op = $reading['opportunity'];
                $probe = min($op['startInclusive'] + 300 * LunarTime::SECOND, $op['endExclusive'] - 1);
                $reading['positionText'] = moonVisibilityPosition($op['atStart'], $search->evaluate($probe));
            }
            }
            $midnight = LunarTime::fromDate($now->setTimezone($observer->timezone)->setTime(0, 0)->modify('+1 day'));
            // No-result forecasts retain their original search limit; no rolling seven-day claim.
            $until = min($midnight, $reading['opportunity']['startInclusive'] ?? $midnight);
            $entries[$key] = ['computedAt' => $time, 'validUntil' => $until, 'expiresAt' => time() + 86400,
                'reading' => moonVisibilityStorage($reading)];
            if ($locked) {
                foreach ($entries as $k => $e) if (($e['expiresAt'] ?? 0) <= time()) unset($entries[$k]);
                uasort($entries, static fn($a, $b) => ($b['expiresAt'] ?? 0) <=> ($a['expiresAt'] ?? 0));
                $entries = array_slice($entries, 0, 128, true);
                $json = json_encode($entries, JSON_THROW_ON_ERROR);
                rewind($handle); ftruncate($handle, 0); fwrite($handle, $json); fflush($handle);
            }
        }
    } finally {
        if ($handle !== false) { if ($locked) flock($handle, LOCK_UN); fclose($handle); }
    }
    $reading['current'] = $current;
    if ($current['moonAltitudeDegrees'] >= 0) $reading['riseNote'] = null;
    $reading['cost'] = ['cache' => $cached ? 'hit' : 'miss', 'positions' => $provider->positionCalls+$ownerPositions, 'milliseconds' => (hrtime(true) - $started) / 1e6];
    return $reading;
}

/** Compare with the actual first crossing of 2°, not an arbitrary number of minutes after rise. */
function moonVisibilityShouldShow(array $reading, LunarSearch $search): bool
{
    $op = $reading['opportunity']; $current = $reading['current'];
    if (LunarSearch::visible($current) || $op === null || $op['endLimitedBySearch']) return false;
    if ($current['moonAltitudeDegrees'] >= 2) return true; // Already high enough, contrast delays observation.
    $zone = $search->provider->observer->timezone;
    $day = LunarTime::date($current['instant'])->setTimezone($zone)->setTime(0, 0);
    $events = array_merge($search->provider->dailyEvents($day->format('Y-m-d')), $search->provider->dailyEvents($day->modify('+1 day')->format('Y-m-d')));
    $rises = array_values(array_filter($events, static fn($e) => $e['body'] === 'moon' && $e['direction'] === 'RISING' && $e['instant'] >= $current['instant']));
    usort($rises, static fn($a, $b) => $a['instant'] <=> $b['instant']);
    $rise = $current['moonAltitudeDegrees'] >= 0 ? $current['instant'] : ($rises[0]['instant'] ?? null);
    if ($rise === null) return false;
    $start = $op['startInclusive'];
    if (LunarTime::date($start)->setTimezone($zone)->format('Y-m-d') > LunarTime::date($rise)->setTimezone($zone)->format('Y-m-d')) return true;
    $lo = $rise;
    for ($hi = min($lo + 60 * LunarTime::SECOND, $start); $hi > $lo; $hi = min($lo + 60 * LunarTime::SECOND, $start)) {
        if ($search->evaluate($hi)['moonAltitudeDegrees'] >= 2) {
            while (intdiv($hi - $lo, 1_000_000) > 15000) {
                $mid = LunarTime::middle($lo, $hi);
                if ($search->evaluate($mid)['moonAltitudeDegrees'] >= 2) $hi = $mid; else $lo = $mid;
            }
            // Two bisections each resolve only to 15s: compare brackets with that resolution.
            return $start - $hi > 15 * LunarTime::SECOND && !LunarSearch::visible($search->evaluate($hi));
        }
        $lo = $hi;
    }
    return false;
}

function moonVisibilityPosition(array $start, array $later): string
{
    $az = $start['moonAzimuthDegrees'];
    if ($az === null) return 'Cerca del cenit';
    $direction = homeMoonDirection((float) $az);
    $height = $start['moonAltitudeDegrees'];
    if ($later['moonAltitudeDegrees'] > $height) return 'Subiendo hacia ' . $direction;
    if ($height < astronomyEditorialNumber('home.altitude.low_max')) return 'Baja al ' . $direction;
    if ($height >= astronomyEditorialNumber('home.altitude.medium_max')) return 'Alta hacia ' . $direction;
    return 'Descendiendo hacia ' . $direction;
}

function moonVisibilityBlockPresentation(array $reading, string $timezone): ?array
{
    if (!($reading['showBlock'] ?? false) || ($reading['opportunity'] ?? null) === null) return null;
    $op = $reading['opportunity']; $zone = new DateTimeZone($timezone);
    $start = LunarTime::date(LunarTime::rounded($op['startInclusive']))->setTimezone($zone);
    $end = LunarTime::date(LunarTime::rounded($op['endExclusive']))->setTimezone($zone);
    $week = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    $months = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $dateLabel = static fn(DateTimeImmutable $date) => $week[(int) $date->format('w')] . ' ' . $date->format('j') . ' ' . $months[(int) $date->format('n')];
    $interval = $dateLabel($start) . ', de ' . $start->format('H:i') . ' a '
        . ($start->format('Y-m-d') === $end->format('Y-m-d') ? '' : $dateLabel($end) . ', ') . $end->format('H:i');
    if ($start == $end) $interval .= ' · Ventana breve';
    $difficulty = $op['atStart']['visibility'] === LunarContrast::VISIBLE_EXPERIMENTADOS
        ? ($op['bestSample']['visibility'] === LunarContrast::VISIBLE ? 'Difícil de distinguir al principio' : 'Difícil de distinguir') : '';
    return ['interval' => $interval, 'detail' => implode(' · ', array_filter([$difficulty, $reading['positionText'] ?? ''])),
        'start' => $start, 'end' => $end];
}

/** Shared semantic, compact component inside both existing lunar cards. */
function renderMoonVisibilityBlock(?array $reading, string $timezone): void
{
    if ($reading === null || ($view = moonVisibilityBlockPresentation($reading, $timezone)) === null) return;
    ?>
    <div class="moon-next-visibility" aria-label="Próxima visibilidad de la Luna">
        <p class="eyebrow">PRÓXIMA VISIBILIDAD</p>
        <p class="moon-next-visibility__interval"><?= htmlspecialchars($view['interval'], ENT_QUOTES, 'UTF-8') ?><span class="visually-hidden">, horarios aproximados</span></p>
        <?php if ($view['detail'] !== ''): ?><p class="moon-next-visibility__detail"><?= htmlspecialchars($view['detail'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    </div>
    <?php
}

function moonVisibilitySummary(array $reading): string
{
    $e = $reading['current'];
    if ($e['moonAltitudeDegrees'] <= 0) {
        $text = astronomyEditorialText('home.moon.below');
        if (($reading['riseNote'] ?? null) !== null) $text .= ' ' . astronomyEditorialText('moon.observation.rise_note');
        return $text;
    }
    if ($e['visibility'] === LunarContrast::NO_VISIBLE) return astronomyEditorialText('moon.observation.difficult');
    if ($e['visibility'] === LunarContrast::VISIBLE_EXPERIMENTADOS) return astronomyEditorialText('moon.observation.experienced');
    return astronomyEditorialText('moon.observation.' . ($e['sunAltitudeDegrees'] >= 0 ? 'day' : ($e['sunAltitudeDegrees'] > -6 ? 'twilight' : 'night')));
}
