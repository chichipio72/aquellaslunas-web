<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/android/http.php';

$checks = 0;
function androidCheck(bool $value, string $message): void
{
    global $checks;
    if (!$value) throw new RuntimeException($message);
    $checks++;
}
function androidReject(callable $operation, ?int $status = null): void
{
    try { $operation(); }
    catch (InvalidArgumentException $error) { androidCheck($status === null, 'Estado de rechazo inesperado.'); return; }
    catch (AndroidServiceError $error) { androidCheck($error->status === $status, 'HTTP de error inesperado.'); return; }
    throw new RuntimeException('Se aceptó una entrada inválida.');
}

$now = androidUtcTimestamp('2026-11-01T12:00:00Z');
$settings = ['weather' => ['mode' => 'proxy', 'automatic_proxy_fallback' => false],
    'play_review' => ['enabled' => false], 'compatibility' => ['min_version_code' => 12]];
androidCheck(androidConfigDocument($settings, 2, $now)['weather']['mode'] === 'proxy', 'Se perdió el modo forzado.');
androidReject(fn() => androidConfigSettings(array_replace($settings, ['weather' => ['mode' => 'other', 'automatic_proxy_fallback' => false]])));
androidReject(fn() => androidConfigSettings(array_replace($settings, ['play_review' => ['enabled' => 'true']])));
androidCheck(androidAdminDate('2026-11-01T09:00') === '2026-11-01T12:00:00Z', 'La administración no usa Buenos Aires.');
androidReject(fn() => androidAdminDate('2026-02-30T12:00'));
androidReject(fn() => androidUtcTimestamp('2026-11-01T12:00:00+00:00'));
androidCheck(androidConfigSettings($settings)['comments']['enabled'] === true, 'Default legado de comentarios incorrecto.');
androidReject(fn() => androidConfigSettings($settings + ['comments' => ['enabled' => 'false']]));
$enabledConfig = androidConfigDocument($settings, 2, $now);
$disabledConfig = androidConfigDocument($settings + ['comments' => ['enabled' => false]], 3, $now);
$enabledResponse = androidHttpRepresentation($enabledConfig, 0, null, true);
$disabledResponse = androidHttpRepresentation($disabledConfig, 0, $enabledResponse['headers']['ETag'], true);
androidCheck($disabledResponse['status'] === 200 && $disabledResponse['headers']['ETag'] !== $enabledResponse['headers']['ETag'], 'Interruptor no invalida ETag.');
androidCheck(androidHttpRepresentation($disabledConfig, 0, $disabledResponse['headers']['ETag'], true)['status'] === 304, 'Config no revalida.');
$notice = ['title' => 'Información', 'text' => '<script>texto plano</script>', 'active' => true,
    'starts_at' => androidUtc($now), 'ends_at' => androidUtc($now + 3600), 'link' => null];
$debug = ['id' => 'debug-1'] + androidNoticeInput($notice);
$public = array_replace($debug, ['id' => 'all-1', 'audience' => 'all']);
androidCheck($debug['audience'] === 'debug', 'Los avisos no nacen en Debug.');
androidCheck(count(androidNoticesDocument([$debug, $public], 1, 'debug', $now)['notices']) === 2, 'Debug debe recibir ambos.');
androidCheck(count(androidNoticesDocument([$debug, $public], 1, 'all', $now)['notices']) === 1, 'Google Play debe recibir sólo publicados.');
androidCheck(androidNoticesDocument([$public], 1, 'all', $now + 3600)['notices'] === [], 'El fin es exclusivo.');
androidCheck(androidNoticesDocument([$public], 1, 'all', $now - 1)['notices'] === [], 'Se adelantó el inicio.');
androidCheck(androidNoticesDocument([array_replace($public, ['active' => false])], 1, 'all', $now)['notices'] === [], 'Aviso inactivo visible.');
androidReject(fn() => androidNoticeInput(array_replace($notice, ['link' => ['label' => 'Abrir', 'url' => 'javascript:alert(1)']])));
androidReject(fn() => androidNoticeInput(array_replace($notice, ['ends_at' => androidUtc($now)])));
androidReject(fn() => androidNoticeInput(array_replace($notice, ['title' => str_repeat('á', 121)])));
$representation = androidHttpRepresentation(['schema_version' => 1], 300, null);
$notModified = androidHttpRepresentation(['schema_version' => 1], 300, 'W/' . $representation['headers']['ETag']);
androidCheck($notModified['status'] === 304 && $notModified['body'] === '', 'ETag débil no revalida.');
androidCheck(androidHttpRepresentation(['schema_version' => 2], 300, $representation['headers']['ETag'])['status'] === 200, 'ETag viejo conserva contenido cambiado.');
$previousNotices = androidNoticesDocument([], 0, 'debug', $now);
$previousResponse = androidHttpRepresentation($previousNotices, 0, null, true);
$currentNotices = androidNoticesDocument([$public], 1, 'debug', $now);
$currentResponse = androidHttpRepresentation($currentNotices, 0, $previousResponse['headers']['ETag'], true);
androidCheck($currentResponse['status'] === 200 && json_decode($currentResponse['body'], true)['revision'] === 1, 'El ETag de la lista vacía oculta una publicación.');
androidCheck($currentResponse['headers']['Cache-Control'] === 'public, no-cache, max-age=0, must-revalidate', 'Los avisos permiten reutilización sin validar.');
androidCheck(($currentResponse['headers']['X-Accel-Expires'] ?? null) === '0'
    && !isset($representation['headers']['X-Accel-Expires']), 'La exclusión nginx debe limitarse a avisos.');
