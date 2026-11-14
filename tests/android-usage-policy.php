<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/android/usage-policy.php';
require_once dirname(__DIR__).'/includes/android/http.php';
$checks=0;
function checkUsage(bool $value): void {global $checks;if(!$value)throw new RuntimeException('Assertion failed');$checks++;}
function rejectUsage(callable $run):void {try{$run();throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException){checkUsage(true);}}
$default=androidUsageValidate(androidUsageDefault());checkUsage(count($default['rules'])===41);
checkUsage(array_keys(androidUsageDefault(2)['rules'])===array_keys(androidUsageCatalog()));
$bad=$default;unset($bad['rules']['screen.moon']);rejectUsage(fn()=>androidUsageValidate($bad));
$bad=$default;$bad['rules']['screen.injected']=$bad['rules']['screen.moon'];rejectUsage(fn()=>androidUsageValidate($bad));
$bad=$default;$bad['rules']['screen.moon']['hidden']='true';rejectUsage(fn()=>androidUsageValidate($bad));
$bad=$default;$bad['lunar_default_filters']['basic'][]='NODE';rejectUsage(fn()=>androidUsageValidate($bad));
$bad=$default;$bad['lunar_default_filters']['basic'][]='PHASE';rejectUsage(fn()=>androidUsageValidate($bad));
$bad=$default;$bad['compatibility']['catalog_version']=2;rejectUsage(fn()=>androidUsageValidate($bad));
$v2=androidUsageProject($default,2);checkUsage(count($v2['rules'])===49);
checkUsage(androidUsageProject($v2,1)===$default);
checkUsage($v2['compatibility']===['min_version_code'=>12,'catalog_version'=>2]);
foreach (array_diff_key($v2['rules'],$default['rules']) as $rule) checkUsage($rule===['minimum_level'=>'complete','hidden'=>false]);
$directory=sys_get_temp_dir().'/usage-test-'.bin2hex(random_bytes(8));$store=new AndroidUsageStore($directory);
try {
    checkUsage($store->read()['current']===$default);checkUsage(!is_dir($directory));
    $next=$default;$next['rules']['screen.planner']['minimum_level']='basic';
    checkUsage($store->publish($next,1)['revision']===2);
    checkUsage($store->read()['current']['rules']['screen.planner']['minimum_level']==='basic');
    checkUsage(is_file($directory.'/previous.json'));
    rejectUsage(fn()=>$store->publish($default,1));
    checkUsage($store->publish($default,2,1)['revision']===3);
    checkUsage(androidUsageProject($store->read()['current'],1)['rules']===$default['rules']);
    checkUsage(count($store->read()['history'])===2);
    $advanced=$store->read()['current'];$advanced['rules']['map.comets']['hidden']=true;
    checkUsage(androidUsageProject($advanced,1)==androidUsageProject($store->read()['current'],1));
    checkUsage(androidUsageProject($advanced,2)['rules']['map.comets']['hidden']===true);
    $before=file_get_contents($directory.'/state.json');$bad=$default;$bad['rules']=[];
    rejectUsage(fn()=>$store->publish($bad,3));checkUsage(file_get_contents($directory.'/state.json')===$before);
    $response=androidHttpRepresentation($store->read()['current'],0,null,true);checkUsage($response['status']===200);
    $cached=androidHttpRepresentation($store->read()['current'],0,'W/'.$response['headers']['ETag'],true);
    checkUsage($cached['status']===304 && $cached['body']==='');
    checkUsage($response['headers']['Cache-Control']==='public, no-cache, max-age=0, must-revalidate');
    file_put_contents($directory.'/state.json','broken');
    try{$store->read();throw new RuntimeException('Expected corrupt failure');}catch(JsonException){checkUsage(true);}
}finally {if(is_dir($directory)){foreach(glob($directory.'/*') as $f)unlink($f);rmdir($directory);}}
echo "PASS $checks checks; isolated storage, no production writes\n";
