<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
require_once __DIR__.'/ClientRuntime.php';
/** Request-scoped connection reuse; the HTTPS hostname remains the TLS/SNI authority. */
final class CurlTransport
{
    private static array $handles=[];
    public static function request(string $baseUrl,?string $resolveIp,string $path,array $request,int $timeout,?callable $write=null): string
    {
        $host=parse_url($baseUrl,PHP_URL_HOST);$port=parse_url($baseUrl,PHP_URL_PORT)?:443;
        if($resolveIp!==null&&filter_var($resolveIp,FILTER_VALIDATE_IP)===false)throw new \InvalidArgumentException('Invalid origin address.');
        $key=$baseUrl.'|'.($resolveIp??'dns').'|'.($write===null?'json':'stream');
        $handle=self::$handles[$key]??=curl_init();$headers=[];$cancelled=false;$decodedBytes=0;$id=bin2hex(random_bytes(16));
        $options=[CURLOPT_URL=>rtrim($baseUrl,'/').$path,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_USERAGENT=>'AquellosCielos-PHPClient/1.0',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_1_1,CURLOPT_CONNECTTIMEOUT=>min(15,$timeout),CURLOPT_TIMEOUT=>$timeout,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_RETURNTRANSFER=>$write===null,CURLOPT_HEADERFUNCTION=>static function($curl,string $line)use(&$headers):int{$pair=explode(':',$line,2);if(count($pair)===2)$headers[strtolower(trim($pair[0]))]=trim($pair[1]);return strlen($line);}];
        if($resolveIp!==null){$address=str_contains($resolveIp,':')?'['.$resolveIp.']':$resolveIp;$options[CURLOPT_RESOLVE]=[$host.':'.$port.':'.$address];$options[CURLOPT_PROXY]='';}
        if($write!==null)$options[CURLOPT_WRITEFUNCTION]=static function($curl,string $bytes)use($write,&$cancelled):int{if(curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200)return strlen($bytes);if($write($bytes)===false){$cancelled=true;return 0;}return strlen($bytes);};
        // Standard HTTP negotiation; libcurl decodes JSON and streamed chunks transparently.
        $options[CURLOPT_HTTPHEADER]=['Content-Type: application/json',...ClientRuntime::headers($id)];
        $options[CURLOPT_ENCODING]='gzip';
        if($write!==null)$options[CURLOPT_WRITEFUNCTION]=static function($curl,string $bytes)use($write,&$cancelled,&$decodedBytes):int{$decodedBytes+=strlen($bytes);if(curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200)return strlen($bytes);if($write($bytes)===false){$cancelled=true;return 0;}return strlen($bytes);};
        curl_setopt_array($handle,$options);
        try{
            $body=curl_exec($handle);$info=curl_getinfo($handle);$info['new_connections']=curl_getinfo($handle,CURLINFO_NUM_CONNECTS);
            ClientRuntime::received($baseUrl,$resolveIp,$headers);
            ClientRuntime::record(['id'=>$headers['x-ac-correlation-id']??$id,'operation'=>$request['operation']??($path==='/api/v1/context.php'?'context':'stream'),'batch_count'=>isset($request['requests'])?count($request['requests']):(isset($request['tasks'])?count($request['tasks']):null),'source'=>'http','http'=>$info['http_code']??0,'raw_bytes'=>is_string($body)?strlen($body):$decodedBytes,'wire_bytes'=>(int)curl_getinfo($handle,CURLINFO_SIZE_DOWNLOAD_T),'encoding'=>$headers['content-encoding']??'identity','duration_ms'=>round(($info['total_time']??0)*1000,3),'processing_ms'=>isset($headers['x-ac-processing-ms'])?(float)$headers['x-ac-processing-ms']:null,'curl_errno'=>curl_errno($handle)]);
            if(is_callable($GLOBALS['ac_http_observer']??null))($GLOBALS['ac_http_observer'])($path,$request,$info,$headers,is_string($body)?$body:null);
            if(($info['http_code']??0)!==200||($body===false&&!$cancelled))throw new \RuntimeException('Astronomy service transport failed: HTTP '.($info['http_code']??0).', curl '.curl_errno($handle).'.');
            return is_string($body)?$body:'';
        }catch(\Throwable $error){unset(self::$handles[$key]);throw$error;}
        finally{
            // A pooled stream must not retain the previous consumer's callback or buffers.
            if($write!==null&&isset(self::$handles[$key]))curl_setopt($handle,CURLOPT_WRITEFUNCTION,static fn($curl,string $bytes):int=>strlen($bytes));
        }
    }
}
