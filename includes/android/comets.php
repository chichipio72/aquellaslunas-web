<?php
declare(strict_types=1);

/** Public, versioned data only. No database, FastAPI or network on the read path. */
final class CometUnusable extends RuntimeException {}
final class CometUpstreamUnavailable extends RuntimeException {
    public function __construct(public readonly int $retryAt) {parent::__construct('JPL unavailable');}
}
function cometCachePath(): string { return dirname(__DIR__, 2) . '/storage/comets/catalog-v1.json'; }
function cometJson(array $v): string { return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
function cometNumber(mixed $v): float {
    if (!is_numeric($v) || !is_finite((float)$v)) throw new RuntimeException('Invalid comet number');
    return (float)$v;
}
function cometValidate(array $d): void {
    if (($d['schema_version'] ?? null) !== 1 || ($d['frame'] ?? '') !== 'ICRF_ASTROMETRIC_GEOCENTRIC_AU'
        || !is_int($d['revision'] ?? null) || !is_array($d['comets'] ?? null) || count($d['comets']) > 100) throw new RuntimeException('Invalid comet catalog');
    $issued = strtotime($d['issued_at'] ?? ''); $expires = strtotime($d['expires_at'] ?? '');
    if ($issued === false || $expires === false || $expires <= $issued || $expires-$issued > 7*86400) throw new RuntimeException('Invalid comet validity');
    $ids=[];
    foreach ($d['comets'] as $c) {
        if (!preg_match('/^[0-9]{1,10}$/', (string)($c['id'] ?? '')) || isset($ids[$c['id']])
            || !is_string($c['name'] ?? null) || strlen($c['name']) > 150 || !is_bool($c['featured'] ?? null)
            || !is_array($c['samples'] ?? null) || count($c['samples']) < 4 || count($c['samples']) > 2000
            || !in_array($c['step_seconds'] ?? null,[21600,43200,86400],true)) throw new RuntimeException('Invalid comet series');
        $ids[$c['id']]=true;
        foreach ($c['samples'] as $p) {
            if($p===null)continue;
            if (!is_array($p) || count($p)!==5) throw new RuntimeException('Invalid comet sample');
            foreach ($p as $v) cometNumber($v);
            if (hypot(hypot($p[0],$p[1]),$p[2]) < .01 || $p[4]<0 || $p[4]>60 || $p[3]<-15 || $p[3]>40) throw new RuntimeException('Unusable comet sample');
        }
        if (cometNumber($c['interpolation_error_arcsec'] ?? null)>5) throw new RuntimeException('Unvalidated comet interpolation');
    }
}
function cometRead(string $path,int $now): ?array {
    try {
        if (!is_file($path) || filesize($path)>524288) return null;
        $d=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);cometValidate($d);
        return strtotime($d['issued_at'])<=$now+300 && $now<strtotime($d['expires_at']) ? $d : null;
    } catch (Throwable $e) { error_log('Comet cache rejected ['.get_debug_type($e).']');return null; }
}
function cometAtomicSave(string $path,array $d): void {
    cometValidate($d);$raw=cometJson($d);if(strlen($raw)>524288)throw new RuntimeException('Comet catalog exceeds limit');
    if (!is_dir(dirname($path)) && !mkdir(dirname($path),0700,true) && !is_dir(dirname($path)))throw new RuntimeException('Comet storage unavailable');
    $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
    try {
        $f=fopen($tmp,'xb');if(!$f)throw new RuntimeException('Comet write failed');
        try {if(fwrite($f,$raw)!==strlen($raw) || !fflush($f))throw new RuntimeException('Comet write incomplete');if(function_exists('fsync') && !fsync($f))throw new RuntimeException('Comet sync failed');}finally{fclose($f);}
        if(!rename($tmp,$path))throw new RuntimeException('Comet publish failed');
    } finally {if(is_file($tmp))unlink($tmp);}
}
/** Four-point Lagrange interpolation of Cartesian ICRF vectors; never RA wrapping. */
function cometInterpolate(array $p,float $t): array {
    $i=(int)floor($t);$u=$t-$i;
    if($i<1 || $i+2>=count($p))throw new RuntimeException('Outside comet coverage');
    $w=[-$u*($u-1)*($u-2)/6,($u+1)*($u-1)*($u-2)/2,-($u+1)*$u*($u-2)/2,($u+1)*$u*($u-1)/6];
    return array_map(static function($k)use($p,$i,$w){$v=0.;for($j=0;$j<4;$j++)$v+=$p[$i-1+$j][$k]*$w[$j];return $v;},[0,1,2]);
}

