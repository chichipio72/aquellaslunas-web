<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/android/contracts.php';
require_once __DIR__ . '/wear-diagnostics.php';

function commentsKeys(array $data, array $allowed): void
{
    if (array_diff(array_keys($data), $allowed)) throw new InvalidArgumentException('Campo no admitido.');
}

function commentsMessageId(mixed $value,bool $zero=false):int
{
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$zero?0:1,'max_range'=>PHP_INT_MAX]]);
    if($id===false||is_bool($value)||is_float($value))throw new InvalidArgumentException('ID de mensaje inválido.');
    return $id;
}

function commentsTechnical(mixed $input): ?array
{
    if ($input === null) return null;
    if (!is_array($input) || $input === []) throw new InvalidArgumentException('Datos técnicos inválidos.');
    commentsKeys($input, ['android_version', 'app_version_name', 'app_version_code', 'device_model', 'observation_time', 'screen', 'location', 'wear']);
    foreach ($input as $value) if ($value === null) throw new InvalidArgumentException('Omití los campos técnicos desconocidos en lugar de enviarlos como null.');
    $result = [];
    foreach (['android_version' => 32, 'app_version_name' => 32, 'device_model' => 80] as $field => $max) {
        if (array_key_exists($field, $input)) $result[$field] = androidText($input[$field], $max);
    }
    if (isset($input['app_version_code'])) {
        if (!is_int($input['app_version_code'])) throw new InvalidArgumentException('versionCode inválido.');
        $result['app_version_code'] = androidPositiveInt($input['app_version_code']);
    }
    if (isset($input['observation_time'])) $result['observation_time'] = androidUtc(androidUtcTimestamp($input['observation_time']));
    if (isset($input['screen'])) {
        if (!is_array($input['screen']) || $input['screen'] === []) throw new InvalidArgumentException('Pantalla inválida.');
        commentsKeys($input['screen'], ['name', 'width_px', 'height_px', 'density_dpi']);
        $screen = [];
        if (array_key_exists('name', $input['screen'])) {
            $name = $input['screen']['name'];
            if (!in_array($name, ['home','tonight','moon','events','planner','comments','settings','other'], true)) throw new InvalidArgumentException('Pantalla no admitida.');
            $screen['name'] = $name;
        }
        foreach (['width_px', 'height_px', 'density_dpi'] as $field) if (array_key_exists($field, $input['screen'])) {
            $value = $input['screen'][$field];
            if (!is_int($value) || $value < 1 || $value > ($field === 'density_dpi' ? 2000 : 20000)) throw new InvalidArgumentException('Dimensión inválida.');
            $screen[$field] = $value;
        }
        $result['screen'] = $screen;
    }
    if (isset($input['location'])) {
        $location = $input['location'];
        if (!is_array($location)) throw new InvalidArgumentException('Ubicación inválida.');
        commentsKeys($location, ['name', 'latitude', 'longitude', 'elevation_m', 'timezone']);
        $normalized = [];
        foreach (['latitude' => [-90,90], 'longitude' => [-180,180], 'elevation_m' => [-500,10000]] as $field => [$min,$max]) {
            if ($field === 'elevation_m' && !array_key_exists($field,$location)) continue;
            $value = $location[$field] ?? null;
            if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || $value < $min || $value > $max) throw new InvalidArgumentException('Coordenada inválida.');
            $normalized[$field] = $value;
        }
        $zone = $location['timezone'] ?? null;
        if (!is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) throw new InvalidArgumentException('Zona horaria inválida.');
        $normalized['timezone'] = $zone;
        if (array_key_exists('name', $location)) $normalized['name'] = androidText($location['name'],120);
        $result['location'] = $normalized;
    }
    if (isset($input['wear'])) $result['wear'] = commentsWearDiagnostics($input['wear']);
    if ($result === [] || strlen(androidJson($result)) > (isset($result['wear']) ? 12288 : 4096)) throw new InvalidArgumentException('Datos técnicos vacíos o demasiado grandes.');
    return $result;
}

function commentsMessage(array $input): array
{
    commentsKeys($input, ['client_message_id', 'text', 'include_technical_data', 'technical_data']);
    $key = $input['client_message_id'] ?? null;
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$key)) throw new InvalidArgumentException('client_message_id inválido.');
    $include = $input['include_technical_data'] ?? false;
    if (!is_bool($include) || (!$include && ($input['technical_data'] ?? null) !== null)) throw new InvalidArgumentException('Adjuntar datos requiere consentimiento explícito.');
    $technical = $include ? commentsTechnical($input['technical_data'] ?? null) : null;
    if ($include && $technical === null) throw new InvalidArgumentException('Faltan los datos técnicos autorizados.');
    return ['client_message_id'=>$key,'text'=>androidText($input['text'] ?? null,4000),'technical_data'=>$technical];
}

function commentsNickname(mixed $value): ?string
{
    if ($value === null || $value === '') return null;
    $name = androidText($value,80,false);
    return $name === '' ? null : $name;
}

function commentsRuntime(?string $directory=null): AndroidRuntime
{
    require_once dirname(__DIR__) . '/android/runtime.php';
    $directory??=sys_get_temp_dir().'/aquellas-lunas-comments-'.substr(hash('sha256',dirname(__DIR__,2)),0,16);
    $runtime=new AndroidRuntime($directory);
    clearstatcache(true,$directory);
    $permissions=@fileperms($directory);
    if($permissions===false||($permissions&0077)!==0
        ||(function_exists('posix_geteuid')&&fileowner($directory)!==posix_geteuid())) {
        throw new AndroidServiceError(503,'storage_unavailable','Almacenamiento privado no disponible',true,60);
    }
    return $runtime;
}

function commentsBearer(array $server): string
{
    $header = $server['HTTP_AUTHORIZATION'] ?? '';
    if ($header === '') $header = $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!is_string($header) || !preg_match('/^Bearer (alcm_[a-f0-9]{32}\.[a-f0-9]{64})$/D',$header,$match)) {
        throw new AndroidServiceError(401,'unauthorized','Credenciales de conversación requeridas');
    }
    return $match[1];
}
