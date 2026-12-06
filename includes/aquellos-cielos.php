<?php
declare(strict_types=1);
require_once __DIR__.'/aquellos-cielos/AstronomyClient.php';
function aquellosCielosEngineConfig(): array
{
    $path=getenv('AC_ENGINE_CONFIG_FILE')?:'/home/aquellaslunascom/config/aquellos-cielos.php';
    if (!is_file($path)) return ['enabled'=>false];
    $value=require $path;
    if (!is_array($value)) throw new RuntimeException('Invalid unified astronomy configuration.');
    \AquellosCielos\Client\ClientRuntime::configure(['consumer'=>'aquellas-lunas','directory'=>getenv('AC_HTTP_STORAGE') ?: ($value['http_storage']??dirname($path,2).'/storage/ac-http')]);
    return $value;
}
function aquellosCielosEngineEnabled(string $operation): bool
{
    if(($GLOBALS['ac_owner_circuit_open']??false)===true)return false;
    $config=aquellosCielosEngineConfig();
    return ($config['enabled']??false)===true && in_array($operation,$config['operations']??['lunar-simulation','daily','range','directions','moon_instant','altitude_profile','tonight','events','moon-appearance','moon-bright-limb','libration','stations','lunar-explorer','satellite-search','satellite-lunar-search','lunar-events','scientific-batch','appearance-series','lunar-observation','observational-tonight','visibility-evaluate','visibility-reading'],true);
}
function aquellosCielosGeneral(string $functionality,array $parameters,int $timeout): ?array
{
    if (!aquellosCielosEngineEnabled($functionality)) return null;
    $config=aquellosCielosEngineConfig();$request=aquellosCielosGeneralRequest($functionality,$parameters);
    return (new \AquellosCielos\Client\AstronomyClient($config['base_url']??'https://aquelloscielos.com.ar',$timeout,$config['resolve_ip']??null))->compatibility($request);
}

function aquellosCielosGeneralRequest(string $functionality,array $parameters):array
{
    $operation=['moon_instant'=>'moon-instant','altitude_profile'=>'altitude-profile'][$functionality]??$functionality;
    $request=['operation'=>$operation,'observer'=>['latitude'=>(float)$parameters['latitude'],'longitude'=>(float)$parameters['longitude'],'elevation_meters'=>(float)($parameters['elevation_meters']??0),'timezone'=>$parameters['timezone']]];
    if (isset($parameters['datetime'])) $request['instant']=$parameters['datetime'];
    if (isset($parameters['date'])||isset($parameters['start_date'])) $request['date']=$parameters['date']??$parameters['start_date'];
    foreach (['time','days','now'] as $key) if (isset($parameters[$key])) $request[$key]=$parameters[$key];
    $options=[];
    foreach (['target','interval_minutes','detail'] as $key) if (isset($parameters[$key])) $options[$key]=$parameters[$key];
    if (isset($parameters['include_light_periods'])) $options['include_light_periods']=in_array($parameters['include_light_periods'],[true,'true',1,'1'],true);
    $request['options']=$options;
    return $request;
}

function aquellosCielosOwnerOperation(string $operation,array $parameters,int $timeout=90): ?array
{
    if (!aquellosCielosEngineEnabled($operation)) return null;
    try {
        $config=aquellosCielosEngineConfig();
        return (new \AquellosCielos\Client\AstronomyClient($config['base_url']??'https://aquelloscielos.com.ar',$timeout,$config['resolve_ip']??null))->compatibility(['operation'=>$operation]+$parameters);
    } catch (Throwable $error) {$GLOBALS['ac_owner_circuit_open']=true;$GLOBALS['ac_owner_failures'][]=['operation'=>$operation,'message'=>$error->getMessage()];error_log('Unified specialized calculation failed; transition fallback: '.get_class($error));return null;}
}
function aquellosCielosObserverPayload(object $observer): array
{
    return ['latitude'=>$observer->latitudeDegrees,'longitude'=>$observer->longitudeDegrees,'timezone'=>$observer->timezone->getName(),'elevation_meters'=>$observer->elevationMeters];
}

