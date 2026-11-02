<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/scripts/diagnose-android-hosting.php';

$runtime = androidHostingRuntimeReport();
if ($runtime['sapi'] !== 'cli' || $runtime['admin_timezone_offset_seconds'] !== -10800
    || !array_key_exists('pdo_mysql', $runtime['extensions'])) {
    throw new RuntimeException('El diagnóstico no informa el runtime o la zona administrativa.');
}
$before = glob(sys_get_temp_dir() . '/al-android-diagnostic-*');
$storage = androidHostingTemporaryStorageReport();
if (!$storage['ok']) throw new RuntimeException('Falló la prueba aislada de escritura, bloqueo y rename.');
if ($before !== glob(sys_get_temp_dir() . '/al-android-diagnostic-*')) {
    throw new RuntimeException('El diagnóstico dejó archivos temporales.');
}

// La identidad inesperada debe abortar antes de conectar, sin tocar ninguna DB.
$database = ['host' => '167.250.5.107', 'name' => 'aquellaslunascom_web'];
foreach (['localhost', '127.0.0.1', '::1'] as $loopback) {
    $candidate = array_replace($database, ['host' => $loopback]);
    if (!androidHostingLogicalDatabaseIsExpected($candidate, true)
        || androidHostingLogicalDatabaseIsExpected($candidate, false)) {
        throw new RuntimeException('Loopback sólo debe admitirse en el runtime de producción.');
    }
}
if (!androidHostingLogicalDatabaseIsExpected($database, false)
    || androidHostingLogicalDatabaseIsExpected(array_replace($database, ['name' => 'other']), true)
    || androidHostingLogicalDatabaseIsExpected(array_replace($database, ['host' => 'other.invalid']), true)) {
    throw new RuntimeException('Se perdió la validación de identidad lógica.');
}
$oldHost = getenv('WEB_DB_HOST');
try {
    putenv('WEB_DB_HOST=unexpected-diagnostic-host.invalid');
    $report = androidHostingDatabaseReport(dirname(__DIR__));
    if (($report['ok'] ?? true) !== false || ($report['code'] ?? '') !== 'unexpected_logical_database_identity'
        || ($report['logical_host_matches'] ?? true) !== false) {
        throw new RuntimeException('Una identidad inesperada no detuvo el diagnóstico.');
    }
} finally {
    putenv($oldHost === false ? 'WEB_DB_HOST' : 'WEB_DB_HOST=' . $oldHost);
}
echo "android-hosting-diagnostic: OK (sin red ni acceso a DB)\n";
