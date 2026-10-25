<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/photography-initial-scene.php';

function initialPhotoAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function initialPhotoState(float $moonHeight, float $sunHeight = -12, array $objects = []): array
{
    return ['moon' => ['altitude_degrees' => $moonHeight, 'above_horizon' => $moonHeight >= 0, 'angular_diameter_degrees' => .55],
        'sun' => ['altitude_degrees' => $sunHeight], 'horizon' => ['relative_y_degrees' => $moonHeight + .5667], 'objects' => $objects];
}
$location = ['latitude' => -34.6, 'longitude' => -58.4, 'timezone' => 'America/Argentina/Buenos_Aires', 'elevation_meters' => 0];
$camera = ['sensor_width' => 36, 'sensor_height' => 24, 'preferred_orientation' => 'horizontal'];
$base = new DateTimeImmutable('2026-10-24T20:00:00-03:00');
$venus = ['id' => 'venus', 'kind' => 'planet', 'above_horizon' => true, 'relative_x_degrees' => 7.0,
    'relative_y_degrees' => 1.0, 'separation_from_moon_degrees' => 7.1, 'selected' => false];
$star = array_replace($venus, ['id' => 'spica', 'kind' => 'star', 'relative_x_degrees' => -3.0, 'separation_from_moon_degrees' => 3.1]);
$high = static fn() => initialPhotoState(35);
$alone = photographyResolveInitialScene($base, $location, [], $camera, $high);
initialPhotoAssert($alone['instant'] == $base && $alone['focal'] === 600.0 && $alone['aim'] === 'moon' && !$alone['horizon'], 'Menú: Luna sola a 600 mm.');
$low = static fn() => initialPhotoState(5);
$lowScene = photographyResolveInitialScene($base, $location, [], $camera, $low);
initialPhotoAssert($lowScene['horizon'] && $lowScene['aim'] === 'automatic' && $lowScene['orientation'] === 'vertical', 'Luna baja: horizonte y orientación por conjunto.');
$combinedProvider = static fn() => initialPhotoState(5, -12, [$venus, $star]);
$combined = photographyResolveInitialScene($base, $location, [], $camera, $combinedProvider);
initialPhotoAssert($combined['horizon'] && $combined['objects'] === ['venus', 'spica'], 'Reglas acumulativas: Luna + horizonte + planeta + estrella.');
$framing = photographyFraming($combined['state'], $combined['objects'], true, 36, 24, $combined['focal'], $combined['orientation']);
initialPhotoAssert(count(array_filter($framing['points'], static fn($point) => !$point['in_frame'])) === 0, 'El conjunto no entra en el encuadre.');
initialPhotoAssert($combined['focal'] <= $framing['maximum_focal_mm'] * .82, 'Se perdió el margen de composición existente.');
initialPhotoAssert($framing['center'] === $framing['automatic_center'] && $framing['center']['y_degrees'] > 0, 'El centro no incluye el horizonte.');
$darkHigh = static fn() => initialPhotoState(35, -12, [$venus]);
$two = photographyResolveInitialScene($base, $location, [], $camera, $darkHigh);
initialPhotoAssert(!$two['horizon'] && $two['objects'] === ['venus'] && $two['aim'] === 'automatic', 'Luna alta + planeta.');
$dayProvider = static fn() => initialPhotoState(5, 10, [$venus]);
$day = photographyResolveInitialScene($base, $location, [], $camera, $dayProvider);
initialPhotoAssert($day['objects'] === [] && $day['horizon'], 'Se añadió un planeta automáticamente en pleno día.');
$boundaryProvider = static fn() => initialPhotoState(10, -6, [array_replace($venus, ['separation_from_moon_degrees' => 10])]);
$boundary = photographyResolveInitialScene($base, $location, [], $camera, $boundaryProvider);
initialPhotoAssert(!$boundary['horizon'] && $boundary['objects'] === [], 'Límites estrictos de 10 grados.');
$rise = $base->modify('+1 day');
$clear = $rise->modify('+24 minutes');
$moonProvider = static fn(DateTimeImmutable $instant) => initialPhotoState($instant >= $clear ? 4.1 : -5);
$nextRise = static fn() => $rise;
$clearProvider = static fn() => ['moment' => $clear, 'reached' => true];
$next = photographyResolveInitialScene($base, $location, [], $camera, $moonProvider, $nextRise, $clearProvider);
initialPhotoAssert($next['base'] == $rise && $next['instant'] == $clear && $next['time_offset'] === 24 && $next['horizon'], 'Menú: próxima salida como base y 4° como offset.');
$incomingClear = $base->modify('-22 minutes');
$incomingProvider = static fn(DateTimeImmutable $instant) => initialPhotoState($instant == $incomingClear ? 4.1 : -2);
$incoming = photographyResolveInitialScene($base, $location, ['scene' => 'moon_with_horizon', 'event_type' => 'moonset'], $camera,
    $incomingProvider, null, static fn() => ['moment' => $incomingClear, 'reached' => true]);
