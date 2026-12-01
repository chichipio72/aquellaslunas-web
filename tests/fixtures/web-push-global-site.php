<?php
// Disposable HTTP site: copied controllers with an isolated SQLite connector, no real recipients.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$source = dirname(__DIR__, 2);
$target = sys_get_temp_dir() . '/web-push-global-http-' . bin2hex(random_bytes(5));
mkdir($target,0700);
foreach (['includes','scripts/migrations'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/'.$directory,FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $relative = substr($file->getPathname(),strlen($source)+1);
        if (!is_dir(dirname($target.'/'.$relative))) mkdir(dirname($target.'/'.$relative),0700,true);
        copy($file->getPathname(),$target.'/'.$relative);
    }
}
foreach (['app-android.php','sitemap.php','notificaciones.php','ubicacion.php','seccion.php','que-podes-hacer.php','web-push/subscribe.php','web-push/device-config.php','admin/configuracion-sitio/index.php'] as $file) {
    if (!is_dir(dirname($target.'/'.$file))) mkdir(dirname($target.'/'.$file),0700,true);
    copy($source.'/'.$file,$target.'/'.$file);
}
foreach (['assets','astronomy-engine','content-data'] as $directory) symlink($source.'/'.$directory,$target.'/'.$directory);
file_put_contents($target.'/includes/web-database.php', <<<'CONNECTOR'
<?php
require_once __DIR__.'/api-config.php';
class GlobalHttpPDO extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $query=str_replace('ON DUPLICATE KEY UPDATE clave = clave','ON CONFLICT(clave) DO NOTHING',$query);
        $query=str_replace('ON DUPLICATE KEY UPDATE group_id=VALUES(group_id),sort_order=VALUES(sort_order),public_visible=VALUES(public_visible),admin_visible=VALUES(admin_visible)', 'ON CONFLICT(section_id) DO UPDATE SET group_id=excluded.group_id,sort_order=excluded.sort_order,public_visible=excluded.public_visible,admin_visible=excluded.admin_visible',$query);
        return parent::prepare($query,$options);
    }
}
function webDatabaseReadOnly():bool { return false; }
function getWebDatabaseConnection(?string $ignored=null):PDO {
    static $db;
    return $db ??= new GlobalHttpPDO('sqlite:'.dirname(__DIR__).'/test.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
CONNECTOR);
file_put_contents($target.'/router.php', <<<'ROUTER'
<?php
// This private fixture never exposes the shared DB, transport, secrets or arbitrary PHP paths.
putenv('APP_ENV=local');
putenv('WEB_PUSH_VAPID_PUBLIC_KEY='.rtrim(strtr(base64_encode("\x04".str_repeat('a',64)),'+/','-_'),'='));
putenv('WEB_PUSH_VAPID_SUBJECT=mailto:fixture@example.invalid');
$path=substr(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),strlen('/astro/'));
if ($path==='__login') {
    require __DIR__.'/includes/store-admin-auth.php';startStoreAdminSession();$_SESSION[STORE_ADMIN_SESSION_KEY]=true;session_write_close();echo 'fixture session';return;
}
if ($path==='admin/configuracion-sitio/') $path.='index.php';
if ($path==='sitemap.xml') $path='sitemap.php';
$allowed=['app-android.php','sitemap.php','notificaciones.php','ubicacion.php','seccion.php','que-podes-hacer.php','web-push/subscribe.php','web-push/device-config.php','admin/configuracion-sitio/index.php'];
if (in_array($path,$allowed,true)) {require __DIR__.'/'.$path;return;}
if (str_starts_with($path,'assets/') && !str_contains($path,'..') && is_file(__DIR__.'/'.$path)) {
    $types=['css'=>'text/css','js'=>'application/javascript','json'=>'application/json','svg'=>'image/svg+xml','png'=>'image/png','webp'=>'image/webp','jpeg'=>'image/jpeg','jpg'=>'image/jpeg'];
    header('Content-Type: '.($types[pathinfo($path,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile(__DIR__.'/'.$path);return;
}
http_response_code(404);
ROUTER);
require $target.'/includes/site-configuration.php';
require $target.'/includes/site-menu.php';
$db=getWebDatabaseConnection();
$db->exec('CREATE TABLE admin_configuracion_sitio(clave TEXT PRIMARY KEY,valor TEXT,descripcion TEXT);
CREATE TABLE site_menu_groups(id TEXT PRIMARY KEY,label TEXT,sort_order INTEGER);
CREATE TABLE site_menu_sections(section_id TEXT PRIMARY KEY,group_id TEXT,sort_order INTEGER,public_visible INTEGER,admin_visible INTEGER)');
astronomySiteConfigInitialize($db);
$groupInsert=$db->prepare('INSERT INTO site_menu_groups VALUES(:id,:label,:sort_order)');foreach(astronomySiteMenuDefaultGroups() as $row)$groupInsert->execute($row);
$sectionInsert=$db->prepare('INSERT INTO site_menu_sections VALUES(:section_id,:group_id,:sort_order,:public_visible,:admin_visible)');foreach(astronomySiteMenuDefaultAssignments() as $id=>$row)$sectionInsert->execute(['section_id'=>$id]+array_map(static fn($v)=>is_bool($v)?(int)$v:$v,$row));
if (($argv[1] ?? '') === '--missing-android-menu') $db->exec("DELETE FROM site_menu_sections WHERE section_id='android_app'");
echo $target;
