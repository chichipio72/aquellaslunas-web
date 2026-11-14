<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/includes/android/comets.php';
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: public, max-age=300, must-revalidate');
if(($_SERVER['REQUEST_METHOD'] ?? '')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
if($_GET!==[] || strlen($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')>1024){http_response_code(400);exit;}
$d=cometRead(cometCachePath(),time());
if($d===null){http_response_code(503);header('Cache-Control: no-store');header('Retry-After: 3600');echo '{"schema_version":1,"comets":[]}';exit;}
$raw=cometJson($d);$etag='"'.hash('sha256',$raw).'"';header('ETag: '.$etag);
foreach(explode(',',$_SERVER['HTTP_IF_NONE_MATCH'] ?? '') as $candidate)if(preg_replace('/^W\//','',trim($candidate))===$etag){http_response_code(304);exit;}
echo $raw;
