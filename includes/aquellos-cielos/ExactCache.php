<?php
declare(strict_types=1);
namespace AquellosCielos\Client;

/** Bounded, private exact-result storage. Cache availability is never required. */
final class ExactCache
{
    public function __construct(private string $directory,private int $maxEntries=512,private int $maxBytes=67108864) {}
    public static function canonical(array $value):array
    {
        if(!array_is_list($value))ksort($value);
        foreach($value as &$item)if(is_array($item))$item=self::canonical($item);
        return $value;
    }
    public static function key(array $request,string $context):string
    {return hash('sha256',$context.'|'.json_encode(self::canonical($request),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));}
    public static function ttl(array $request):int
    {
        $op=$request['operation']??'';
        if($op==='scientific-batch'){
            if(empty($request['tasks'])||count($request['tasks'])>1024)return 0;
            foreach($request['tasks'] as $task){
                if(!in_array($task['class']??'', ['LunarEclipseCalculator','SolarEclipseCalculator','SolarEclipseShadowGeometry','SolarEclipseLocalCalculator','LunarEclipseLocalCalculator','LunarLibrationCalculator','LunarEventCalculator','LunarDayCalculator','SolarDayCalculator','MeeusLunarCalculator','MeeusSolarPositionCalculator','MoonDiskAppearanceCalculator','MoonBrightLimbCalculator','PrincipalPhaseCalculator','ApproximatePlanetCalculator'],true)||!self::explicitDate($task['arguments']??[]))return 0;
            }
            return 3600;
        }
        if(!isset($request['instant'])&&!isset($request['date'])&&!isset($request['start']))return 0;
        if($op==='stations')return 60;
        if($op==='lunar-simulation')return 86400;
        return in_array($op,['daily','range','events','lunar-events','phases','libration','appearance-series','directions','altitude-profile','moon-instant','moon-appearance','moon-bright-limb','position','state','planet','daily-events','twilights','relation','conjunctions'],true)?3600:0;
    }
    private static function explicitDate(array $values):bool
    {
        foreach($values as $key=>$value){if($key==='@datetime'&&is_string($value))return true;if(is_array($value)&&self::explicitDate($value))return true;}
        return false;
    }
    private function ready():bool
    {return is_dir($this->directory)||@mkdir($this->directory,0700,true)||is_dir($this->directory);}
    public function get(string $key):?string
    {
        try{
            $path=$this->directory.'/'.$key.'.json.gz';
            if(!is_file($path)||filesize($path)>16777216)return null;
            $raw=@file_get_contents($path);$raw=is_string($raw)&&function_exists('gzdecode')?@gzdecode($raw,33554432):false;
            if(!is_string($raw))return null;$row=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if(($row['expires']??0)<=time()||!is_string($row['body']??null)||!hash_equals($row['sha256']??'',hash('sha256',$row['body'])))return null;
            return $row['body'];
        }catch(\Throwable){return null;}
    }
    public function put(string $key,string $body,int $ttl):void
    {
        if($ttl<1||strlen($body)>16777216||!function_exists('gzencode')||!$this->ready())return;
        $temporary=null;
        try{
            $raw=gzencode(json_encode(['expires'=>time()+$ttl,'sha256'=>hash('sha256',$body),'body'=>$body],JSON_THROW_ON_ERROR),1);
            if(!is_string($raw))return;$temporary=@tempnam($this->directory,'.result-');if(!$temporary)return;
            if(@file_put_contents($temporary,$raw,LOCK_EX)!==strlen($raw))return;
            @chmod($temporary,0600);@rename($temporary,$this->directory.'/'.$key.'.json.gz');
            // Scan at most once per minute across workers, not once per request.
            $prune=@fopen($this->directory.'/.prune','c+');
            if($prune&&flock($prune,LOCK_EX|LOCK_NB)){
                $last=(int)stream_get_contents($prune);
                if(time()-$last>=60){rewind($prune);ftruncate($prune,0);fwrite($prune,(string)time());
                    $files=glob($this->directory.'/*.json.gz')?:[];usort($files,static fn($a,$b)=>(@filemtime($b)?:0)<=> (@filemtime($a)?:0));$bytes=0;
                    foreach($files as $i=>$file){$bytes+=(int)@filesize($file);if($i>=$this->maxEntries||$bytes>$this->maxBytes)@unlink($file);}
                }
                flock($prune,LOCK_UN);
            }
            if(is_resource($prune))fclose($prune);
        }catch(\Throwable){}finally{if($temporary&&is_file($temporary))@unlink($temporary);}
    }
    /** Sixteen shared lock files; never one log or lock file per request. */
    public function lock(string $key,float $seconds=2.0):mixed
    {
        if(!$this->ready())return null;$lock=@fopen($this->directory.'/.lock-'.$key[0],'c');if(!$lock)return null;
        $end=microtime(true)+$seconds;
        do{if(flock($lock,LOCK_EX|LOCK_NB))return $lock;usleep(20000);}while(microtime(true)<$end);
        fclose($lock);return null;
    }
    public static function unlock(mixed $lock):void
    {if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
}
