<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/widget-photo-publications.php';
$n=0;
function publicationCheck(bool $condition,string $message):void { global $n; if(!$condition)throw new RuntimeException($message);$n++; }
function publicationReject(Closure $f,string $reason):void { try{$f();}catch(WidgetPhotoException $e){publicationCheck($e->reason===$reason,'Unexpected: '.$e->reason);return;}throw new RuntimeException('Expected rejection: '.$reason); }
publicationCheck(widgetPublicationUtc(widgetPublicationLocalInput('2027-01-01T00:00'))==='2027-01-01 03:00:00.000000','Buenos Aires midnight');
publicationCheck(widgetPublicationUtc(widgetPublicationNextDay(widgetPublicationTime('2027-01-01 02:59:59')))==='2027-01-01 03:00:00.000000','Daily deadline uses Buenos Aires, not UTC day');
foreach(['2027-02-30T10:00','2027-01-01T24:00','2027-01-01T12:00Z','bad','2027-01-01'] as $bad)publicationReject(fn()=>widgetPublicationLocalInput($bad),'invalid_date');
$photos=[['id'=>'a','last_published'=>null],['id'=>'b','last_published'=>null],['id'=>'c','last_published'=>'2027-01-01 03:00:00.000000']];
publicationCheck(widgetPublicationChoose($photos,null,fn($size)=>$size-1)['id']==='b','Random choice inside never-published group');
publicationCheck(widgetPublicationChoose($photos,'a',fn($size)=>0)['id']==='b','No consecutive repeat');
$photos=[['id'=>'a','last_published'=>'2027-01-01 00:00:00.000000'],['id'=>'b','last_published'=>'2027-01-02 00:00:00.000000']];
publicationCheck(widgetPublicationChoose($photos,null)['id']==='a','Least recently published');
publicationCheck(widgetPublicationChoose($photos,'a')['id']==='b','Consecutive exclusion before oldest');
publicationCheck(widgetPublicationChoose([$photos[0]],'a')['id']==='a','One available photo can repeat');
publicationCheck(widgetPublicationChoose([],null)===null,'Empty active pool');
$registry=require __DIR__.'/../scripts/migrations/registry.php';
$entry=array_values(array_filter($registry,static fn(array $r):bool=>$r['id']==='20261206_widget_photo_publications'));
publicationCheck(count($entry)===1&&$entry[0]['mode']==='manual'&&$entry[0]['blocks_tasks']===false,'Publication migration manual and non-blocking');
publicationCheck(is_file($entry[0]['checksum_file']),'Publication migration checksum source present');
echo "PASS $n publication timezone/priority/randomness/input checks\n";
