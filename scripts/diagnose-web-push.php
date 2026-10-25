<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once dirname(__DIR__) . '/includes/web-push-astronomy.php';

function pushDiagnosticAssertIdentity(string $host, array $identity): void
{
    if ($host !== '167.250.5.107' || ($identity['server_name'] ?? '') !== 'roma.mariadb'
        || ($identity['database_name'] ?? '') !== 'aquellaslunascom_web') {
        throw new RuntimeException('Identidad inesperada: diagnóstico de producción abortado.');
    }
}

function pushDiagnosticRead(PDO $connection, string $sql, array $parameters = []): array
{
    $statement = $connection->prepare($sql);
    $statement->execute($parameters);
    return $statement->fetchAll();
}

function pushDiagnosticMain(array $arguments): int
{
    $supportId = astronomyPushNormalizeSupportId($arguments[1] ?? '');
    if ($supportId === null || count($arguments) !== 2) {
        fwrite(STDERR, "Uso: php scripts/diagnose-web-push.php AL-XXXXXXXX\n");
        return 2;
    }
    $connection = null;
    try {
        $config = loadWebDatabaseConfig();
        // Nunca sustituir silenciosamente el host configurado por otro servidor.
        if ($config['host'] !== '167.250.5.107') {
            fwrite(STDOUT, json_encode(['logical_host' => $config['host']]) . PHP_EOL);
            throw new RuntimeException('Host inesperado: diagnóstico de producción abortado antes de conectar.');
        }
        $connection = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'], $config['port'], $config['name']), $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        $identity = $connection->query('SELECT @@hostname server_name, DATABASE() database_name, '
            . '@@session.time_zone session_timezone')->fetch();
        fwrite(STDOUT, json_encode(['logical_host' => $config['host']] + $identity) . PHP_EOL);
        pushDiagnosticAssertIdentity($config['host'], $identity);
        $connection->exec('SET SESSION TRANSACTION READ ONLY');
        $connection->beginTransaction();
        $devices = pushDiagnosticRead($connection,
            'SELECT s.id AS subscription_id, s.active, s.created_at AS subscription_created_at, '
            . 's.updated_at AS subscription_updated_at, s.user_agent, s.last_success_at, s.last_error_at, '
            . 's.last_error_message, d.support_id, d.device_name, d.notifications_enabled, d.location_name, '
            . 'd.latitude, d.longitude, d.timezone, d.quiet_hours_enabled, d.quiet_start_local, d.quiet_end_local, '
            . 'd.created_at AS config_created_at, d.updated_at AS config_updated_at '
            . 'FROM web_push_device_config d JOIN web_push_subscriptions s ON s.id=d.subscription_id '
            . 'WHERE d.support_id=?', [$supportId]);
        if (count($devices) !== 1) throw new RuntimeException('El ID de soporte no identifica un único dispositivo.');
        $device = $devices[0];
        $device['last_error_message'] = $device['last_error_message'] === null ? null
            : astronomyWebPushSanitizeError($device['last_error_message']);
        $id = (int) $device['subscription_id'];
        $logs = pushDiagnosticRead($connection,
            'SELECT id, notification_type, event_key, event_time_utc, notification_time_utc, status, '
            . 'decision_reason, attempted_at, sent_at, error_message, title_sent, body_sent, target_url_sent '
            . 'FROM web_push_notification_log WHERE subscription_id=? ORDER BY attempted_at DESC, id DESC LIMIT 100', [$id]);
        foreach ($logs as &$log) if ($log['error_message'] !== null)
            $log['error_message'] = astronomyWebPushSanitizeError($log['error_message']);
        unset($log);
        $tests = astronomyPushScheduledTests($connection, $id);
        foreach ($tests as &$test) if ($test['error_message'] !== null)
            $test['error_message'] = astronomyWebPushSanitizeError($test['error_message']);
        unset($test);
        $scheduler = pushDiagnosticRead($connection, 'SELECT * FROM scheduled_task_status');
        foreach ($scheduler as &$state) if ($state['last_error'] !== null)
            $state['last_error'] = astronomyWebPushSanitizeError($state['last_error']);
        unset($state);
        $report = ['checked_utc' => gmdate('c'), 'device' => $device,
            'preferences' => pushDiagnosticRead($connection,
                'SELECT notification_type, enabled, schedule_mode, lead_minutes, delivery_local_time, '
                . 'delivery_day_offset, quiet_policy, parameters_json, created_at, updated_at '
                . 'FROM web_push_notification_preferences WHERE subscription_id=? ORDER BY notification_type', [$id]),
            'types' => pushDiagnosticRead($connection,
                'SELECT notification_type, available, admin_only FROM web_push_notification_types ORDER BY sort_order'),
            'logs' => $logs, 'scheduled_tests' => $tests, 'scheduler' => $scheduler];
        $connection->rollBack();
        fwrite(STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
        return 0;
    } catch (Throwable $exception) {
        if ($connection instanceof PDO && $connection->inTransaction()) $connection->rollBack();
        // PDO puede incluir detalles de conexión: nunca imprimir su mensaje.
        fwrite(STDERR, $exception instanceof PDOException ? "Consulta diagnóstica fallida.\n"
            : astronomyWebPushSanitizeError($exception->getMessage()) . PHP_EOL);
        return 1;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) exit(pushDiagnosticMain($argv));