function aquellosCielosLunarExplorer(array $parameters,bool $stream): bool
{
    if (!aquellosCielosEngineEnabled('lunar-explorer')) return false;
    $emitted=false;
    try {
        $selected=null;
        if (($parameters['modo']??'diario')!=='extremos') {
            $request=\Explorador\SeriesRequest::fromParameters($parameters,new \Explorador\VariableCatalog());
            if($request->phases!==[]){require_once __DIR__.'/web-database.php';$selected=(new \Explorador\PhaseEventDateProvider(static fn():PDO=>getWebDatabaseConnection()))->dates($request->from,$request->to,$request->timezone,$request->phases)['items'];}
        }
        $config=aquellosCielosEngineConfig();$client=new \AquellosCielos\Client\AstronomyClient($config['base_url']??'https://aquelloscielos.com.ar',180,$config['resolve_ip']??null);$input=['parameters'=>$parameters,'selected_dates'=>$selected];
        if($stream)$client->stream('/api/v1/lunar-explorer-stream.php',$input,static function(string $bytes)use(&$emitted):bool{$emitted=true;if(connection_aborted())return false;echo $bytes;flush();return true;});
        else echo json_encode($client->compatibility(['operation'=>'lunar-explorer']+$input),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        return true;
    } catch(Throwable $error) {if($emitted)throw $error;error_log('Unified lunar Explorer transition fallback: '.get_class($error));return false;}
}

function aquellosCielosTypedOperation(string $operation,array $parameters): mixed
{
    if(!aquellosCielosEngineEnabled($operation))return null;
    try{require_once __DIR__.'/aquellos-cielos/TypedAstronomyClient.php';$config=aquellosCielosEngineConfig();return(new \AquellosCielos\Client\TypedAstronomyClient($config['base_url']??'https://aquelloscielos.com.ar','AstronomyEngine\\',180,$config['resolve_ip']??null))->calculate($operation,$parameters);}
    catch(Throwable $error){$GLOBALS['ac_owner_circuit_open']=true;$GLOBALS['ac_owner_failures'][]=['operation'=>$operation,'message'=>$error->getMessage()];error_log('Unified scientific typed transition fallback: '.get_class($error));return null;}
}
function aquellosCielosTlePayload(array $satellites): array
{
    $result=[];foreach($satellites as $id=>$tle)$result[$id]=['name'=>$tle->name,'line1'=>$tle->line1,'line2'=>$tle->line2];return $result;
}

/** Request-local memo and batch transport for the specialized legacy contracts. */
function aquellosCielosScientificPrefetch(array $tasks): void
{
    if(!aquellosCielosEngineEnabled('scientific-batch')||$tasks===[])return;
    require_once __DIR__.'/aquellos-cielos/TypedResult.php';
    foreach(array_chunk($tasks,512) as $chunk){
        $wire=[];$keys=[];$pending=[];
        foreach($chunk as $task){$task['arguments']=\AquellosCielos\Client\TypedResult::encode($task['arguments']);$key=hash('sha256',json_encode($task,JSON_THROW_ON_ERROR));if(array_key_exists($key,$GLOBALS['ac_science_results']??[])||isset($pending[$key]))continue;$pending[$key]=true;$keys[]=$key;$wire[]=$task;}
        if(!$wire)continue;
        try{$config=aquellosCielosEngineConfig();$response=(new \AquellosCielos\Client\AstronomyClient($config['base_url']??'https://aquelloscielos.com.ar',180,$config['resolve_ip']??null))->calculate(['operation'=>'scientific-batch','tasks'=>$wire]);$results=\AquellosCielos\Client\TypedResult::decode($response['data'],'AstronomyEngine\\');if(count($results)!==count($keys))throw new RuntimeException('Incomplete scientific batch.');foreach($keys as$i=>$key)$GLOBALS['ac_science_results'][$key]=$results[$i];}
        catch(Throwable $error){$GLOBALS['ac_owner_circuit_open']=true;$GLOBALS['ac_owner_failures'][]=['operation'=>'scientific-batch','message'=>$error->getMessage(),'classes'=>array_column($wire,'class')];error_log('Unified specialized batch transition fallback: '.get_class($error));}
    }
}
function aquellosCielosScientific(string $class,string $method,array $arguments): mixed
{
    if(!aquellosCielosEngineEnabled('scientific-batch'))return null;
    require_once __DIR__.'/aquellos-cielos/TypedResult.php';
    $task=['class'=>$class,'method'=>$method,'arguments'=>$arguments];$wire=$task;$wire['arguments']=\AquellosCielos\Client\TypedResult::encode($arguments);$key=hash('sha256',json_encode($wire,JSON_THROW_ON_ERROR));
    if(!array_key_exists($key,$GLOBALS['ac_science_results']??[]))aquellosCielosScientificPrefetch([$task]);return $GLOBALS['ac_science_results'][$key]??null;
}


function aquellosCielosScientificResultAvailable(string $class,string $method,array $arguments): bool
{
    if(!aquellosCielosEngineEnabled('scientific-batch'))return false;
    $task=['class'=>$class,'method'=>$method,'arguments'=>\AquellosCielos\Client\TypedResult::encode($arguments)];return array_key_exists(hash('sha256',json_encode($task,JSON_THROW_ON_ERROR)),$GLOBALS['ac_science_results']??[]);
}

/** Populate the existing typed memo from an independently calculated batch. */
function aquellosCielosRememberScientific(array $tasks,array $data): void
{
    $values=\AquellosCielos\Client\TypedResult::decode($data,'AstronomyEngine\\');
    if(count($tasks)!==count($values))throw new RuntimeException('Incomplete scientific prefetch.');
    foreach($tasks as$i=>$task)$GLOBALS['ac_science_results'][hash('sha256',json_encode($task,JSON_THROW_ON_ERROR))]=$values[$i];
}
function aquellosCielosPrefetchHome(array $common,array $location,DateTimeImmutable $now,array $enabled): void
{
    if(!aquellosCielosEngineEnabled('daily')||(aquellosCielosEngineConfig()['batch_prefetch']??true)!==true)return;
    try{
        require_once __DIR__.'/aquellos-cielos/TypedResult.php';$q=[];$date=$now->format('Y-m-d');
        if($enabled['today']||$enabled['tonight'])foreach([$date,$now->modify('+1 day')->format('Y-m-d')]as$i=>$d)$q['daily'.$i]=aquellosCielosGeneralRequest('daily',['date'=>$d,'include_light_periods'=>'false']+$common);
        if($enabled['today'])$q['instant']=aquellosCielosGeneralRequest('moon_instant',['datetime'=>$now->format(DATE_ATOM)]+$common);
        $o=['latitude'=>(float)$location['latitude'],'longitude'=>(float)$location['longitude'],'elevation_meters'=>(float)($location['elevation_meters']??0),'timezone'=>$location['timezone']];
        if($enabled['tonight'])$q['night']=['operation'=>'observational-tonight','instant'=>$now->format(DATE_ATOM),'now'=>$now->format(DATE_ATOM),'observer'=>$o,'options'=>['detail'=>'summary']];
        $tasks=[];
        if($enabled['today']){
            $q['visibility']=['operation'=>'visibility-evaluate','instant'=>$now->format('Y-m-d\\TH:i:s.uP'),'observer'=>$o];
            $zero=new \AstronomyEngine\Facade\AstronomyObserver($o['latitude'],$o['longitude'],$o['timezone'],0.);
            $full=new \AstronomyEngine\Facade\AstronomyObserver($o['latitude'],$o['longitude'],$o['timezone'],$o['elevation_meters']);
            $tasks=[['class'=>'MoonBrightLimbCalculator','method'=>'calculate','arguments'=>[$now,$zero]],['class'=>'MoonDiskAppearanceCalculator','method'=>'calculate','arguments'=>[$now,$full]]];
            foreach($tasks as&$task)$task['arguments']=\AquellosCielos\Client\TypedResult::encode($task['arguments']);unset($task);
            $q['geometry']=['operation'=>'scientific-batch','tasks'=>$tasks];
        }
        if(!$q)return;$c=aquellosCielosEngineConfig();$client=new \AquellosCielos\Client\AstronomyClient($c['base_url'],30,$c['resolve_ip']??null);$values=$client->calculateBatch($q);
        if($tasks&&isset($values['geometry']['data']))aquellosCielosRememberScientific($tasks,$values['geometry']['data']);
    }catch(Throwable $error){error_log('Unified home prefetch unavailable: '.get_class($error));}
}
function aquellosCielosPrefetchHomeActions(array $events,array $horizonEvents,array $location,?array $tonight,DateTimeImmutable $now): void
{
    if(!aquellosCielosEngineEnabled('scientific-batch')||(aquellosCielosEngineConfig()['batch_prefetch']??true)!==true)return;
    try{
        $tasks=[];foreach($events as$event)astronomyEventToolContext($event,$location,$tasks);
        foreach($horizonEvents as$event)astronomyEventToolContext(['type'=>$event['kind']==='rise'?'moonrise':'moonset','datetime'=>$event['date']->format(DATE_ATOM)],$location,$tasks);
        $wire=[];foreach($tasks as$task){$task['arguments']=\AquellosCielos\Client\TypedResult::encode($task['arguments']);$key=hash('sha256',json_encode($task,JSON_THROW_ON_ERROR));if(!array_key_exists($key,$GLOBALS['ac_science_results']??[]))$wire[$key]=$task;}$wire=array_values($wire);
        $q=[];if($wire)$q['tools']=['operation'=>'scientific-batch','tasks'=>$wire];
        $zone=$location['timezone'];$start=astronomyTonightDateTime($tonight['night']['start']??null,$zone);$end=astronomyTonightDateTime($tonight['night']['end']??null,$zone);
        if($start!==null&&$end!==null&&$end>$start){$from=$now>$start?$now:$start;if($from<$end)$q['craters']=['operation'=>'lunar-observation','start'=>$from->format('Y-m-d\\TH:i:s.uP'),'end'=>$end->format('Y-m-d\\TH:i:s.uP'),'observer'=>['latitude'=>(float)$location['latitude'],'longitude'=>(float)$location['longitude'],'timezone'=>$zone,'elevation_meters'=>(float)($location['elevation_meters']??0)]];}
        if(!$q)return;$c=aquellosCielosEngineConfig();$client=new \AquellosCielos\Client\AstronomyClient($c['base_url'],30,$c['resolve_ip']??null);$values=$client->calculateBatch($q);
        if($wire&&isset($values['tools']['data']))aquellosCielosRememberScientific($wire,$values['tools']['data']);
    }catch(Throwable $error){error_log('Unified observation prefetch unavailable: '.get_class($error));}
}
