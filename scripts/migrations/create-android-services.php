<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/web-database.php';

function runAndroidServicesMigration(PDO $connection): void
{
    $sql = file_get_contents(__DIR__ . '/android-services.sql');
    if (!is_string($sql)) throw new RuntimeException('No se pudo leer la migración Android.');
    $connection->exec($sql);
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    runAndroidServicesMigration(getWebDatabaseConnection());
    echo "Servicios Android preparados; sin configuración publicada ni avisos iniciales.\n";
}
