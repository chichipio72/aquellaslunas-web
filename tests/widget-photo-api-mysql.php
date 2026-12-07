<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/widget-photo-api.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photos.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photo-publications.php';
$db=new PDO('mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='widget_photos_test')throw new RuntimeException('Isolated database required');
foreach(['widget_photo_publication_state','widget_photo_publication_history','widget_photo_publications','widget_photos'] as $t)$db->exec('DROP TABLE IF EXISTS '.$t);
runWidgetPhotosMigration($db);runWidgetPhotoPublicationsMigration($db);$n=0;
function snapshotCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$s=new WidgetPhotoPublications($db);$t=new DateTimeImmutable('2027-01-03T12:00:00Z');
snapshotCheck($s->currentSnapshot($t)===null,'No active photos means empty without fabrication');
$ids=[];for($i=1;$i<=3;$i++){$id=str_pad((string)$i,32,'0',STR_PAD_LEFT);$ids[]=$id;$db->prepare("INSERT INTO widget_photos (id,original_name,optimized_sha256,width,height,thumb_width,thumb_height,bytes,thumb_bytes,is_active,processing_version,created_at_utc,updated_at_utc) VALUES (?,?,?,10,10,10,10,100,10,1,1,UTC_TIMESTAMP(),UTC_TIMESTAMP())")->execute([$id,'PRIVATE NAME '.$i,str_repeat((string)$i,64)]);}
$row=$s->currentSnapshot($t);snapshotCheck($row['mode']==='automatic','API recovers initial automatic if cron is late');
$reconciled=$db->query('SELECT last_reconciled_utc FROM widget_photo_publication_state WHERE id=1')->fetchColumn();$again=$s->currentSnapshot($t->modify('+5 seconds'));
snapshotCheck($again['id']===$row['id']&&$db->query('SELECT last_reconciled_utc FROM widget_photo_publication_state WHERE id=1')->fetchColumn()===$reconciled,'Normal polling is indexed read-only, no reconciliation write');
$schedule=str_repeat('a',32);$s->save($schedule,$ids[1],'scheduled',$t->modify('+10 minutes'),$t->modify('+20 minutes'),'fixed',null,$t);
snapshotCheck($s->currentSnapshot($t)['effective_end_utc']==='2027-01-03 12:10:00.000000','Current end is truncated by upcoming schedule without exposing its photo');
$scheduled=$s->currentSnapshot($t->modify('+10 minutes'));snapshotCheck($scheduled['mode']==='scheduled'&&$scheduled['photo_id']===$ids[1],'Due schedule recovers without waiting for cron');
$automatic=$s->currentSnapshot($t->modify('+20 minutes'));snapshotCheck($automatic['mode']==='automatic'&&$automatic['id']!==$scheduled['id'],'Expiry creates a new publication identity');
$config=['active_key_id'=>'v1','keys'=>['v1'=>str_repeat('f',64)]];$fields=widgetPhotoApiSignedFields($automatic,$config,$t->modify('+20 minutes')->getTimestamp());
$manual=str_repeat('b',32);$s->save($manual,$ids[2],'manual',null,null,'indefinite',null,$t->modify('+21 minutes'));
$current=$s->currentSnapshot($t->modify('+21 minutes'));snapshotCheck($current['mode']==='manual'&&$current['effective_end_utc']===null,'Indefinite manual has no fictional end');
try{widgetPhotoApiAssertCurrent($fields,$current);throw new RuntimeException('Old URL authorized');}catch(AndroidServiceError $e){snapshotCheck($e->errorCode==='image_not_current','Old unexpired URL rejected after early transition');}
$s->finish($manual,$t->modify('+22 minutes'));$resumed=$s->currentSnapshot($t->modify('+22 minutes'));snapshotCheck($resumed['mode']==='automatic','Manual finish resumes automatic');
$doc=widgetPhotoApiDocument($resumed,$config,$t->modify('+22 minutes')->getTimestamp());snapshotCheck(!str_contains(androidJson($doc),'PRIVATE NAME')&&!str_contains(androidJson($doc),'scheduled'),'Public DTO reveals neither labels nor agenda');
$before=$resumed['id'];$db->prepare('UPDATE widget_photos SET is_active=0 WHERE id=?')->execute([$resumed['photo_id']]);
snapshotCheck($s->currentSnapshot($t->modify('+23 minutes'))['id']!==$before,'Snapshot revalidates eligibility even after direct metadata change');
$db->exec('UPDATE widget_photos SET is_active=0');snapshotCheck($s->currentSnapshot($t->modify('+24 minutes'))===null,'No eligible photo yields empty');
snapshotCheck((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history WHERE open_slot=1')->fetchColumn()===0,'No stale open publication');
echo "PASS $n indexed snapshot/transition/revocation/empty checks; isolated MariaDB only\n";
