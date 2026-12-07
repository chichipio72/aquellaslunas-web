<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/widget-photo-publications.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photos.php';
require_once __DIR__.'/../scripts/migrations/create-widget-photo-publications.php';
$db=new PDO('mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='widget_photos_test')throw new RuntimeException('Isolated DB required');
$mode=$argv[1]??'';
if($mode==='prepare'){
 foreach(['widget_photo_publication_state','widget_photo_publication_history','widget_photo_publications','widget_photos'] as $table)$db->exec('DROP TABLE IF EXISTS '.$table);
 runWidgetPhotosMigration($db);runWidgetPhotoPublicationsMigration($db);
 foreach([1,2] as $i)$db->exec("INSERT INTO widget_photos (id,original_name,width,height,thumb_width,thumb_height,bytes,thumb_bytes,is_active,processing_version,created_at_utc,updated_at_utc) VALUES ('".str_repeat((string)$i,32)."','fixture',10,10,10,10,1,1,1,1,'2027-01-01','2027-01-01')");
 $s=new WidgetPhotoPublications($db);$s->tick(new DateTimeImmutable('2027-01-01 23:00 UTC'));
 $s->save(str_repeat('a',32),str_repeat('1',32),'scheduled',new DateTimeImmutable('2027-01-02 01:00 UTC'),new DateTimeImmutable('2027-01-02 02:00 UTC'),'fixed',null,new DateTimeImmutable('2027-01-01 23:00 UTC'));
 $s->save(str_repeat('b',32),str_repeat('2',32),'scheduled',new DateTimeImmutable('2027-01-03 09:00 UTC'),new DateTimeImmutable('2027-01-03 11:00 UTC'),'fixed',null,new DateTimeImmutable('2027-01-01 23:00 UTC'));
 echo "Restart fixture prepared; restart only the isolated MariaDB container, then run verify.\n";
}elseif($mode==='verify'){
 $s=new WidgetPhotoPublications($db);$now=new DateTimeImmutable('2027-01-03 10:00 UTC');$current=$s->tick($now);
 if($current['publication_id']!==str_repeat('b',32))throw new RuntimeException('Ongoing schedule not restored');
 if($db->query("SELECT status FROM widget_photo_publications WHERE id='".str_repeat('a',32)."'")->fetchColumn()!=='missed')throw new RuntimeException('Missed schedule not marked');
 if((int)$db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn()!==2)throw new RuntimeException('Fabricated history after restart');
 if($s->tick($now)['id']!==$current['id'])throw new RuntimeException('Duplicate recovery publication');
 if($s->tick(new DateTimeImmutable('2027-01-03 11:00 UTC'))['mode']!=='automatic')throw new RuntimeException('Automatic not resumed');
 echo "PASS 5 isolated database restart/recovery checks\n";
}else throw new RuntimeException('Use prepare or verify');
