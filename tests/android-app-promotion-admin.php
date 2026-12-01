<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Exercise the actual admin controller in a disposable copy, replacing only the DB connector.
// No shared database connection or credentials are used by this test.
$source = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/android-app-admin-' . bin2hex(random_bytes(6));
mkdir($temporary . '/includes', 0700, true);
mkdir($temporary . '/admin/configuracion-sitio', 0700, true);
mkdir($temporary . '/sessions', 0700);
foreach (['api-config', 'store-admin-auth', 'store-admin-navigation', 'site-configuration', 'site-menu', 'asset-url', 'favicon-links', 'android-app-promotion'] as $file) {
    copy($source . '/includes/' . $file . '.php', $temporary . '/includes/' . $file . '.php');
}
copy($source . '/admin/configuracion-sitio/index.php', $temporary . '/admin/configuracion-sitio/index.php');
file_put_contents($temporary . '/includes/web-database.php', <<<'FIXTURE'
<?php
require_once __DIR__ . '/api-config.php';
class AppPromotionIsolatedPDO extends PDO {
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('ON DUPLICATE KEY UPDATE clave = clave','ON CONFLICT(clave) DO NOTHING',$query),$options);
    }
}
function webDatabaseReadOnly(): bool { return getenv('TEST_ADMIN_READ_ONLY') === '1'; }
function getWebDatabaseConnection(): PDO {
    static $connection;
    return $connection ??= new AppPromotionIsolatedPDO('sqlite:' . dirname(__DIR__) . '/test.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
FIXTURE);
file_put_contents($temporary . '/request.php', <<<'FIXTURE'
<?php
require __DIR__ . '/includes/store-admin-auth.php';
session_save_path(__DIR__ . '/sessions');
session_id('android-app-admin-qa');
startStoreAdminSession();
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$_SESSION[STORE_ADMIN_SESSION_KEY]=!empty($input['authenticated']);
$_SESSION[STORE_ADMIN_CSRF_KEY]=str_repeat('a',64);
$_SERVER['REQUEST_METHOD']=$input['method'];
$_SERVER['SCRIPT_NAME']='/astro/admin/configuracion-sitio/index.php';
$_POST=$input['post']??[];
putenv('TEST_ADMIN_READ_ONLY=' . (!empty($input['read_only']) ? '1' : '0'));
require __DIR__ . '/admin/configuracion-sitio/index.php';
FIXTURE);
$db = new PDO('sqlite:' . $temporary . '/test.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE admin_configuracion_sitio(clave TEXT PRIMARY KEY,valor TEXT,descripcion TEXT);
    CREATE TABLE site_menu_groups(id TEXT PRIMARY KEY,label TEXT,sort_order INTEGER);
    CREATE TABLE site_menu_sections(section_id TEXT PRIMARY KEY,group_id TEXT,sort_order INTEGER,public_visible INTEGER,admin_visible INTEGER);
    INSERT INTO site_menu_groups VALUES ("about","Sobre",40);
    INSERT INTO site_menu_sections VALUES ("about","about",10,1,1)');

function promoAdminRequest(array $input): string
{
    global $temporary;
    file_put_contents($temporary . '/input.json', json_encode($input, JSON_THROW_ON_ERROR));
    $process = proc_open([PHP_BINARY, $temporary . '/request.php', $temporary . '/input.json'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || $errors !== '') throw new RuntimeException('Isolated admin request failed: ' . $errors);
    return $output;
}
function promoAdminAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
try {
    $html = promoAdminRequest(['authenticated' => false, 'method' => 'GET']);
    promoAdminAssert($html === '' && (int) $db->query('SELECT COUNT(*) FROM admin_configuracion_sitio')->fetchColumn() === 0, 'Unauthenticated request reached configuration.');
    $html = promoAdminRequest(['authenticated' => true, 'method' => 'GET']);
    foreach (['mode', 'title', 'message', 'play_url'] as $field) promoAdminAssert(str_contains($html, 'name="android_app[' . $field . ']"'), 'Missing admin field ' . $field);
    promoAdminAssert(substr_count($html, 'name="android_app[mode]"') === 1, 'Campaign settings duplicated in generic flags.');
    promoAdminAssert(!str_contains($html, 'name="settings[app.android.'), 'Campaign settings exposed as booleans.');
    $snapshot = $db->query('SELECT clave,valor FROM admin_configuracion_sitio ORDER BY clave')->fetchAll(PDO::FETCH_KEY_PAIR);
    $valid = ['mode' => 'permanent', 'title' => 'La Luna en tu bolsillo', 'message' => 'Una aplicación para mirar el cielo.', 'play_url' => 'https://play.google.com/store/apps/details?id=com.aquellaslunas.app&hl=es_AR'];
    $post = ['mode' => 'save_android_app', 'csrf_token' => 'bad', 'android_app' => $valid];
    $html = promoAdminRequest(['authenticated' => true, 'method' => 'POST', 'post' => $post]);
    promoAdminAssert(str_contains($html, 'token CSRF no es válido'), 'Invalid CSRF was accepted.');
    promoAdminAssert($db->query('SELECT clave,valor FROM admin_configuracion_sitio ORDER BY clave')->fetchAll(PDO::FETCH_KEY_PAIR) === $snapshot, 'CSRF failure changed data.');
    $post['csrf_token'] = str_repeat('a', 64);
    foreach (['mode' => 'invalid', 'title' => str_repeat('x', 101), 'play_url' => 'https://evil.example/'] as $field => $bad) {
        $post['android_app'] = array_replace($valid, [$field => $bad]);
        $html = promoAdminRequest(['authenticated' => true, 'method' => 'POST', 'post' => $post]);
        promoAdminAssert(str_contains($html, 'Revisá la modalidad'), 'Invalid campaign input accepted.');
        promoAdminAssert($db->query('SELECT clave,valor FROM admin_configuracion_sitio ORDER BY clave')->fetchAll(PDO::FETCH_KEY_PAIR) === $snapshot, 'Invalid input partially updated settings.');
    }
    foreach (['permanent', 'off', 'launch'] as $mode) {
        $post['android_app'] = array_replace($valid, ['mode' => $mode]);
        $html = promoAdminRequest(['authenticated' => true, 'method' => 'POST', 'post' => $post]);
        promoAdminAssert($html === '', 'Successful save did not redirect.');
        $actual = $db->query('SELECT clave,valor FROM admin_configuracion_sitio ORDER BY clave')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($post['android_app'] as $field => $value) promoAdminAssert($actual['app.android.' . $field] === $value, 'Save did not persist field ' . $field);
        foreach ($snapshot as $key => $value) if (!str_starts_with($key, 'app.android.')) promoAdminAssert($actual[$key] === $value, 'Campaign save changed unrelated settings.');
        $html = promoAdminRequest(['authenticated' => true, 'method' => 'GET']);
        promoAdminAssert(str_contains($html, 'value="' . $mode . '" selected'), 'Next request did not reflect saved mode.');
        promoAdminAssert(str_contains($html, 'La Luna en tu bolsillo'), 'Next request did not reflect saved title.');
    }
    $snapshot = $db->query('SELECT clave,valor FROM admin_configuracion_sitio ORDER BY clave')->fetchAll(PDO::FETCH_KEY_PAIR);
    $html = promoAdminRequest(['authenticated' => true, 'method' => 'GET', 'read_only' => true]);
    promoAdminAssert(str_contains($html, 'modo de solo lectura') && str_contains($html, 'disabled title='), 'Read-only page does not explain or disable saving.');
    $post['android_app']['title'] = 'Must not persist';
    $html = promoAdminRequest(['authenticated' => true, 'method' => 'POST', 'read_only' => true, 'post' => $post]);
    promoAdminAssert(str_contains($html, 'modo de solo lectura'), 'Read-only POST hides its real failure reason.');
    promoAdminAssert($db->query('SELECT clave,valor FROM admin_configuracion_sitio ORDER BY clave')->fetchAll(PDO::FETCH_KEY_PAIR) === $snapshot, 'Read-only admin changed settings.');
    file_put_contents('/tmp/android-app-admin-review.html', $html);
    echo "OK actual admin controller: authentication, CSRF, validation, all three modes, persistence across requests, unrelated settings preserved (isolated SQLite)\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($temporary);
}
