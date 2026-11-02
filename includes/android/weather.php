<?php

declare(strict_types=1);

require_once __DIR__ . '/runtime.php';

const ANDROID_WEATHER_FIELDS = [
    'cloud' => 'cloud_cover', 'low' => 'cloud_cover_low', 'middle' => 'cloud_cover_mid',
    'high' => 'cloud_cover_high', 'precipitation_probability' => 'precipitation_probability',
    'visibility' => 'visibility', 'humidity' => 'relative_humidity_2m', 'wind' => 'wind_speed_10m',
];

function androidWeatherRequest(array $query, int $now): array
{
    if (array_diff(array_keys($query), ['latitude', 'longitude', 'timezone', 'start', 'end'])) {
        throw new InvalidArgumentException('Parámetro desconocido.');
    }
    $location = [];
    foreach (['latitude' => 90, 'longitude' => 180] as $field => $maximum) {
        $raw = $query[$field] ?? null;
        if (!is_string($raw) || strlen($raw) > 32 || !is_numeric($raw) || !is_finite((float) $raw)
            || abs((float) $raw) > $maximum) throw new InvalidArgumentException('Las coordenadas no son válidas.');
        $location[$field] = (float) $raw;
    }
    $zone = $query['timezone'] ?? null;
    if (!is_string($zone) || strlen($zone) > 80 || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new InvalidArgumentException('La zona horaria IANA no es válida.');
    }
    $start = androidUtcTimestamp($query['start'] ?? null);
    $end = androidUtcTimestamp($query['end'] ?? null);
    if ($start % 3600 !== 0 || $end % 3600 !== 0 || $end <= $start || $end - $start > 168 * 3600) {
        throw new InvalidArgumentException('El intervalo debe estar alineado a horas y tener hasta 168 horas.');
    }
    // Sólo el día en curso del observador y futuro. No habilita un servicio histórico.
    $today = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone($zone))->setTime(0, 0)->getTimestamp();
    $providerEnd = (intdiv($now, 86400) + 16) * 86400;
    if ($start < $today || $start >= $providerEnd) {
        throw new AndroidServiceError(422, 'period_out_of_range', 'Período fuera del alcance del pronóstico');
    }
    return ['location' => $location + ['timezone' => $zone], 'start' => $start, 'end' => $end];
}

interface AndroidWeatherProvider
{
    public function id(): string;
    public function fetch(array $request): array;
}

/** La selección de proveedor pertenece sólo a este factory del servidor. */
function androidWeatherProvider(): AndroidWeatherProvider { return new AndroidOpenMeteoProvider(); }

final class AndroidOpenMeteoProvider implements AndroidWeatherProvider
{
    public function id(): string { return 'open-meteo-v1'; }

    public function fetch(array $request): array
    {
        if (!extension_loaded('curl')) throw new AndroidServiceError(503, 'upstream_unavailable', 'Pronóstico temporalmente no disponible', true, 60);
        $now = time();
        $last = min($request['end'], (intdiv($now, 86400) + 16) * 86400) - 3600;
        $query = http_build_query(array_replace($request['location'], ['timezone' => 'GMT']) + [
            'hourly' => implode(',', ANDROID_WEATHER_FIELDS), 'timeformat' => 'unixtime',
            'wind_speed_unit' => 'kmh', 'start_hour' => gmdate('Y-m-d\TH:i', $request['start']),
            'end_hour' => gmdate('Y-m-d\TH:i', $last),
        ], '', '&', PHP_QUERY_RFC3986);
        $body = '';
        $curl = curl_init('https://api.open-meteo.com/v1/forecast?' . $query);
        curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => 3000, CURLOPT_TIMEOUT_MS => 10000,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 131072) return 0;
                $body .= $chunk; return strlen($chunk);
            }]);
        $success = curl_exec($curl);
        $errno = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($errno === CURLE_OPERATION_TIMEDOUT) throw new AndroidServiceError(504, 'upstream_timeout', 'Pronóstico temporalmente no disponible', true, 60);
        if ($success === false || $errno !== 0) throw new AndroidServiceError(502, 'upstream_invalid', 'Respuesta meteorológica no disponible', true, 60);
        if ($status === 429 || $status >= 500) throw new AndroidServiceError(503, 'upstream_unavailable', 'Pronóstico temporalmente no disponible', true, 60);
        if ($status !== 200) throw new AndroidServiceError(502, 'upstream_invalid', 'Respuesta meteorológica no válida', true, 60);
        try { $json = json_decode($body, true, 24, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new AndroidServiceError(502, 'upstream_invalid', 'Respuesta meteorológica no válida', true, 60); }
        if (!is_array($json)) throw new AndroidServiceError(502, 'upstream_invalid', 'Respuesta meteorológica no válida', true, 60);
        return androidNormalizeOpenMeteo($json, $request, time());
    }
}

