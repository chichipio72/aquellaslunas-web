<?php

declare(strict_types=1);
namespace AstronomyEngine;

use DateTimeImmutable;
use OutOfRangeException;

/** One-minute grid and integer-millisecond bisection, with shared evaluation/position caches. */
final class MoonVisibilitySearch
{
    private array $evaluations = [];
    public function __construct(public readonly MoonVisibilityProvider $provider) {}

    public function evaluate(int $time): array
    {
        return $this->evaluations[$time] ??= MoonVisibilityContrast::evaluate($time,
            $this->provider->position('sun', $time), $this->provider->position('moon', $time));
    }

    public static function visible(array $e): bool { return $e['visibility'] !== MoonVisibilityContrast::NO_VISIBLE; }

    private function transition(array $lo, array $hi, bool $fullCategory = false): array
    {
        while (intdiv($hi['instant'] - $lo['instant'], 1_000_000) > 15000) {
            $mid = $this->evaluate(MoonVisibilityTime::middle($lo['instant'], $hi['instant']));
            $same = $fullCategory ? $mid['visibility'] === $lo['visibility'] : self::visible($mid) === self::visible($lo);
            if ($same) $lo = $mid; else $hi = $mid;
        }
        return $hi;
    }

    public function next(int $time): array
    {
        $end = $time + 604800 * MoonVisibilityTime::SECOND;
        if ($time < MoonVisibilityTime::MIN || $end > MoonVisibilityTime::MAX) throw new OutOfRangeException('Full seven-day search outside provider range.');
        $current = $previous = $this->evaluate($time);
        $first = self::visible($current) ? $current : null;
        $best = $first;
        for ($cursor = $time + 60 * MoonVisibilityTime::SECOND; $cursor <= $end; $cursor += 60 * MoonVisibilityTime::SECOND) {
            $sample = $this->evaluate($cursor === $end ? $end - 1 : $cursor);
            if ($first === null && self::visible($sample)) {
                $first = $this->transition($previous, $sample); $best = $first;
            } elseif ($first !== null && !self::visible($sample)) {
                return $this->result($current, $first, $best, $this->transition($previous, $sample)['instant'], false, $end);
            }
            if ($first !== null && self::visible($sample) && $sample['contrastMargin'] > $best['contrastMargin']) $best = $sample;
            $previous = $sample;
        }
        return $first === null ? ['current' => $current, 'opportunity' => null, 'searchLimitExclusive' => $end]
            : $this->result($current, $first, $best, $end, true, $end);
    }

    private function result(array $current, array $first, array $best, int $last, bool $clipped, int $limit): array
    {
        $date = MoonVisibilityTime::date($first['instant'])->setTimezone($this->provider->observer->timezone)->format('Y-m-d');
        return ['current' => $current, 'searchLimitExclusive' => $limit, 'opportunity' => [
            'startInclusive' => $first['instant'], 'endExclusive' => $last,
            'visibleNow' => self::visible($current), 'atStart' => $first, 'bestSample' => $best,
            'endLimitedBySearch' => $clipped, 'odehReference' => $this->crescentReference($date),
        ]];
    }

    public function crescentReference(string $date): ?array
    {
        $o = $this->provider->observer;
        $noon = MoonVisibilityTime::civil($date, '12:00:00', $o->timezone);
        $time = MoonVisibilityTime::fromDate($noon);
        if ($time < MoonVisibilityTime::MIN || $time >= MoonVisibilityTime::MAX) return null;
        $waxing = $this->provider->waxing($time);
        $events = [];
        foreach ([-1, 0, 1] as $offset) {
            $dayDate = MoonVisibilityTime::civilDateOffset($date, $offset);
            $day = MoonVisibilityTime::civil($dayDate, '00:00:00', $o->timezone, true);
            if (MoonVisibilityTime::fromDate($day) < MoonVisibilityTime::MIN || MoonVisibilityTime::fromDate(MoonVisibilityTime::civil(MoonVisibilityTime::civilDateOffset($dayDate, 1), '00:00:00', $o->timezone, true)) > MoonVisibilityTime::MAX) continue;
            $events = array_merge($events, $this->provider->dailyEvents($dayDate));
        }
        $solar = array_values(array_filter($events, static fn($e) => $e['body'] === 'sun'
            && $e['direction'] === ($waxing ? 'SETTING' : 'RISING')
            && MoonVisibilityTime::date($e['instant'])->setTimezone($o->timezone)->format('Y-m-d') === $date));
        if (count($solar) !== 1) return null;
        $sun = $solar[0]['instant'];
        $lunar = array_values(array_filter($events, static fn($e) => $e['body'] === 'moon'
            && $e['direction'] === ($waxing ? 'SETTING' : 'RISING') && ($waxing ? $e['instant'] > $sun : $e['instant'] < $sun)));
        if ($lunar === []) return null;
        usort($lunar, static fn($a, $b) => $a['instant'] <=> $b['instant']);
        $moon = $waxing ? $lunar[0]['instant'] : $lunar[count($lunar) - 1]['instant'];
        $best = $sun + intdiv(intdiv($moon - $sun, 1_000_000) * 4, 9) * 1_000_000;
        $m = $this->provider->position('moon', $best); $s = $this->provider->position('sun', $best);
        $rho = MoonVisibilityContrast::separation($s, $m);
        $W = $m['angularDiameterDegrees'] * 30 * (1 - cos(deg2rad($rho)));
        $hm = $m['altitudeDegrees']; $hs = $s['altitudeDegrees'];
        if ($W <= 0 || $W > 1 || $hs < -18 || $hs > 0 || $hm < 0) return null;
        $arc = $hm - $hs;
        $v = $arc - (-0.1018 * $W * $W * $W + 0.7319 * $W * $W - 6.3226 * $W + 7.1651);
        return ['instant' => $best, 'arcOfVisionDegrees' => $arc, 'crescentWidthArcMinutes' => $W,
            'v' => $v, 'zone' => $v >= 5.65 ? 'A_NAKED_EYE' : ($v >= 2 ? 'B_OPTICAL_AND_POSSIBLY_NAKED_EYE' : ($v >= -0.96 ? 'C_OPTICAL_ONLY' : 'D_NOT_VISIBLE')), 'waxing' => $waxing];
    }

