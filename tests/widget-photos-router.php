<?php
declare(strict_types=1);
// Isolated CLI test server only. Apache denies tests/*.php; never deploy this router.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$pidFile = getenv('WIDGET_PHOTO_TEST_SERVER_PID');
if (is_string($pidFile) && str_starts_with($pidFile, '/tmp/widget-photos-http-')) file_put_contents($pidFile, (string) getmypid());
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($path) || !str_starts_with($path, '/astro/')) { http_response_code(404); exit; }
$relative = substr($path, 7);
if (in_array($relative,['android/widget-photos/v1/current.php','android/widget-photos/v1/image.php'],true)) {
    require_once dirname(__DIR__).'/includes/widget-photo-api.php';
    $config=['widget_photo_api'=>['enabled'=>true,'active_key_id'=>'fixture','keys'=>['fixture'=>str_repeat('a',64)],'limits'=>['image_global'=>1000,'image_per_address'=>1000]]];
    $runtime=new AndroidRuntime(getenv('WIDGET_PHOTO_TEST_RUNTIME') ?: sys_get_temp_dir().'/widget-photo-api-http-fixture');
    widgetPhotoApiRun(str_ends_with($relative,'current.php')?'current':'image',$config,$runtime);return;
}
if ($relative === 'admin/widget-photos/') $relative .= 'index.php';
if (!preg_match('#\A(?:admin/widget-photos/(?:index|api|upload|image|publications)\.php|admin/widget-photos/photos\.(?:js|css)|admin/contenidos/editor\.css|assets/css/(?:styles|android-admin)\.css|assets/js/install-prompt\.js|assets/images/favicon/[a-zA-Z0-9.-]+|manifest\.webmanifest)\z#', $relative)) {
    http_response_code(404); exit;
}
$file = dirname(__DIR__).'/'.$relative;
if (!is_file($file)) { http_response_code(404); exit; }
$_SERVER['SCRIPT_NAME'] = '/astro/'.$relative;
if (str_ends_with($file, '.php')) { require $file; return; }
header('Content-Type: '.match(pathinfo($file, PATHINFO_EXTENSION)) {
    'js'=>'application/javascript','css'=>'text/css','svg'=>'image/svg+xml','png'=>'image/png','ico'=>'image/x-icon',default=>'application/json',
});
readfile($file);
