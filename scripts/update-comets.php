<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/includes/android/comets.php';
function updateCometsIfDue(): void {
    $path=cometCachePath();$dir=dirname($path);if(!is_dir($dir))@mkdir($dir,0700,true);
    $lock=fopen($dir.'/update.lock','c');if(!$lock || !flock($lock,LOCK_EX|LOCK_NB))return;
    try {
        $now=time();$attempt=$dir.'/next-attempt';
        if(is_file($attempt) && (int)file_get_contents($attempt)>$now)return;
        $old=cometRead($path,$now);if($old!==null && $now-strtotime($old['issued_at'])<86400)return;
        file_put_contents($attempt,(string)($now+6*3600),LOCK_EX);
        $selection=dirname(__DIR__).'/content-data/comet-featured.json';$featured=[];
        if(is_file($selection)){$featured=json_decode((string)file_get_contents($selection),true,64,JSON_THROW_ON_ERROR);if(!is_array($featured) || count($featured)>20)throw new RuntimeException('Invalid comet selection');}
        $d=cometBuild($now,null,$featured);cometAtomicSave($path,$d);file_put_contents($attempt,(string)($now+86400),LOCK_EX);
        error_log('Comet catalog published [count='.count($d['comets']).']');
    }catch(Throwable $e){
        if($e instanceof CometUpstreamUnavailable && $e->retryAt>time()+6*3600)@file_put_contents($dir.'/next-attempt',(string)$e->retryAt,LOCK_EX);
        error_log('Comet update failed; previous snapshot preserved ['.get_debug_type($e).': '.$e->getMessage().']');
    }
    finally{flock($lock,LOCK_UN);fclose($lock);}
}
if(realpath($_SERVER['SCRIPT_FILENAME'] ?? '')===__FILE__)updateCometsIfDue();
