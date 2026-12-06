<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/widget-photos.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photos.php';
$db = new PDO('mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'widget_photos_test') throw new RuntimeException('Isolated database required');
$db->exec('DROP TABLE IF EXISTS widget_photos'); runWidgetPhotosMigration($db); runWidgetPhotosMigration($db);
$count=0;
function photoCheck(bool $ok,string $message):void {global $count;if(!$ok)throw new RuntimeException($message);$count++;}
function photoReject(Closure $f,?string $reason=null):void {try{$f();}catch(Throwable $e){photoCheck($reason===null||($e instanceof WidgetPhotoException&&$e->reason===$reason),'Unexpected rejection: '.$e->getMessage());return;}throw new RuntimeException('Invalid input accepted');}
function photoUpload(string $path):array{return ['name'=>basename($path),'tmp_name'=>$path,'size'=>filesize($path),'error'=>UPLOAD_ERR_OK];}
function photoFixture(string $path,int $w,int $h,bool $alpha=false):void {
    $im=imagecreatetruecolor($w,$h);imagealphablending($im,false);imagesavealpha($im,true);
    imagefill($im,0,0,imagecolorallocatealpha($im,20,30,50,$alpha?127:0));
    imagefilledrectangle($im,0,0,$w-1,max(1,(int)($h*.02)),imagecolorallocate($im,240,10,10));
    imagefilledrectangle($im,0,$h-max(2,(int)($h*.02)),$w-1,$h-1,imagecolorallocate($im,10,10,240));
    imagefilledrectangle($im,(int)($w*.7),(int)($h*.9),(int)($w*.95),(int)($h*.97),imagecolorallocate($im,240,240,10));
    imagestring($im,5,(int)($w*.7),(int)($h*.92),'AQUELLAS LUNAS',imagecolorallocate($im,0,0,0));
    str_ends_with($path,'.jpg')?imagejpeg($im,$path,95):(str_ends_with($path,'.webp')?imagewebp($im,$path,95):imagepng($im,$path));unset($im);
}
$base=sys_get_temp_dir().'/widget-photos-fixture-'.bin2hex(random_bytes(8));mkdir($base,0700);$library=new WidgetPhotoLibrary($db,$base.'/private');
try {
    photoCheck($db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='widget_photos'")->fetchColumn()==='InnoDB','Actual InnoDB schema');
    foreach ([['wide.png',2400,1600,1080,720],['portrait.png',1200,2400,960,1920],['small.webp',24,12,24,12]] as [$name,$w,$h,$tw,$th]) {
        $source=$base.'/'.$name;photoFixture($source,$w,$h);$r=$library->ingest(photoUpload($source));$photo=$r['photo'];
        photoCheck($r['status']==='success'&&(int)$photo['width']===$tw&&(int)$photo['height']===$th,'Correct optimized dimensions '.$name);
        $image=$library->image($photo['id'],'full');$info=getimagesize($image['path']);
        photoCheck($info[2]===IMAGETYPE_WEBP&&$info[0]===$tw&&$info[1]===$th,'Actual WebP encoding');
        photoCheck((fileperms($image['path'])&0777)===0600,'Private file mode');
        $thumb=getimagesize($library->image($photo['id'],'thumb')['path']);photoCheck($thumb[0]<=270&&$thumb[1]<=480,'Thumbnail fits without crop');
        photoCheck(hash_file('sha256',$source)===$photo['source_sha256'],'Source hash recorded without source bytes');
        $repeat=$library->ingest(photoUpload($source));photoCheck($repeat['status']==='duplicate'&&$repeat['photo']['id']===$photo['id'],'Source duplicate detection');
        if ($name==='portrait.png') {
            $decoded=imagecreatefromwebp($image['path']);
            $top=imagecolorsforindex($decoded,imagecolorat($decoded,2,2));$bottom=imagecolorsforindex($decoded,imagecolorat($decoded,2,$th-3));
            $watermark=imagecolorsforindex($decoded,imagecolorat($decoded,(int)($tw*.75),(int)($th*.91)));
            photoCheck($top['red']>180&&$bottom['blue']>180,'Both image edges retained, no crop');
            photoCheck($watermark['red']>180&&$watermark['green']>180&&$watermark['blue']<80,'Embedded watermark region preserved');unset($decoded);
        }
    }
    $alpha=$base.'/transparent.png';photoFixture($alpha,128,64,true);$r=$library->ingest(photoUpload($alpha));$decoded=imagecreatefromwebp($library->image($r['photo']['id'],'full')['path']);
    photoCheck(imagecolorsforindex($decoded,imagecolorat($decoded,10,30))['alpha']>120,'PNG transparency retained');unset($decoded);
    $source=$base.'/portrait.png';$different=$base.'/different.png';file_put_contents($different,file_get_contents($source).'PRIVATE ORIGINAL MARKER');
    photoCheck($library->ingest(photoUpload($different))['status']==='duplicate','Optimized hash also detects identical output');
    $jpeg=$base.'/oriented.jpg';photoFixture($jpeg,100,60);
    $tiff='II'.pack('vV',42,8).pack('v',1).pack('vvVv',0x112,3,1,6)."\0\0".pack('V',0);
    $exif="Exif\0\0".$tiff;$bytes=file_get_contents($jpeg);file_put_contents($jpeg,substr($bytes,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif.substr($bytes,2));
    $r=$library->ingest(photoUpload($jpeg));$id=$r['photo']['id'];
    photoCheck((int)$r['photo']['width']===60&&(int)$r['photo']['height']===100,'JPEG EXIF orientation reused');
    $library->setActive($id,false);photoCheck(!$library->find($id)['is_active'],'Deactivate');
    photoCheck(!$library->ingest(photoUpload($jpeg))['photo']['is_active'],'Duplicate does not reactivate');
    $library->setActive($id,true);$library->setActive($id,true);photoCheck((bool)$library->find($id)['is_active'],'Activation idempotent');
    $before=$library->overview();$library->delete($id);$library->delete($id);$after=$library->overview();
    photoCheck($after['stats']['total']===$before['stats']['total']-1&&$after['stats']['bytes']<$before['stats']['bytes'],'Delete frees both files and counts');
    photoCheck($library->find($id)===null&&$library->find($id,true)['purged_at_utc']!==null,'Deletion keeps only stable tombstone for future references');
    photoReject(fn()=>$library->image($id,'full'),'not_found');
    photoCheck($library->ingest(photoUpload($jpeg))['status']==='success','Reupload after deletion allowed');
    $broken=$base.'/invalid.png';file_put_contents($broken,'not an image');photoReject(fn()=>$library->ingest(photoUpload($broken)),'invalid_image');
    $bad=photoUpload($source);$bad['name']='../photo.png';photoReject(fn()=>$library->ingest($bad),'invalid_name');
    $bad=photoUpload($source);$bad['size']=STORE_PHOTO_UPLOAD_MAX_BYTES+1;photoReject(fn()=>$library->ingest($bad),'invalid_image');
    $bad=photoUpload($source);$bad['error']=UPLOAD_ERR_PARTIAL;photoReject(fn()=>$library->ingest($bad),'upload_failed');
    photoReject(fn()=>$library->image('../anything','full'),'invalid_id');
    photoReject(fn()=>$library->image($r['photo']['id'],'../full'),'invalid_variant');
    photoCheck(count(glob($base.'/private/*.png')?:[])===0&&count(glob($base.'/private/*.jpg')?:[])===0&&count(glob($base.'/private/.optimized-*')?:[])===0,'No originals or completed staging files in library');
    $disk=array_sum(array_map('filesize',glob($base.'/private/*.webp')));photoCheck($disk===$library->overview()['stats']['bytes'],'Storage includes full images and thumbnails');
    // A failed metadata write must roll back and remove the optimized pair.
    $fresh=$base.'/fresh.png';photoFixture($fresh,101,67);$before=glob($base.'/private/*.webp');
    $db->exec("CREATE TRIGGER widget_photos_force_failure BEFORE INSERT ON widget_photos FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture write failure'");
    photoReject(fn()=>$library->ingest(photoUpload($fresh)));
    $db->exec('DROP TRIGGER widget_photos_force_failure');
    photoCheck(glob($base.'/private/*.webp')===$before&&!glob($base.'/private/.optimized-*'),'SQL failure leaves no new optimized files');
    // Separate PHP processes race on the same new source; only one asset pair may be installed.
    $race=$base.'/race.png';photoFixture($race,321,123);$processes=[];
    for($i=0;$i<2;$i++){
        $code='require '.var_export(__DIR__.'/../includes/widget-photos.php',true).';$db=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$l=new WidgetPhotoLibrary($db,'.var_export($base.'/private',true).');echo $l->ingest('.var_export(photoUpload($race),true).')["status"];';
        $p=proc_open([PHP_BINARY,'-d','memory_limit=512M','-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$p,$pipes];
    }
    $outputs=[];foreach($processes as[$p,$pipes]){$outputs[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);photoCheck(proc_close($p)===0,'Concurrent upload completed: '.$err);}
    sort($outputs);photoCheck($outputs===['duplicate','success'],'Concurrent duplicates installed once');
    // Symlinks never expose arbitrary files. A failed physical deletion is retryable and unavailable.
    $row=$db->query('SELECT * FROM widget_photos WHERE deleted_at_utc IS NULL LIMIT 1')->fetch();$path=$library->image($row['id'],'thumb')['path'];unlink($path);symlink($source,$path);
    photoReject(fn()=>$library->image($row['id'],'thumb'),'not_found');photoReject(fn()=>$library->delete($row['id']),'cleanup_pending');
    photoCheck($library->find($row['id'])===null&&count($library->overview()['pending_deletions'])===1,'Pending deletion is private and visible for retry');
    unlink($path);$library->delete($row['id']);photoCheck($library->overview()['pending_deletions']===[],'Retry deletion clears pending state');
    echo "PASS $count GD/WebP/private-file/MariaDB/rollback/concurrency checks; isolated database only\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file){$file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($base);
}