    public function nextChange(array $result): ?int
    {
        if (!self::visible($result['current'])) return $result['opportunity']['startInclusive'] ?? null;
        $o = $result['opportunity']; $end = $o['endExclusive']; $previous = $result['current'];
        $cursor = min($previous['instant'] + 60 * MoonVisibilityTime::SECOND, $end);
        while ($cursor <= $end && $cursor > $previous['instant']) {
            $e = $this->evaluate($cursor === $end && $o['endLimitedBySearch'] ? $end - 1 : $cursor);
            if ($e['visibility'] !== $previous['visibility']) return $this->transition($previous, $e, true)['instant'];
            if ($cursor === $end) break;
            $previous = $e; $cursor = min($cursor + 60 * MoonVisibilityTime::SECOND, $end);
        }
        return $o['endLimitedBySearch'] ? null : $end;
    }

    /** Android rise-note logic; the ordinary climb to 2° never creates a warning. */
    public function riseNote(array $result): ?string
    {
        $current = $result['current'];
        if ($current['moonAltitudeDegrees'] >= 0) return null;
        $o = $this->provider->observer;
        $day = MoonVisibilityTime::date($current['instant'])->setTimezone($o->timezone)->setTime(0, 0);
        $events = array_merge($this->provider->dailyEvents($day->format('Y-m-d')), $this->provider->dailyEvents($day->modify('+1 day')->format('Y-m-d')));
        $rises = array_values(array_filter($events, static fn($e) => $e['body'] === 'moon' && $e['direction'] === 'RISING' && $e['instant'] >= $current['instant']));
        usort($rises, static fn($a, $b) => $a['instant'] <=> $b['instant']);
        if ($rises === []) return null;
        $rise = $rises[0]['instant'];
        $riseDay = MoonVisibilityTime::date($rise)->setTimezone($o->timezone)->setTime(0, 0);
        $events = array_merge($events, $this->provider->dailyEvents($riseDay->modify('+1 day')->format('Y-m-d')));
        $sets = array_values(array_filter($events, static fn($e) => $e['body'] === 'moon' && $e['direction'] === 'SETTING' && $e['instant'] > $rise));
        usort($sets, static fn($a, $b) => $a['instant'] <=> $b['instant']);
        if ($sets === []) return null;
        $op = $result['opportunity'];
        if ($op === null || $op['startInclusive'] >= $sets[0]['instant']) return 'NOT_THIS_PASS';
        $previous = $rise; $time = min($previous + 60 * MoonVisibilityTime::SECOND, $op['startInclusive']);
        while ($time > $previous) {
            if ($this->evaluate($time)['moonAltitudeDegrees'] >= 2) {
                $left = $previous; $right = $time;
                while (intdiv($right - $left, 1_000_000) > 15000) {
                    $mid = MoonVisibilityTime::middle($left, $right);
                    if ($this->evaluate($mid)['moonAltitudeDegrees'] >= 2) $right = $mid; else $left = $mid;
                }
                if (self::visible($this->evaluate($right))) return null;
                break;
            }
            $previous = $time; $time = min($time + 60 * MoonVisibilityTime::SECOND, $op['startInclusive']);
        }
        $startDay = MoonVisibilityTime::date($op['startInclusive'])->setTimezone($o->timezone)->format('Y-m-d');
        if ($startDay > $riseDay->format('Y-m-d')) return 'TOMORROW';
        $hs = $op['atStart']['sunAltitudeDegrees'];
        if ($hs >= -18 && $hs <= 0) return $this->evaluate($op['startInclusive'] + 60 * MoonVisibilityTime::SECOND)['sunAltitudeDegrees'] > $hs ? 'DAWN' : 'DUSK';
        return $hs < -18 ? 'NIGHT' : 'LATER';
    }
}
