<?php

declare(strict_types=1);

require_once __DIR__ . '/api-client.php';
require_once __DIR__ . '/location-context.php';
require_once __DIR__ . '/current-datetime.php';
require_once __DIR__ . '/moon-three-render.php';
require_once __DIR__ . '/interactive-moon.php';

use AstronomyEngine\Facade\AstronomyObserver;
use AstronomyEngine\MeeusLunarCalculator;
use AstronomyEngine\LunarEclipse;
use AstronomyEngine\LunarEclipseCalculator;
use AstronomyEngine\MoonDiskAppearanceCalculator;
use AstronomyEngine\PrincipalPhaseCalculator;

function lunarEmbedBoolean(mixed $value, bool $default): bool
{
    if ($value === null) return $default;
    return in_array((string) $value, ['1', 'true', 'on'], true);
}

function lunarEmbedFloat(mixed $value, float $default, float $minimum, float $maximum): float
{
    if (!is_numeric($value)) return $default;
    return max($minimum, min($maximum, (float) $value));
}

function lunarEmbedColor(mixed $value, string $default): string
{
    return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : $default;
}

/** @return array<string,mixed> */
function lunarLibrationCustomProfileDefaults(): array
{
    return [
        'base' => 'nasa',
        'sun_intensity' => 2.6,
        'sun_color' => '#fffaf2',
        'ambient_intensity' => 0.125,
        'ambient_color' => '#9098a6',
        'exposure' => 1.2,
        'texture_brightness' => 1.29,
        'texture_contrast' => 1.09,
        'texture_gamma' => 0.93,
        'texture_saturation' => 0.73,
        'normal_scale' => 1.0,
        'roughness' => 1.0,
        'metalness' => 0.11,
        'glow_scale' => 0.0,
        'glow_mode' => 'sky_diffusion',
        'glow_color' => '#dbe5ff',
        'glow_radius' => 1.65,
        'glow_softness' => 0.75,
        'background_brightness' => 0.0,
        'background_gradient' => 0.0,
        'topography' => false,
        'displacement_scale' => 0.9,
        'shadows' => true,
    ];
}

