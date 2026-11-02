<?php

declare(strict_types=1);

require_once __DIR__ . '/editorial-configuration.php';
require_once __DIR__ . '/event-date-header.php';
require_once __DIR__ . '/event-type-configuration.php';

function homeEclipseVisibilityClassification(array $event): string
{
    $details = is_array($event['details'] ?? null) ? $event['details'] : [];
    $key = ($event['subtype'] ?? '') === 'solar_eclipse' ? 'solar_eclipse_local' : 'eclipse_local';
    $local = is_array($details[$key] ?? null) ? $details[$key] : [];
    return strtolower(trim((string) ($local['visibility_classification'] ?? '')));
}

function homeUpcomingVisibleEclipse(array $events, DateTimeImmutable $now, string $timezoneName, int $days): ?array
{
    $end = $now->modify('+' . max(1, $days) . ' days');
    $visible = [];
    foreach ($events as $event) {
        if (!is_array($event) || ($event['type'] ?? '') !== 'eclipse'
            || !astronomyEventVisibleOnSurface($event, ASTRONOMY_EVENT_SURFACE_TODAY)) continue;
        $classification = homeEclipseVisibilityClassification($event);
        if ($classification === '' || $classification === 'not_visible') continue;
        try {
            $date = (new DateTimeImmutable((string) ($event['datetime'] ?? '')))->setTimezone(new DateTimeZone($timezoneName));
        } catch (Throwable) {
            continue;
        }
        $details = is_array($event['details'] ?? null) ? $event['details'] : [];
        $localKey = ($event['subtype'] ?? '') === 'solar_eclipse' ? 'solar_eclipse_local' : 'eclipse_local';
        $local = is_array($details[$localKey] ?? null) ? $details[$localKey] : [];
        $visibleEnd = null;
        try {
            if (is_string($local['last_visible_instant'] ?? null) && trim($local['last_visible_instant']) !== '') {
                $visibleEnd = (new DateTimeImmutable($local['last_visible_instant']))->setTimezone(new DateTimeZone($timezoneName));
            }
        } catch (Throwable) {
            $visibleEnd = null;
        }
        $upcomingOrOngoing = astronomyEventIsFuture($date, $now) || ($visibleEnd !== null && $visibleEnd > $now);
        if ($upcomingOrOngoing && $date <= $end) $visible[] = ['event' => $event, 'date' => $date];
    }
    usort($visible, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);
    return $visible[0] ?? null;
}

function homeEclipseNoticeText(array $event, DateTimeImmutable $date, DateTimeImmutable $now): string
{
    $solar = ($event['subtype'] ?? '') === 'solar_eclipse';
    $details = is_array($event['details'] ?? null) ? $event['details'] : [];
    $globalKey = $solar ? 'solar_eclipse_global' : 'eclipse_global';
    $type = strtolower(trim((string) ($details[$globalKey]['global_type'] ?? '')));
    if ($solar) {
        $localType = homeEclipseVisibilityClassification($event);
        $type = match ($localType) {
            'visible_partial', 'partial' => 'partial',
            'visible_total', 'total' => 'total',
            'visible_annular', 'annular' => 'annular',
            'visible_hybrid', 'hybrid' => 'hybrid',
            default => $type,
        };
    }
    $typeLabel = match ($type) {
        'total' => 'total', 'partial' => 'parcial', 'annular' => 'anular',
        'hybrid' => 'híbrido', 'penumbral' => 'penumbral', default => '',
    };
    $subject = 'un eclipse' . ($typeLabel !== '' ? ' ' . $typeLabel : '') . ($solar ? ' de Sol' : ' de Luna');
    $values = ['eclipse' => $subject];
    $localKey = $solar ? 'solar_eclipse_local' : 'eclipse_local';
    $local = is_array($details[$localKey] ?? null) ? $details[$localKey] : [];
    try {
        $visibleStart = is_string($local['first_visible_instant'] ?? null) ? new DateTimeImmutable($local['first_visible_instant']) : null;
        $visibleEnd = is_string($local['last_visible_instant'] ?? null) ? new DateTimeImmutable($local['last_visible_instant']) : null;
    } catch (Throwable) {
        $visibleStart = $visibleEnd = null;
    }
    if ($visibleStart !== null && $visibleEnd !== null && $now >= $visibleStart && $now < $visibleEnd) {
        return astronomyEditorialText('home.eclipse.notice.today', $values + ['momento' => $solar ? 'Hoy' : 'Esta noche']);
    }
    $period = astronomyEventObservationalPeriod($date, $now);
    if ($period === 'tonight') {
        $moment = $solar && $date->format('Y-m-d') === $now->format('Y-m-d') ? 'Hoy' : 'Esta noche';
        return astronomyEditorialText('home.eclipse.notice.today', $values + ['momento' => $moment]);
    }
    if ($period === 'tomorrow') {
        return astronomyEditorialText('home.eclipse.notice.tomorrow', $values);
    }
    $days = (int) $now->setTime(0, 0)->diff($date->setTime(0, 0))->days;
    return astronomyEditorialText('home.eclipse.notice.future', $values + ['dias' => (string) $days]);
}
