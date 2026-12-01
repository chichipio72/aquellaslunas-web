<?php
declare(strict_types=1);
// Real PHP HTTP headers/endpoint, with only its DB/config dependencies injected as isolated fixtures.
$root = dirname(__DIR__);
$directory = sys_get_temp_dir().'/content-http-'.bin2hex(random_bytes(6));
mkdir($directory,0700);
$bootstrap = '<?php ob_start(); require '.var_export(__DIR__.'/content-export.php',true).'; ob_end_clean(); $db=exportFixtureDatabase();'
    .'$db->exec("CREATE TABLE contenido_articulos_topics (articulo_id INTEGER,topic_id TEXT)");'
    .'$settings=&astronomyEditorialCache();$settings["parameters_loaded"]=$settings["parameters_available"]=true;$settings["parameters"]=["event.supermoon.min_percent"=>95];'
    .'if(str_starts_with($_SERVER["REQUEST_URI"],"/cielos")) define("ASTRONOMY_CONTENT_EXPORT_PRODUCT","aquellos-cielos");'
    .'if(str_contains($_SERVER["REQUEST_URI"],"broken=1")) $db->exec("DELETE FROM contenido_articulos_publicacion WHERE articulo_id=1"); ?>';
$endpoint = str_replace('declare(strict_types=1);','',file_get_contents($root.'/content-export.php'));
$endpoint = str_replace("__DIR__ . '/includes/content-export.php'",var_export($root.'/includes/content-export.php',true),$endpoint);
$endpoint = str_replace(['getWebDatabaseConnection()','isContentEnabled()'],['$db','true'],$endpoint);
file_put_contents($directory.'/router.php',$bootstrap.$endpoint);
$socket = stream_socket_server('tcp://127.0.0.1:0',$errorNumber,$errorMessage);
if(!$socket) throw new RuntimeException('No isolated HTTP port.');
$address = stream_socket_get_name($socket,false); fclose($socket);
$process = proc_open([PHP_BINARY,'-d','display_errors=0','-S',$address,$directory.'/router.php'],[['pipe','r'],['file',$directory.'/server.log','a'],['file',$directory.'/server.log','a']],$pipes);
if(!is_resource($process)) throw new RuntimeException('Cannot start isolated HTTP server.');
fclose($pipes[0]);
function contentHttpRequest(string $address,string $path,string $method='GET',?string $etag=null): array {
    $context=stream_context_create(['http'=>['method'=>$method,'ignore_errors'=>true,'timeout'=>2,'header'=>$etag===null?'':"If-None-Match: $etag\r\n"]]);
    $body=@file_get_contents('http://'.$address.$path,false,$context);
    $result=['status'=>0,'body'=>$body,'headers'=>$http_response_header??[]];
    foreach($result['headers'] as $header){
        if(preg_match('~^HTTP/\S+ (\d{3})~',$header,$match))$result['status']=(int)$match[1];
        if(stripos($header,'ETag:')===0)$result['etag']=trim(substr($header,5));
    }
    return $result;
}
function contentHttpAssert(bool $condition,string $message): void { if(!$condition) throw new RuntimeException($message); }
try {
    for($attempt=0;$attempt<30;$attempt++){
        $first=contentHttpRequest($address,'/lunas');
        if($first['status']!==0)break;
        usleep(50000);
    }
    contentHttpAssert($first['status']===200,'Legacy GET failed: '.(string)$first['body'].' '.file_get_contents($directory.'/server.log'));
    contentHttpAssert(json_decode($first['body'],true)['schema_version']===1,'Default schema changed.');
    $second=contentHttpRequest($address,'/lunas','GET',$first['etag']);
    contentHttpAssert($second['status']===304 && $second['body']==='','304 changed.');
    $head=contentHttpRequest($address,'/lunas','HEAD');
    contentHttpAssert($head['status']===200 && $head['body']==='' && $head['etag']===$first['etag'],'HEAD changed.');
    $v2=contentHttpRequest($address,'/lunas?schema=2');
    contentHttpAssert($v2['status']===200 && json_decode($v2['body'],true)['schema_version']===2,'Schema2 failed.');
    $cielos=contentHttpRequest($address,'/cielos?schema=2');
    contentHttpAssert($cielos['status']===200 && $cielos['etag']!==$v2['etag'],'Product ETag isolation failed.');
    contentHttpAssert(contentHttpRequest($address,'/lunas?schema=3')['status']===400,'Invalid schema accepted.');
    contentHttpAssert(contentHttpRequest($address,'/lunas?schema[]=1')['status']===400,'Array schema accepted.');
    contentHttpAssert(contentHttpRequest($address,'/lunas','POST')['status']===405,'Invalid method accepted.');
    $broken=contentHttpRequest($address,'/lunas?broken=1','GET',$first['etag']);
    contentHttpAssert($broken['status']===503 && !isset($broken['etag']) && in_array('Cache-Control: no-store',$broken['headers'],true),'Broken filtering acknowledged or exported as empty.');
    echo "PASS HTTP legacy/default/schema2, HEAD, 200/304, separate product ETags, invalid input/method, missing publication -> 503/no-store/no ETag (isolated SQLite)\n";
} finally {
    proc_terminate($process); proc_close($process);
    foreach(glob($directory.'/*') as $file)unlink($file); rmdir($directory);
}
