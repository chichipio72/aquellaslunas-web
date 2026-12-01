<?php

declare(strict_types=1);
require_once __DIR__ . '/site-configuration.php';

const ASTRONOMY_WEB_PUSH_ENABLED_KEY = 'notifications.web_push.enabled';
const ASTRONOMY_WEB_PUSH_RESUMED_KEY = 'notifications.web_push.resumed_at_utc';

/** UI uses the request cache; operational entry points pass their PDO for a fresh read. */
function astronomyWebPushEnabled(?PDO $connection = null): bool
{
    if ($connection === null) return astronomySiteConfigBool(ASTRONOMY_WEB_PUSH_ENABLED_KEY, false);
    try {
        $statement = $connection->prepare('SELECT valor FROM admin_configuracion_sitio WHERE clave = :key');
        $statement->execute(['key' => ASTRONOMY_WEB_PUSH_ENABLED_KEY]);
        return astronomySiteConfigValueToBool($statement->fetchColumn(), false);
    } catch (Throwable $exception) {
        return false;
    }
}

function astronomyWebPushRequireEnabled(PDO $connection): void
{
    if (!astronomyWebPushEnabled($connection)) {
        throw new RuntimeException('Las notificaciones Web Push están deshabilitadas globalmente.');
    }
}

function astronomyWebPushResumedAt(PDO $connection): ?DateTimeImmutable
{
    $statement = $connection->prepare('SELECT valor FROM admin_configuracion_sitio WHERE clave = :key');
    $statement->execute(['key' => ASTRONOMY_WEB_PUSH_RESUMED_KEY]);
    $value = $statement->fetchColumn();
    if ($value === false || $value === '') return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value, new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
        throw new RuntimeException('La fecha de reactivación de Web Push no es válida.');
    }
    return $date;
}

function astronomyWebPushZeroCounts(): array
{
    return ['devices' => 0, 'evaluated' => 0, 'due' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'deduplicated' => 0];
}

function astronomyWebPushZeroTestCounts(): array
{
    return ['pending_due' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'expired' => 0, 'deduplicated' => 0];
}

function renderAstronomyWebPushAdminAvailability(): void
{
    if (astronomyWebPushEnabled()) return;
    ?>
    <section class="card" role="status"><h2>Web Push deshabilitado globalmente</h2><p>Las suscripciones y preferencias se conservan. No se admiten altas, cálculos programados ni envíos. Podés reactivar la funcionalidad desde <a class="button compact-secondary-button" href="configuracion-sitio/">Menú y secciones</a>.</p></section>
    <?php
}
