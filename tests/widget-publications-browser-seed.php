<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/widget-photo-publications.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photos.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photo-publications.php';
$path=getenv('WIDGET_PUBLICATIONS_TEST_PATH');
if(!is_string($path)||!preg_match('#\A/tmp/widget-photos-http-[a-f0-9]+\z#',$path))throw new RuntimeException('Isolated private fixture directory required');
$db=new PDO('mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='widget_photos_test')throw new RuntimeException('Isolated DB required');
foreach(['widget_photo_publication_state','widget_photo_publication_history','widget_photo_publications','widget_photos'] as $table)$db->exec('DROP TABLE IF EXISTS '.$table);
runWidgetPhotosMigration($db);runWidgetPhotoPublicationsMigration($db);
$db->exec("CREATE USER IF NOT EXISTS widget_fixture@'%' IDENTIFIED BY 'widget-fixture-only'");$db->exec("GRANT ALL ON widget_photos_test.* TO widget_fixture@'%'");
$library=new WidgetPhotoLibrary($db,$path);$photos=[];
for($i=0;$i<3;$i++){
 $source=tempnam('/tmp','widget-publication-source-');
 try{
  $image=imagecreatetruecolor(90+$i,60);imagefill($image,0,0,imagecolorallocate($image,50+$i*40,30,50));imagepng($image,$source);unset($image);
  $name=$i===2?'foto-<img src=x onerror=window.widgetFixtureXss=1>.png':'foto-'.($i+1).'.png';
  $photos[]=$library->ingest(['name'=>$name,'tmp_name'=>$source,'size'=>filesize($source),'error'=>UPLOAD_ERR_OK])['photo']['id'];
 }finally{unlink($source);}
}
require_once __DIR__.'/../includes/store-admin-auth.php';
startStoreAdminSession();$_SESSION[STORE_ADMIN_SESSION_KEY]=true;$csrf=storeAdminCsrfToken();$session=session_id();session_write_close();
echo json_encode(['photos'=>$photos,'csrf'=>$csrf,'session'=>$session],JSON_THROW_ON_ERROR);
