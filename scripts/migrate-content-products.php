<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/includes/web-database.php';
require_once dirname(__DIR__).'/includes/scheduled-tasks.php';
require_once __DIR__.'/migrations/create-content-products.php';

// Explicit manual entrypoint: no web request or automatic cron applies this migration.
$options = getopt('', ['backup-dir:']);
$backupDirectory = $options['backup-dir'] ?? '';
$publicRoot = realpath(dirname(__DIR__));
// AL lives below /public_html/astro: outside /astro is not necessarily private.
for ($ancestor = $publicRoot; is_string($ancestor) && dirname($ancestor) !== $ancestor; $ancestor = dirname($ancestor)) {
    if (in_array(strtolower(basename($ancestor)), ['public_html','htdocs','httpdocs','wwwroot'], true)) { $publicRoot = $ancestor; break; }
}
$configuredDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
if (is_string($configuredDocumentRoot) && $configuredDocumentRoot !== '') {
    $configuredDocumentRoot = realpath($configuredDocumentRoot);
    if ($configuredDocumentRoot !== false && str_starts_with($publicRoot, $configuredDocumentRoot.DIRECTORY_SEPARATOR)) $publicRoot = $configuredDocumentRoot;
}
$privateRoot = is_string($backupDirectory) ? realpath($backupDirectory) : false;
if (!$privateRoot || $privateRoot === $publicRoot || str_starts_with($privateRoot,$publicRoot.DIRECTORY_SEPARATOR)) {
    fwrite(STDERR,"Indicá --backup-dir con un directorio privado existente fuera del document root.\n"); exit(1);
}
if (webDatabaseReadOnly()) { fwrite(STDERR,"Conexión de sólo lectura: no se aplicó la migración.\n"); exit(1); }
$lock = null;
try {
    $lock = scheduledTaskAcquireLock();
    if ($lock === null) throw new RuntimeException('Scheduler lock unavailable.');
    $db = getWebDatabaseConnection();
    $record = $db->query("SELECT checksum FROM application_schema_migrations WHERE migration_id = '20261121_content_products'")->fetchColumn();
    $checksum = hash_file('sha256',__DIR__.'/migrations/create-content-products.php');
    if ($record !== false) {
        if (!is_string($record) || !hash_equals($checksum,$record)) throw new RuntimeException('Migration checksum mismatch.');
        echo "La migración ya está registrada.\n"; exit;
    }
    $backup = ['format'=>1,'created_at'=>gmdate(DATE_ATOM),'tables'=>[]];
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('SET TRANSACTION READ ONLY');
    $db->beginTransaction();
    try {
        foreach (['contenido_articulos','contenido_articulos_palabras_clave','contenido_articulos_relaciones','contenido_trivias','contenido_trivia_opciones','contenido_sabias_que','contenido_articulos_topics'] as $table) {
            $backup['tables'][$table] = $db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
        }
        $db->commit();
    } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
    $bytes = json_encode($backup,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $backupPath = $privateRoot.'/content-products-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    $oldMask = umask(0077);
    try {
        $file = fopen($backupPath,'x');
        if (!$file) throw new RuntimeException('Cannot create private backup.');
        try { if (fwrite($file,$bytes) !== strlen($bytes) || !fflush($file)) throw new RuntimeException('Incomplete backup.'); }
        finally { fclose($file); }
    } finally { umask($oldMask); }
    if (!hash_equals(hash('sha256',$bytes),hash_file('sha256',$backupPath))) throw new RuntimeException('Backup verification failed.');
    // Only new table/rows. Existing editorial rows and their IDs are never rewritten.
    runContentProductsMigration($db);
    require_once dirname(__DIR__).'/includes/content-products.php';
    astronomyContentPublicationMap($db,true);
    $db->prepare('INSERT INTO application_schema_migrations (migration_id,applied_at,execution_ms,checksum) VALUES (?,UTC_TIMESTAMP(),NULL,?)')->execute(['20261121_content_products',$checksum]);
    echo "Migración aditiva aplicada; respaldo privado verificado: ".basename($backupPath)."\n";
} catch (Throwable $error) {
    fwrite(STDERR,"No se completó la migración [".get_class($error)."]. No se borró contenido editorial.\n"); exit(1);
} finally { if (is_resource($lock)) scheduledTaskReleaseLock($lock); }
