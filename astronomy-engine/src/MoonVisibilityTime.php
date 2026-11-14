<?php

declare(strict_types=1);
namespace AstronomyEngine;

use DateTimeImmutable;
use DateTimeZone;

/** Integer nanoseconds retain end−1 ns and the search grid without float epoch arithmetic. */
final class MoonVisibilityTime
{
    public const SECOND = 1_000_000_000;
    public const MIN = -2208988800 * self::SECOND;
    public const MAX = 4133980800 * self::SECOND;

    public static function fromDate(DateTimeImmutable $date): int
    {
        return (int) $date->format('U') * self::SECOND + (int) $date->format('u') * 1000;
    }

    public static function date(int $time): DateTimeImmutable
    {
        $seconds = self::floorDiv($time, self::SECOND);
        $micro = intdiv($time - $seconds * self::SECOND, 1000);
        return DateTimeImmutable::createFromFormat('U.u', sprintf('%d.%06d', $seconds, $micro))->setTimezone(new DateTimeZone('UTC'));
    }

    public static function floorDiv(int $n, int $d): int
    {
        $q = intdiv($n, $d);
        return $n < 0 && $n % $d !== 0 ? $q - 1 : $q;
    }

    /** Java atZone: first overlap offset, shift a gap; start-of-day uses first valid instant. */
    public static function civil(string $date, string $clock, DateTimeZone $zone, bool $startOfDay = false): DateTimeImmutable
    {
        $wall = new DateTimeImmutable($date . ' ' . $clock, new DateTimeZone('UTC'));
        $stamp = $wall->getTimestamp();
        $transitions = $zone->getTransitions($stamp - 172800, $stamp + 172800);
        if ($transitions === false) return new DateTimeImmutable($date . ' ' . $clock, $zone);
        $matches = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $offset) {
            $candidate = (new DateTimeImmutable('@' . ($stamp - $offset)))->setTimezone($zone);
            if ($candidate->format('Y-m-d H:i:s') === $wall->format('Y-m-d H:i:s')) $matches[] = $candidate;
        }
        if ($matches !== []) {
            usort($matches, static fn($a, $b) => $a->getTimestamp() <=> $b->getTimestamp());
            return $matches[0];
        }
        $previous = $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            $offset = $transition['offset']; $t = $transition['ts'];
            if ($offset > $previous && $stamp >= $t + $previous && $stamp < $t + $offset) {
                return (new DateTimeImmutable('@' . ($startOfDay ? $t : $stamp - $previous)))->setTimezone($zone);
            }
            $previous = $offset;
        }
        throw new \RuntimeException('Civil time cannot be resolved.');
    }

    public static function civilDateOffset(string $date, int $days): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    public static function rounded(int $time): int
    {
        return self::floorDiv(self::floorDiv($time, self::SECOND) + 150, 300) * 300 * self::SECOND;
    }

    public static function middle(int $lo, int $hi): int
    {
        return $lo + intdiv(intdiv($hi - $lo, 1_000_000), 2) * 1_000_000;
    }
}