function androidWeatherUnits(): array
{
    return ['cloud' => '%', 'low' => '%', 'middle' => '%', 'high' => '%',
        'precipitation_probability' => '%', 'visibility' => 'm', 'humidity' => '%', 'wind' => 'km/h'];
}

function androidNormalizeOpenMeteo(array $data, array $request, int $fetched): array
{
    $invalid = static fn(): AndroidServiceError => new AndroidServiceError(502, 'upstream_invalid', 'Respuesta meteorológica no válida', true, 60);
    $times = $data['hourly']['time'] ?? null;
    if (!is_array($times) || !array_is_list($times) || count($times) > 168) throw $invalid();
    foreach (ANDROID_WEATHER_FIELDS as $field => $upstream) {
        if (isset($data['hourly'][$upstream]) && (!is_array($data['hourly'][$upstream])
            || !array_is_list($data['hourly'][$upstream]) || count($data['hourly'][$upstream]) !== count($times))) throw $invalid();
        if (isset($data['hourly'][$upstream]) && ($data['hourly_units'][$upstream] ?? null) !== androidWeatherUnits()[$field]) throw $invalid();
    }
    $indexed = [];
    $last = null;
    $useful = false;
    foreach ($times as $index => $time) {
        if (!is_int($time) || $time % 3600 !== 0 || ($last !== null && $time <= $last)) throw $invalid();
        $last = $time;
        if ($time < $request['start'] || $time >= $request['end']) continue;
        $hour = ['time' => androidUtc($time)];
        foreach (ANDROID_WEATHER_FIELDS as $field => $upstream) {
            $value = $data['hourly'][$upstream][$index] ?? null;
            if ($value !== null && ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)
                || $value < 0 || (!in_array($field, ['visibility', 'wind'], true) && $value > 100))) throw $invalid();
            $hour[$field] = $value;
            if ($value !== null) $useful = true;
        }
        $indexed[$time] = $hour;
    }
    if (!$useful || $indexed === []) throw new AndroidServiceError(503, 'no_usable_data', 'Sin datos meteorológicos utilizables', true, 60);
    $hours = [];
    for ($time = min(array_keys($indexed)); $time <= max(array_keys($indexed)); $time += 3600) {
        $hours[] = $indexed[$time] ?? (['time' => androidUtc($time)] + array_fill_keys(array_keys(ANDROID_WEATHER_FIELDS), null));
    }
    $grid = null;
    if (is_numeric($data['latitude'] ?? null) && is_numeric($data['longitude'] ?? null)
        && is_finite((float) $data['latitude']) && is_finite((float) $data['longitude'])
        && abs((float) $data['latitude']) <= 90 && abs((float) $data['longitude']) <= 180) {
        $grid = ['latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude']];
    }
    return ['schema_version' => 1, 'location' => $request['location'], 'upstream_fetched_at' => androidUtc($fetched),
        'issued_at' => null, 'grid_location' => $grid,
        'sources' => [['id' => 'open-meteo', 'name' => 'Open-Meteo', 'url' => 'https://open-meteo.com/', 'licence' => 'CC BY 4.0']],
        'units' => androidWeatherUnits(), 'hours' => $hours];
}

