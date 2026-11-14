<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
require_once __DIR__.'/CurlTransport.php';
/** Transport-only distributed client. No numerical implementation. */
final class AstronomyClient
{
    private static array $memo=[];
    private static int $memoBytes=0;
    public function __construct(private readonly string $baseUrl,private readonly int $timeout=30,private readonly ?string $resolveIp=null)
    {
        $url=parse_url($baseUrl);
        if (($url['scheme']??'')!=='https'||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])) throw new \InvalidArgumentException('HTTPS service origin required.');
    }
    public function calculate(array $request): array
    {
        $key=$this->key($request);
        if($this->memoizable($request)&&isset(self::$memo[$key])){$GLOBALS['ac_client_memo_hits']=($GLOBALS['ac_client_memo_hits']??0)+1;$response=self::$memo[$key];}
        else $response=$this->post('/api/v1/calculate.php',$request);
        $result=json_decode($response,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($result)||($result['version']??null)!==1||isset($result['error'])) throw new \RuntimeException('Invalid astronomy service response.');
        $this->remember($request,$response);
        return $result;
    }
    /** Independent requests retain their individual contracts and failure boundaries. */
    public function calculateBatch(array $requests): array
    {
        $results=[];$pending=[];$queued=[];$aliases=[];
        foreach($requests as$key=>$request){$cacheKey=$this->key($request);if($this->memoizable($request)&&isset(self::$memo[$cacheKey])){$results[$key]=json_decode(self::$memo[$cacheKey],true,64,JSON_THROW_ON_ERROR);$GLOBALS['ac_client_memo_hits']=($GLOBALS['ac_client_memo_hits']??0)+1;}elseif($this->memoizable($request)&&isset($queued[$cacheKey]))$aliases[$key]=$queued[$cacheKey];else{$pending[$key]=$request;if($this->memoizable($request))$queued[$cacheKey]=$key;}}
        if($pending){$response=$this->calculate(['operation'=>'batch','requests'=>$pending]);foreach($response['data']??[]as$key=>$result){$results[$key]=$result;if(!isset($result['error']))$this->remember($pending[$key],json_encode($result,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));}}
        foreach($aliases as$key=>$original)$results[$key]=$results[$original];
        $ordered=[];foreach($requests as$key=>$request)$ordered[$key]=$results[$key]??['version'=>1,'error'=>['code'=>'incomplete_batch']];return$ordered;
    }
    private function remember(array $request,string $response):void
    {
        if(!$this->memoizable($request)||strlen($response)>1048576)return;$key=$this->key($request);if(isset(self::$memo[$key]))return;
        if(count(self::$memo)>=128||self::$memoBytes+strlen($response)>8388608){self::$memo=[];self::$memoBytes=0;}
        self::$memo[$key]=$response;self::$memoBytes+=strlen($response);
    }
    private function key(array $request):string
    {
        $canonical=static function(array $value)use(&$canonical):array{if(!array_is_list($value))ksort($value);foreach($value as&$item)if(is_array($item))$item=$canonical($item);return$value;};
        return hash('sha256',$this->baseUrl.'|'.($this->resolveIp??'dns').'|'.json_encode($canonical($request),JSON_THROW_ON_ERROR));
    }
    private function memoizable(array $request):bool
    {
        $op=$request['operation']??'';
        if(in_array($op,['batch','stations','explorer','lunar-explorer'],true))return false;
        if(in_array($op,['tonight','observational-tonight'],true))return isset($request['now']);
        return isset($request['instant'])||isset($request['date'])||isset($request['start'])||$op==='scientific-batch';
    }
    public function compatibility(array $request): array
    {
        $result=$this->calculate($request);
        if (!is_array($result['data']??null)) throw new \RuntimeException('Invalid compatibility payload.');
        return $result['data'];
    }
    public function stream(string $path,array $request,callable $write): void
    {
        if(function_exists('curl_init')){CurlTransport::request($this->baseUrl,$this->resolveIp,$path,$request,$this->timeout,$write);return;}
        if($this->resolveIp!==null)throw new \RuntimeException('Origin routing requires cURL.');
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nUser-Agent: AquellosCielos-PHPClient/1.0\r\nConnection: close\r\n",'content'=>json_encode($request,JSON_THROW_ON_ERROR),'timeout'=>$this->timeout,'follow_location'=>0,'ignore_errors'=>true],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $handle=@fopen(rtrim($this->baseUrl,'/').$path,'rb',false,$context);
        if ($handle===false) throw new \RuntimeException('Astronomy stream transport failed.');
        try {
            $metadata=stream_get_meta_data($handle);$headers=$metadata['wrapper_data']??[];
            if (!preg_match('/^HTTP\/\S+ 200\b/',$headers[0]??'')) throw new \RuntimeException('Astronomy stream rejected.');
            while (!feof($handle)) {
                $part=fgets($handle,1048577);
                if ($part===false) {if ((stream_get_meta_data($handle)['timed_out']??false)) throw new \RuntimeException('Astronomy stream timed out.');break;}
                if ($write($part)===false) break;
            }
        } finally {fclose($handle);}
    }
    public function post(string $path,array $request): string
    {
        if(function_exists('curl_init'))return CurlTransport::request($this->baseUrl,$this->resolveIp,$path,$request,$this->timeout);
        if($this->resolveIp!==null)throw new \RuntimeException('Origin routing requires cURL.');
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nUser-Agent: AquellosCielos-PHPClient/1.0\r\nAccept: application/json\r\nConnection: close\r\n",'content'=>json_encode($request,JSON_THROW_ON_ERROR),'timeout'=>$this->timeout,'follow_location'=>0,'ignore_errors'=>true],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $body=@file_get_contents(rtrim($this->baseUrl,'/').$path,false,$context);
        if ($body===false||!preg_match('/^HTTP\/\S+ 200\b/',$http_response_header[0]??'')) throw new \RuntimeException('Astronomy service transport failed.');
        return $body;
    }
}
