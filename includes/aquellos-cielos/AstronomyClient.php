<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
/** Transport-only distributed client. No numerical implementation. */
final readonly class AstronomyClient
{
    public function __construct(private string $baseUrl,private int $timeout=30)
    {
        $url=parse_url($baseUrl);
        if (($url['scheme']??'')!=='https'||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])) throw new \InvalidArgumentException('HTTPS service origin required.');
    }
    public function calculate(array $request): array
    {
        $response=$this->post('/api/v1/calculate.php',$request);
        $result=json_decode($response,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($result)||($result['version']??null)!==1||isset($result['error'])) throw new \RuntimeException('Invalid astronomy service response.');
        return $result;
    }
    public function compatibility(array $request): array
    {
        $result=$this->calculate($request);
        if (!is_array($result['data']??null)) throw new \RuntimeException('Invalid compatibility payload.');
        return $result['data'];
    }
    public function stream(string $path,array $request,callable $write): void
    {
        if(function_exists('curl_init')){
            $handle=curl_init(rtrim($this->baseUrl,'/').$path);$cancelled=false;
            curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_USERAGENT=>'AquellosCielos-PHPClient/1.0',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_1_1,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>$this->timeout,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_WRITEFUNCTION=>static function($curl,string $bytes)use($write,&$cancelled):int{if(curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200)return strlen($bytes);if($write($bytes)===false){$cancelled=true;return 0;}return strlen($bytes);}]);
            try{$ok=curl_exec($handle);$status=curl_getinfo($handle,CURLINFO_RESPONSE_CODE);if((!$ok&&!$cancelled)||$status!==200)throw new \RuntimeException('Astronomy stream transport failed: HTTP '.$status.', curl '.curl_errno($handle).'.');return;}finally{curl_close($handle);}
        }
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
        if(function_exists('curl_init')){
            $handle=curl_init(rtrim($this->baseUrl,'/').$path);
            curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_USERAGENT=>'AquellosCielos-PHPClient/1.0',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_1_1,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>$this->timeout,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_RETURNTRANSFER=>true]);
            try{$body=curl_exec($handle);$status=curl_getinfo($handle,CURLINFO_RESPONSE_CODE);if(!is_string($body)||$status!==200)throw new \RuntimeException('Astronomy service transport failed: HTTP '.$status.', curl '.curl_errno($handle).'.');return$body;}finally{curl_close($handle);}
        }
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nUser-Agent: AquellosCielos-PHPClient/1.0\r\nAccept: application/json\r\nConnection: close\r\n",'content'=>json_encode($request,JSON_THROW_ON_ERROR),'timeout'=>$this->timeout,'follow_location'=>0,'ignore_errors'=>true],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $body=@file_get_contents(rtrim($this->baseUrl,'/').$path,false,$context);
        if ($body===false||!preg_match('/^HTTP\/\S+ 200\b/',$http_response_header[0]??'')) throw new \RuntimeException('Astronomy service transport failed.');
        return $body;
    }
}
