<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/widget-photo-publications.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photos.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photo-publications.php';
$db=new PDO('mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='widget_photos_test')throw new RuntimeException('Isolated test DB required');
$n=0;
function checkPublication(bool $ok,string $message):void {global $n;if(!$ok)throw new RuntimeException($message);$n++;}
function rejectPublication(Closure $f,string $reason):void {try{$f();}catch(WidgetPhotoException $e){checkPublication($e->reason===$reason,'Unexpected rejection: '.$e->reason);return;}throw new RuntimeException('Expected '.$reason);}
function at(string $v):DateTimeImmutable{return new DateTimeImmutable('2027-01-'.$v,new DateTimeZone('UTC'));}
function resetPublications(PDO $db):WidgetPhotoPublications {
 foreach(['widget_photo_publication_state','widget_photo_publication_history','widget_photo_publications','widget_photos'] as $table)$db->exec('DROP TABLE IF EXISTS '.$table);
 runWidgetPhotosMigration($db);runWidgetPhotoPublicationsMigration($db);runWidgetPhotoPublicationsMigration($db);
 foreach([1,2,3] as $v){$id=str_pad((string)$v,32,'0',STR_PAD_LEFT);$db->prepare("INSERT INTO widget_photos (id,original_name,width,height,thumb_width,thumb_height,bytes,thumb_bytes,is_active,processing_version,created_at_utc,updated_at_utc) VALUES (?,?,10,10,10,10,1,1,1,1,'2027-01-01','2027-01-01')")->execute([$id,'foto-'.$v]);}
 return new WidgetPhotoPublications($db);
}
function pid(int $n):string{return str_pad((string)$n,32,'0',STR_PAD_LEFT);}
$s=resetPublications($db);
$first=$s->tick(at('01 02:59:59'));checkPublication($first['mode']==='automatic','Automatic initial selection');
checkPublication($s->tick(at('01 02:59:59'))['id']===$first['id'],'Repeated cron idempotent');
$second=$s->tick(at('01 03:00:00'));checkPublication($first['photo_id']!==$second['photo_id'],'Buenos Aires midnight changes photo');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history WHERE ended_at_utc IS NULL')->fetchColumn()===1,'Exactly one current history');
$third=$s->tick(at('02 03:00:00'));checkPublication(count(array_unique([$first['photo_id'],$second['photo_id'],$third['photo_id']]))===3,'Never-published before repeats');
$s=resetPublications($db);$s->tick(at('01 10:00'));
$manual=$s->save(pid(10),pid(2),'manual',null,null,'daily',null,at('01 11:00'));
checkPublication($s->tick(at('01 11:00'))['mode']==='manual','Manual replaces automatic immediately');
checkPublication($manual['ends_at_utc']==='2027-01-02 03:00:00.000000','Manual until next local midnight');
$s->save(pid(10),pid(2),'manual',null,null,'daily',null,at('01 11:01'));
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publications')->fetchColumn()===1,'Repeated manual request not duplicated');
checkPublication($s->tick(at('02 03:00'))['mode']==='automatic','Resume automatic after manual daily expiry');
$s=resetPublications($db);
$s->save(pid(11),pid(1),'manual',null,at('01 12:00'),'fixed',null,at('01 10:00'));
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn()===1,'Manual start creates no phantom automatic publication');
checkPublication($s->tick(at('01 11:59:59'))['mode']==='manual','Fixed manual remains until deadline');
checkPublication($s->tick(at('01 12:00'))['mode']==='automatic','Fixed manual expires exactly');
$s=resetPublications($db);
$s->save(pid(12),pid(1),'manual',null,null,'indefinite',null,at('01 10:00'));
checkPublication($s->tick(at('04 10:00'))['publication_id']===pid(12),'Indefinite overrides daily changes');
rejectPublication(fn()=>$s->save(pid(13),pid(2),'scheduled',at('05 10:00'),at('05 11:00'),'fixed',null,at('04 10:00')),'publication_conflict');
$s->finish(pid(12),at('04 10:01'));checkPublication($s->tick(at('04 10:01'))['mode']==='automatic','Early finish resumes automatic');
$s->finish(pid(12),at('04 10:02'));checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history WHERE ended_at_utc IS NULL')->fetchColumn()===1,'Repeated finish idempotent');
$s=resetPublications($db);
$s->save(pid(20),pid(1),'scheduled',at('02 10:00'),at('02 11:00'),'fixed',null,at('01 10:00'));
rejectPublication(fn()=>$s->save(pid(21),pid(2),'scheduled',at('02 10:30'),at('02 12:00'),'fixed',null,at('01 10:00')),'publication_conflict');
$s->save(pid(21),pid(2),'scheduled',at('02 11:00'),at('02 12:00'),'fixed',null,at('01 10:00'));
$updated=$s->save(pid(21),pid(3),'scheduled',at('02 11:00'),at('02 12:30'),'fixed',1,at('01 10:01'));
checkPublication((int)$updated['revision']===2,'Future schedule editable');
rejectPublication(fn()=>$s->save(pid(21),pid(3),'scheduled',at('02 11:00'),at('02 13:00'),'fixed',1,at('01 10:02')),'stale_publication');
$s->tick(at('02 10:00'));checkPublication($s->tick(at('02 10:30'))['publication_id']===pid(20),'Scheduled begins');
checkPublication($s->tick(at('02 11:00'))['publication_id']===pid(21),'Adjacent schedules transition without automatic gap');
checkPublication($s->tick(at('02 12:30'))['mode']==='automatic','Scheduled ends and automatic resumes');
$s=resetPublications($db);
$s->save(pid(22),pid(1),'scheduled',at('02 10:00'),at('02 11:00'),'fixed',null,at('01 10:00'));$s->cancel(pid(22),1,at('01 10:01'));
checkPublication($s->tick(at('02 10:00'))['mode']==='automatic','Cancelled future does not run');
$s=resetPublications($db);$s->tick(at('01 10:00'));
$s->save(pid(30),pid(2),'scheduled',at('02 10:00'),at('02 11:00'),'fixed',null,at('01 10:01'));
$s->save(pid(31),pid(3),'scheduled',at('04 10:00'),at('04 11:00'),'fixed',null,at('01 10:02'));
$recovered=$s->tick(at('03 12:00'));checkPublication($recovered['mode']==='automatic','Recovery returns to current automatic day');
checkPublication($db->query("SELECT status FROM widget_photo_publications WHERE id='".pid(30)."'")->fetchColumn()==='missed','Missed schedule not invented');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn()===2,'Outage does not fabricate past daily publications');
checkPublication($s->tick(at('04 10:30'))['publication_id']===pid(31),'Recovery inside ongoing schedule starts it');
$s=resetPublications($db);$current=$s->tick(at('01 10:00'));
$s->save(pid(40),pid(2),'scheduled',at('02 10:00'),at('02 11:00'),'fixed',null,at('01 10:01'));
$s->photoChange(fn()=>$db->prepare('UPDATE widget_photos SET is_active=0 WHERE id=?')->execute([pid(2)]),at('01 10:02'));
checkPublication($db->query("SELECT status FROM widget_photo_publications WHERE id='".pid(40)."'")->fetchColumn()==='invalid','Deactivate cancels future reservation');
$s->photoChange(fn()=>$db->exec('UPDATE widget_photos SET is_active=0'),at('01 10:03'));
checkPublication($s->tick(at('01 10:03'))===null,'No active photos means no publication');
$s->photoChange(fn()=>$db->prepare('UPDATE widget_photos SET is_active=1 WHERE id=?')->execute([pid(3)]),at('01 10:04'));
checkPublication($s->tick(at('01 10:04'))['photo_id']===pid(3),'Recover after active pool restored');
$s=resetPublications($db);$s->tick(at('01 10:00'));$before=(int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn();
$db->exec("CREATE TRIGGER widget_history_fail BEFORE INSERT ON widget_photo_publication_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture failure'");
try{$s->save(pid(50),pid(2),'manual',null,null,'indefinite',null,at('01 11:00'));throw new RuntimeException('Failure expected');}catch(PDOException $e){checkPublication(true,'Write failure injected');}
$db->exec('DROP TRIGGER widget_history_fail');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publications')->fetchColumn()===0,'Failure rolls back reservation');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn()===$before,'Failure rolls back history close');
checkPublication($s->tick(at('01 11:00'))['mode']==='automatic','Recovery after rollback');
// Multiple independent PHP processes race on one midnight; only one effective row is added.
$s=resetPublications($db);$s->tick(at('01 02:59:59'));$processes=[];
for($i=0;$i<3;$i++){
 $code='require '.var_export(__DIR__.'/../includes/widget-photo-publications.php',true).';$d=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$s=new WidgetPhotoPublications($d);echo $s->tick(new DateTimeImmutable("2027-01-01 03:00:00",new DateTimeZone("UTC")))["id"];';
 $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$p,$pipes];
}
$output=[];foreach($processes as [$p,$pipes]){$output[]=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);checkPublication(proc_close($p)===0,'Concurrent cron: '.$error);}
checkPublication(count(array_unique($output))===1,'Concurrent cron observes same unique publication');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn()===2,'Exactly one midnight publication');
// Unique generated slot is also a database-level invariant, independent of application lock.
try{$db->exec("INSERT INTO widget_photo_publication_history (photo_id,photo_name,mode,started_at_utc) VALUES ('".pid(1)."','fixture','automatic','2027-01-01 04:00:00')");throw new RuntimeException('Duplicate open publication accepted');}catch(PDOException $e){checkPublication($e->getCode()==='23000','DB rejects second open publication');}
// Competing reservations must not both pass the overlap test.
$s=resetPublications($db);$processes=[];
for($i=0;$i<2;$i++){
 $code='require '.var_export(__DIR__.'/../includes/widget-photo-publications.php',true).';$d=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$s=new WidgetPhotoPublications($d);try{$s->save("'.pid(70+$i).'","'.pid(1+$i).'","scheduled",new DateTimeImmutable("2027-01-02 10:00 UTC"),new DateTimeImmutable("2027-01-02 11:00 UTC"),"fixed",null,new DateTimeImmutable("2027-01-01 10:00 UTC"));echo "saved";}catch(WidgetPhotoException $e){echo $e->reason;}';
 $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$p,$pipes];
}
$results=[];foreach($processes as[$p,$pipes]){$results[]=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);checkPublication(proc_close($p)===0,'Concurrent reservation: '.$error);}
sort($results);checkPublication($results===['publication_conflict','saved'],'Conflicting concurrent reservations serialized');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publications')->fetchColumn()===1,'Only one conflicting reservation persisted');
// The same manual form submitted by independent workers must materialize once.
$s=resetPublications($db);$processes=[];
for($i=0;$i<3;$i++){
 $code='require '.var_export(__DIR__.'/../includes/widget-photo-publications.php',true).';$d=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$s=new WidgetPhotoPublications($d);echo $s->save("'.pid(75).'","'.pid(1).'","manual",null,null,"indefinite",null,new DateTimeImmutable("2027-01-01 10:00 UTC"))["id"];';
 $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$p,$pipes];
}
$results=[];foreach($processes as[$p,$pipes]){$results[]=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);checkPublication(proc_close($p)===0,'Concurrent manual: '.$error);}
checkPublication(count(array_unique($results))===1&&(int)$db->query('SELECT COUNT(*) FROM widget_photo_publications')->fetchColumn()===1,'Same manual request persisted once');
checkPublication((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn()===1,'Same manual request has one history row');
// Real library operations must cancel publications before clearing metadata/files.
$s=resetPublications($db);$db->exec('UPDATE widget_photos SET is_active=0');
$dir=sys_get_temp_dir().'/widget-publication-library-'.bin2hex(random_bytes(6));mkdir($dir,0700);
$library=new WidgetPhotoLibrary($db,$dir.'/private');
try {
 $ids=[];
 for($i=0;$i<2;$i++){
  $file=$dir.'/photo'.$i.'.png';$image=imagecreatetruecolor(20+$i,10);imagefill($image,0,0,imagecolorallocate($image,10+$i*80,50,80));imagepng($image,$file);unset($image);
  $ids[]=$library->ingest(['name'=>basename($file),'tmp_name'=>$file,'size'=>filesize($file),'error'=>UPLOAD_ERR_OK])['photo']['id'];
 }
 $s->save(pid(80),$ids[0],'manual',null,null,'indefinite',null,at('01 10:00'));
 $library->setActive($ids[0],false);
 checkPublication($s->tick(at('01 10:00'))['photo_id']===$ids[1],'Library deactivation immediately resumes automatic');
 $s->save(pid(81),$ids[1],'scheduled',at('02 10:00'),at('02 11:00'),'fixed',null,at('01 10:01'));
 $library->delete($ids[1]);
 checkPublication($s->tick(at('01 10:01'))===null,'Deleting current automatic photo leaves no invalid publication');
 checkPublication($db->query("SELECT status FROM widget_photo_publications WHERE id='".pid(81)."'")->fetchColumn()==='invalid','Library deletion invalidates future publication');
 checkPublication($db->query("SELECT photo_name FROM widget_photo_publication_history WHERE photo_id='".$ids[1]."' LIMIT 1")->fetchColumn()==='photo1.png','History retains photo name after tombstone purge');
}finally{
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file){$file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($dir);
}
// Process exit after an uncommitted close releases the lock and rolls the change back.
$s=resetPublications($db);$original=$s->tick(at('01 10:00'));
$code='$d=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$d->beginTransaction();$d->query("SELECT id FROM widget_photo_publication_state WHERE id=1 FOR UPDATE");$d->exec("UPDATE widget_photo_publication_history SET ended_at_utc=\'2027-01-01 11:00:00\' WHERE open_slot=1");exit(17);';
$p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);checkPublication(proc_close($p)===17,'Worker terminated before commit: '.$error);
checkPublication($s->tick(at('01 11:00'))['id']===$original['id'],'Uncommitted worker changes rolled back and lock recovered');
echo "PASS $n MariaDB publication/transition/conflict/recovery/rollback/concurrency checks; isolated DB only\n";
