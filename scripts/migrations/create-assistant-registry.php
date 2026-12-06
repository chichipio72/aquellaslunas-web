<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/web-database.php';
function runAssistantRegistryMigration(PDO $db): void
{
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') throw new RuntimeException('MariaDB/MySQL required.');
    $db->exec(file_get_contents(__DIR__.'/assistant-registry.sql'));
}
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) {
    if (webDatabaseReadOnly()) throw new RuntimeException('No ejecutar la migración sobre la conexión local compartida de sólo lectura.');
    runAssistantRegistryMigration(getWebDatabaseConnection());
    echo "Registro privado del asistente preparado; cuota ilimitada por defecto.\n";
}