/** @return array<string,mixed> */
function lunarLibrationEmbedOptions(array $query): array
{
    $profile = is_string($query['profile'] ?? null) ? $query['profile'] : '';
    $options = [
        'view' => ($query['view'] ?? '') === 'geocentric' ? 'geocentric' : 'topocentric',
        'orientation' => in_array(($query['orientation'] ?? ''), ['north', 'south'], true) ? (string) $query['orientation'] : 'auto',
        'profile' => in_array($profile, ['nasa', 'nasa_topography', 'telescope', 'custom'], true) ? $profile : 'enhanced',
        'angular_size' => lunarEmbedBoolean($query['angular_size'] ?? null, true),
        'period_view' => ($query['period'] ?? '') === 'night' ? 'night' : 'month',
        'progress' => lunarEmbedFloat($query['progress'] ?? null, 0.0, 0.0, 1.0),
        'illumination' => ($query['mode'] ?? '') === 'full' ? 'full' : 'realistic',
        'autoplay' => lunarEmbedBoolean($query['autoplay'] ?? null, true),
        'speed' => lunarEmbedFloat($query['speed'] ?? null, 1.0, 0.25, 8.0),
        'zoom' => lunarEmbedFloat($query['zoom'] ?? null, 1.0, 0.65, 1.35),
        'watermark' => lunarEmbedBoolean($query['watermark'] ?? null, true),
        'controls' => lunarEmbedBoolean($query['controls'] ?? null, true),
    ];
    if ($options['profile'] === 'custom') {
        $defaults = lunarLibrationCustomProfileDefaults();
        $base = is_string($query['custom_base'] ?? null) ? $query['custom_base'] : '';
        $options['custom'] = [
            'base' => in_array($base, ['enhanced', 'nasa', 'nasa_topography', 'telescope'], true) ? $base : $defaults['base'],
            'sun_intensity' => lunarEmbedFloat($query['custom_sun'] ?? null, $defaults['sun_intensity'], 0.0, 8.0),
            'sun_color' => lunarEmbedColor($query['custom_sun_color'] ?? null, $defaults['sun_color']),
            'ambient_intensity' => lunarEmbedFloat($query['custom_ambient'] ?? null, $defaults['ambient_intensity'], 0.0, 1.0),
            'ambient_color' => lunarEmbedColor($query['custom_ambient_color'] ?? null, $defaults['ambient_color']),
            'exposure' => lunarEmbedFloat($query['custom_exposure'] ?? null, $defaults['exposure'], 0.5, 2.0),
            'texture_brightness' => lunarEmbedFloat($query['custom_brightness'] ?? null, $defaults['texture_brightness'], 0.5, 1.5),
            'texture_contrast' => lunarEmbedFloat($query['custom_contrast'] ?? null, $defaults['texture_contrast'], 0.5, 2.0),
            'texture_gamma' => lunarEmbedFloat($query['custom_gamma'] ?? null, $defaults['texture_gamma'], 0.5, 2.0),
            'texture_saturation' => lunarEmbedFloat($query['custom_saturation'] ?? null, $defaults['texture_saturation'], 0.0, 2.0),
            'normal_scale' => lunarEmbedFloat($query['custom_normal'] ?? null, $defaults['normal_scale'], 0.0, 4.0),
            'roughness' => lunarEmbedFloat($query['custom_roughness'] ?? null, $defaults['roughness'], 0.0, 1.0),
            'metalness' => lunarEmbedFloat($query['custom_metalness'] ?? null, $defaults['metalness'], 0.0, 1.0),
            'glow_scale' => lunarEmbedFloat($query['custom_glow'] ?? null, $defaults['glow_scale'], 0.0, 2.0),
            'glow_mode' => in_array(($query['custom_glow_mode'] ?? ''), ['off', 'halo', 'sky_diffusion'], true) ? (string) $query['custom_glow_mode'] : $defaults['glow_mode'],
            'glow_color' => lunarEmbedColor($query['custom_glow_color'] ?? null, $defaults['glow_color']),
            'glow_radius' => lunarEmbedFloat($query['custom_glow_radius'] ?? null, $defaults['glow_radius'], 1.05, 3.0),
            'glow_softness' => lunarEmbedFloat($query['custom_glow_softness'] ?? null, $defaults['glow_softness'], 0.1, 1.0),
            'background_brightness' => lunarEmbedFloat($query['custom_background_brightness'] ?? null, $defaults['background_brightness'], 0.0, 0.3),
            'background_gradient' => lunarEmbedFloat($query['custom_background_gradient'] ?? null, $defaults['background_gradient'], 0.0, 0.3),
            'topography' => lunarEmbedBoolean($query['custom_topography'] ?? null, $defaults['topography']),
            'displacement_scale' => lunarEmbedFloat($query['custom_displacement'] ?? null, $defaults['displacement_scale'], 0.5, 1.5),
            'shadows' => lunarEmbedBoolean($query['custom_shadows'] ?? null, $defaults['shadows']),
        ];
    }
    return $options;
}

/** @return array<string,mixed> */
function lunarInteractiveEmbedOptions(array $query): array
{
    $base = interactiveMoonOptions($query);
    return $base + [
        'rotation' => ($query['rotation'] ?? '') === 'locked' ? 'locked' : 'free',
        'controls' => lunarEmbedBoolean($query['controls'] ?? null, true),
        'yaw' => lunarEmbedFloat($query['yaw'] ?? null, 0.0, -180.0, 180.0),
        'pitch' => lunarEmbedFloat($query['pitch'] ?? null, 0.0, -75.0, 75.0),
        'zoom' => lunarEmbedFloat($query['zoom'] ?? null, 1.0, 0.8, 1.7),
    ];
}

