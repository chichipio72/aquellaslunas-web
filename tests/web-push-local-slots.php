<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/scripts/migrations/create-web-push-local-slots.php';
require_once dirname(__DIR__) . '/includes/web-push-device-config.php';

function slotsAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

// SQLite only: never call getWebDatabaseConnection() from this test.
final class SlotsTestDatabase extends PDO
{
    public function __construct() { parent::__construct('sqlite::memory:', null, null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $query), $options);
    }
}

$db = new SlotsTestDatabase();
$db->exec('CREATE TABLE web_push_notification_types (
    notification_type TEXT PRIMARY KEY, display_name TEXT, description TEXT, available INTEGER, admin_only INTEGER,
    title_template TEXT, body_template TEXT, target_url TEXT, default_schedule_mode TEXT, default_lead_minutes INTEGER,
    default_delivery_time TEXT, default_delivery_day_offset INTEGER, default_quiet_policy TEXT, sort_order INTEGER)');
$db->exec('CREATE TABLE web_push_notification_preferences (subscription_id INTEGER, notification_type TEXT,
    enabled INTEGER, schedule_mode TEXT, lead_minutes INTEGER, delivery_local_time TEXT, delivery_day_offset INTEGER,
    quiet_policy TEXT, parameters_json TEXT, PRIMARY KEY(subscription_id,notification_type))');
$db->exec('CREATE TABLE web_push_notification_log (id INTEGER PRIMARY KEY AUTOINCREMENT, subscription_id INTEGER,
    notification_type TEXT, event_key TEXT, event_time_utc TEXT, notification_time_utc TEXT, status TEXT,
    decision_reason TEXT, attempted_at TEXT, sent_at TEXT, error_message TEXT, title_sent TEXT, body_sent TEXT,
    target_url_sent TEXT, UNIQUE(subscription_id,notification_type,event_key,event_time_utc))');
