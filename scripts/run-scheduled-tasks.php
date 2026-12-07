<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Independent shutdown task: runs even when another job exits with an error.
register_shutdown_function(static function (): void {
    try {
        require_once __DIR__ . '/update-comets.php';
        updateCometsIfDue();
    } catch (Throwable $error) {
        error_log('Optional comet scheduler unavailable [' . get_debug_type($error) . '].');
    }
});

require_once dirname(__DIR__) . '/includes/scheduled-tasks.php';

function scheduledTasksOutput(string $message): void
{
    fwrite(STDOUT, '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $message . PHP_EOL);
}

$startedAt = hrtime(true);
$nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$lock = null;
try {
    $lock = scheduledTaskAcquireLock();
    if ($lock === null) {
        try { scheduledTaskRecordLockSkip(getWebDatabaseConnection(), $nowUtc); }
        catch (Throwable $exception) { /* El lock sigue siendo una salida normal aunque el estado no pueda persistirse. */ }
        scheduledTasksOutput('Ejecución omitida: otra instancia conserva el lock.');
        exit(0);
    }
    // Independent private publication cycle; failures never block reminders or FCM.
    try {
        require_once dirname(__DIR__) . '/includes/widget-photo-publications.php';
        $publicationDb = getWebDatabaseConnection();
        if (widgetPublicationsReady($publicationDb)) {
            (new WidgetPhotoPublications($publicationDb))->tick();
            $publicationDb->exec("INSERT INTO scheduled_task_status (task_name,last_started_at,last_finished_at,last_success_at,last_status,last_error) VALUES ('widget_photo_publications',UTC_TIMESTAMP(),UTC_TIMESTAMP(),UTC_TIMESTAMP(),'success',NULL) ON DUPLICATE KEY UPDATE last_started_at=VALUES(last_started_at),last_finished_at=VALUES(last_finished_at),last_success_at=VALUES(last_success_at),last_status='success',last_error=NULL");
        }
    } catch (Throwable $error) {
        error_log('Widget photo publication scheduler unavailable [' . get_debug_type($error) . '].');
    }
    // La cola de comentarios no depende del éxito de migraciones/jobs ajenos.
    try {
        require_once dirname(__DIR__) . '/includes/android-comments/fcm.php';
        commentsScheduledFcmCycle(getWebDatabaseConnection());
    } catch (Throwable $error) {
        error_log('Comments FCM scheduler unavailable [type=' . get_debug_type($error) . '].');
    }
    $registry = require __DIR__ . '/migrations/registry.php';
    if (!is_array($registry)) throw new RuntimeException('El registro de migraciones no es válido.');
    $result = scheduledTaskRun(
        getWebDatabaseConnection(),
        $registry,
        static fn(PDO $connection, DateTimeImmutable $clock): array =>
            astronomyPushRunReminderCycle($connection, $clock, false),
        $nowUtc
    );
    if ($result['migrations']['applied'] !== []) {
        scheduledTasksOutput('Migraciones aplicadas: ' . implode(', ', $result['migrations']['applied']) . '.');
    }
    if ($result['migrations']['manual_pending'] !== []) {
        scheduledTasksOutput('Migraciones manuales pendientes: '
            . implode(', ', $result['migrations']['manual_pending']) . '.');
    }
    $summary = $result['notifications']['summary'];
    $elapsedMs = max(0, (int) round((hrtime(true) - $startedAt) / 1000000));
    scheduledTasksOutput('OK: pruebas ' . $summary['tests_processed'] . ', avisos evaluados '
        . $summary['evaluated'] . ', envíos ' . $summary['sent'] . ', omisiones ' . $summary['skipped']
        . ', errores ' . $summary['errors'] . ', duración ' . $elapsedMs . ' ms.');
} catch (Throwable $exception) {
    $elapsedMs = max(0, (int) round((hrtime(true) - $startedAt) / 1000000));
    scheduledTasksOutput('ERROR: ' . astronomyWebPushSanitizeError($exception->getMessage())
        . ' Duración ' . $elapsedMs . ' ms.');
    exit(1);
} finally {
    if (is_resource($lock)) scheduledTaskReleaseLock($lock);
}
