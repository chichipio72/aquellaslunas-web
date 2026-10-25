<?php

declare(strict_types=1);

/** Normalized local clock slots, independent of provider/event kind. */
function astronomyPushLocalSlots(mixed $value): array
{
    if (is_string($value)) $value = json_decode($value, true);
    if (!is_array($value) || !array_is_list($value) || count($value) < 1 || count($value) > 24) {
        throw new InvalidArgumentException('Indicá entre uno y 24 turnos locales.');
    }
    foreach ($value as $time) {
        if (!is_string($time) || preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $time) !== 1) {
            throw new InvalidArgumentException('Cada turno debe tener formato HH:MM.');
        }
    }
    if (count(array_unique($value)) !== count($value)) throw new InvalidArgumentException('Los turnos no pueden repetirse.');
    sort($value, SORT_STRING);
    return $value;
}

function astronomyPushScheduleSlots(array $preference): array
{
    $parameters = astronomyPushValidateParametersJson($preference['parameters_json'] ?? null) ?? [];
    return astronomyPushLocalSlots($parameters['local_slots'] ?? $preference['default_local_slots_json'] ?? null);
}

function astronomyPushScheduleDescription(array $configuration): string
{
    $mode = $configuration['schedule_mode'] ?? $configuration['default_schedule_mode'] ?? '';
    if ($mode === 'fixed_local_slots') {
        try { $slots = astronomyPushScheduleSlots($configuration); }
        catch (InvalidArgumentException) { return 'Revisá la configuración de los turnos locales.'; }
        return 'Se avisa en el turno anterior al evento: ' . implode(' o ', $slots) . ' (hora local).';
    }
    if ($mode === 'before_event') return 'Se avisa ' . (int) ($configuration['lead_minutes'] ?? $configuration['default_lead_minutes'] ?? 0) . ' minutos antes del evento.';
    $time = substr((string) ($configuration['delivery_local_time'] ?? $configuration['default_delivery_time'] ?? ''), 0, 5);
    $offset = (int) ($configuration['delivery_day_offset'] ?? $configuration['default_delivery_day_offset'] ?? 0);
    return 'Se avisa a las ' . $time . ($offset === 0 ? ' del día del evento.' : ($offset === -1 ? ' del día anterior.' : ' con desplazamiento de ' . $offset . ' días.'));
}

/** Long-anticipation types: same decision for processing and administrative preview. */
function astronomyPushLongSchedule(DateTimeImmutable $eventUtc, array $preference, array $device): array
{
    $nominal = astronomyPushScheduledNotificationTime($eventUtc, $preference, $device);
    $effective = $nominal;
    $quiet = astronomyPushIsQuietAt($nominal, $device);
    $policy = $preference['quiet_policy'] ?? 'omit';
    $reason = null;
    if ($quiet && $policy === 'postpone') {
        $effective = astronomyPushQuietEnd($nominal, $device);
        if ($effective->getTimestamp() - $nominal->getTimestamp() > 12 * 3600) $reason = 'postponement_limit';
    }
    if ($effective >= $eventUtc) $reason = 'notice_not_before_event';
    if ($quiet && $policy === 'omit') $reason = 'quiet_hours';
    return ['nominal' => $nominal, 'effective' => $reason === null ? $effective : null,
        'quiet' => $quiet, 'reason' => $reason];
}