initialPhotoAssert($incoming['base'] == $base && $incoming['instant'] == $incomingClear && $incoming['time_offset'] === -22, 'Puesta: referencia intacta y offset hacia atrás.');
$visible = photographyResolveInitialScene($base, $location, ['scene' => 'moon_alone'], $camera, static fn() => initialPhotoState(1));
initialPhotoAssert($visible['instant'] == $base && $visible['time_offset'] === 0, 'Se movió una Luna que ya estaba visible.');
$observable = $base->modify('-2 hours');
$twilightProvider = static fn(DateTimeImmutable $instant) => initialPhotoState(20, $instant == $observable ? -6 : 10, [$venus]);
$external = photographyResolveInitialScene($base, $location, ['scene' => 'moon_with_objects', 'object_ids' => ['venus']], $camera,
    $twilightProvider, null, null, static fn() => ['moment' => $observable]);
initialPhotoAssert($external['instant'] == $observable && $external['objects'] === ['venus'] && $external['time_offset'] === -120, 'Escena externa: oportunidad fotográfica y offset.');
$noOpportunity = photographyResolveInitialScene($base, $location, ['scene' => 'moon_with_objects', 'object_ids' => ['venus']], $camera,
    $twilightProvider, null, null, static fn() => null);
initialPhotoAssert($noOpportunity['objects'] === [] && $noOpportunity['warnings'] !== [], 'Se prometió un astro sin oportunidad observable.');
$eclipse = photographyResolveInitialScene($base, $location, ['scene' => 'eclipse', 'event_type' => 'eclipse'], $camera,
    static fn() => initialPhotoState(-2));
initialPhotoAssert($eclipse['instant'] == $base && $eclipse['warnings'] !== [], 'Se desplazó un eclipse fuera de su oportunidad local.');
$noRise = photographyResolveInitialScene($base, $location, [], $camera,
    static fn() => initialPhotoState(-30), static fn() => null, static fn() => null);
initialPhotoAssert($noRise['warnings'] !== [] && $noRise['instant'] == $base, 'Falta aviso cuando no existe salida utilizable.');
initialPhotoAssert(!photographyNeedsInitialScene(['initial_scene_resolved' => '1']), 'Se reinicializó una URL resuelta.');
initialPhotoAssert(!photographyNeedsInitialScene(['focal' => '200', 'orientation' => 'vertical']), 'Se pisó una URL manual anterior.');
initialPhotoAssert(photographyNeedsInitialScene(['scene' => 'moon_with_objects']), 'La escena externa no se inicializa.');
$explicit = photographyResolveInitialScene($base, $location, [], array_replace($camera, ['explicit_orientation' => 'horizontal']), $low);
initialPhotoAssert($explicit['orientation'] === 'horizontal', 'No se respetó orientación explícita.');

// Real engine check for the menu path, without APIs, DB or global location writes.
$real = photographyResolveInitialScene(new DateTimeImmutable('2026-08-28T12:00:00-03:00'), $location, [], $camera);
initialPhotoAssert($real['state']['moon']['altitude_degrees'] >= 4 && $real['time_offset'] > 0 && $real['horizon'], 'Motor real: próxima salida a 4°.');
echo "OK inicialización fotográfica: menú, escenas, acumulación, margen, tiempo y precedencia\n";
