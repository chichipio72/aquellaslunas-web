<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__,2).'/includes/web-database.php';
function runAndroidCommentsMigration(PDO $connection): void
{
    $sql=file_get_contents(__DIR__.'/android-comments.sql');
    if (!is_string($sql)) throw new RuntimeException('Migración de comentarios no disponible.');
    $connection->exec($sql);
}
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) {
    runAndroidCommentsMigration(getWebDatabaseConnection());
    echo "Tablas de comentarios preparadas.\n";
}
