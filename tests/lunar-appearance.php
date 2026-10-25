<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/lunar-embeds.php';
function appearanceAssert(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
$calculator = new AstronomyEngine\MoonDiskAppearanceCalculator();
$a = new AstronomyEngine\Facade\AstronomyObserver(-34.6, -58.4, 'America/Argentina/Buenos_Aires');
$b = new AstronomyEngine\Facade\AstronomyObserver(48.9, 2.3, 'Europe/Paris');
$diameters = [];
$diurnal = 0.0;
for ($hour = 0; $hour <= 720; $hour += 6) {
    $instant = (new DateTimeImmutable('2026-10-01T00:00:00Z'))->modify("+$hour hours");
    $geo = $calculator->calculate($instant, $a, true);
    $other = $calculator->calculate($instant, $b, true);
    $topo = $calculator->calculate($instant, $a);
    appearanceAssert($geo['surface_geometry'] === $other['surface_geometry'] && $geo['orientation'] === $other['orientation'], 'La perspectiva geocéntrica depende del observador.');
    appearanceAssert(abs($geo['libration']['longitude_degrees'] - $geo['libration']['geocentric_longitude_degrees']) < 1e-10, 'Se aplicó paralaje en vista geocéntrica.');
    appearanceAssert(abs($geo['orientation']['lunar_north_screen_angle_degrees'] + $geo['orientation']['axis_position_angle_degrees']) < 1e-10, 'La vista geocéntrica no conserva norte celeste.');
    $position = (new AstronomyEngine\MeeusLunarCalculator())->calculate($instant, -34.6, -58.4, 0);
    appearanceAssert(abs($topo['distance_km'] - $position->topocentricDistanceKilometers) < 1e-8, 'Distancia topocéntrica incorrecta.');
    appearanceAssert(abs($geo['diameter_arcminutes'] - $position->geocentricApparentDiameterArcminutes()) < 1e-10, 'Diámetro geocéntrico incorrecto.');
    $diameters[] = $geo['diameter_arcminutes'];
    $diurnal = max($diurnal, abs($topo['libration']['longitude_degrees'] - $geo['libration']['longitude_degrees']));
}
appearanceAssert(max($diameters) / min($diameters) > 1.1, 'No se detecta variación real de tamaño durante el mes.');
appearanceAssert($diurnal > 0.3 && $diurnal < 1.5, 'La libración diurna no tiene la magnitud esperada.');
$options = lunarLibrationEmbedOptions(['period' => 'night', 'view' => 'geocentric', 'angular_size' => '0']);
$config = moonThreeRenderCatalogDefaults(favoriteMoonThreeRenderConfigurationCatalog());
$config['favorite.moon_three.size_percent'] = 110.0;
$payload = lunarLibrationEmbedPayload(new DateTimeImmutable('2026-10-17T21:00:00Z'), $a, $options, $config);
appearanceAssert(count($payload['samples']) === 145 && !$payload['animation']['angular_size'], 'Recorrido nocturno o tamaño fijo incorrectos.');
echo "lunar-appearance: OK (perspectivas, paralaje, distancias, diámetros, intervalo)\n";

// Compare both perspectives over complete night/month payloads, including a zenith passage.
$angleDifference = static fn(float $a, float $b): float => abs(fmod($a - $b + 540.0, 360.0) - 180.0);
$zenithInstant = new DateTimeImmutable('2026-10-18T03:00:00Z');
$zenithMoon = (new AstronomyEngine\MeeusLunarCalculator())->calculate($zenithInstant, 0.0, 0.0, 0.0);
$jd = 2440587.5 + (float) $zenithInstant->format('U.u') / 86400.0;
$t = ($jd - 2451545.0) / 36525.0;
$sidereal = 280.46061837 + 360.98564736629 * ($jd - 2451545.0) + 0.000387933 * $t * $t - $t * $t * $t / 38710000.0;
$zenithLongitude = fmod(fmod($zenithMoon->rightAscensionDegrees - $sidereal, 360.0) + 540.0, 360.0) - 180.0;
$zenithObserver = new AstronomyEngine\Facade\AstronomyObserver($zenithMoon->declinationDegrees, $zenithLongitude, 'UTC');
foreach (['night', 'month'] as $period) {
    $reference = new DateTimeImmutable('2026-10-17T21:00:00Z');
    $topoPayload = lunarLibrationEmbedPayload($reference, $zenithObserver, lunarLibrationEmbedOptions(['period' => $period]), $config);
    $geoPayload = lunarLibrationEmbedPayload($reference, $zenithObserver, lunarLibrationEmbedOptions(['period' => $period, 'view' => 'geocentric']), $config);
    appearanceAssert(count($topoPayload['samples']) === count($geoPayload['samples']), 'Las perspectivas no comparten muestreo.');
    $maxDiurnal = 0.0;
    $maxStep = 0.0;
    foreach ($topoPayload['samples'] as $i => $sample) {
        $geoSample = $geoPayload['samples'][$i];
        $maxDiurnal = max($maxDiurnal, $angleDifference($sample['longitude'], $geoSample['longitude']));
        appearanceAssert($angleDifference($sample['longitude'], $geoSample['longitude']) < 1.2 && abs($sample['latitude'] - $geoSample['latitude']) < 1.2, 'Paralaje de libración excesivo.');
        appearanceAssert($angleDifference($sample['disk_angle'], $geoSample['disk_angle']) < 1.2, 'Giro topocéntrico excesivo respecto del marco celeste.');
        foreach ([$topoPayload['samples'], $geoPayload['samples']] as $samples) {
            if ($i > 0) {
                foreach (['longitude', 'latitude', 'disk_angle'] as $key) {
                    $maxStep = max($maxStep, $angleDifference($samples[$i][$key], $samples[$i - 1][$key]));
                }
            }
        }
        if ($i % 97 === 0) {
            // ATOM serializes whole seconds; retain the phase boundary's microseconds.
            $microseconds = $period === 'month' ? lunarLibrationCycleBounds($reference)['start']->format('u') : '0';
            $sampleInstant = (new DateTimeImmutable($sample['datetime']))->modify('+' . $microseconds . ' microseconds');
            $expected = $calculator->calculate($sampleInstant, $zenithObserver);
            appearanceAssert(abs($sample['disk_angle'] + $expected['orientation']['axis_position_angle_degrees']) < 1e-5, 'Se reintrodujo la orientación del horizonte.');
            appearanceAssert(abs($sample['longitude'] - $expected['libration']['longitude_degrees']) < 1e-5 && abs($sample['latitude'] - $expected['libration']['latitude_degrees']) < 1e-5, 'Se perdió la libración topocéntrica real.');
            appearanceAssert(abs($sample['diameter'] - $expected['diameter_arcminutes']) < 1e-5 && abs($sample['illumination'] - $expected['phase']['illumination_fraction']) < 1e-7, 'Se alteró tamaño o iluminación.');
        }
    }
    appearanceAssert($maxDiurnal > 0.1, 'Se eliminó la libración diurna.');
    appearanceAssert($maxStep < 0.1, 'Hay saltos entre muestras de cinco minutos.');
    printf("%s: max diurnal %.4f°, max step %.4f°\n", $period, $maxDiurnal, $maxStep);
}

$framingPayload = lunarLibrationEmbedPayload(
    new DateTimeImmutable('2026-10-17T21:00:00Z'),
    $a,
    lunarLibrationEmbedOptions([]),
    $config,
);
$maximumDiameter = max(array_column($framingPayload['samples'], 'diameter'));
$maximumFrameFraction = ((float) $framingPayload['appearance']['size_percent'] / 100.0)
    / 1.3 * $maximumDiameter / $framingPayload['animation']['reference_diameter'];
appearanceAssert($maximumFrameFraction >= 0.88 && $maximumFrameFraction <= 0.92, 'El máximo diámetro no ocupa aproximadamente el 90 % con zoom al 100 %.');

// Adjacent web intervals meet at the same physical instant, without a cycle blend.
$boundary = new DateTimeImmutable('2026-11-01T00:00:00Z');
$before = lunarLibrationSamples($boundary->modify('-12 hours'), $boundary, $a, false);
$after = lunarLibrationSamples($boundary, $boundary->modify('+12 hours'), $a, false);
$last = $before[array_key_last($before)];
$first = $after[0];
unset($last['progress'], $first['progress']);
appearanceAssert($last === $first, 'El cambio de tramo web introduce un salto geométrico.');
appearanceAssert($after[array_key_last($after)]['datetime'] > $before[array_key_last($before)]['datetime'], 'La continuación retrocede en el tiempo.');
echo "continuous windows: OK\n";
