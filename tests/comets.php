<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/android/comets.php';
function checkComet(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$dir=sys_get_temp_dir().'/comet-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);$file=$dir.'/catalog.json';
$now=strtotime('2025-11-01 06:00 UTC');
$d=json_decode(file_get_contents(__DIR__.'/fixtures/comet-lemmon-reference.json'),true,512,JSON_THROW_ON_ERROR);
try {
 [$fine,$hash]=cometParseHorizons(json_decode(file_get_contents(__DIR__.'/fixtures/comet-horizons-response.json'),true),['pdes'=>'2025 A6'],strtotime('2025-10-28 UTC'),strtotime('2025-11-05 UTC'),43200);
 checkComet(count($fine)===17 && abs($fine[8][3]-7.59)<.2,'official Horizons format, identity and photometry');
 cometAtomicSave($file,$d);$original=file_get_contents($file);
 checkComet(cometRead($file,$now)!==null,'valid local data');
 checkComet(cometRead($file,strtotime($d['expires_at']))===null,'expired data omitted');
 $bad=$d;$bad['comets'][0]['samples'][0][0]=NAN;
 try{cometAtomicSave($file,$bad);throw new LogicException('invalid update accepted');}catch(RuntimeException $e){}
 checkComet(file_get_contents($file)===$original,'failed update preserved local bytes');
 try{cometBuild($now,fn()=>['signature'=>['version'=>'changed']]);throw new LogicException('changed format accepted');}catch(RuntimeException $e){}
 checkComet(file_get_contents($file)===$original,'upstream format failure preserved local bytes');
 $p=cometInterpolate($d['comets'][0]['samples'],4.25);
 checkComet(count($p)===3 && is_finite($p[0]),'Cartesian interpolation');
 file_put_contents($file,'corrupt');checkComet(cometRead($file,$now)===null,'corrupt data omitted');
 unlink($file);checkComet(cometRead($file,$now)===null,'missing data omitted');
 echo "OK: comet contract, cache validity, atomic rejection, source failure, interpolation, missing/corrupt data\n";
}finally{if(is_file($file))unlink($file);rmdir($dir);}
