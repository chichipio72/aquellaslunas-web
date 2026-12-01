<?php
declare(strict_types=1);
require_once __DIR__.'/runtime.php';
require_once dirname(__DIR__).'/solar-geometry-catalog.php';

function solarGeometryPublicEntry(SolarGeometryCatalog $repo,array $entry): array
{
    $base = 'solar-eclipses.php?id='.rawurlencode($entry['id']);
    return ['identity'=>$repo->identity($entry),'available'=>$repo->available($entry),'version'=>[1,0],
        'profile'=>$repo->catalog['profile']['id'], 'manifest'=>['url'=>$base.'&resource=manifest']+$entry['files']['manifest.json'],
        'geometry'=>['url'=>$base.'&resource=geometry','media_type'=>'application/gzip','http_content_encoding'=>null]+$entry['files']['geometry.alsg.gz'],
        'decoded_fingerprint_sha256'=>$entry['decoded_fingerprint_sha256']];
}

function solarGeometryEtagMatches(string $etag,string $header): bool
{
    foreach (explode(',',$header) as $value) if (trim($value)==='*' || preg_replace('/^W\//','',trim($value))===$etag) return true;
    return false;
}

function androidRunSolarGeometriesEndpoint(): void
{
    @ini_set('zlib.output_compression','0');
    header('Content-Type: application/json; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive'); header('Cache-Control: no-store');
    $stream = null;
    try {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if (!in_array($method,['GET','HEAD'],true)) { header('Allow: GET, HEAD'); throw new AndroidServiceError(405,'method_not_allowed','Método no permitido'); }
        if (strlen($_SERVER['QUERY_STRING'] ?? '')>2048 || strlen($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')>1024
            || array_diff(array_keys($_GET),['id','event_key','resource','after'])) throw new InvalidArgumentException();
        foreach ($_GET as $value) if (!is_string($value)) throw new InvalidArgumentException();
        if (isset($_GET['id']) && !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$_GET['id'])) throw new InvalidArgumentException();
        if (isset($_GET['event_key']) && !preg_match('/^solar-eclipse:catalog:nasa-se5k-\d{5}$/D',$_GET['event_key'])) throw new InvalidArgumentException();
        $resource = $_GET['resource'] ?? (isset($_GET['id']) || isset($_GET['event_key']) ? 'availability' : 'catalog');
        if (!in_array($resource,['catalog','next','availability','manifest','geometry'],true)) throw new InvalidArgumentException();
        $single = in_array($resource,['availability','manifest','geometry'],true);
        if ($single !== (isset($_GET['id']) || isset($_GET['event_key'])) || isset($_GET['id'],$_GET['event_key'])
            || (isset($_GET['after']) && $resource!=='next')) throw new InvalidArgumentException();
        (new AndroidRuntime())->clientLimit('solar-geometries',(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),time());
        $repo = new SolarGeometryCatalog();
        $base = ['schema_version'=>1,'format'=>$repo->catalog['format'],'version'=>[1,0],
            'revision'=>$repo->revision,'coverage'=>['start'=>'1900-01-01T00:00:00Z','end'=>'2051-01-01T00:00:00Z']];
        $mime = 'application/json; charset=utf-8';
        if ($single) {
            $entry = $repo->find($_GET['id'] ?? null,$_GET['event_key'] ?? null);
            if ($entry===null) throw new AndroidServiceError(404,'not_found','Eclipse no disponible');
            if ($resource==='availability') $body = androidJson($base+solarGeometryPublicEntry($repo,$entry));
            else {
                [$raw,$manifest] = $repo->manifest($entry);
                if ($resource==='manifest') $body=$raw;
                else { $stream=$repo->open($entry,'geometry.alsg.gz'); $mime='application/gzip'; }
            }
        } elseif ($resource==='next') {
            $after = $_GET['after'] ?? androidUtc(time()); androidUtcTimestamp($after);
            $outside = $after<'1900-01-01T00:00:00Z' || $after>='2051-01-01T00:00:00Z';
            $entry = $outside ? null : $repo->next($after);
            $body = androidJson($base+['after'=>$_GET['after'] ?? null,'clock'=>'server_utc','basis'=>'global_catalog_maximum','status'=>$entry!==null?'available':($outside?'outside_coverage':'none_in_coverage'),
                'event'=>$entry!==null?solarGeometryPublicEntry($repo,$entry):null]);
        } else {
            $body=androidJson($base+['count'=>340,'profile'=>$repo->catalog['profile'],'events'=>array_map(static fn(array $e):array=>solarGeometryPublicEntry($repo,$e),$repo->catalog['events'])]);
        }
        if ($stream===null && strlen($body)>524288) throw new RuntimeException('JSON representation too large');
        $size = $stream!==null ? $entry['files']['geometry.alsg.gz']['bytes'] : strlen($body);
        $sha = $stream!==null ? $entry['files']['geometry.alsg.gz']['sha256'] : hash('sha256',$body);
        $etag = '"sha256-'.$sha.'"';
        if (function_exists('apache_setenv')) apache_setenv('no-gzip','1');
        header_remove('Content-Encoding'); header('Content-Type: '.$mime); header('ETag: '.$etag);
        header('Cache-Control: public, no-cache, max-age=0, must-revalidate, no-transform'); header('X-Accel-Expires: 0');
        if (solarGeometryEtagMatches($etag,$_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) { http_response_code(304); return; }
        header('Content-Length: '.$size);
        if ($method==='HEAD') return;
        if ($stream!==null) fpassthru($stream); else echo $body;
    } catch (Throwable $error) {
        if ($error instanceof InvalidArgumentException) $error=new AndroidServiceError(400,'invalid_parameters','Los parámetros no son válidos');
        if (!$error instanceof AndroidServiceError) { error_log('Solar geometry unavailable ['.get_debug_type($error).']'); $error=new AndroidServiceError(503,'service_unavailable','Geometrías temporalmente no disponibles',true,60); }
        http_response_code($error->status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        if ($error->retryAfter!==null) header('Retry-After: '.$error->retryAfter);
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='HEAD') echo androidJson(['schema_version'=>1,'status'=>'error','error'=>['code'=>$error->errorCode,'message'=>$error->getMessage(),'retryable'=>$error->retryable]]);
    } finally { if (is_resource($stream)) fclose($stream); }
}