/** También protege el contrato al añadir otro proveedor o reutilizar caché. */
function androidValidateWeatherDocument(array $document, array $request): array
{
    try {
        if (($document['schema_version'] ?? null) !== 1 || !is_array($document['units'] ?? null)
            || !is_array($document['location'] ?? null) || !is_array($document['hours'] ?? null)
            || !array_is_list($document['hours']) || count($document['hours']) < 1 || count($document['hours']) > 168) {
            throw new InvalidArgumentException();
        }
        foreach (androidWeatherUnits() as $field => $unit) {
            if (($document['units'][$field] ?? null) !== $unit) throw new InvalidArgumentException();
        }
        foreach (['latitude', 'longitude'] as $field) {
            $value = $document['location'][$field] ?? null;
            if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)
                || (float) $value !== (float) $request['location'][$field]) throw new InvalidArgumentException();
        }
        if (($document['location']['timezone'] ?? null) !== $request['location']['timezone']) throw new InvalidArgumentException();
        androidUtcTimestamp($document['upstream_fetched_at'] ?? null);
        if (!array_key_exists('issued_at', $document) || !array_key_exists('grid_location', $document)) throw new InvalidArgumentException();
        if ($document['issued_at'] !== null) androidUtcTimestamp($document['issued_at']);
        if ($document['grid_location'] !== null) {
            foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
                $value = $document['grid_location'][$field] ?? null;
                if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || abs($value) > $limit) throw new InvalidArgumentException();
            }
        }
        $sources = $document['sources'] ?? null;
        if (!is_array($sources) || !array_is_list($sources) || count($sources) < 1 || count($sources) > 10) throw new InvalidArgumentException();
        foreach ($sources as $source) {
            foreach (['id' => 64, 'name' => 120, 'url' => 2048, 'licence' => 120] as $field => $maximum) androidText($source[$field] ?? null, $maximum);
            $parts = parse_url($source['url']);
            if (!filter_var($source['url'], FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
                || isset($parts['user']) || isset($parts['pass'])) throw new InvalidArgumentException();
        }
        $last = null;
        $useful = false;
        foreach ($document['hours'] as $hour) {
            if (!is_array($hour)) throw new InvalidArgumentException();
            $time = androidUtcTimestamp($hour['time'] ?? null);
            if ($time % 3600 !== 0 || $time < $request['start'] || $time >= $request['end']
                || ($last !== null && $time !== $last + 3600)) throw new InvalidArgumentException();
            $last = $time;
            foreach (ANDROID_WEATHER_FIELDS as $field => $unused) {
                if (!array_key_exists($field, $hour)) throw new InvalidArgumentException();
                $value = $hour[$field];
                if ($value !== null && ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)
                    || $value < 0 || (!in_array($field, ['visibility', 'wind'], true) && $value > 100))) throw new InvalidArgumentException();
                if ($value !== null) $useful = true;
            }
        }
        if (!$useful || strlen(androidJson($document)) > 131072) throw new InvalidArgumentException();
        return $document;
    } catch (Throwable) {
        throw new AndroidServiceError(502, 'upstream_invalid', 'Respuesta meteorológica no válida', true, 60);
    }
}

function androidWeatherForecast(AndroidRuntime $runtime, AndroidWeatherProvider $provider, array $request, int $now): array
{
    $key = hash('sha256', androidJson(['provider' => $provider->id(), 'request' => $request]));
    $slot = $runtime->weatherSlot($key);
    return $runtime->weatherLock($slot, function () use ($runtime, $provider, $request, $now, $key, $slot): array {
        $cache = $runtime->read($slot);
        if (($cache['key'] ?? null) !== $key) $cache = null;
        $document = $cache['document'] ?? null;
        if (is_array($document)) {
            try { $document = androidValidateWeatherDocument($document, $request); }
            catch (AndroidServiceError) { $document = null; $cache = null; }
        }
        $age = is_array($document) ? $now - androidUtcTimestamp($document['upstream_fetched_at'] ?? null) : PHP_INT_MAX;
        $usable = $age >= 0 && $age <= 21600;
        if ($usable && $age < 1800) return $document;
        if (($cache['retry_at'] ?? 0) > $now) {
            if ($usable) return $document;
            throw new AndroidServiceError(503, 'upstream_unavailable', 'Pronóstico temporalmente no disponible', true, $cache['retry_at'] - $now);
        }
        try {
            $runtime->upstreamLimit($now);
            $fresh = androidValidateWeatherDocument($provider->fetch($request), $request);
            $runtime->write($slot, ['key' => $key, 'document' => $fresh, 'retry_at' => 0]);
            return $fresh;
        } catch (AndroidServiceError $error) {
            $runtime->write($slot, ['key' => $key, 'document' => $usable ? $document : null,
                'retry_at' => $now + max(60, $error->retryAfter ?? 60)]);
            if ($usable) return $document;
            throw $error;
        }
    });
}
