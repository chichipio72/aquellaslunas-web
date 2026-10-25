<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/moon-daily-motion.php';

use AstronomyEngine\Facade\AstronomyObserver;
use AstronomyEngine\MoonBrightLimbCalculator;
use AstronomyEngine\MeeusSolarPositionCalculator;

function orientationAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function orientationVector(float $altitude, float $azimuth): array
{
    $a = deg2rad($altitude); $z = deg2rad($azimuth);
    return [cos($a) * sin($z), sin($a), -cos($a) * cos($z)];
}
function orientationDot(array $a, array $b): float
{
    return $a[0]*$b[0]+$a[1]*$b[1]+$a[2]*$b[2];
}
function orientationDistance(float $a, float $b): float
{
    return abs(rad2deg(atan2(sin(deg2rad($a-$b)), cos(deg2rad($a-$b)))));
}
$locations = [
    ['latitude'=>-34.6037,'longitude'=>-58.3816,'timezone'=>'America/Argentina/Buenos_Aires'],
    ['latitude'=>51.5074,'longitude'=>-.1278,'timezone'=>'Europe/London'],
    ['latitude'=>-33.8688,'longitude'=>151.2093,'timezone'=>'Australia/Sydney'],
    ['latitude'=>40.7128,'longitude'=>-74.006,'timezone'=>'America/New_York'],
];
$calculator = new MoonBrightLimbCalculator();
$sun = new MeeusSolarPositionCalculator();
$count = 0;
foreach ($locations as $location) {
    $location['elevation_meters'] = 1700.0;
    $observer = new AstronomyObserver($location['latitude'], $location['longitude'], $location['timezone'], 1700);
    foreach (['21:00','03:00'] as $time) {
        $options = moonDailyMotionOptions(['date'=>'2026-10-17','time'=>$time], $location, new DateTimeImmutable('2026-10-17T12:00:00Z'));
        $payload = moonDailyMotionPayload($options, $location);
        $angles = [];
        foreach ($payload['rows'] as $row) {
            $instant = new DateTimeImmutable($row['datetime']);
            $geometry = $calculator->calculate($instant, $observer);
            orientationAssert(orientationDistance($row['bright_limb_angle_degrees'], $geometry['bright_limb_angle_degrees']) < 1e-9, 'Each disk must use its own engine bright-limb angle and elevation.');
            $solar = $sun->calculate($instant, $location['latitude'], $location['longitude'], 1700);
            orientationAssert(abs($row['sun_altitude']-$solar->altitudeDegrees)<1e-9 && orientationDistance($row['sun_azimuth'],$solar->azimuthDegrees)<1e-9, 'A reference-night Sun must never replace the sample Sun.');
            // Independent ray projection on the local tangent basis at this Moon.
            $m = orientationVector($row['altitude'], $row['azimuth']);
            $s = orientationVector($row['sun_altitude'], $row['sun_azimuth']);
            $dot = orientationDot($m,$s);
            $t = [$s[0]-$dot*$m[0], $s[1]-$dot*$m[1], $s[2]-$dot*$m[2]];
            $a = deg2rad($row['altitude']); $z = deg2rad($row['azimuth']);
            $up = [-sin($a)*sin($z),cos($a),sin($a)*cos($z)];
            $right = [cos($z),0,sin($z)];
            $chi = rad2deg(atan2(orientationDot($t,$right),orientationDot($t,$up)));
            orientationAssert(orientationDistance($row['bright_limb_angle_degrees'],$chi)<1e-8, 'Bright limb must aim towards the apparent solar ray.');
            orientationAssert(str_contains($row['image'],'_north.png'), 'The texture reference frame must not change with the observer hemisphere.');
            $base = str_contains($row['image'],'_waxing_') ? 90.0 : 270.0;
            orientationAssert($row['texture_bright_limb_angle_degrees']===$base, 'Texture axis must identify the actual lit side of the existing thumbnail.');
            $angles[] = round($chi,3);
            $count++;
        }
        orientationAssert(count(array_unique($angles))>20, 'The daily cycle must not reuse one night’s orientation.');
    }
}
$instant = new DateTimeImmutable('2026-10-17T21:00:00-03:00');
$legacy = moonApparentRotation($instant,-34.6037,-58.3816,'America/Argentina/Buenos_Aires');
$geometry = $calculator->calculate($instant,new AstronomyObserver(-34.6037,-58.3816,'America/Argentina/Buenos_Aires'));
orientationAssert($legacy['renderer_degrees']===$geometry['rotation_degrees'] && $legacy['css_degrees']===-$geometry['rotation_degrees'], 'Existing four-argument consumers must retain their rotation contract.');
echo "moon daily motion orientation: OK ({$count} instants, both hemispheres, evening/morning, elevation and legacy helper)\n";
