<?php

declare(strict_types=1);

require_once __DIR__ . '/../scripts/migrations/update-moonrise-title-template.php';

function moonriseTitleMigrationAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$connection = getWebDatabaseConnection();
$connection->beginTransaction();
try {
    $setTitle = $connection->prepare(
        "UPDATE web_push_notification_types SET title_template = :title WHERE notification_type = 'moonrise'"
    );
    $readTitle = $connection->prepare(
        "SELECT title_template FROM web_push_notification_types WHERE notification_type = 'moonrise'"
    );

    $setTitle->execute(['title' => 'La Luna sale en {lead_minutes} minutos']);
    runUpdateMoonriseTitleTemplateMigration($connection);
    runUpdateMoonriseTitleTemplateMigration($connection);
    $readTitle->execute();
    moonriseTitleMigrationAssert($readTitle->fetchColumn() === 'La Luna sale pronto',
        'La migración no actualizó idempotentemente el valor legado.');

    $setTitle->execute(['title' => 'Título administrado']);
    runUpdateMoonriseTitleTemplateMigration($connection);
    $readTitle->execute();
    moonriseTitleMigrationAssert($readTitle->fetchColumn() === 'Título administrado',
        'La migración sobrescribió una personalización administrativa.');
} finally {
    $connection->rollBack();
}

echo "OK moonrise title template migration\n";
