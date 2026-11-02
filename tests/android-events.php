<?php
require __DIR__.'/../includes/android/events.php';
$c=androidEventsCatalog();$passed=0;
function verify(bool $ok):void {global $passed;if(!$ok)throw new RuntimeException('Assertion '.($passed+1));$passed++;}
$base=['family'=>'lunar_libration','start'=>'1900-01-01T00:00:00Z','end'=>'2051-01-01T00:00:00Z'];
$q=androidEventsRequest($base,$c);$empty=androidEventsPage($q,$c,0,[]);verify($empty['status']==='complete'&&$empty['events']===[]&&$empty['page']['last']);
$q=androidEventsRequest(array_replace($base,['start'=>'1899-01-01T00:00:00Z']),$c);verify(androidEventsPage($q,$c,0,[])['status']==='partial');
$q=androidEventsRequest(array_replace($base,['start'=>'2052-01-01T00:00:00Z','end'=>'2053-01-01T00:00:00Z']),$c);verify(androidEventsPage($q,$c,0,[])['status']==='outside_coverage');
foreach([['family'=>'wrong'],['page_size'=>'201'],['start'=>'1900-02-30T00:00:00Z'],['object'=>'jupiter'],['cursor'=>'garbage'],['subtype'=>['north']],['extra'=>'x']] as $bad){try{androidEventsRequest(array_replace($base,$bad),$c);throw new RuntimeException('Accepted invalid request');}catch(InvalidArgumentException $e){$passed++;}}
if(in_array('--database',$argv,true)) {
 require __DIR__.'/../includes/web-database.php';$db=getWebDatabaseConnection();$config=loadWebDatabaseConfig(null);$id=$db->query('SELECT @@hostname AS host,DATABASE() AS db,@@session.time_zone AS tz')->fetch();verify($config['host']==='167.250.5.107'&&$id['host']==='roma.mariadb'&&$id['db']==='aquellaslunascom_web');
 $input=$base;$ids=[];$keys=[];$offset=0;
 do{$q=androidEventsRequest($input,$c);$page=androidEventsFromDatabase($db,$q,$c);verify($page['status']==='complete'&&$page['page']['offset']===$offset&&$page['page']['total']===8057);foreach($page['events'] as $e){verify(!isset($ids[$e['id']]));$ids[$e['id']]=true;$keys[$e['event_key']]=true;} $offset+=count($page['events']);$input['cursor']=$page['page']['next_cursor'];}while($input['cursor']!==null);
 verify(count($ids)===8057&&count(array_filter(array_keys($keys),fn($k)=>str_starts_with($k,'lunar-libration:v2:')))===50);
 $q=androidEventsRequest(['family'=>'lunar_conjunction','object'=>'jupiter','start'=>'1980-01-01T00:00:00Z','end'=>'1981-01-01T00:00:00Z'],$c);$page=androidEventsFromDatabase($db,$q,$c);verify($page['status']==='complete'&&$page['page']['total']>0);foreach($page['events'] as $e)verify($e['object']==='jupiter');
 $q=androidEventsRequest(['family'=>'moon_phase','start'=>'2000-01-01T00:00:00Z','end'=>'2000-01-01T00:00:01Z'],$c);$page=androidEventsFromDatabase($db,$q,$c);verify($page['status']==='complete'&&$page['page']['total']===0);
}
echo 'PASS android-events: '.$passed." checks\n";