/** Selection approximation only. Final positions ALWAYS come from Horizons. */
function cometCandidate(array $c,float $jd): bool {
    try {
        foreach(['q','e','tp','i','om','w','M1','K1'] as $k)$c[$k]=cometNumber($c[$k] ?? null);
        if($c['q']<=0 || $c['e']<0 || $c['e']>5 || $c['K1']<0)return false;
        $q=$c['q'];$e=$c['e'];$alpha=(1-$e)/$q;$mu=.01720209895;
        for($day=-30;$day<=94;$day+=2) {
            $dt=$jd+$day-$c['tp'];
            if($alpha>0){$period=2*M_PI/($mu*pow($alpha,1.5));$dt=fmod($dt+$period/2,$period);if($dt<0)$dt+=$period;$dt-=$period/2;}
            $x=($dt<0?-1:1)*min(100.,abs($dt)*$mu/$q);
            for($n=0;$n<80;$n++) {
                $z=$alpha*$x*$x;
                if(abs($z)<1e-5){$C=.5-$z/24+$z*$z/720;$S=1/6-$z/120+$z*$z/5040;}
                elseif($z>0){$v=sqrt($z);$C=(1-cos($v))/$z;$S=($v-sin($v))/($v*$v*$v);}
                else {$v=sqrt(-$z);if($v>50)break;$C=(cosh($v)-1)/(-$z);$S=(sinh($v)-$v)/($v*$v*$v);}
                $change=($q*$x+$e*$x*$x*$x*$S-$mu*$dt)/($q+$e*$x*$x*$C);$x-=$change;if(abs($change)<1e-9)break;
            }
            if(!isset($C,$S) || $n>=80)continue;
            $X=$q-$x*$x*$C;$Y=sqrt((1+$e)/$q)*($mu*$dt-$x*$x*$x*$S);
            $r=hypot($X,$Y);if($r<=0 || !is_finite($r))continue;
            // Global lower bound on geocentric distance: broad prefilter, not an ephemeris.
            $delta=max(.005,.983-$r,$r-1.017);
            if($c['M1']+5*log10($delta)+$c['K1']*log10($r)<=13.5)return true;
        }
    }catch(Throwable){}
    return false;
}