$validated = androidHttpRepresentation($currentNotices, 0, 'W/' . $currentResponse['headers']['ETag'], true);
androidCheck($validated['status'] === 304 && $validated['body'] === '' && $validated['headers'] === $currentResponse['headers'], 'La revalidación perdió ETag, política o 304.');
$expired = androidNoticesDocument([$public], 1, 'debug', $now + 3600);
androidCheck(androidHttpRepresentation($expired, 0, $currentResponse['headers']['ETag'], true)['status'] === 200, 'El vencimiento responde 304 con un aviso viejo.');
androidCheck($representation['headers']['Cache-Control'] === 'public, max-age=300, must-revalidate', 'Se alteró la política de otros servicios.');

$query = ['latitude' => '-34.6037', 'longitude' => '-58.3816', 'timezone' => 'America/Argentina/Buenos_Aires',
    'start' => androidUtc($now), 'end' => androidUtc($now + 3 * 3600)];
$request = androidWeatherRequest($query, $now);
androidReject(fn() => androidWeatherRequest(array_replace($query, ['latitude' => 'INF']), $now));
androidReject(fn() => androidWeatherRequest(array_replace($query, ['timezone' => 'invalid']), $now));
androidReject(fn() => androidWeatherRequest(array_replace($query, ['latitude' => ['1']]), $now));
androidReject(fn() => androidWeatherRequest(array_replace($query, ['end' => androidUtc($now + 169 * 3600)]), $now));
androidReject(fn() => androidWeatherRequest(array_replace($query, ['start' => androidUtc($now + 1)]), $now));
androidReject(fn() => androidWeatherRequest(array_replace($query, ['start' => androidUtc($now - 86400)]), $now), 422);
androidCheck(androidWeatherRequest(array_replace($query, ['end' => androidUtc($now + 168 * 3600)]), $now)['end'] - $now === 604800, 'No admite 168 horas.');
$data = ['latitude' => -34.6, 'longitude' => -58.4, 'hourly' => ['time' => [$now, $now + 7200]], 'hourly_units' => []];
foreach (ANDROID_WEATHER_FIELDS as $field => $upstream) {
    $data['hourly'][$upstream] = [0, $field === 'visibility' ? 24000 : 10];
    $data['hourly_units'][$upstream] = androidWeatherUnits()[$field];
}
$forecast = androidNormalizeOpenMeteo($data, $request, $now);
androidCheck(androidValidateWeatherDocument($forecast, $request) === $forecast, 'El contrato normalizado no supera la validación común.');
$wrongLocation = $forecast; $wrongLocation['location']['latitude'] = 0;
androidReject(fn() => androidValidateWeatherDocument($wrongLocation, $request), 502);
$wrongUnit = $forecast; $wrongUnit['units']['wind'] = 'm/s';
androidReject(fn() => androidValidateWeatherDocument($wrongUnit, $request), 502);
androidCheck(count($forecast['hours']) === 3 && $forecast['hours'][1]['cloud'] === null, 'No representa huecos como null.');
androidCheck($forecast['hours'][0]['cloud'] === 0, 'Confunde cero con ausencia.');
androidCheck($forecast['hours'][2]['visibility'] === 24000 && $forecast['units']['wind'] === 'km/h', 'Unidades alteradas.');
$short = array_replace($request, ['end' => $now + 3600]);
androidCheck(count(androidNormalizeOpenMeteo($data, $short, $now)['hours']) === 1, 'Incluye hora end excluida.');
$bad = $data; $bad['hourly_units']['wind_speed_10m'] = 'm/s';
androidReject(fn() => androidNormalizeOpenMeteo($bad, $request, $now), 502);
$bad = $data; $bad['hourly']['time'] = [$now, $now];
androidReject(fn() => androidNormalizeOpenMeteo($bad, $request, $now), 502);
$bad = $data; $bad['hourly']['cloud_cover'][0] = 101;
androidReject(fn() => androidNormalizeOpenMeteo($bad, $request, $now), 502);
$empty = $data;
foreach (ANDROID_WEATHER_FIELDS as $upstream) $empty['hourly'][$upstream] = [null, null];
androidReject(fn() => androidNormalizeOpenMeteo($empty, $request, $now), 503);

