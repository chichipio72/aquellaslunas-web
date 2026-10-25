<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/scripts/diagnose-web-push.php';

$identity = ['server_name' => 'roma.mariadb', 'database_name' => 'aquellaslunascom_web'];
pushDiagnosticAssertIdentity('167.250.5.107', $identity);
foreach ([['unexpected-host', $identity], ['167.250.5.107', array_replace($identity, ['server_name' => 'other'])],
    ['167.250.5.107', array_replace($identity, ['database_name' => 'other'])]] as [$host, $server]) {
    try { pushDiagnosticAssertIdentity($host, $server); }
    catch (RuntimeException) { continue; }
    throw new RuntimeException('Se aceptó una identidad incorrecta.');
}
$oldEnvironment = getenv('APP_ENV'); $oldReadOnly = getenv('WEB_DB_READ_ONLY');
try {
    putenv('APP_ENV=local'); putenv('WEB_DB_READ_ONLY');
    if (!webDatabaseReadOnly()) throw new RuntimeException('Local debe usar solo lectura por defecto.');
    putenv('APP_ENV=production');
    if (webDatabaseReadOnly()) throw new RuntimeException('Producción debe conservar su comportamiento.');
    putenv('WEB_DB_READ_ONLY=true');
    if (!webDatabaseReadOnly()) throw new RuntimeException('No se respetó solo lectura.');
    putenv('WEB_DB_READ_ONLY=invalid');
    try { webDatabaseReadOnly(); throw new LogicException('Se aceptó configuración inválida.'); }
    catch (RuntimeException) {}
} finally {
    putenv($oldEnvironment === false ? 'APP_ENV' : 'APP_ENV=' . $oldEnvironment);
    putenv($oldReadOnly === false ? 'WEB_DB_READ_ONLY' : 'WEB_DB_READ_ONLY=' . $oldReadOnly);
}
echo "database diagnostic safety: ok\n";