/** @return array<string,float|bool> */
function earthMoonEmbedOptions(array $query): array
{
    return [
        'autoplay' => lunarEmbedBoolean($query['autoplay'] ?? null, false),
        'speed' => lunarEmbedFloat($query['speed'] ?? null, 1.0, 0.25, 8.0),
        'controls' => lunarEmbedBoolean($query['controls'] ?? null, true),
        'moon_sun' => lunarEmbedFloat($query['moon_sun'] ?? null, 3.2, 0.0, 8.0),
        'moon_ambient' => lunarEmbedFloat($query['moon_ambient'] ?? null, 0.01, 0.0, 1.0),
        'moon_exposure' => lunarEmbedFloat($query['moon_exposure'] ?? null, 1.15, 0.5, 2.0),
        'moon_roughness' => lunarEmbedFloat($query['moon_roughness'] ?? null, 1.0, 0.0, 1.0),
        'moon_normal_x' => lunarEmbedFloat($query['moon_normal_x'] ?? null, 1.0, -4.0, 4.0),
        'moon_normal_y' => lunarEmbedFloat($query['moon_normal_y'] ?? null, 1.0, -4.0, 4.0),
        'earth_sun' => lunarEmbedFloat($query['earth_sun'] ?? null, 2.7, 0.0, 8.0),
        'earth_ambient' => lunarEmbedFloat($query['earth_ambient'] ?? null, 0.035, 0.0, 1.0),
        'earth_exposure' => lunarEmbedFloat($query['earth_exposure'] ?? null, 1.05, 0.5, 2.0),
        'earth_roughness' => lunarEmbedFloat($query['earth_roughness'] ?? null, 1.0, 0.0, 1.0),
    ];
}

/** @return array<string,float|bool|string> */
function lunarEclipseEmbedOptions(array $query): array
{
    return [
        'autoplay' => lunarEmbedBoolean($query['autoplay'] ?? null, false),
        'speed' => lunarEmbedFloat($query['speed'] ?? null, 1.0, 0.25, 8.0),
        'controls' => lunarEmbedBoolean($query['controls'] ?? null, true),
        'geometry' => lunarEmbedBoolean($query['geometry'] ?? null, true),
        'sun_intensity' => lunarEmbedFloat($query['sun_intensity'] ?? null, 3.2, 0.0, 8.0),
        'ambient_intensity' => lunarEmbedFloat($query['ambient_intensity'] ?? null, 0.01, 0.0, 1.0),
        'exposure' => lunarEmbedFloat($query['exposure'] ?? null, 1.15, 0.5, 2.0),
        'penumbra_darkness' => lunarEmbedFloat($query['penumbra_darkness'] ?? null, 0.18, 0.0, 1.0),
        'umbra_darkness' => lunarEmbedFloat($query['umbra_darkness'] ?? null, 0.955, 0.0, 1.0),
        'copper_intensity' => lunarEmbedFloat($query['copper_intensity'] ?? null, 0.26, 0.0, 1.0),
        'copper_color' => lunarEmbedColor($query['copper_color'] ?? null, '#c95f32'),
    ];
}

/** @return array<string,mixed> */
function lunarEclipseEmbedPayload(AstronomyObserver $observer, array $options): array
{
    $rangeStart = new DateTimeImmutable('2026-03-01 00:00:00', new DateTimeZone('UTC'));
    $rangeEnd = new DateTimeImmutable('2026-03-06 00:00:00', new DateTimeZone('UTC'));
    $events = (new LunarEclipseCalculator())->events($rangeStart, $rangeEnd);
    $eclipse = $events[0] ?? null;
    if (!$eclipse instanceof LunarEclipse || $eclipse->classification !== 'total') {
        throw new RuntimeException('No se pudo calcular el eclipse lunar total de referencia.');
    }

    $configuration = moonThreeRenderConfigurationLoad();
    $payload = moonThreeRenderPayload($eclipse->maximum, $observer, $configuration);
    unset($payload['wallpaper']);

    $moonRadius = (float) $eclipse->maximumGeometry['moon_radius_radians'];
    $contacts = [];
    foreach ($eclipse->contacts->all() as $code => $instant) {
        $contacts[$code] = $instant?->format(DateTimeInterface::ATOM);
    }
    $timelineStart = $eclipse->contacts->P1->modify('-30 minutes');
    $timelineEnd = $eclipse->contacts->P4->modify('+30 minutes');
    $payload['eclipse'] = [
        'title' => 'Eclipse lunar total del 3 de marzo de 2026',
        'classification' => $eclipse->classification,
        'calculation_model' => $eclipse->calculationModel,
        'maximum' => $eclipse->maximum->format(DateTimeInterface::ATOM),
        'timeline_start' => $timelineStart->format(DateTimeInterface::ATOM),
        'timeline_end' => $timelineEnd->format(DateTimeInterface::ATOM),
        'contacts' => $contacts,
        'magnitudes' => $eclipse->magnitudes,
        'shadow' => [
            'closest_approach_moon_radii' => (float) $eclipse->maximumGeometry['closest_approach_radians'] / $moonRadius,
            'umbra_radius_moon_radii' => (float) $eclipse->maximumGeometry['umbra_radius_radians'] / $moonRadius,
            'penumbra_radius_moon_radii' => (float) $eclipse->maximumGeometry['penumbra_radius_radians'] / $moonRadius,
        ],
        'animation' => $options + ['duration_seconds' => 32.0],
    ];
    return $payload;
}

