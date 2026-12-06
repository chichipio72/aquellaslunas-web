<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/widget-photos.php';
$checks = 0;
function wpCheck(bool $ok, string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
function wpReject(Closure $run): void { try { $run(); } catch (RuntimeException | InvalidArgumentException) { wpCheck(true, 'rejected'); return; } throw new RuntimeException('Invalid input accepted'); }
foreach ([[6000,4000,1080,720],[1600,3200,960,1920],[4000,800,1080,216],[640,480,640,480],[13,7,13,7],[1,10000,1,1920]] as [$w,$h,$tw,$th]) {
    wpCheck(widgetPhotoDimensions($w,$h) === [$tw,$th], 'Uniform fit without enlargement');
}
foreach ([[0,1],[-1,3]] as [$w,$h]) wpReject(fn()=>widgetPhotoDimensions($w,$h));
wpCheck(widgetPhotoIniBytes('50M') === 52428800 && widgetPhotoIniBytes('2G') === 2147483648, 'INI byte limits');
wpCheck(widgetPhotoIniBytes('-1') === PHP_INT_MAX && widgetPhotoIniBytes('0') === PHP_INT_MAX, 'Unlimited INI limits');
wpCheck(widgetPhotoSizeText(0) === '0 B' && widgetPhotoSizeText(1048576) === '1,00 MiB', 'Friendly size');
wpCheck(widgetPhotoName(' Luna á.jpg ') === 'Luna á.jpg', 'UTF8 without mbstring');
foreach (['../a.jpg','a\\b.png',"a\0.jpg",str_repeat('x',201).'.jpg',[],"\xff.jpg"] as $name) wpReject(fn()=>widgetPhotoName($name));
wpCheck(widgetPhotoId(str_repeat('a',32)) === str_repeat('a',32), 'Opaque stable identifier');
foreach (['../x',str_repeat('A',32),[]] as $id) wpReject(fn()=>widgetPhotoId($id));
wpReject(fn()=>widgetPhotoPrivateDirectory(dirname(__DIR__)));
wpReject(fn()=>widgetPhotoPrivateDirectory(dirname(__DIR__).'/storage/widget-photos'));
if (is_dir('/srv/proyectos/astronomia/web')) wpReject(fn()=>widgetPhotoPrivateDirectory('/srv/proyectos/astronomia/web/assets/widget-photos'));
wpReject(fn()=>widgetPhotoPrivateDirectory('relative/path'));
$root = sys_get_temp_dir().'/widget-contract-'.bin2hex(random_bytes(8));
try {
    wpCheck(widgetPhotoPrivateDirectory($root,true) === $root, 'Private directory outside document root');
    wpCheck((fileperms($root) & 0777) === 0700, 'Private directory permissions');
    symlink(dirname(__DIR__),$root.'/alias'); wpReject(fn()=>widgetPhotoPrivateDirectory($root.'/alias'));
    file_put_contents($root.'/not-a-directory','fixture'); wpReject(fn()=>widgetPhotoPrivateDirectory($root.'/not-a-directory')); unlink($root.'/not-a-directory');
    wpCheck(is_bool(widgetPhotoProcessorAvailable()), 'Optional extensions fail safely');
} finally { if (is_link($root.'/alias')) unlink($root.'/alias'); if (is_dir($root)) rmdir($root); }
echo "PASS $checks widget photo contract checks; PHP base, no DB or network\n";