$directory = sys_get_temp_dir() . '/android-tests-' . bin2hex(random_bytes(8));
$runtime = new AndroidRuntime($directory);
$provider = new class($forecast) implements AndroidWeatherProvider {
    public int $calls = 0;
    public bool $fail = false;
    public function __construct(public array $document) {}
    public function id(): string { return 'fixture'; }
    public function fetch(array $request): array {
        $this->calls++;
        if ($this->fail) throw new AndroidServiceError(504, 'upstream_timeout', 'timeout', true);
        return $this->document;
    }
};
try {
    androidWeatherForecast($runtime, $provider, $request, $now);
    $cached = androidWeatherForecast($runtime, $provider, $request, $now + 60);
    androidCheck($provider->calls === 1 && $cached['upstream_fetched_at'] === androidUtc($now), 'La caché renueva antigüedad o consulta sin necesidad.');
    $provider->fail = true;
    androidCheck(androidWeatherForecast($runtime, $provider, $request, $now + 1800)['upstream_fetched_at'] === androidUtc($now), 'No conserva respaldo ante timeout.');
    androidCheck($provider->calls === 2, 'La caché impide refrescar a los 30 minutos.');
    androidWeatherForecast($runtime, $provider, $request, $now + 1801);
    androidCheck($provider->calls === 2, 'No respeta espera tras fallo.');
    androidReject(fn() => androidWeatherForecast($runtime, $provider, $request, $now + 21601), 504);
    $runtime->limit([['fixture-limit', 1, 60]], $now);
    androidReject(fn() => $runtime->limit([['fixture-limit', 1, 60]], $now), 429);
    $runtime->write('upstream-budget', ['attempts' => array_fill(0, 9000, $now - 10)]);
    androidReject(fn() => $runtime->upstreamLimit($now), 429);
    androidCheck($runtime->weatherSlot('one') !== '' && count(glob($directory . '/*')) < 12, 'Estado efímero sin acotar.');
} finally {
    foreach (glob($directory . '/*') as $file) unlink($file);
    rmdir($directory);
}

// Repositorio completamente aislado: nunca usa getWebDatabaseConnection().
if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE android_service_state(id INTEGER PRIMARY KEY,config_revision INTEGER NOT NULL DEFAULT 0,notices_revision INTEGER NOT NULL DEFAULT 0);
        INSERT INTO android_service_state(id) VALUES(1);
        CREATE TABLE android_config_revisions(revision INTEGER PRIMARY KEY,issued_at_utc TEXT,settings_json TEXT,restored_from INTEGER);
        CREATE TABLE android_notices(id TEXT PRIMARY KEY,notice_json TEXT)');
    $repository = new AndroidRepository($db);
    androidReject(fn() => $repository->config(), 503);
    androidCheck($repository->publishConfig($settings, 0) === 1, 'No publica revisión inicial.');
    $direct = array_replace($settings, ['weather' => ['mode' => 'direct', 'automatic_proxy_fallback' => true]]);
    $repository->publishConfig($direct, 1);
    $repository->publishConfig($direct, 2, 1);
    androidCheck($repository->config()['revision'] === 3 && $repository->config()['weather']['mode'] === 'proxy', 'La reversión no crea revisión nueva.');
    androidReject(fn() => $repository->publishConfig($direct, 1));
    androidCheck(count($repository->history()) === 3, 'Edición obsoleta alteró historial.');
    $id = $repository->saveNotice(null, $notice, 0);
    androidCheck($repository->publicNotices('all', $now)['notices'] === [], 'Se publicó un aviso Debug.');
    $repository->saveNotice($id, array_replace($notice, ['audience' => 'all']), 1);
    androidCheck(count($repository->publicNotices('all', $now)['notices']) === 1, 'No publica aviso.');
    androidReject(fn() => $repository->saveNotice($id, $notice, 1));
    $repository->saveNotice($id, array_replace($notice, ['active' => false]), 2);
    androidCheck($repository->publicNotices('debug', $now)['notices'] === [], 'No desactiva aviso.');
    $repository->deleteNotice($id, 3);
    androidCheck($repository->publicNotices('debug', $now) === ['schema_version' => 1, 'revision' => 4, 'notices' => []], 'No retira aviso con revisión nueva.');
    androidCheck($repository->state()['config_revision'] === 3, 'Avisos alteran revisión de configuración.');
    echo "Repositorio SQLite aislado: OK\n";
} else echo "Repositorio: omitido (PDO SQLite no disponible en este modo)\n";
echo "android-services: $checks comprobaciones OK\n";
