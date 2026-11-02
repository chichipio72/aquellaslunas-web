<?php
if (PHP_SAPI !== 'cli') {http_response_code(404);exit;}
require_once __DIR__.'/../includes/astronomy-events.php';
$config=loadWebDatabaseConfig(null);$db=getWebDatabaseConnection();
$id=$db->query('SELECT @@hostname AS host,DATABASE() AS db')->fetch();
if($config['host']!=='167.250.5.107'||$id['host']!=='roma.mariadb'||$id['db']!=='aquellaslunascom_web')throw new RuntimeException('Unexpected database identity');
$db->exec('SET SESSION TRANSACTION READ ONLY');$db->beginTransaction();
try{
    $events=json_decode(file_get_contents(__DIR__.'/../scripts/data/libration-repair-20261102.json'),true,512,JSON_THROW_ON_ERROR);
    if(count($events)!==50)throw new RuntimeException('Unexpected fixture count');
    foreach($events as $event){
        $t=new DateTimeImmutable($event['event_time']);
        $items=astronomyEventsFromDatabase('lunar_libration',$t->modify('-1 second'),$t->modify('+1 second'));
        if(count($items)!==1||$items[0]['subtype']!=='libration_north'||new DateTimeImmutable($items[0]['datetime'])!=$t)throw new RuntimeException('Recovered event not queryable');
        $data=$items[0]['details'];unset($data['_source']);
        if($data!=$event['data'])throw new RuntimeException('Recovered scientific payload differs');
    }
    if((int)$db->query("SELECT COUNT(*) FROM astronomical_events WHERE event_group='lunar_libration'")->fetchColumn()!==8057)throw new RuntimeException('Unexpected inventory');
    echo "PASS: 50 recovered events through the site database adapter; scientific payloads identical; inventory 8057\n";
}finally{$db->rollBack();}