function cometJpl(string $base,array $parameters): array {
    static $last=0.;$wait=.3-(microtime(true)-$last);if($wait>0)usleep((int)($wait*1e6));
    $h=curl_init($base.'?'.http_build_query($parameters,'','&',PHP_QUERY_RFC3986));$body='';$retryAt=0;
    curl_setopt_array($h,[CURLOPT_USERAGENT=>'AquellasLunas/0.2.2 (https://aquellaslunas.com.ar)',CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_RETURNTRANSFER=>false,
        CURLOPT_WRITEFUNCTION=>static function($h,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>3000000)return 0;$body.=$chunk;return strlen($chunk);},
        CURLOPT_HEADERFUNCTION=>static function($h,$line)use(&$retryAt){if(stripos($line,'Retry-After:')===0){$v=trim(substr($line,12));$time=preg_match('/^[0-9]+$/',$v)?time()+min(604800,(int)$v):(strtotime($v) ?: 0);$retryAt=max($retryAt,min(time()+604800,$time));}return strlen($line);}]);
    try {if(!curl_exec($h) || curl_getinfo($h,CURLINFO_HTTP_CODE)!==200)throw new CometUpstreamUnavailable($retryAt);}
    finally {curl_close($h);$last=microtime(true);}
    $d=json_decode($body,true,512,JSON_THROW_ON_ERROR);
    if(!isset($d['signature']['version']))throw new RuntimeException('JPL signature missing');
    return $d;
}
function cometHorizons(array $c,int $start,int $stop,int $step): array {
    $p=['format'=>'json','COMMAND'=>"'DES=".$c['pdes'].(str_contains($c['pdes'],'-')?';CAP':';NOFRAG;CAP')."'",'CENTER'=>"'500@399'",'EPHEM_TYPE'=>"'OBSERVER'",
        'START_TIME'=>"'".gmdate('Y-m-d H:i',$start)."'",'STOP_TIME'=>"'".gmdate('Y-m-d H:i',$stop)."'",'STEP_SIZE'=>"'".($step/60)." m'",
        'QUANTITIES'=>"'1,9,20,38'",'CSV_FORMAT'=>"'YES'",'ANG_FORMAT'=>"'DEG'",'EXTRA_PREC'=>"'YES'",'CAL_FORMAT'=>"'JD'",'REF_SYSTEM'=>"'ICRF'",'TIME_DIGITS'=>"'SECONDS'"];
    $d=cometJpl('https://ssd.jpl.nasa.gov/api/horizons.api',$p);
    return cometParseHorizons($d,$c,$start,$stop,$step);
}
function cometParseHorizons(array $d,array $c,int $start,int $stop,int $step): array {
    if($d['signature']['version']!=='1.2' || isset($d['error']))throw new RuntimeException('Horizons format changed');
    $text=$d['result'] ?? '';if(!str_contains($text,'ICRF') || !str_contains($text,'POS_3sigma'))throw new RuntimeException('Horizons frame missing');
    if(!preg_match('/Target body name:.*(?<![0-9])'.preg_quote($c['pdes'],'/').'(?=[^0-9A-Za-z-]|$)/',$text))throw new RuntimeException('Horizons identity mismatch');
    if(!preg_match('/\$\$SOE(.*?)\$\$EOE/s',$text,$m))throw new RuntimeException('Horizons series missing');
    $points=[];
    foreach(explode("\n",trim($m[1])) as $line) {
        $v=array_map('trim',str_getcsv($line,',','"',''));
        // JD, solar/lunar flags, astrometric RA/Dec, total/nuclear magnitude, delta/rate, POS_3sigma.
        if(count($v)!==11)throw new RuntimeException('Horizons columns changed '.count($v));
        $jd=cometNumber($v[0]);$ra=deg2rad(cometNumber($v[3]));$dec=deg2rad(cometNumber($v[4]));$distance=cometNumber($v[7]);
        $expected=$start+count($points)*$step;if(abs(($jd-2440587.5)*86400-$expected)>.1)throw new RuntimeException('Horizons time mismatch');
        if(!is_numeric($v[5]) || !is_numeric($v[9])){$points[]=null;continue;}
        $mag=cometNumber($v[5]);$sigma=cometNumber($v[9]);
        if($sigma>60 || $sigma<0 || $distance<.01){$points[]=null;continue;}
        $points[]=[round($distance*cos($dec)*cos($ra),12),round($distance*cos($dec)*sin($ra),12),round($distance*sin($dec),12),$mag,$sigma];
    }
    if(count($points)!==intdiv($stop-$start,$step)+1)throw new RuntimeException('Horizons coverage incomplete');
    return [$points,hash('sha256',$text)];
}
function cometBuild(int $now,?callable $fetch=null,array $featured=[]): array {
    foreach($featured as $id)if(!is_string($id) || !preg_match('/^[0-9]{1,10}$/',$id))throw new RuntimeException('Invalid featured comet ID');
    $fetch??=static fn()=>cometJpl('https://ssd-api.jpl.nasa.gov/sbdb_query.api',['sb-kind'=>'c','fields'=>'spkid,pdes,full_name,epoch,e,q,i,om,w,tp,M1,K1,last_obs,orbit_id','full-prec'=>'true']);
    $db=$fetch();$expected=explode(',','spkid,pdes,full_name,epoch,e,q,i,om,w,tp,M1,K1,last_obs,orbit_id');
    if(($db['signature']['version'] ?? '')!=='1.0' || ($db['fields'] ?? [])!==$expected || count($db['data'] ?? [])!==(int)($db['count'] ?? -1))throw new RuntimeException('SBDB incomplete or changed');
    $day=(int)(floor($now/86400)*86400);$start=$day-32*86400;$stop=$day+95*86400;$comets=[];$omitted=0;$requests=0;
    foreach($db['data'] as $row) {
        $c=array_combine($db['fields'],$row);$special=in_array((string)$c['spkid'],$featured,true);
        if(!$special && !cometCandidate($c,$now/86400+2440587.5))continue;
        if(++$requests>120)throw new RuntimeException('Candidate budget exceeded');
        try {
            [$fine,$hash]=cometHorizons($c,$start,$stop,43200);
            $valid=array_filter($fine,static fn($p)=>$p!==null);
            if(count($valid)<8 || (!$special && min(array_column($valid,3))>12))continue;
            $samples=[];foreach($fine as $i=>$v)if($i%2===0)$samples[]=$v;
            // Retain one extra point at each end; only the interior is usable.
            $maxError=0.;for($i=3;$i<count($fine)-3;$i+=2) {
                $index=intdiv($i,2);$quad=array_slice($samples,$index-1,4);
                if(count(array_filter($quad,static fn($p)=>$p!==null))!==4)continue;
                if($fine[$i]===null){$samples[$index]=null;continue;}
                $v=cometInterpolate($samples,$i/2);$p=$fine[$i];$a=hypot(hypot($v[0],$v[1]),$v[2]);$b=hypot(hypot($p[0],$p[1]),$p[2]);
                $cross=hypot(hypot($v[1]*$p[2]-$v[2]*$p[1],$v[2]*$p[0]-$v[0]*$p[2]),$v[0]*$p[1]-$v[1]*$p[0]);
                $maxError=max($maxError,rad2deg(asin(min(1.,$cross/($a*$b))))*3600);
            }
            if($maxError>5)throw new CometUnusable('Comet interpolation too coarse');
            $elements=array_intersect_key($c,array_flip(['epoch','e','q','i','om','w','tp','M1','K1','last_obs','orbit_id']));
            $comets[]=['id'=>(string)$c['spkid'],'designation'=>$c['pdes'],'name'=>trim($c['full_name']),'featured'=>$special,
                'start_utc'=>gmdate('Y-m-d\TH:i:s\Z',$start),'step_seconds'=>86400,'samples'=>$samples,'elements'=>$elements,'elements_source'=>'JPL SBDB preselection; final series independently computed by Horizons',
                'interpolation_error_arcsec'=>round($maxError,5),'source_sha256'=>$hash];
        }catch(CometUnusable $e){$omitted++;error_log('Comet omitted ['.$c['spkid'].' '.$e->getMessage().']');}
        catch(CometUpstreamUnavailable $e){throw $e;}
        catch(Throwable $e){throw new RuntimeException($c['pdes'].': '.$e->getMessage(),0,$e);}
    }
    // Network/format failures throw above. A successfully assessed empty sky is valid.
    usort($comets,static fn($a,$b)=>strcmp($a['id'],$b['id']));
    $d=['schema_version'=>1,'revision'=>$now,'issued_at'=>gmdate('Y-m-d\TH:i:s\Z',$now),'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$now+7*86400),
        'frame'=>'ICRF_ASTROMETRIC_GEOCENTRIC_AU','source'=>'NASA/JPL SBDB + Horizons','source_url'=>'https://ssd.jpl.nasa.gov/horizons/',
        'selection'=>'Next 93 days; 30-day retention; total magnitude <=12; no initial featured exceptions',
        'sbdb_sha256'=>hash('sha256',cometJson($db)),'comets'=>$comets];
    cometValidate($d);return $d;
}
