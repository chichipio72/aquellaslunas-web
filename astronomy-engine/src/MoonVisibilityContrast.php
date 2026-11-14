<?php

declare(strict_types=1);
namespace AstronomyEngine;

use RuntimeException;

/** Exact scalar model transferred from Android; see docs/visibilidad-lunar-transferencia.md §4–5. */
final class MoonVisibilityContrast
{
    public const NO_VISIBLE = 'NO_VISIBLE';
    public const VISIBLE_EXPERIMENTADOS = 'VISIBLE_EXPERIMENTADOS';
    public const VISIBLE = 'VISIBLE';

    public static function separation(array $sun, array $moon): float
    {
        $vector = static function (array $p): array {
            $a = deg2rad($p['rightAscensionHours'] * 15); $d = deg2rad($p['declinationDegrees']);
            return [cos($d) * cos($a), cos($d) * sin($a), sin($d)];
        };
        $u = $vector($sun); $v = $vector($moon);
        $x = $u[1] * $v[2] - $u[2] * $v[1];
        $y = $u[2] * $v[0] - $u[0] * $v[2];
        $z = $u[0] * $v[1] - $u[1] * $v[0];
        return rad2deg(atan2(sqrt($x * $x + $y * $y + $z * $z), $u[0] * $v[0] + $u[1] * $v[1] + $u[2] * $v[2]));
    }

    public static function airMass(float $height): float
    {
        if ($height < 0) return 40.0;
        $s = sin(deg2rad($height));
        return 1 / ($s + 0.025 * exp(-11 * $s));
    }

    private static function flux(float $magnitude): float { return 10 ** (-0.4 * $magnitude); }

    public static function category(float $height, float $margin): string
    {
        if (!is_finite($height) || !is_finite($margin)) throw new RuntimeException('Non-finite lunar visibility.');
        return $height < 2.0 || $margin < 1.0 ? self::NO_VISIBLE : ($margin < 2.0 ? self::VISIBLE_EXPERIMENTADOS : self::VISIBLE);
    }

    public static function evaluate(int $time, array $sun, array $moon): array
    {
        $R = $sun['distanceKm']; $d = $moon['distanceKm'];
        $rho = self::separation($sun, $moon);
        $r = sqrt($R * $R + $d * $d - 2 * $R * $d * cos(deg2rad($rho)));
        $alpha = rad2deg(acos(max(-1.0, min(1.0, ($d - $R * cos(deg2rad($rho))) / $r))));
        $f = (1 + cos(deg2rad($alpha))) / 2;
        $hm = $moon['altitudeDegrees']; $hs = $sun['altitudeDegrees'];
        $h0 = max($hm, 0.0); $p = max($rho, 0.25); $k = 0.25;
        $x = self::airMass($h0);
        $Tm = self::flux($k * $x); $Ts = self::flux($k * self::airMass($hs));
        $F = 6.2e7 / ($p ** 2) + 10 ** (6.15 - $p / 40.0) + 10 ** 5.36 * (1.06 + cos(deg2rad($p)) ** 2);
        $K = 1e-5 / (M_PI * 1.11e-15);
        $BD = self::flux(-26.74 + 11.05 + 43.27) * (1 - $Tm) * ($F * $Ts + 440000.0 * (1 - $Ts));
        $BT = self::flux(-26.74 + 11.05 + 32.5 - $hs - (90.0 - $h0) / (360.0 * $k)) * (100.0 / $p) * (1 - $Tm);
        $z = deg2rad(90.0 - $h0);
        $BN = (136e-5 / M_PI) * (0.4 + 0.6 / sqrt(1 - 0.96 * sin($z) ** 2)) * self::flux($k * ($x - 1));
        $B = $BN + min($BD, $BT) * $K;
        $D = deg2rad($moon['angularDiameterDegrees']); $W = $D * $f;
        $L = 0.0; $threshold = INF; $margin = 0.0; $width = 0.0;
        if ($W > 1e-12) {
            $mV = -12.73 + 0.026 * $alpha + 4e-9 * $alpha ** 4 + 5 * log10($d / 384400.0);
            $E = 2.54e-6 * self::flux($mV + $k * self::airMass(max($hm, 0.0)));
            $omega = M_PI * $D * $D / 4 * $f;
            $L = $E / $omega;
            $A = M_PI / 4 * min($D, 7 * $W) * $W;
            $width = rad2deg($W) * 60;
            $u = $B ** -0.25;
            $ricco = (sqrt(5.949e-8 * $u * $u - 2.389e-7 * $u + 2.459e-7) + 4.120e-4 * $u - 4.225e-4) ** 2;
            $Cinf = sqrt(9.606e-6 * $u * $u - 4.112e-5 * $u + 5.019e-5) + 4.837e-3 * $u - 4.884e-3;
            $logB = log10($B); $upperQ = 1.146 - 0.0885 * log10(3.4);
            $q = $B < 0.193 ? 0.6 : ($B < 3.4
                ? 0.6 + ($upperQ - 0.6) * ($logB - log10(0.193)) / (log10(3.4) - log10(0.193))
                : 1.146 - 0.0885 * $logB);
            $Clab = (($ricco / $A) ** $q + $Cinf ** $q) ** (1 / $q);
            $threshold = 2 * $Clab;
            $margin = $L / $B / $threshold;
        }
        foreach ([$hm, $hs, $rho, $B, $L, $margin] as $value) {
            if (!is_finite($value)) throw new RuntimeException('Non-finite lunar visibility evaluation.');
        }
        return [
            'instant' => $time, 'visibility' => self::category($hm, $margin),
            'moonAltitudeDegrees' => $hm, 'sunAltitudeDegrees' => $hs,
            'moonAzimuthDegrees' => $moon['azimuthDegrees'],
            'sunMoonSeparationDegrees' => $rho, 'illuminatedFraction' => $f,
            'crescentWidthArcMinutes' => $width, 'skyLuminanceCdPerSquareMeter' => $B,
            'lunarLuminanceCdPerSquareMeter' => $L, 'thresholdContrast' => $threshold,
            'contrastMargin' => $margin,
        ];
    }
}
