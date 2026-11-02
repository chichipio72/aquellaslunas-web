<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/tonight.php';

function homeObservationalNightAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$timezone = 'America/Argentina/Buenos_Aires';
$location = ['latitude' => -34.6, 'longitude' => -58.4, 'timezone' => $timezone];
$windows = [
    '2026-08-27' => ['night' => ['start' => '2026-08-27T18:57:00-03:00', 'end' => '2026-08-28T06:52:00-03:00'], 'planets' => []],
    '2026-08-28' => ['night' => ['start' => '2026-08-28T18:58:00-03:00', 'end' => '2026-08-29T06:51:00-03:00'], 'planets' => []],
];
$requester = static fn(string $date, string $label): ?array => $windows[$date] ?? null;

$beforeDusk = astronomyTonightObservationalRequest($location, new DateTimeImmutable('2026-08-28T12:00:00-03:00'), 'summary', 'test', 1, $requester);
homeObservationalNightAssert($beforeDusk['date'] === '2026-08-28', 'Antes del anochecer no se eligió la próxima noche.');

$duringEvening = astronomyTonightObservationalRequest($location, new DateTimeImmutable('2026-08-28T23:30:00-03:00'), 'summary', 'test', 1, $requester);
homeObservationalNightAssert($duringEvening['date'] === '2026-08-28', 'Durante la noche se cambió la fecha observacional.');

$afterMidnight = astronomyTonightObservationalRequest($location, new DateTimeImmutable('2026-08-28T00:30:00-03:00'), 'summary', 'test', 1, $requester);
homeObservationalNightAssert($afterMidnight['date'] === '2026-08-27', 'Después de medianoche no se conservó la noche en curso.');

$afterDawn = astronomyTonightObservationalRequest($location, new DateTimeImmutable('2026-08-28T08:00:00-03:00'), 'summary', 'test', 1, $requester);
homeObservationalNightAssert($afterDawn['date'] === '2026-08-28', 'Después del crepúsculo matutino no se eligió la próxima noche.');

echo "Noche observacional de Inicio: OK\n";
