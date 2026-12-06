<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
require_once __DIR__.'/ExactCache.php';

/** Transport metadata only. No astronomical algorithm or personal request data. */
final class ClientRuntime
{
    private static array $config=[];
    private static array $contexts=[];
    private static array $received=[];
    public static function configure(array $config):void{self::$config=$config;}
    public static function consumer():string
    {return in_array(self::$config['consumer']??'', ['aquellas-lunas','aquellos-cielos','chichipiosblog'],true)?self::$config['consumer']:'unknown';}
    public static function headers(string $id):array
    {return ['X-AC-Consumer: '.self::consumer(),'X-AC-Correlation-ID: '.$id,'X-AC-Source: '.self::source()];}
    private static function source():string
    {
        $name=basename($_SERVER['SCRIPT_NAME']??'cli');
        return in_array($name,['index.php','iss-y-tiangong.php','eclipse-simulacion.php','eventos.php','eclipses.php','cielo-de-hoy.php','cielo-de-esta-noche.php','sol-y-luna.php','fotografia.php','planificador.php','api.php','stream.php','lunar-eclipse-simulation.php','altitude-profile.php','moon-image.php','astronomy-directions.php'],true)?$name:'other';
    }
    public static function received(string $origin,?string $ip,array $headers):void
    {self::$received[$origin.'|'.$ip]=['model'=>$headers['x-ac-model']??null,'tle'=>$headers['x-ac-tle']??null];}
    public static function canStore(string $origin,?string $ip,array $descriptor,array $request):bool
    {
        $received=self::$received[$origin.'|'.$ip]??[];
        return ($received['model']??null)===$descriptor['model']&&(($request['operation']??'')!=='stations'||($received['tle']??null)===$descriptor['tle']);
    }
    private static function cache():?ExactCache
    {return !empty(self::$config['directory'])?new ExactCache(self::$config['directory'].'/results'):null;}
    public static function context(string $origin,?string $ip,callable $fetch):?array
    {
        $key=$origin.'|'.$ip;
        if(array_key_exists($key,self::$contexts))return self::$contexts[$key];
        self::$contexts[$key]=null;
        try{
            $row=json_decode($fetch(),true,16,JSON_THROW_ON_ERROR)['data']??null;
            if(is_array($row)&&preg_match('/^[a-f0-9]{64}$/D',$row['model']??''))self::$contexts[$key]=$row;
        }catch(\Throwable){}
        return self::$contexts[$key];
    }
    public static function descriptor(string $origin,?string $ip,array $request,callable $context):?array
    {
        $ttl=ExactCache::ttl($request);$cache=self::cache();if(!$ttl||!$cache)return null;
        $state=self::context($origin,$ip,$context);if(!$state)return null;
        $revision=$origin.'|'.$ip.'|'.$state['model'];
        if(($request['operation']??'')==='stations'){
            if(empty($state['tle'])||($state['tle_valid_until']??0)<=time())return null;
            $revision.='|'.$state['tle'];$ttl=min($ttl,$state['tle_valid_until']-time());
        }
        return ['cache'=>$cache,'key'=>ExactCache::key($request,$revision),'ttl'=>$ttl,'model'=>$state['model'],'tle'=>$state['tle']??null];
    }
    public static function hit(array $request,string $body):void
    {$GLOBALS['ac_client_persistent_hits']=($GLOBALS['ac_client_persistent_hits']??0)+1;self::record(['id'=>null,'operation'=>$request['operation']??'unknown','source'=>'cache','http'=>200,'raw_bytes'=>strlen($body),'wire_bytes'=>0,'duration_ms'=>0]);}
    public static function record(array $row):void
    {
        if(empty(self::$config['directory']))return;
        try{
            $dir=self::$config['directory'];if(!is_dir($dir)&&!@mkdir($dir,0700,true))return;
            $path=$dir.'/transport-'.gmdate('Y-m-d').'.jsonl';$lock=@fopen($dir.'/.telemetry.lock','c');
            if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return;}
            try{
                if(is_file($path)&&filesize($path)>8388608)@rename($path,$path.'.1');
                $row=['at'=>gmdate('Y-m-d\TH:i:s\Z'),'consumer'=>self::consumer()]+$row;
                @file_put_contents($path,json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n",FILE_APPEND);
                $marker=$dir.'/.retention';if(!is_file($marker)||filemtime($marker)<time()-3600){@touch($marker);foreach(glob($dir.'/transport-*.jsonl*')?:[] as $file)if(filemtime($file)<time()-3*86400)@unlink($file);}
            }finally{flock($lock,LOCK_UN);fclose($lock);}
        }catch(\Throwable){}
    }
}
