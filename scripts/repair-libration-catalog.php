<?php
// CLI only: additive, idempotent repair; never update/delete published rows.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/web-database.php';
$options = getopt('', ['input:', 'backup:', 'apply']);
if (!isset($options['input'], $options['backup'])) throw new RuntimeException('--input and --backup are required');
$input = file_get_contents($options['input']);
if (hash('sha256', $input) !== '13cd47c924a83cc19efc5863a43226a741d9edada66771261d36dbac1ff9b4a1') throw new RuntimeException('Recovered payload checksum mismatch');
$events = json_decode($input, true, 512, JSON_THROW_ON_ERROR);
if (count($events) !== 50) throw new RuntimeException('Expected exactly 50 recovered events');
$keys=[];$dates=[];
foreach ($events as $event) {
    $time=new DateTimeImmutable($event['event_time']);$day=$time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
    if ($event['event_group']!=='lunar_libration' || $event['event_type']!=='libration_north'
        || $event['event_key']!=='lunar-libration:v2:latitude:north:'.$day
        || isset($keys[$event['event_key']]) || $event['data']['generation']['calculation_model']!=='de421-moon-me-libration-extrema-v1') {
        throw new RuntimeException('Unexpected repair event');
    }
    $keys[$event['event_key']]=true;$dates[]=$day;
}
$config=loadWebDatabaseConfig(null);$db=getWebDatabaseConnection();
$identity=$db->query('SELECT @@hostname AS host,DATABASE() AS db,@@session.time_zone AS tz')->fetch();
if ($config['host']!=='167.250.5.107' || $identity['host']!=='roma.mariadb' || $identity['db']!=='aquellaslunascom_web') throw new RuntimeException('Unexpected production database');
$db->beginTransaction();
try {
    $before=$db->query('SELECT * FROM astronomical_events ORDER BY id')->fetchAll();
    $ddl=$db->query('SHOW CREATE TABLE astronomical_events')->fetch();
} finally {$db->rollBack();}
$backup=$options['backup'];$parent=realpath(dirname($backup));$root=realpath(__DIR__.'/..');
if ($parent===false || $parent===$root || str_starts_with($parent,$root.DIRECTORY_SEPARATOR) || file_exists($backup)) throw new RuntimeException('Use a new backup outside the web root');
$raw=json_encode(['identity'=>$identity,'ddl'=>$ddl,'rows'=>$before],JSON_THROW_ON_ERROR);
$compressed=gzencode($raw,9);if(file_put_contents($backup,$compressed,LOCK_EX)!==strlen($compressed))throw new RuntimeException('Backup failed');
if(gzdecode(file_get_contents($backup))!==$raw)throw new RuntimeException('Backup verification failed');
echo 'Verified backup '.hash_file('sha256',$backup).' rows='.count($before).PHP_EOL;
$existing=[];foreach($before as $row)$existing[$row['event_key']??'']=$row;
$pending=[];
foreach($events as $event){
    $row=$existing[$event['event_key']]??null;
    if($row!==null){
        if($row['event_type']!==$event['event_type'] || substr($row['event_time'],0,19)!==(new DateTimeImmutable($event['event_time']))->format('Y-m-d H:i:s') || json_decode($row['data'],true)!=$event['data'])throw new RuntimeException('Existing repair row differs');
    }else $pending[]=$event;
}
if(count($pending)!==0 && count($pending)!==50)throw new RuntimeException('Unexpected partial repair');
if(!isset($options['apply'])){echo 'Dry run: additive inserts='.count($pending).PHP_EOL;exit;}
// Dedicated connection override; never change WEB_DB_READ_ONLY or Docker configuration.
$writer=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$config['host'],$config['port'],$config['name']),$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$writerIdentity=$writer->query('SELECT @@hostname AS host,DATABASE() AS db')->fetch();
if($writerIdentity['host']!==$identity['host'] || $writerIdentity['db']!==$identity['db'])throw new RuntimeException('Writer identity mismatch');
$writer->beginTransaction();
try{
    $current=$writer->query('SELECT * FROM astronomical_events ORDER BY id FOR UPDATE')->fetchAll();
    if($current!==$before)throw new RuntimeException('Catalog changed since backup');
    $insert=$writer->prepare('INSERT INTO astronomical_events (event_group,event_type,event_key,event_time,title,description,data,importance) VALUES (?,?,?,?,?,?,?,?)');
    foreach($pending as $event)$insert->execute([$event['event_group'],$event['event_type'],$event['event_key'],(new DateTimeImmutable($event['event_time']))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),$event['title'],$event['description'],json_encode($event['data'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$event['importance']]);
    $after=$writer->query('SELECT * FROM astronomical_events ORDER BY id')->fetchAll();$byId=[];foreach($after as $row)$byId[$row['id']]=$row;
    foreach($before as $row)if(($byId[$row['id']]??null)!==$row)throw new RuntimeException('Published row changed');
    if(count($after)!==count($before)+count($pending) || (int)$writer->query("SELECT COUNT(*) FROM astronomical_events WHERE event_group='lunar_libration'")->fetchColumn()!==8057)throw new RuntimeException('Unexpected inventory');
    $writer->commit();echo 'Committed additive inserts='.count($pending).'; all previous rows unchanged'.PHP_EOL;
}catch(Throwable $e){if($writer->inTransaction())$writer->rollBack();throw $e;}
