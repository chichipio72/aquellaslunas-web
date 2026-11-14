<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
require_once __DIR__.'/AstronomyClient.php';
require_once __DIR__.'/TypedResult.php';
final readonly class TypedAstronomyClient
{
    private AstronomyClient $http;
    public function __construct(string $baseUrl,private string $namespace='Chichipios\\Astronomy\\',int $timeout=90) {$this->http=new AstronomyClient($baseUrl,$timeout);}
    public function calculate(string $operation,array $parameters): mixed
    {
        $response=$this->http->calculate(['operation'=>$operation,'format'=>'typed-v1']+$parameters);
        if (!array_key_exists('data',$response)) throw new \RuntimeException('Missing typed astronomy payload.');
        return TypedResult::decode($response['data'],$this->namespace);
    }
    public function calculateProgress(string $operation,array $parameters,?callable $progress=null,?callable $onDay=null,?callable $onPoint=null): mixed
    {
        $buffer='';$result=null;$complete=false;
        $this->http->stream('/api/v1/calculate-stream.php',['operation'=>$operation,'format'=>'typed-v1']+$parameters,function(string $bytes)use(&$buffer,&$result,&$complete,$progress,$onDay,$onPoint):bool{
            $buffer.=$bytes;
            while(($newline=strpos($buffer,"\n"))!==false){$line=substr($buffer,0,$newline);$buffer=substr($buffer,$newline+1);if(trim($line)==='')continue;$item=json_decode($line,true,64,JSON_THROW_ON_ERROR);$type=$item['type']??'';
                if($type==='error')throw new \RuntimeException('Owner calculation stream failed.');
                if($type==='complete'){$result=TypedResult::decode($item['result']['data'],$this->namespace);$complete=true;}
                else{$callback=match($type){'progress'=>$progress,'day'=>$onDay,'point'=>$onPoint,default=>null};if($callback)$callback(...TypedResult::decode($item['arguments'],$this->namespace));}
            }
            return true;
        });
        if(!$complete)throw new \RuntimeException('Incomplete astronomy stream.');return$result;
    }
    public static function observer(object $observer): array
    {
        return ['latitude'=>$observer->latitudeDegrees,'longitude'=>$observer->longitudeDegrees,'elevation_meters'=>$observer->elevationMeters,'timezone'=>$observer->timezone->getName()];
    }
}
