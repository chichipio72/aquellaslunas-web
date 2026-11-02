<?php

declare(strict_types=1);

// Diagnóstico previo, exclusivamente CLI. Nunca publica phpinfo ni configuración.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function androidHostingRuntimeReport(): array
{
    $extensions = [];
    foreach (['json', 'curl', 'PDO', 'pdo_mysql', 'openssl'] as $extension) {
        $extensions[$extension] = extension_loaded($extension);
    }
    $timezone = new DateTimeZone('America/Argentina/Buenos_Aires');
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    return [
        'php_version' => PHP_VERSION,
        'sapi' => PHP_SAPI,
        'extensions' => $extensions,
        'optional_mbstring' => extension_loaded('mbstring'),
        'optional_intl' => extension_loaded('intl'),
        'utc_now' => $now->format('Y-m-d\TH:i:s\Z'),
        'admin_timezone_offset_seconds' => $timezone->getOffset($now),
        'max_execution_time_seconds' => (int) ini_get('max_execution_time'),
        'memory_limit' => ini_get('memory_limit'),
    ];
}

function androidHostingTemporaryStorageReport(): array
{
    $path = null;
    $renamed = null;
    $handle = null;
    try {
        $path = @tempnam(sys_get_temp_dir(), 'al-android-diagnostic-');
        if ($path === false) throw new RuntimeException('temporary_storage_unavailable');
        $renamed = $path . '.renamed';
        $handle = @fopen($path, 'r+');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('temporary_lock_unavailable');
        }
        $probe = 'Aquellas Lunas diagnostic';
        if (fwrite($handle, $probe) !== strlen($probe) || !fflush($handle)) {
            throw new RuntimeException('temporary_write_failed');
        }
        flock($handle, LOCK_UN);
        fclose($handle);
        $handle = null;
        if (!@rename($path, $renamed) || file_get_contents($renamed) !== 'Aquellas Lunas diagnostic') {
            throw new RuntimeException('temporary_rename_failed');
        }
        return ['ok' => true, 'scope' => 'system_temporary_directory_only'];
    } catch (Throwable) {
        return ['ok' => false, 'scope' => 'system_temporary_directory_only'];
    } finally {
        if (is_resource($handle)) { flock($handle, LOCK_UN); fclose($handle); }
        foreach ([$path, $renamed] as $file) {
            if (is_string($file) && is_file($file)) unlink($file);
        }
    }
}

