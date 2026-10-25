<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/web-push-astronomy.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function webPushLocalSlotsLegacySchedule(array $row, string $prefix, int $offset): bool
{
    return in_array($row[$prefix . 'schedule_mode'] ?? '', ['fixed_local_time', 'fixed_time'], true)
        && ($row[$prefix . 'lead_minutes'] ?? null) === null
        && in_array($row[$prefix === '' ? 'delivery_local_time' : 'default_delivery_time'] ?? '', ['08:00', '08:00:00'], true)
        && (int) ($row[$prefix . 'delivery_day_offset'] ?? 999) === $offset
        && ($row[$prefix . 'quiet_policy'] ?? '') === 'postpone';
}

function runWebPushLocalSlotsMigration(PDO $connection): void
{
    $sqlite = $connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $columns = $sqlite
        ? array_column($connection->query('PRAGMA table_info(web_push_notification_types)')->fetchAll(PDO::FETCH_ASSOC), 'name')
        : $connection->query('SHOW COLUMNS FROM web_push_notification_types')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('default_local_slots_json', $columns, true)) {
        $connection->exec('ALTER TABLE web_push_notification_types ADD COLUMN default_local_slots_json TEXT NULL');
    }
    $ownsTransaction = !$connection->inTransaction();
    if ($ownsTransaction) $connection->beginTransaction();
    try {
        foreach (['eclipse' => -1, 'lunar_conjunction' => 0] as $type => $offset) {
            $query = $connection->prepare('SELECT * FROM web_push_notification_types WHERE notification_type=?' . ($sqlite ? '' : ' FOR UPDATE'));
            $query->execute([$type]);
            $catalog = $query->fetch(PDO::FETCH_ASSOC);
            if (is_array($catalog) && webPushLocalSlotsLegacySchedule($catalog, 'default_', $offset)
                && $catalog['default_local_slots_json'] === null) {
                $update = $connection->prepare("UPDATE web_push_notification_types SET default_schedule_mode='fixed_local_slots', "
                    . "default_local_slots_json=?, default_lead_minutes=NULL, default_delivery_time=NULL, default_delivery_day_offset=0 "
                    . 'WHERE notification_type=?');
                $update->execute(['["08:00","20:00"]', $type]);
                $replacements = $type === 'eclipse' ? [
                    'description' => ['Aviso a las 08:00 del día anterior para eclipses visibles desde tu ubicación.', 'Eclipses visibles desde tu ubicación.'],
                    'title_template' => ['Eclipse mañana', 'Se acerca un eclipse'],
                    'body_template' => ['Mañana habrá un {eclipse_type} visible desde {location_name}. Máximo previsto a las {event_time}.',
                        'Habrá un {eclipse_type} visible desde {location_name} el {event_date}. Máximo previsto a las {event_time}.'],
                ] : [
                    'description' => ['Aviso a las 08:00 del día para encuentros Luna-planeta de hasta 3°.', 'Encuentros Luna-planeta de hasta 3°.'],
                    'title_template' => ['Conjunción cercana esta noche', 'Conjunción cercana'],
                    'body_template' => ['La Luna y {object_name} estarán a {separation} en el cielo de {location_name}.',
                        'La Luna y {object_name} estarán a {separation} en el cielo de {location_name} el {event_date}, a las {event_time}.'],
                ];
                foreach ($replacements as $column => [$old, $new]) {
                    $statement = $connection->prepare('UPDATE web_push_notification_types SET ' . $column
                        . '=? WHERE notification_type=? AND ' . $column . '=?');
                    $statement->execute([$new, $type, $old]);
                }
            }
            $query = $connection->prepare('SELECT * FROM web_push_notification_preferences WHERE notification_type=?' . ($sqlite ? '' : ' FOR UPDATE'));
            $query->execute([$type]);
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $preference) {
                if (!webPushLocalSlotsLegacySchedule($preference, '', $offset)) continue;
                // Valores históricos congelados: no depender de futuros defaults del proveedor.
                $defaults = $type === 'eclipse' ? ['kinds' => ['solar', 'lunar']] : ['maximum_separation_deg' => 3.0];
                try { $stored = astronomyPushValidateParametersJson($preference['parameters_json']) ?? []; }
                catch (InvalidArgumentException) { continue; }
                if (array_replace($defaults, $stored) != $defaults) continue;
                $defaults['local_slots'] = ['08:00', '20:00'];
                $update = $connection->prepare("UPDATE web_push_notification_preferences SET schedule_mode='fixed_local_slots', "
                    . 'lead_minutes=NULL, delivery_local_time=NULL, delivery_day_offset=0, parameters_json=? '
                    . 'WHERE subscription_id=? AND notification_type=?');
                $update->execute([json_encode($defaults, JSON_THROW_ON_ERROR), $preference['subscription_id'], $type]);
            }
        }
        if ($ownsTransaction) $connection->commit();
    } catch (Throwable $exception) {
        if ($ownsTransaction && $connection->inTransaction()) $connection->rollBack();
        throw $exception;
    }
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    runWebPushLocalSlotsMigration(getWebDatabaseConnection());
    echo "Turnos locales Web Push actualizados.\n";
}