function lunarEmbedObserver(array $location): AstronomyObserver
{
    return new AstronomyObserver(
        (float) $location['latitude'],
        (float) $location['longitude'],
        (string) $location['timezone'],
        (float) ($location['elevation_meters'] ?? 0.0),
    );
}

/** @return array{start:DateTimeImmutable,end:DateTimeImmutable} */
function lunarLibrationCycleBounds(DateTimeImmutable $instant): array
{
    $calculator = new PrincipalPhaseCalculator();
    $events = $calculator->between($instant->modify('-45 days'), $instant->modify('+45 days'));
    $previous = null;
    $next = null;
    foreach ($events as $event) {
        if (($event['type'] ?? null) !== 'new_moon' || !$event['dateTime'] instanceof DateTimeImmutable) continue;
        if ($event['dateTime'] <= $instant) $previous = $event['dateTime'];
        if ($event['dateTime'] > $instant && $next === null) $next = $event['dateTime'];
    }
    if (!$previous instanceof DateTimeImmutable || !$next instanceof DateTimeImmutable) {
        throw new RuntimeException('No se pudieron resolver las lunas nuevas que delimitan la animación.');
    }
    return ['start' => $previous, 'end' => $next];
}

/** @return array<string,mixed> */
function lunarLibrationEmbedPayload(DateTimeImmutable $instant, AstronomyObserver $observer, array $options, ?array $configuration = null): array
{
    $configuration ??= favoriteMoonThreeRenderConfigurationLoad();
    $payload = moonThreeRenderPayload($instant, $observer, $configuration, 'favorite.moon_three.');
    if (($payload['appearance']['relief_mode'] ?? '') === 'normal') {
        $payload['textures']['relief'] = versionedAssetUrl('assets/images/moon-three/lola_16ppd_physical_normal_4k.png');
        $payload['appearance']['normal_map_variant'] = 'physical_slope';
    }
    $cycle = lunarLibrationCycleBounds($instant);
    $cycleStart = $cycle['start'];
    $cycleEnd = $cycle['end'];
    if (($options['period_view'] ?? 'month') === 'night') {
        $cycleStart = $instant;
        $cycleEnd = $instant->modify('+12 hours');
    }
    $samples = lunarLibrationSamples($cycleStart, $cycleEnd, $observer, ($options['view'] ?? '') === 'geocentric');
    unset($payload['geometry']);
    $payload['textures']['topography_height'] = versionedAssetUrl('assets/images/moon-three/lola_16ppd_height_4k.png');
    $payload['topography'] = [
        'segments_width' => 512,
        'segments_height' => 256,
        'datum_radius_meters' => 1727400.0,
        'reference_radius_meters' => 1737400.0,
        'meters_per_encoded_unit' => 0.5,
        'encoded_maximum' => 65535,
        'texture_width' => 4096,
        'texture_height' => 2048,
        'shadow_map_size' => 2048,
    ];
    $payload['samples'] = $samples;
    $presentationOrientation = (string) ($options['orientation'] ?? 'auto');
    $presentationRotation = $presentationOrientation === 'south'
        || ($presentationOrientation === 'auto' && $observer->latitudeDegrees < 0.0)
        ? 180.0
        : 0.0;
    $payload['animation'] = $options + [
        'custom_defaults' => lunarLibrationCustomProfileDefaults(),
        'cycle_seconds' => 30.0,
        'loop_blend_fraction' => 0.02,
        'timezone' => $observer->timezone->getName(),
        'reference_date' => $instant->setTimezone($observer->timezone)->format('Y-m-d'),
        'reference_time' => $instant->setTimezone($observer->timezone)->format('H:i'),
        'reference_diameter' => rad2deg(2.0 * atan(1737.4 / 384400.0)) * 60.0,
        'period' => 'luna nueva a luna nueva',
        'cycle_start' => $cycleStart->format(DateTimeInterface::ATOM),
        'cycle_end' => $cycleEnd->format(DateTimeInterface::ATOM),
        'sampling' => 'Muestras cada cinco minutos; norte celeste fijo, libración y distancia según perspectiva',
        'observer_latitude' => $observer->latitudeDegrees,
        'presentation_rotation_degrees' => $presentationRotation,
    ];
    return $payload;
}

