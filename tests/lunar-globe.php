<?php

declare(strict_types=1);

// Exercise the actual embed with the site's location cookies and authorized debug clock.
putenv('APP_ENV=local');
putenv('LOCAL_TIME_SIMULATION_ENABLED=1');
$cases = [
    ['Buenos Aires', -34.6037, -58.3816, 'America/Argentina/Buenos_Aires'],
    ['Londres', 51.5074, -0.1278, 'Europe/London'],
];
$report = [];
foreach ($cases as [$name, $latitude, $longitude, $timezone]) {
    $_COOKIE = [
        'astro_latitude' => (string) $latitude,
        'astro_longitude' => (string) $longitude,
        'astro_elevation' => '25',
        'astro_timezone' => $timezone,
        'astro_location_mode' => 'manual',
        'astro_location_name' => $name,
        'astro_location_version' => '2',
    ];
    foreach (['2026-10-19T00:00:00Z', '2026-10-19T03:00:00Z', '2026-06-01T00:00:00Z'] as $datetime) {
        $_GET = ['debug_now' => $datetime];
        ob_start();
        require __DIR__ . '/../embeds/globo-lunar.php';
        $html = ob_get_clean();
        if (!preg_match('/<script type="application\/json" data-globe-geometry>(.*?)<\/script>/s', $html, $match)) {
            throw new RuntimeException('Missing geometry payload');
        }
        $actual = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
        $instant = new DateTimeImmutable($datetime);
        $observer = new AstronomyEngine\Facade\AstronomyObserver($latitude, $longitude, $timezone, 25.0);
        $expected = (new AstronomyEngine\MoonDiskAppearanceCalculator())->calculate($instant, $observer);
        if ($actual['orientation'] !== $expected['orientation'] || $actual['surface_geometry'] !== $expected['surface_geometry'] || $actual['libration'] !== $expected['libration']) {
            throw new RuntimeException('Embed must use exact engine topocentric orientation and libration: ' . $name . ' ' . $datetime);
        }
        if ((new DateTimeImmutable($actual['datetime']))->getTimestamp() !== $instant->getTimestamp()
            || $actual['observer']['timezone'] !== $timezone || $actual['libration']['reference'] !== 'topocentric') {
            throw new RuntimeException('The central location/time context was not preserved');
        }
        $report[] = [$name, $datetime, $actual['orientation']['lunar_north_screen_angle_degrees']];
    }
}
if (count(array_unique(array_column($report, 2))) !== count($report)) throw new RuntimeException('Orientation must vary with observer and instant');
if (in_array('--json', $argv, true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
} else {
    echo "lunar globe: OK (6 cases; Buenos Aires/London, active location, simulated time, exact topocentric orientation and libration)\n";
}
