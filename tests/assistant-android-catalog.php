<?php
declare(strict_types=1);
require dirname(__DIR__).'/includes/assistant/prototype.php';
$checks=0;
function kc(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function kr(Closure $run,string $label):void {try{$run();}catch(Throwable){kc(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
$root=dirname(__DIR__);$path=$root.'/docs/asistente-astronomico/catalogo-funcional-android.json';
$md=$root.'/docs/asistente-astronomico/catalogo-funcional-android.md';$before=[hash_file('sha256',$path),hash_file('sha256',$md)];
$d=assistantAndroidKnowledge();$index=assistantAndroidFeatureIndex();
kc($d===json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR),'Backend consumes original owner JSON directly');
kc(count($index)===count($d['features'])&&count($index)>=75,'Every owner card indexed, no independent reduced catalog');
kc($d['audited_build']['version_code']===25&&$d['audited_build']['version_name']==='1.1.2','Audited Android identity preserved');
kc(!is_file($root.'/includes/assistant/android-knowledge.json'),'No independent knowledge copy');
preg_match_all('/^### (.+) \(`([a-z0-9_.-]+)`\)$/m',file_get_contents($md),$heads,PREG_SET_ORDER);
kc(count($heads)===count($index),'Paired Markdown count matches JSON');
foreach($heads as $h)kc(isset($index[$h[2]])&&$index[$h[2]]['name']===$h[1],'Owner Markdown ID/name match '.$h[2]);
$markdown=file_get_contents($md);
foreach($index as $id=>$f){
    $heading='### '.$f['name'].' (`'.$id.'`)';$at=strpos($markdown,$heading);$end=strpos($markdown,"\n### ",$at+strlen($heading));
    $block=substr($markdown,$at,$end===false?null:$end-$at);
    $values=[$f['purpose'],$f['information'],$f['access_path'],$f['availability']['requirements'],$f['availability']['limitations'],$f['navigation']['existing'],$f['navigation']['pending']];
    foreach(['steps','controls','aliases','example_questions'] as $field)$values=array_merge($values,$f[$field]);
    foreach($values as $value)kc(str_contains($block,$value),'Owner human/machine content parity '.$id);
    foreach($f['evidence'] as $source)kc(isset($d['sources'][$source]),'Owner evidence reference '.$id);
}

$queries=[
 '¿Cómo activo una notificación de salida lunar?'=>'settings.notifications',
 '¿Cuál será el próximo eclipse visible?'=>'eclipses.open',
 '¿Cómo cambio de ciudad?'=>'settings.location',
 '¿Cómo uso el GPS?'=>'settings.location.automatic',
 'Trayectorias de planetas en el mapa del cielo'=>'map.planet-trails',
 'Trayectorias del Sol y la Luna en 3D'=>'trajectories.open',
 '¿Cómo agrego el widget Calendario solar y lunar?'=>'help.widgets.solar_lunar',
 '¿Cómo agrego el widget Calendario lunar mensual?'=>'help.widgets.monthly_moon',
 '¿Por qué no veo Fotografía?'=>'photography.open',
 '¿Cómo cambio a Completo?'=>'settings.usage',
 '¿Cómo configuro mi carátula para reloj?'=>'about.watch_faces',
];
$context=assistantContext(['reference_instant'=>'2026-12-05T18:00:00Z','observer'=>['latitude'=>-34.6,'longitude'=>-58.4,'elevation_meters'=>20,'timezone'=>'America/Argentina/Buenos_Aires']]);
$client=['product'=>'aquellas_lunas','module'=>'mobile','version_code'=>25,'level'=>'basic'];
foreach($queries as $q=>$id){
 $cards=assistantRetrieveFeatures($q,$client);
 kc($cards[0]['id']===$id,'Most pertinent card '.$id);
 kc(count($cards)<=4&&count($cards)<count($index),'Selective bounded retrieval '.$id);
 foreach($cards as $card){kc($card['availability']===$index[$card['id']]['availability'],'Preserve owner availability '.$card['id']);kc(!isset($card['evidence'])&&!isset($card['navigation']),'No internal source paths or executable routes');}
 $request=assistantBuildRequest($q,$context,ASSISTANT_DEFAULT_MODEL,[],$client);
 $wire=json_decode($request['input'][0]['content'][0]['text'],true,32,JSON_THROW_ON_ERROR);
 kc($wire['known_app_features']===$cards,'Model receives only retrieved cards');
 kc($request['text']['format']['schema']['properties']['feature_ids']['items']['enum']===array_column($cards,'id'),'Model schema only permits received IDs');
 kc($wire['android_catalog']['verification_limits']===$d['verification_limits'],'Global owner verification limits retained');
 kc(count($wire['available_operations'])===2,'Informational operation candidates never become tools');
}
$photo=assistantRetrieveFeatures('¿Por qué no veo Fotografía?',$client);
kc($photo[0]['eligibility']['state']==='below_default_level'&&in_array('settings.usage',array_column($photo,'id'),true),'Lower level retains informative card and level guidance');
kc(str_contains(assistantFeatureHelp('photography.open',$client),'Por defecto requiere el nivel Fotografía'),'Default level explained without promising effective access');
$old=$client;$old['version_code']=24;
kc(assistantFeatureEligibility($index['sky.day.open'],$old)['build_status']==='different_build_unverified','No invented minimum version for older APK');
kc(str_contains(assistantFeatureHelp('settings.location',$old),'otra compilación pueden variar'),'Different version is disclosed');
$wear=$client;$wear['module']='wear';$wear['version_code']=25;
kc(assistantFeatureEligibility($index['sky.day.open'],$wear)['build_status']==='different_build_unverified','Same version number in Wear is not authenticated mobile');
$wear['version_code']=$d['audited_build']['wear_version_code'];
kc(assistantFeatureEligibility($index['about.watch_faces.complications'],$wear)['build_status']==='audited_wear_component','Wear component is identified from owner metadata');
kc(assistantFeatureReferences(['about.watch_faces.complications'],$wear)[0]['action_available']===false,'Audited Wear component does not authorize native navigation');
$hidden=assistantFeatureEligibility($index['night.details'],$client);kc($hidden['state']==='default_hidden','Hidden default retained');
$off=$client;$off['comments_enabled']=false;
kc(assistantFeatureEligibility($index['comments.open'],$off)['state']==='reported_disabled','Comments global flag treated separately');
$off=$client;$off['policy']=['screen.photography'=>false];
kc(assistantFeatureEligibility($index['photography.open'],$off)['state']==='reported_disabled','Reported primary policy restriction is respected');
$off=$client;$off['policy']=['screen.trajectories'=>false];
kc(assistantFeatureEligibility($index['trajectories.open'],$off)['state']!=='reported_disabled','Local trajectories capability is not a remote policy override');
$spoof=$client;$spoof['supported_actions']=['settings.notifications'];$spoof['registry_verified']=true;
kc(assistantFeatureReferences(['settings.notifications'],$spoof)[0]['action_available']===false,'Catalog and declared client flags never enable navigation');
$q='¿Cómo activo una notificación de salida lunar?';$cards=assistantRetrieveFeatures($q);
$selected=$cards[0];
kc($selected['steps']===$index['settings.notifications']['steps']&&in_array('Salidas de la Luna',$selected['controls'],true),'Verified category and permission steps preserved');
kc(str_contains($selected['availability']['limitations'],'No hay avisos para pasos ordinarios'),'Do not invent ordinary satellite pass alerts');
$none=assistantBuildRequest('zzzzzzzz',$context,ASSISTANT_DEFAULT_MODEL,[]);
kc($none['text']['format']['schema']['properties']['feature_ids']['maxItems']===0,'No feature IDs allowed without retrieved cards');
$dup=$d;$dup['features'][]=$d['features'][0];kr(fn()=>assistantValidateAndroidCatalog($dup),'Duplicate IDs rejected');
$unknown=$d;$unknown['schema_version']=2;kr(fn()=>assistantValidateAndroidCatalog($unknown),'Unknown incompatible schema fails closed');
$wrong=$d;$wrong['product']='aquellos_cielos';kr(fn()=>assistantValidateAndroidCatalog($wrong),'Different product cannot replace AL catalog');
$optional=$d;$optional['features'][0]['optional_future_information']='new';kc(assistantValidateAndroidCatalog($optional)===$optional,'Compatible optional additions preserved, not stripped or edited');
$empty=$d;$empty['features']=[];kr(fn()=>assistantValidateAndroidCatalog($empty),'Missing catalog is not a valid empty guide');
kc($before===[hash_file('sha256',$path),hash_file('sha256',$md)],'Owner artifacts remain byte-identical');
echo "PASS $checks checks; official catalog, selective retrieval, levels/build/availability, no OpenAI or network\n";