/** Compact server-calculated geometry shared by interactive continuation and video. */
function lunarLibrationSamples(DateTimeImmutable $start, DateTimeImmutable $end, AstronomyObserver $observer, bool $geocentric): array
{
    if(function_exists('aquellosCielosOwnerOperation')){$remote=aquellosCielosOwnerOperation('appearance-series',['start'=>$start->format(DATE_ATOM),'end'=>$end->format(DATE_ATOM),'observer'=>aquellosCielosObserverPayload($observer),'geocentric'=>$geocentric],180);if($remote!==null)return$remote;}

    $calculator = new MoonDiskAppearanceCalculator();
    $durationSeconds = $end->getTimestamp() - $start->getTimestamp();
    if ($durationSeconds <= 0 || $durationSeconds > 32 * 86400) throw new InvalidArgumentException('Intervalo de apariencia lunar inválido.');
    $samples = [];
    // Five-minute sampling resolves diurnal libration. Celestial north stays fixed.
    $sampleCount = (int) ceil($durationSeconds / 300) + 1;
    for ($index = 0; $index < $sampleCount; $index++) {
        $sampleInstant = $start->modify('+' . (string) (int) round($durationSeconds * $index / ($sampleCount - 1)) . ' seconds');
        $geometry = $calculator->calculate($sampleInstant, $observer, $geocentric);
        $samples[] = [
            'progress' => $index / ($sampleCount - 1),
            'datetime' => $sampleInstant->format(DateTimeInterface::ATOM),
            'longitude' => (float) $geometry['surface_geometry']['subobserver']['longitude_degrees'],
            'latitude' => (float) $geometry['surface_geometry']['subobserver']['latitude_degrees'],
            // The pole position angle is celestial: exclude the observer horizon rotation.
            'disk_angle' => -(float) $geometry['orientation']['axis_position_angle_degrees'],
            'sun' => $geometry['surface_geometry']['subsolar']['body_fixed_unit_vector'],
            'illumination' => (float) $geometry['phase']['illumination_fraction'],
            'distance' => $geometry['distance_km'],
            'diameter' => $geometry['diameter_arcminutes'],
            'phase' => (string) $geometry['phase']['name'],
        ];
    }
    return $samples;
}

