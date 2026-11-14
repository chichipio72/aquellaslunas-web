<?php

declare(strict_types=1);
namespace AstronomyEngine;

use AstronomyEngine\Facade\AstronomyObserver;
use DateTimeImmutable;
use OutOfRangeException;

/** Adapter of the existing Meeus engine, geometric centres and topocentric distances. */
class MoonVisibilityProvider
{
    private MeeusLunarCalculator $moon;
    private MeeusSolarPositionCalculator $sun;
    private array $positions = [];
    private array $days = [];
    public int $positionCalls = 0;

    public function __construct(public readonly AstronomyObserver $observer)
    {
        $this->moon = new MeeusLunarCalculator();
        $this->sun = new MeeusSolarPositionCalculator();
    }

    public function position(string $body, int $time): array
    {
        if ($time < MoonVisibilityTime::MIN || $time >= MoonVisibilityTime::MAX) throw new OutOfRangeException('Moon visibility datetime outside provider range.');
        if (!in_array($body, ['sun', 'moon'], true)) throw new \InvalidArgumentException('Unsupported visibility body.');
        $key = $body . ':' . $time;
        if (isset($this->positions[$key])) return $this->positions[$key];
        $o = $this->observer;
        $date = MoonVisibilityTime::date($time);
        $p = ($body === 'moon' ? $this->moon : $this->sun)->calculate($date, $o->latitudeDegrees, $o->longitudeDegrees, $o->elevationMeters);
        $this->positionCalls++;
        $distance = $body === 'moon' ? $p->distanceKilometers : $p->earthSunDistanceKilometers();
        // Subtract the WGS84 observer from the geocentric equatorial vector.
        // The existing calculators return geocentric RA/Dec, not topocentric RA/Dec.
        $jd = 2440587.5 + (float) $date->format('U.u') / 86400.0;
        $t = ($jd - 2451545.0) / 36525.0;
        $sidereal = 280.46061837 + 360.98564736629 * ($jd - 2451545.0)
            + 0.000387933 * $t * $t - $t * $t * $t / 38710000.0;
        $lat = deg2rad($o->latitudeDegrees);
        $u = atan(0.99664719 * tan($lat));
        $h = $o->elevationMeters / 6378140.0;
        $rc = cos($u) + $h * cos($lat);
        $rs = 0.99664719 * sin($u) + $h * sin($lat);
        $theta = deg2rad(fmod($sidereal + $o->longitudeDegrees, 360.0));
        $ra = deg2rad($p->rightAscensionDegrees);
        $dec = deg2rad($p->declinationDegrees);
        $x = $distance * cos($dec) * cos($ra) - 6378.14 * $rc * cos($theta);
        $y = $distance * cos($dec) * sin($ra) - 6378.14 * $rc * sin($theta);
        $z = $distance * sin($dec) - 6378.14 * $rs;
        $d = sqrt($x * $x + $y * $y + $z * $z);
        $position = [
            'rightAscensionHours' => fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0) / 15.0,
            'declinationDegrees' => rad2deg(atan2($z, hypot($x, $y))),
            'distanceKm' => $d,
            'altitudeDegrees' => $p->altitudeDegrees,
            'azimuthDegrees' => abs(cos(deg2rad($p->altitudeDegrees))) <= 1e-12 ? null : $p->azimuthDegrees,
            'angularDiameterDegrees' => rad2deg(2 * asin(($body === 'moon' ? 1737.4 : 695700.0) / $d)),
        ];
        if ($body === 'moon') $position['waxing'] = $p->cycleAngleDegrees < 180;
        return $this->positions[$key] = $position;
    }

    public function waxing(int $time): bool
    {
        return $this->position('moon', $time)['waxing'];
    }

    /** All upper-limb crossings in a civil day, Android radius/refraction contract. */
    public function dailyEvents(string $date): array
    {
        if (isset($this->days[$date])) return $this->days[$date];
        $startDate = MoonVisibilityTime::civil($date, '00:00:00', $this->observer->timezone, true);
        $start = MoonVisibilityTime::fromDate($startDate);
        $end = MoonVisibilityTime::fromDate(MoonVisibilityTime::civil(MoonVisibilityTime::civilDateOffset($date, 1), '00:00:00', $this->observer->timezone, true));
        if ($start < MoonVisibilityTime::MIN || $end > MoonVisibilityTime::MAX) throw new OutOfRangeException('Civil day outside provider range.');
        $events = [];
        foreach (['sun', 'moon'] as $body) {
            if ($start === $end) continue;
            $left = $start;
            $previous = $this->horizon($body, $left);
            for ($right = min($left + 300 * MoonVisibilityTime::SECOND, $end); $right > $left;) {
                $value = $this->horizon($body, min($right, $end - 1));
                if (($previous < 0) !== ($value < 0)) {
                    $lo = $left; $hi = min($right, $end - 1); $negative = $previous < 0;
                    while ($hi - $lo > 50_000_000) {
                        $mid = MoonVisibilityTime::middle($lo, $hi);
                        if (($this->horizon($body, $mid) < 0) === $negative) $lo = $mid;
                        else $hi = $mid;
                    }
                    $root = (int) round(($lo + ($hi - $lo) / 2) / 1_000_000, 0, PHP_ROUND_HALF_EVEN) * 1_000_000;
                    if ($root >= $start && $root < $end) $events[] = ['body' => $body, 'direction' => $value > $previous ? 'RISING' : 'SETTING', 'instant' => $root];
                }
                $left = $right; $previous = $value;
                $right = min($left + 300 * MoonVisibilityTime::SECOND, $end);
            }
        }
        usort($events, static fn($a, $b) => $a['instant'] <=> $b['instant']);
        return $this->days[$date] = $events;
    }

    private function horizon(string $body, int $time): float
    {
        $p = $this->position($body, $time);
        $temperature = 288.15 - 0.0065 * $this->observer->elevationMeters;
        $pressure = 101325 * (288.15 / $temperature) ** -5.25577;
        $density = ($pressure / $temperature) / (101325 / 288.15);
        return $p['altitudeDegrees'] + rad2deg(asin(($body === 'moon' ? 1738.1 : 695700.0) / $p['distanceKm'])) + (34 / 60) * $density;
    }
}
