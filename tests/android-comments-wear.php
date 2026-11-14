<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/android-comments/contracts.php';
$count=0;
function wc(bool $ok):void{global $count;if(!$ok)throw new RuntimeException('Wear assertion failed');$count++;}
function wr(callable $f):void{try{$f();}catch(InvalidArgumentException){wc(true);return;}throw new RuntimeException('Unexpected acceptance');}
$wear=['capturedAt'=>1000,'watches'=>[['nodeId'=>'watch','model'=>'Watch4','connection'=>'disconnected','observedAt'=>800,
 'confirmed'=>['id'=>'batch','observerKey'=>'place','receivedAt'=>700,'base'=>1,'end'=>900,'observer'=>['latitude'=>-35,'longitude'=>-58,'timezone'=>'America/Argentina/Buenos_Aires']]]]];
$input=['client_message_id'=>'fixture-wear-12345','text'=>'Prueba aislada','include_technical_data'=>true,'technical_data'=>['wear'=>$wear]];
wc(commentsMessage($input)['technical_data']['wear']['watches'][0]['connection']==='disconnected');
wr(fn()=>commentsMessage(array_replace($input,['include_technical_data'=>false])));
wc(commentsMessage(['client_message_id'=>'fixture-no-attach','text'=>'Sin adjunto'])['technical_data']===null);
wc(commentsTechnical(['android_version'=>'16'])===['android_version'=>'16']);
wr(fn()=>commentsTechnical(['wear'=>['secret'=>'no']]));
$bad=$wear;$bad['watches'][0]['confirmed']['observer']['latitude']=-34.6037;
wr(fn()=>commentsTechnical(['wear'=>$bad]));
$bad=$wear;$bad['watches'][0]['confirmed']['observer']['name']='Private address';
wr(fn()=>commentsTechnical(['wear'=>$bad]));
$bad=$wear;$bad['watches'][0]['connection']='online-maybe';
wr(fn()=>commentsTechnical(['wear'=>$bad]));
wr(fn()=>commentsTechnical(['wear'=>['watches'=>array_fill(0,21,['nodeId'=>'x'])]]));
echo "PASS $count Wear contract assertions; no database or network used.\n";
