<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/web-database.php';
function runWidgetPhotoPublicationsMigration(PDO $connection): void
{
    if ($connection->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') throw new RuntimeException('Se requiere MariaDB/InnoDB.');
    $connection->exec(file_get_contents(__DIR__.'/widget-photo-publications.sql'));
}
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (webDatabaseReadOnly()) throw new RuntimeException('No ejecutar sobre una conexión compartida de sólo lectura.');
    runWidgetPhotoPublicationsMigration(getWebDatabaseConnection());
    echo "Gestión de publicaciones del widget preparada.\n";
}