foreach (['web-push-notification-types.sql', 'web-push-astronomy-event-types.sql'] as $file) {
    $sql = file_get_contents(dirname(__DIR__) . '/scripts/migrations/' . $file);
    $db->exec(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', substr($sql, strpos($sql, 'INSERT IGNORE'))));
}
$insert = $db->prepare('INSERT INTO web_push_notification_preferences VALUES(?,?,?,?,?,?,?,?,?)');
foreach (['eclipse' => -1, 'lunar_conjunction' => 0] as $type => $offset) {
    foreach (range(1, 7) as $id) {
        $insert->execute([$id, $type, $id === 1 ? 0 : 1, 'fixed_local_time', null, '08:00:00', $offset,
            'postpone', json_encode(astronomyPushDefaultParameters($type))]);
    }
}
$db->exec("UPDATE web_push_notification_preferences SET delivery_local_time='09:00:00' WHERE subscription_id=2");
$db->exec("UPDATE web_push_notification_preferences SET delivery_day_offset=-3 WHERE subscription_id=3");
$db->exec("UPDATE web_push_notification_preferences SET quiet_policy='ignore' WHERE subscription_id=4");
$db->exec("UPDATE web_push_notification_preferences SET parameters_json='{\"custom\":true}' WHERE subscription_id=5");
$db->exec("UPDATE web_push_notification_preferences SET schedule_mode='before_event', lead_minutes=30 WHERE subscription_id=6");
$db->exec("UPDATE web_push_notification_types SET title_template='Título administrado' WHERE notification_type='lunar_conjunction'");
$before = $db->query('SELECT * FROM web_push_notification_preferences WHERE subscription_id BETWEEN 2 AND 6 ORDER BY subscription_id,notification_type')->fetchAll();
$otherTypes = $db->query("SELECT * FROM web_push_notification_types WHERE notification_type IN ('moonrise','satellite_transit','test') ORDER BY notification_type")->fetchAll();
runWebPushLocalSlotsMigration($db);
$first = $db->query('SELECT * FROM web_push_notification_types ORDER BY notification_type')->fetchAll();
$firstPreferences = $db->query('SELECT * FROM web_push_notification_preferences ORDER BY subscription_id,notification_type')->fetchAll();
runWebPushLocalSlotsMigration($db);
slotsAssert($first === $db->query('SELECT * FROM web_push_notification_types ORDER BY notification_type')->fetchAll(), 'Catálogo no idempotente.');
slotsAssert($firstPreferences === $db->query('SELECT * FROM web_push_notification_preferences ORDER BY subscription_id,notification_type')->fetchAll(), 'Preferencias no idempotentes.');
slotsAssert($before === $db->query('SELECT * FROM web_push_notification_preferences WHERE subscription_id BETWEEN 2 AND 6 ORDER BY subscription_id,notification_type')->fetchAll(), 'Se perdió una personalización.');
foreach ($otherTypes as &$other) $other['default_local_slots_json'] = null;
unset($other);
slotsAssert($otherTypes === $db->query("SELECT * FROM web_push_notification_types WHERE notification_type IN ('moonrise','satellite_transit','test') ORDER BY notification_type")->fetchAll(), 'Cambió otro tipo.');
slotsAssert($db->query("SELECT title_template FROM web_push_notification_types WHERE notification_type='lunar_conjunction'")->fetchColumn() === 'Título administrado', 'Cambió título personalizado.');
slotsAssert((int) $db->query('SELECT enabled FROM web_push_notification_preferences WHERE subscription_id=1 LIMIT 1')->fetchColumn() === 0, 'Se activó una preferencia.');
slotsAssert($db->query('SELECT schedule_mode FROM web_push_notification_preferences WHERE subscription_id=1 LIMIT 1')->fetchColumn() === 'fixed_local_slots', 'No migró default desactivado.');
$db->exec("UPDATE web_push_notification_types SET default_schedule_mode='fixed_local_time', default_delivery_time='09:00:00', default_delivery_day_offset=-1, default_local_slots_json=NULL WHERE notification_type='eclipse'");
$customCatalog = astronomyPushNotificationType($db, 'eclipse');
runWebPushLocalSlotsMigration($db);
slotsAssert($customCatalog === astronomyPushNotificationType($db, 'eclipse'), 'Cambió programación personalizada del catálogo.');

$preference = ['schedule_mode' => 'fixed_local_slots', 'parameters_json' => '{"local_slots":["08:00","20:00"]}', 'quiet_policy' => 'postpone'];
$device = ['timezone' => 'America/Argentina/Buenos_Aires', 'quiet_hours_enabled' => 0,
    'quiet_start_local' => '23:00', 'quiet_end_local' => '07:00'];
$zone = new DateTimeZone($device['timezone']);
foreach (['01:36' => '2026-10-23 20:00', '03:13' => '2026-10-23 20:00', '07:28' => '2026-10-23 20:00',
    '08:01' => '2026-10-24 08:00', '15:44' => '2026-10-24 08:00', '19:59' => '2026-10-24 08:00',
    '20:01' => '2026-10-24 20:00', '08:00' => '2026-10-23 20:00', '20:00' => '2026-10-24 08:00'] as $time => $expected) {
    $event = new DateTimeImmutable('2026-10-24 ' . $time, $zone);
    $notice = astronomyPushScheduledNotificationTime($event, $preference, $device);
    slotsAssert($notice->getTimezone()->getName() === 'UTC', 'La salida no es UTC.');
    slotsAssert($notice->setTimezone($zone)->format('Y-m-d H:i') === $expected && $notice < $event, 'Turno incorrecto: ' . $time);
}
$event = new DateTimeImmutable('2027-01-01 01:36', $zone);
slotsAssert(astronomyPushScheduledNotificationTime($event, $preference, $device)->setTimezone($zone)->format('Y-m-d H:i') === '2026-12-31 20:00', 'Cambio de año.');
$tokyo = array_replace($device, ['timezone' => 'Asia/Tokyo']);
slotsAssert(astronomyPushScheduledNotificationTime(new DateTimeImmutable('2026-10-24 08:01', new DateTimeZone('Asia/Tokyo')), $preference, $tokyo)->format('Y-m-d H:i') === '2026-10-23 23:00', 'Timezone distinta.');
$summer = array_replace($device, ['timezone' => 'America/New_York']);
slotsAssert(astronomyPushScheduledNotificationTime(new DateTimeImmutable('2026-03-08 08:01', new DateTimeZone($summer['timezone'])), $preference, $summer)->format('H:i') === '12:00', 'Cambio DST.');
slotsAssert(astronomyPushScheduledNotificationTime(new DateTimeImmutable('2026-10-24 15:00', $zone),
    array_replace($preference, ['parameters_json' => '{"local_slots":["10:00","22:00"]}']), $device)->setTimezone($zone)->format('H:i') === '10:00', 'Turnos configurables.');
foreach ([null, '[]', '["25:00"]', '["08:00","08:00"]'] as $invalid) {
    try { astronomyPushLocalSlots($invalid); throw new LogicException('Turnos inválidos aceptados.'); }
    catch (InvalidArgumentException) {}
}
$event = new DateTimeImmutable('2026-10-24 15:44', $zone);
$normalQuiet = array_replace($device, ['quiet_hours_enabled' => 1, 'quiet_start_local' => '07:00', 'quiet_end_local' => '09:00']);
$decision = astronomyPushLongSchedule($event, $preference, $normalQuiet);
slotsAssert($decision['effective']->setTimezone($zone)->format('H:i') === '09:00', 'Silencio normal.');
$nightQuiet = array_replace($device, ['quiet_hours_enabled' => 1, 'quiet_start_local' => '19:00', 'quiet_end_local' => '07:00']);
$decision = astronomyPushLongSchedule(new DateTimeImmutable('2026-10-24 07:28', $zone), $preference, $nightQuiet);
slotsAssert($decision['effective']->setTimezone($zone)->format('Y-m-d H:i') === '2026-10-24 07:00', 'Postergación nocturna válida.');
slotsAssert(astronomyPushLongSchedule(new DateTimeImmutable('2026-10-24 03:13', $zone), $preference, $nightQuiet)['effective'] === null, 'Postergación posterior al evento.');
slotsAssert(astronomyPushLongSchedule(new DateTimeImmutable('2026-10-24 07:00', $zone), $preference, $nightQuiet)['effective'] === null, 'Postergación coincidente con evento.');
$previewEvent = new DateTimeImmutable('2026-10-24 07:28', $zone);
$previewResolver = static fn(array $d, DateTimeImmutable $now): array => [['event_key' => 'preview',
    'event_time_utc' => astronomyPushUtc($previewEvent), 'event_time_local' => $previewEvent]];
$previewPreference = $preference + ['notification_type' => 'lunar_conjunction', 'display_name' => 'Conjunción', 'available' => 1, 'enabled' => 1];
$preview = astronomyPushAdminUpcomingEvents($nightQuiet, [$previewPreference], $previewEvent->modify('-12 hours'), $previewResolver)[0];
slotsAssert($preview['effective_time_utc']->setTimezone($zone)->format('H:i') === '07:00', 'La vista previa no muestra hora efectiva.');
$blockedPreview = astronomyPushAdminUpcomingEvents(array_replace($nightQuiet, ['quiet_end_local' => '08:00']),
    [$previewPreference], $previewEvent->modify('-12 hours'), $previewResolver)[0];
slotsAssert($blockedPreview['effective_time_utc'] === null && $blockedPreview['skip_reason'] === 'notice_not_before_event', 'La vista previa promete una entrega imposible.');
$tooLong = array_replace($nightQuiet, ['quiet_end_local' => '09:00']);
slotsAssert(astronomyPushLongSchedule(new DateTimeImmutable('2026-10-24 07:28', $zone), $preference, $tooLong)['effective'] === null, 'Postergación inválida.');
$longPreference = array_replace($preference, ['parameters_json' => '{"local_slots":["08:00"]}']);
slotsAssert(astronomyPushLongSchedule(new DateTimeImmutable('2026-10-25 07:28', $zone), $longPreference,
    array_replace($normalQuiet, ['quiet_start_local' => '07:00', 'quiet_end_local' => '21:00']))['reason'] === 'postponement_limit', 'Límite 12 horas.');

$type = astronomyPushNotificationType($db, 'lunar_conjunction');
$configured = $device + $preference + ['subscription_id' => 7, 'notification_type' => 'lunar_conjunction',
    'latitude' => -34.5, 'longitude' => -58.5, 'device_name' => 'Prueba', 'location_name' => 'Prueba', 'notification_type_config' => $type];
$event = new DateTimeImmutable('2026-10-24 01:36', $zone);
$events = static fn(array $d, DateTimeImmutable $now): array => [['event_key' => 'moon:test', 'event_time_utc' => astronomyPushUtc($event), 'event_time_local' => $event, 'object_name' => 'Venus', 'separation' => '1°']];
$sends = 0;
$sender = static function () use (&$sends): array { $sends++; return ['success' => 1, 'failed' => 0]; };
$now = astronomyPushScheduledNotificationTime($event, $preference, $device)->modify('+1 minute');
$firstRun = astronomyPushProcess($db, [$configured], $now, false, $events, $sender);
$secondRun = astronomyPushProcess($db, [$configured], $now->modify('+1 minute'), false, $events, $sender);
slotsAssert($firstRun['sent'] === 1 && $secondRun['deduplicated'] === 1 && $sends === 1, 'Deduplicación o envío por turno.');
$late = astronomyPushProcess($db, [$configured], $event->modify('+1 second'), false, $events, $sender);
slotsAssert($late['sent'] === 0 && $sends === 1, 'Se envió después del evento.');
$postponedDevice = array_replace($configured, $nightQuiet, ['subscription_id' => 8]);
$postponedEvents = static fn(array $d, DateTimeImmutable $now): array => [['event_key' => 'postponed',
    'event_time_utc' => astronomyPushUtc($previewEvent), 'event_time_local' => $previewEvent,
    'object_name' => 'Venus', 'separation' => '1°']];
$postponedRun = astronomyPushProcess($db, [$postponedDevice], astronomyPushUtc(new DateTimeImmutable('2026-10-24 07:01', $zone)),
    false, $postponedEvents, $sender);
slotsAssert($postponedRun['sent'] === 1 && $sends === 2, 'No se envió después de una postergación válida.');
$blockedDevice = array_replace($postponedDevice, ['subscription_id' => 9, 'quiet_end_local' => '08:00']);
$blockedRun = astronomyPushProcess($db, [$blockedDevice], astronomyPushUtc(new DateTimeImmutable('2026-10-24 08:01', $zone)),
    false, $postponedEvents, $sender);
slotsAssert($blockedRun['sent'] === 0 && $sends === 2, 'Se envió con postergación posterior al evento.');
foreach (['moonrise' => 15, 'satellite_transit' => 60, 'test' => 0] as $code => $minutes) {
    $catalog = astronomyPushNotificationType($db, $code);
    slotsAssert($catalog['default_schedule_mode'] === 'before_event' && (int) $catalog['default_lead_minutes'] === $minutes, 'Default alterado: ' . $code);
    if ($code === 'test') continue; // Las pruebas administrativas usan su programador propio, sin anticipación.
    slotsAssert(astronomyPushScheduledNotificationTime($event, ['schedule_mode' => 'before_event', 'lead_minutes' => $minutes], $device) == astronomyPushUtc($event)->modify('-' . $minutes . ' minutes'), 'Antes del evento alterado: ' . $code);
    $otherDevice = array_replace($configured, ['subscription_id' => 10, 'notification_type' => $code,
        'notification_type_config' => $catalog, 'schedule_mode' => 'before_event', 'lead_minutes' => $minutes,
        'quiet_policy' => 'omit', 'parameters_json' => null]);
    $transport = null;
    $otherSender = static function (array $d, array $message, array $options) use (&$transport): array {
        $transport = $options;
        return ['success' => 1, 'failed' => 0];
    };
    $otherRun = astronomyPushProcess($db, [$otherDevice], astronomyPushUtc($event)->modify('-' . $minutes . ' minutes'),
        false, $events, $otherSender);
    slotsAssert($otherRun['sent'] === 1, 'Procesamiento alterado: ' . $code);
    slotsAssert($transport === ($code === 'moonrise' ? ['TTL' => 900, 'urgency' => 'high'] : ['TTL' => 300, 'urgency' => 'normal']), 'Transporte alterado: ' . $code);
}
slotsAssert(str_contains(astronomyPushScheduleDescription($preference), '08:00 o 20:00'), 'Resumen de turnos.');
$publicTypes = astronomyPushPublicNotificationTypes($db, 7);
$publicConjunction = array_values(array_filter($publicTypes, static fn(array $row): bool => $row['notification_type'] === 'lunar_conjunction'))[0];
slotsAssert(str_contains(astronomyPushScheduleDescription($publicConjunction), '08:00 o 20:00'), 'El contrato público perdió la programación del dispositivo.');
$adminType = astronomyPushNotificationType($db, 'lunar_conjunction');
astronomyPushSaveNotificationType($db, 'lunar_conjunction', array_replace($adminType,
    ['default_local_slots_json' => '["18:00","06:00"]']));
slotsAssert(astronomyPushNotificationType($db, 'lunar_conjunction')['default_local_slots_json'] === '["06:00","18:00"]', 'No se guardaron turnos administrados.');
runWebPushLocalSlotsMigration($db);
slotsAssert(astronomyPushNotificationType($db, 'lunar_conjunction')['default_local_slots_json'] === '["06:00","18:00"]', 'La migración pisó nuevos turnos personalizados.');
slotsAssert(str_contains(astronomyPushScheduleDescription($publicConjunction), '08:00 o 20:00'), 'Una preferencia perdió sus turnos propios.');
echo "OK local slots: selección, zonas, silencio, migración aislada, personalizaciones y deduplicación\n";