function androidHostingLogicalDatabaseIsExpected(array $config, bool $production): bool
{
    // El hosting puede llegar a su MySQL por loopback; desde local se exige la IP remota.
    $hostAllowed = ($config['host'] ?? '') === '167.250.5.107'
        || ($production && in_array($config['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true));
    return $hostAllowed && ($config['name'] ?? '') === 'aquellaslunascom_web';
}

function androidHostingDatabaseReport(string $root): array
{
    require_once $root . '/includes/api-config.php';
    $connection = null;
    try {
        $config = loadWebDatabaseConfig();
        if (!androidHostingLogicalDatabaseIsExpected($config, isProductionEnvironment())) {
            return ['ok' => false, 'code' => 'unexpected_logical_database_identity',
                'database_name_matches' => $config['name'] === 'aquellaslunascom_web',
                'logical_host_matches' => androidHostingLogicalDatabaseIsExpected(
                    array_replace($config, ['name' => 'aquellaslunascom_web']), isProductionEnvironment()),
            ];
        }
        // Conexión propia: no cambia la sesión compartida de la aplicación.
        $connection = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'], $config['port'], $config['name']), $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        $identity = $connection->query('SELECT @@hostname server_name, DATABASE() database_name, '
            . '@@session.time_zone session_timezone, VERSION() version')->fetch();
        if ($identity['server_name'] !== 'roma.mariadb' || $identity['database_name'] !== 'aquellaslunascom_web') {
            return ['ok' => false, 'code' => 'unexpected_database_identity'];
        }
        $connection->exec('SET SESSION TRANSACTION READ ONLY');
        $connection->beginTransaction();
        $engines = $connection->query('SELECT DISTINCT ENGINE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\'')->fetchAll(PDO::FETCH_COLUMN);
        $prepared = $connection->prepare('SELECT ? AS prepared_value');
        $prepared->execute([7]);
        $preparedOk = (int) $prepared->fetchColumn() === 7;
        $connection->rollBack();
        return [
            'ok' => $preparedOk && in_array('InnoDB', $engines, true),
            'identity_verified' => true,
            'version' => $identity['version'],
            'session_timezone' => $identity['session_timezone'],
            'table_engines' => $engines,
            'native_prepared_statements' => $preparedOk,
            'read_only_transaction' => true,
            'write_and_migration_permissions_tested' => false,
        ];
    } catch (Throwable) {
        // No imprimir mensajes PDO: pueden incluir host, usuario o configuración.
        return ['ok' => false, 'code' => 'database_check_failed'];
    } finally {
        if ($connection instanceof PDO && $connection->inTransaction()) $connection->rollBack();
    }
}

function androidHostingWeatherReport(): array
{
    if (!extension_loaded('curl')) return ['ok' => false, 'code' => 'curl_unavailable'];
    $query = http_build_query([
        'latitude' => -34.6037, 'longitude' => -58.3816, 'timezone' => 'GMT',
        'forecast_hours' => 168, 'timeformat' => 'unixtime', 'wind_speed_unit' => 'kmh',
        'hourly' => 'cloud_cover,cloud_cover_low,cloud_cover_mid,cloud_cover_high,'
            . 'precipitation_probability,visibility,relative_humidity_2m,wind_speed_10m',
    ], '', '&', PHP_QUERY_RFC3986);
    $body = '';
    $tooLarge = false;
    $curl = curl_init('https://api.open-meteo.com/v1/forecast?' . $query);
    curl_setopt_array($curl, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT_MS => 3000,
        CURLOPT_TIMEOUT_MS => 10000,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
            if (strlen($body) + strlen($chunk) > 131072) { $tooLarge = true; return 0; }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $success = curl_exec($curl);
    $errno = curl_errno($curl);
    $info = curl_getinfo($curl);
    $json = json_decode($body, true);
    $fields = explode(',', 'cloud_cover,cloud_cover_low,cloud_cover_mid,cloud_cover_high,'
        . 'precipitation_probability,visibility,relative_humidity_2m,wind_speed_10m');
    $times = $json['hourly']['time'] ?? null;
    $valid = is_array($times) && count($times) === 168;
    foreach ($fields as $field) {
        $values = $json['hourly'][$field] ?? null;
        if (!is_array($values) || count($values) !== 168) $valid = false;
    }
    if (is_array($times)) foreach ($times as $index => $time) {
        if (!is_int($time) || $time % 3600 !== 0
            || ($index > 0 && (!is_int($times[$index - 1]) || $time - $times[$index - 1] !== 3600))) $valid = false;
    }
    return [
        'ok' => $success !== false && $errno === 0 && (int) $info['http_code'] === 200 && $valid,
        'http_status' => (int) $info['http_code'],
        'curl_errno' => $errno,
        'tls_verification_result' => (int) ($info['ssl_verify_result'] ?? -1),
        'total_seconds' => round((float) $info['total_time'], 3),
        'body_bytes' => strlen($body),
        'body_limit_exceeded' => $tooLarge,
        'hour_count' => is_array($times) ? count($times) : null,
        'hourly_shape_valid' => $valid,
        'units' => is_array($json['hourly_units'] ?? null) ? $json['hourly_units'] : null,
    ];
}

function androidHostingDiagnosticMain(array $arguments): int
{
    $root = dirname(__DIR__);
    $runtimeOnly = false;
    foreach (array_slice($arguments, 1) as $argument) {
        if ($argument === '--runtime-only') $runtimeOnly = true;
        elseif (str_starts_with($argument, '--root=')) $root = substr($argument, 7);
        else { fwrite(STDERR, "Uso: diagnose-android-hosting.php [--root=/ruta/web] [--runtime-only]\n"); return 2; }
    }
    $root = realpath($root);
    if ($root === false || !is_file($root . '/includes/api-config.php')) {
        fwrite(STDERR, "No se encontró la raíz de la web.\n"); return 2;
    }
    $report = ['runtime' => androidHostingRuntimeReport(), 'temporary_storage' => androidHostingTemporaryStorageReport()];
    if (!$runtimeOnly) {
        $report['database'] = androidHostingDatabaseReport($root);
        $report['open_meteo'] = androidHostingWeatherReport();
    }
    $report['limitations'] = [
        'CLI no demuestra la configuración del proceso PHP web.',
        'No prueba permisos de escritura ni ejecuta migraciones.',
        'No prueba ETag/304 ni políticas de Cloudflare.',
        'El almacenamiento temporal no demuestra permisos en otro directorio.',
    ];
    fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    return (!$report['temporary_storage']['ok'] || (!$runtimeOnly
        && (!$report['database']['ok'] || !$report['open_meteo']['ok']))) ? 1 : 0;
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    exit(androidHostingDiagnosticMain($argv));
}
