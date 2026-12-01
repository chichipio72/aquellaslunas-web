<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/android/solar-geometries.php';
function check(bool $value,string $message):void { if (!$value) throw new RuntimeException($message); }
function rejects(callable $operation,string $message):void { try { $operation(); } catch (Throwable) { return; } throw new RuntimeException($message); }
$repo=new SolarGeometryCatalog(); $bytes=0; $counts=[];
foreach ($repo->catalog['events'] as $entry) {
    check($repo->available($entry),'Availability');
    [$raw,$manifest]=$repo->manifest($entry);
    $stream=$repo->open($entry,'geometry.alsg.gz');
    check(fread($stream,2)==="\x1f\x8b",'gzip'); fclose($stream);
    check($repo->find(null,$entry['event_key'])===$entry,'Stable event_key');
    check($repo->find($entry['id'])===$entry,'Stable UUID');
    $bytes+=$entry['files']['geometry.alsg.gz']['bytes'];
    $counts[$entry['type']]=($counts[$entry['type']]??0)+1;
}
check(count($repo->catalog['events'])===340,'Catalog size');
check($repo->next('2026-11-26T00:00:00Z')['date']==='2027-02-06','Next global');
check($repo->next('1800-01-01T00:00:00Z')['date']==='1900-05-28','First in coverage');
check($repo->next('2051-01-01T00:00:00Z')===null,'No out-of-coverage event');
$first=$repo->catalog['events'][0];check($repo->next($first['maximum_utc'])['id']!==$first['id'],'Strictly after maximum');
check($repo->find('00000000-0000-0000-0000-000000000000')===null,'Unknown');
rejects(fn()=>$repo->find($first['id'],$first['event_key']),'Ambiguous lookup accepted');
rejects(fn()=>$repo->open($first,'../../.env'),'Arbitrary resource accepted');
foreach (['"sha256-abc"','W/"sha256-abc"','"other", W/"sha256-abc"','*'] as $header) check(solarGeometryEtagMatches('"sha256-abc"',$header),'Conditional match');
check(!solarGeometryEtagMatches('"sha256-abc"','"sha256-other"'),'Conditional false positive');
$directory=sys_get_temp_dir().'/solar-geometry-test-'.bin2hex(random_bytes(8));mkdir($directory,0700);
try {
    copy(dirname(__DIR__).'/storage/solar-eclipses/catalog-manifest.json',$directory.'/catalog-manifest.json');
    copy(dirname(__DIR__).'/storage/solar-eclipses/SHA256SUMS',$directory.'/SHA256SUMS');
    $fixture=new SolarGeometryCatalog($directory); check(!$fixture->available($first),'Missing package');
    mkdir($directory.'/eclipses');mkdir($directory.'/'.$first['directory']);
    $file=$directory.'/'.$first['manifest'];
    $original=file_get_contents(dirname(__DIR__).'/storage/solar-eclipses/'.$first['manifest']);
    file_put_contents($file,$original.' ');
    rejects(fn()=>$fixture->manifest($first),'Corrupt manifest accepted');
    $m=json_decode($original,true,64,JSON_THROW_ON_ERROR);$m['identity']['id']='00000000-0000-0000-0000-000000000000';
    $altered=json_encode($m,JSON_THROW_ON_ERROR);file_put_contents($file,$altered);
    $descriptor=$first;$descriptor['files']['manifest.json']=['bytes'=>strlen($altered),'sha256'=>hash('sha256',$altered)];
    rejects(fn()=>$fixture->manifest($descriptor),'Wrong identity accepted');
    file_put_contents($directory.'/catalog-manifest.json','{}');
    rejects(fn()=>new SolarGeometryCatalog($directory),'Corrupt root catalog accepted');
    unlink($file);rmdir($directory.'/'.$first['directory']);rmdir($directory.'/eclipses');
} finally {
    unlink($directory.'/catalog-manifest.json');unlink($directory.'/SHA256SUMS');rmdir($directory);
}
echo json_encode(['status'=>'passed','packages'=>340,'compressed_bytes'=>$bytes,'types'=>$counts,'checks'=>'all manifest/gzip hashes, identities, coverage, ETags, missing/corrupt/foreign metadata'],JSON_PRETTY_PRINT)."\n";
