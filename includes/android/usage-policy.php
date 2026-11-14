<?php
declare(strict_types=1);
require_once __DIR__ . '/contracts.php';

function androidUsageDefault(int $catalog=1): array {
    if (!in_array($catalog,[1,2],true)) throw new InvalidArgumentException("Catálogo desconocido.");
    $suffix=$catalog===2?"-v2":"";
    return json_decode(file_get_contents(dirname(__DIR__,2).'/content-data/android-usage-policy-default'.$suffix.'.json'),true,32,JSON_THROW_ON_ERROR);
}
function androidUsageCatalog(): array {
    return json_decode(file_get_contents(dirname(__DIR__,2).'/content-data/android-usage-catalog-v2.json'),true,32,JSON_THROW_ON_ERROR);
}
function androidUsageValidate(array $input): array {
    $default=androidUsageDefault($input['compatibility']['catalog_version']??0);$levels=['basic','photography','complete'];
    if (($input['schema_version']??null)!==1 || !is_int($input['revision']??null) || $input['revision']<1) throw new InvalidArgumentException('Esquema o revisión de niveles inválidos.');
    $issued=androidUtcTimestamp($input['issued_at']??null);$expires=androidUtcTimestamp($input['expires_at']??null);
    if ($expires<=$issued || ($input['compatibility']??null)!==$default['compatibility']) throw new InvalidArgumentException('Compatibilidad o fechas inválidas.');
    $rules=$input['rules']??null;
    if (!is_array($rules) || count($rules)!==count($default['rules']) || array_diff_key($rules,$default['rules']) || array_diff_key($default['rules'],$rules)) throw new InvalidArgumentException('El catálogo de funcionalidades debe estar completo.');
    foreach ($default['rules'] as $id=>$_) {
        $rule=$rules[$id];
        if (!is_array($rule) || count($rule)!==2 || !in_array($rule['minimum_level']??null,$levels,true) || !is_bool($rule['hidden']??null)) throw new InvalidArgumentException('Regla de nivel inválida.');
    }
    $filters=$input['lunar_default_filters']??null;
    if (!is_array($filters) || count($filters)!==3 || array_diff(array_keys($filters),$levels)) throw new InvalidArgumentException('Faltan los filtros por nivel.');
    $categories=$default['lunar_default_filters']['complete'];$previous=[];
    foreach ($levels as $level) {
        $values=$filters[$level]??null;
        if (!is_array($values) || !array_is_list($values) || count($values)<1 || count($values)>8 || array_filter($values,static fn($v)=>!is_string($v)) || count(array_unique($values))!==count($values) || array_diff($values,$categories) || array_diff($previous,$values)) throw new InvalidArgumentException('Los filtros deben ser conocidos, únicos y acumulativos.');
        $previous=$values;
    }
    return $input;
}

/** Explicit representation per catalog: old clients continue receiving exactly their 41 IDs. */
function androidUsageProject(array $input,int $catalog): array {
    androidUsageValidate($input);
    $target=androidUsageDefault($catalog);
    $input['rules']=array_replace($target['rules'],array_intersect_key($input['rules'],$target['rules']));
    $input['compatibility']=$target['compatibility'];
    return androidUsageValidate($input);
}

/** A single atomic revision envelope. storage/ is denied by Apache and excluded from deployments. */
final class AndroidUsageStore {
    public function __construct(private readonly string $directory) {}
    public static function live(): self {return new self(dirname(__DIR__,2).'/storage/android-usage-policy');}
    public function read(): array {
        $file=$this->directory.'/state.json';
        if (!is_file($file)) return ['current'=>androidUsageValidate(androidUsageDefault()),'history'=>[]];
        if (is_link($file) || filesize($file)>2097152) throw new RuntimeException('Estado de niveles inválido.');
        $state=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
        androidUsageValidate($state['current']);
        if (!is_array($state['history']) || count($state['history'])>100) throw new RuntimeException('Historial inválido.');
        return $state;
    }
    public function publish(array $candidate,int $expected,?int $restore=null): array {
        if (!is_dir($this->directory) && !mkdir($this->directory,0700,true) && !is_dir($this->directory)) throw new RuntimeException('No se pudo preparar almacenamiento.');
        if (is_link($this->directory)) throw new RuntimeException('Directorio inválido.');
        $lock=fopen($this->directory.'/publish.lock','c');if ($lock===false) throw new RuntimeException('No se pudo bloquear la publicación.');
        try {
            if (!flock($lock,LOCK_EX)) throw new RuntimeException('No se pudo bloquear la publicación.');
            $state=$this->read();$current=$state['current'];
            if ($expected!==$current['revision']) throw new InvalidArgumentException('La revisión cambió. Recargá antes de publicar.');
            if ($restore!==null) {
                $matches=array_values(array_filter(array_merge([$current],$state['history']),static fn($d)=>$d['revision']===$restore));
                if (count($matches)!==1) throw new InvalidArgumentException('Revisión no disponible para restaurar.');
                $candidate=$matches[0];
            }
            $candidate=androidUsageProject($candidate,2);
            $candidate['schema_version']=1;$candidate['revision']=$expected+1;
            $candidate['issued_at']=androidUtc(time());$candidate['expires_at']=androidUtc(time()+43200);
            $candidate['compatibility']=androidUsageDefault(2)['compatibility'];
            $candidate=androidUsageValidate($candidate);
            $history=array_slice(array_merge([$current],$state['history']),0,100);
            $next=['current'=>$candidate,'history'=>$history];
            $file=$this->directory.'/state.json';
            // Backup the exact prior envelope before any replacement, including initial seed.
            $this->atomic($this->directory.'/previous.json',androidJson($state));
            $this->atomic($file,androidJson($next));
            return $candidate;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    private function atomic(string $file,string $json): void {
        $temp=tempnam($this->directory,'publish-');if ($temp===false) throw new RuntimeException('No se pudo preparar publicación.');
        try {
            $handle=fopen($temp,'wb');if ($handle===false) throw new RuntimeException('No se pudo escribir publicación.');
            try {if (fwrite($handle,$json)!==strlen($json) || !fflush($handle)) throw new RuntimeException('Escritura incompleta.');if (function_exists('fsync') && !fsync($handle)) throw new RuntimeException('No se pudo sincronizar publicación.');}finally {fclose($handle);}
            chmod($temp,0600);if (!rename($temp,$file)) throw new RuntimeException('No se pudo publicar.');
        } finally {if (is_file($temp)) unlink($temp);}
    }
}
