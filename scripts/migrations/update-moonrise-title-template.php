<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/web-database.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function runUpdateMoonriseTitleTemplateMigration(PDO $connection): void
{
    $sql = file_get_contents(__DIR__ . '/update-moonrise-title-template.sql');
    if (!is_string($sql) || trim($sql) === '') {
        throw new RuntimeException('No se pudo leer la migración del título de moonrise.');
    }
    $connection->exec($sql);
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    runUpdateMoonriseTitleTemplateMigration(getWebDatabaseConnection());
    echo "Título predeterminado de moonrise actualizado.\n";
}
