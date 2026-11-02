<?php
declare(strict_types=1);
// Local HTTP only; no shared database/admin writes and no production quota exhaustion.
foreach ([['latitude=-34.6037&longitude=-58.3816','GET',200,'resolved'],
    ['latitude=0&longitude=-140','GET',200,'unresolved'],['latitude=90&longitude=0','GET',200,'unresolved'],
    ['latitude=91&longitude=0','GET',400,'invalid_parameters'],['latitude[]=0&longitude=0','GET',400,'invalid_parameters'],
    ['latitude=0&longitude=0&extra=x','GET',400,'invalid_parameters'],['latitude=0&longitude=0','POST',405,'method_not_allowed']] as [$query,$method,$status,$expected]) {
    $headers=[];
    $curl=curl_init('http://127.0.0.1/astro/android/v1/timezone?'.$query);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_TIMEOUT=>10,
        CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$headers):int {
            $pair=explode(':',$line,2);if(count($pair)===2)$headers[strtolower(trim($pair[0]))]=trim($pair[1]);return strlen($line);
        }]);
    $raw=curl_exec($curl);$code=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    $document=json_decode((string)$raw,true,16,JSON_THROW_ON_ERROR);
    if($code!==$status || ($document['status']??$document['error']['code']??null)!==$expected
        || ($headers['cache-control']??'')!=='no-store')throw new RuntimeException('HTTP contract: '.$query);
}
require_once dirname(__DIR__).'/includes/android/runtime.php';
$directory=sys_get_temp_dir().'/al-timezone-rate-'.bin2hex(random_bytes(8));
try {
    $runtime=new AndroidRuntime($directory);
    for($i=0;$i<30;$i++)$runtime->clientLimit('timezone','isolated-test',1800000000);
    try {$runtime->clientLimit('timezone','isolated-test',1800000000);throw new RuntimeException('Missing limit');}
    catch(AndroidServiceError $e){if($e->status!==429)throw $e;}
} finally {foreach(glob($directory.'/*')?:[] as $file)unlink($file);if(is_dir($directory))rmdir($directory);}
echo "PASS android-timezone-http: 7 HTTP cases, no-store and isolated 31/30 rate limit\n";