/** @return array<string,mixed> */
function earthMoonEmbedPayload(DateTimeImmutable $instant, AstronomyObserver $observer, array $options): array
{
    $configuration = moonThreeRenderConfigurationLoad();
    $payload = moonThreeRenderPayload($instant, $observer, $configuration);
    $appearanceCalculator = new MoonDiskAppearanceCalculator();
    $lunarCalculator = new MeeusLunarCalculator();
    $cycle = lunarLibrationCycleBounds($instant);
    $durationSeconds = $cycle['end']->getTimestamp() - $cycle['start']->getTimestamp();
    $initialProgress = ($instant->getTimestamp() - $cycle['start']->getTimestamp()) / $durationSeconds;
    $samples = [];
    $sampleCount = 121;
    if(function_exists('aquellosCielosScientificPrefetch')){$tasks=[];for($i=0;$i<$sampleCount;$i++){$at=$cycle['start']->modify('+'.(string)(int)round($durationSeconds*$i/($sampleCount-1)).' seconds');$tasks[]=['class'=>'MoonDiskAppearanceCalculator','method'=>'calculate','arguments'=>[$at,$observer]];$tasks[]=['class'=>'MeeusLunarCalculator','method'=>'calculate','arguments'=>[$at->setTimezone(new DateTimeZone('UTC')),0.0,0.0,0.0]];}aquellosCielosScientificPrefetch($tasks);}
    $selectedGeometry = $appearanceCalculator->calculate($instant, $observer);
    $fixedCelestialNorthScreenAngle = (float) $selectedGeometry['orientation']['celestial_north_screen_angle_degrees'];
    $signedAngle = static function (float $angle): float {
        $normalized = fmod($angle + 180.0, 360.0);
        if ($normalized < 0.0) $normalized += 360.0;
        return $normalized - 180.0;
    };
    for ($index = 0; $index < $sampleCount; $index++) {
        $sampleInstant = $cycle['start']->modify('+' . (string) (int) round($durationSeconds * $index / ($sampleCount - 1)) . ' seconds');
        $geometry = $appearanceCalculator->calculate($sampleInstant, $observer);
        $moonPosition = $lunarCalculator->calculate($sampleInstant->setTimezone(new DateTimeZone('UTC')), 0.0, 0.0, 0.0);
        $julianDay = 2440587.5 + (float) $sampleInstant->format('U.u') / 86400.0;
        $centuries = ($julianDay - 2451545.0) / 36525.0;
        $greenwichSidereal = 280.46061837 + 360.98564736629 * ($julianDay - 2451545.0)
            + 0.000387933 * $centuries * $centuries - $centuries ** 3 / 38710000.0;
        $moonIllumination = max(0.0, min(1.0, (float) $geometry['phase']['illumination_fraction']));
        $moonCycleAngle = (float) $geometry['phase']['cycle_angle_degrees'];
        $samples[] = [
            'progress' => $index / ($sampleCount - 1),
            'datetime' => $sampleInstant->format(DateTimeInterface::ATOM),
            'moon' => [
                'longitude' => (float) $geometry['surface_geometry']['subobserver']['longitude_degrees'],
                'latitude' => (float) $geometry['surface_geometry']['subobserver']['latitude_degrees'],
                // La referencia de pantalla corresponde al observador en el
                // instante elegido. No comprimimos la rotación diaria del campo
                // dentro de la animación; sólo cambia el eje lunar por libración.
                'disk_angle' => $signedAngle(
                    $fixedCelestialNorthScreenAngle - (float) $geometry['orientation']['axis_position_angle_degrees'],
                ),
                'sun' => $geometry['surface_geometry']['subsolar']['body_fixed_unit_vector'],
                'illumination' => $moonIllumination,
                'cycle_angle' => $moonCycleAngle,
                'phase' => (string) $geometry['phase']['name'],
            ],
            'earth' => [
                // Punto terrestre situado bajo la Luna: longitud este = AR lunar - GST.
                'longitude' => $signedAngle((float) $moonPosition->rightAscensionDegrees - $greenwichSidereal),
                'latitude' => (float) $moonPosition->declinationDegrees,
                // El eje terrestre conserva una inclinación fija en pantalla.
                'disk_angle' => $fixedCelestialNorthScreenAngle,
                'illumination' => 1.0 - $moonIllumination,
                'cycle_angle' => fmod($moonCycleAngle + 180.0, 360.0),
            ],
        ];
    }
    unset($payload['geometry'], $payload['wallpaper']);
    $payload['textures']['earth_albedo'] = versionedAssetUrl('assets/images/moon-three/nasa-blue-marble-2048.png');
    $payload['samples'] = $samples;
    $payload['comparison'] = $options + [
        'initial_progress' => max(0.0, min(1.0, $initialProgress)),
        'cycle_seconds' => 30.0,
        'cycle_start' => $cycle['start']->format(DateTimeInterface::ATOM),
        'cycle_end' => $cycle['end']->format(DateTimeInterface::ATOM),
        'earth_moon_apparent_diameter_ratio' => 3.67,
        'observer' => [
            'latitude' => $observer->latitudeDegrees,
            'longitude' => $observer->longitudeDegrees,
            'timezone' => $observer->timezone->getName(),
        ],
        'selected_datetime' => $instant->format(DateTimeInterface::ATOM),
        'fixed_celestial_north_screen_angle_degrees' => $fixedCelestialNorthScreenAngle,
    ];
    return $payload;
}
