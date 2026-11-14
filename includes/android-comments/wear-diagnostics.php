<?php
declare(strict_types=1);

/** Optional, bounded Wear metadata. Never accepts raw manifests, logs or precise locations. */
function commentsWearDiagnostics(mixed $input, string $kind='root'): array
{
    if (!is_array($input)) throw new InvalidArgumentException('Diagnóstico Wear inválido.');
    $specs=[
        'root'=>['capturedAt','historical','nextCheckAt','observerKey','prepared','published','watches'],
        'watch'=>['nodeId','model','connection','connectionAt','wearVersionCode','wearVersionName','faceRevision','controlCheckedAt','observedAt','source','state','confirmedAt','observed','stored','confirmed','confirmationEvidence'],
        'batch'=>['id','observerKey','generatedAt','publishedAt','receivedAt','base','end','complete','nodeId','observer'],
        'evidence'=>['nodeId','id','observerKey','receivedAt','at','source'],
        'observer'=>['latitude','longitude','timezone'],
    ];
    commentsKeys($input,$specs[$kind]);
    $strings=['id','nodeId','observerKey','model','wearVersionName','connection','source','state','timezone'];
    foreach($input as $key=>$value) {
        if($value===null)throw new InvalidArgumentException('Omitir datos desconocidos.');
        if($key==='watches') {
            if(!is_array($value)||!array_is_list($value)||count($value)>20)throw new InvalidArgumentException('Lista Wear inválida.');
            $input[$key]=array_map(fn($v)=>commentsWearDiagnostics($v,'watch'),$value);
        } elseif(in_array($key,['prepared','published','observed','stored','confirmed'],true))$input[$key]=commentsWearDiagnostics($value,'batch');
        elseif($key==='confirmationEvidence')$input[$key]=commentsWearDiagnostics($value,'evidence');
        elseif($key==='observer')$input[$key]=commentsWearDiagnostics($value,'observer');
        elseif($key==='complete'||$key==='historical') {if(!is_bool($value))throw new InvalidArgumentException('Estado Wear inválido.');}
        elseif($key==='latitude'||$key==='longitude') {
            if((!is_int($value)&&!is_float($value))||!is_finite((float)$value)||floor((float)$value)!=(float)$value||abs($value)>($key==='latitude'?90:180))
                throw new InvalidArgumentException('La ubicación Wear debe ser aproximada.');
        } elseif(in_array($key,$strings,true)) {
            $input[$key]=androidText($value,128);
            if($key==='timezone'&&!in_array($value,DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true))throw new InvalidArgumentException('Zona Wear inválida.');
            if($key==='connection'&&!in_array($value,['connected','disconnected','unknown'],true))throw new InvalidArgumentException('Conexión Wear inválida.');
            if($key==='source'&&!in_array($value,['rpc','inventory'],true))throw new InvalidArgumentException('Origen Wear inválido.');
            if($key==='state'&&!in_array($value,['confirmed','pending','unavailable'],true))throw new InvalidArgumentException('Estado Wear inválido.');
        } elseif(!is_int($value)||$value<0||$value>9000000000000000)throw new InvalidArgumentException('Marca Wear inválida.');
    }
    return $input;
}
