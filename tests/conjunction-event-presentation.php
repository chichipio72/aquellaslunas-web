<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/event-presentation.php';
require_once __DIR__ . '/../includes/calendar-event.php';

function conjunctionPresentationAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$base = [
    'type' => 'conjunction',
    'subtype' => 'jupiter',
    'title' => 'Conjunción Luna–Júpiter',
    'datetime' => '2026-09-08T14:00:00Z',
    'details' => [
        'object_name' => 'Júpiter',
        'separation_degrees' => 1.5,
        'both_above_horizon' => true,
    ],
];

$atMaximum = $base;
$atMaximum['details']['visibility_classification'] = 'visible_at_closest_approach';
$maximumPresentation = astronomyEventPresentation($atMaximum, 'America/Argentina/Buenos_Aires');
conjunctionPresentationAssert($maximumPresentation['show_time'] === true && $maximumPresentation['time_label'] === '11:00', 'El máximo visible no muestra su hora local.');
conjunctionPresentationAssert(str_contains($maximumPresentation['summary'], 'esa hora'), 'El máximo visible perdió su texto horario.');

$nearby = $base;
$nearby['details']['visibility_classification'] = 'visible_nearby';
$nearby['details']['best_visible_time'] = '2026-09-09T00:30:00Z';
$nearbyPresentation = astronomyEventPresentation($nearby, 'America/Argentina/Buenos_Aires');
$nearbyDate = astronomyEventPresentationDate($nearby, 'America/Argentina/Buenos_Aires');
conjunctionPresentationAssert($nearbyPresentation['show_time'] === false && $nearbyPresentation['time_label'] === '', 'La ventana observable expuso la hora del máximo invisible.');
conjunctionPresentationAssert($nearbyPresentation['summary'] === 'Podrán verse juntos durante la noche.', 'La ventana observable no usa su regla editorial.');
conjunctionPresentationAssert(!str_contains($nearbyPresentation['summary'], 'esa hora'), 'La ventana observable todavía refiere al máximo invisible.');
conjunctionPresentationAssert($nearbyDate?->format('Y-m-d H:i') === '2026-09-08 21:30', 'La fecha de presentación no usa la oportunidad observable local.');

$calendar = astronomyCalendarEventData($nearby, $nearbyPresentation, 'America/Argentina/Buenos_Aires', 'Buenos Aires', 'https://example.test/eventos.php');
conjunctionPresentationAssert(str_starts_with((string) ($calendar['start'] ?? ''), '2026-09-08T21:30:00'), 'El calendario presentó como observable el máximo invisible.');

$notObservable = $base;
$notObservable['details']['visibility_classification'] = 'not_observable';
$notObservablePresentation = astronomyEventPresentation($notObservable, 'America/Argentina/Buenos_Aires');
conjunctionPresentationAssert($notObservablePresentation['show_time'] === false, 'Una conjunción no observable mostró una hora de observación.');
conjunctionPresentationAssert($notObservablePresentation['summary'] === '' && $notObservablePresentation['explanation'] !== '', 'La conjunción no observable perdió su explicación administrable.');
conjunctionPresentationAssert(!str_contains($notObservablePresentation['explanation'], 'esa hora'), 'La conjunción no observable refiere a una hora de observación.');

echo "Presentación local de conjunciones: OK\n";
