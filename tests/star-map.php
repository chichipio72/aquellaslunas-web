<?php
declare(strict_types=1);
// Pure public contract tests: never call the shared database connection.
require_once __DIR__ . '/../includes/star-map.php';
require_once __DIR__ . '/../includes/star-map-links.php';
require_once __DIR__ . '/../includes/sources-credits-content.php';
require_once __DIR__ . '/../scripts/migrations/register-star-map-menu.php';
$count = 0;
function mapCheck(bool $condition, string $message): void { global $count; $count++; if (!$condition) throw new RuntimeException($message); }
$credits = astronomySourcesCreditsContentLoad();
mapCheck(is_array($credits) && count($credits['sections']) === 7, 'Credits preserve validated editorial schema');
mapCheck(str_contains(json_encode($credits, JSON_UNESCAPED_SLASHES), 'ESO/S. Brunier'), 'Background attribution');
$_SERVER['SCRIPT_NAME'] = '/astro/mapa-estelar.php';
$location = ['name'=>'Buenos Aires','latitude'=>-34.6,'longitude'=>-58.4,'elevation_meters'=>0,'timezone'=>'America/Argentina/Buenos_Aires','confirmed'=>true];
$config = astronomyStarMapConfiguration($location, ['event_time'=>'2026-11-11T04:37:27.123456Z','event_id'=>'e-1','return'=>'/astro/eventos.php?date=2026-11-10']);
mapCheck($config['hasLocation'], 'Confirmed location');
mapCheck($config['context']['instant'] === '2026-11-11T04:37:27.123456+00:00', 'Canonical instant, including seconds');
mapCheck($config['return'] === '/astro/eventos.php?date=2026-11-10', 'Safe return');
mapCheck(astronomyStarMapConfiguration($location, ['return'=>'https://example.org'])['return'] === 'seccion.php?grupo=explore', 'Reject external return');
foreach (['2026-02-31T00:00:00Z','x','2026-11-11','1800-01-01T00:00:00Z','2200-01-01T00:00:00Z', ['bad']] as $value) mapCheck(astronomyStarMapConfiguration($location,['event_time'=>$value])['context'] === null,'Invalid context');
$location['confirmed']=false;
mapCheck(!astronomyStarMapConfiguration($location,[])['hasLocation'],'No invented observer');
$event=['type'=>'conjunction','datetime'=>'2026-11-11T04:37:27Z','details'=>['best_visible_time'=>'2026-11-11T02:00:00Z'],'id'=>'e-1'];
$url=astronomyStarMapEventUrl($event,$location,'/astro/eventos.php');
parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
mapCheck($query['event_time']==='2026-11-11T04:37:27.000000+00:00','Never photography alternate');
mapCheck($query['return']==='/astro/eventos.php','Event return');
mapCheck(astronomyStarMapEventUrl(['type'=>'moonrise','datetime'=>$event['datetime']],$location)===null,'Only supported events');
mapCheck(astronomyStarMapEventUrl(['type'=>'conjunction','datetime'=>'invalid'],$location)===null,'Bad event');
foreach (['solar_eclipse','lunar_eclipse'] as $kind) {
    $eclipse = ['type'=>'eclipse','subtype'=>$kind,'datetime'=>'2026-08-12T17:46:03Z','id'=>$kind];
    $url = astronomyStarMapEventUrl($eclipse,$location,'/astro/eclipses.php?year=2026');
    parse_str((string) parse_url($url,PHP_URL_QUERY),$parameters);
    mapCheck($parameters['event_type'] === $kind, 'Eclipse kind retained');
    mapCheck($parameters['event_time'] === '2026-08-12T17:46:03.000000+00:00', 'Canonical eclipse time');
    mapCheck($parameters['return'] === '/astro/eclipses.php?year=2026', 'Eclipse origin');
    $context = astronomyStarMapConfiguration($location,$parameters)['context'];
    mapCheck($context['kind'] === $kind, 'Context preserves target kind');
    mapCheck($context['token'] !== $config['context']['token'], 'Different context token');
    ob_start();renderAstronomyStarMapLink($url);$link = (string) ob_get_clean();
    mapCheck(str_contains($link,'<svg') && str_contains($link,'Abrir en Mapa del cielo'), 'Shared recognizable icon and accessible name');
}
mapCheck(astronomyStarMapEventUrl(['type'=>'eclipse','subtype'=>'unknown','datetime'=>$event['datetime']],$location)===null, 'Reject unknown eclipse');
mapCheck(!str_contains(json_encode($config), 'VAPID'), 'No private configuration');
if (extension_loaded('pdo_sqlite')) {
    $db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE site_menu_groups(id TEXT PRIMARY KEY); CREATE TABLE site_menu_sections(section_id TEXT PRIMARY KEY,group_id TEXT,sort_order INTEGER,public_visible INTEGER,admin_visible INTEGER);');
    $db->exec("INSERT INTO site_menu_groups VALUES ('explore'); INSERT INTO site_menu_sections VALUES ('existing','explore',110,0,1)");
    runStarMapMenuMigration($db);runStarMapMenuMigration($db);
    mapCheck((int)$db->query('SELECT COUNT(*) FROM site_menu_sections')->fetchColumn()===2,'Additive idempotent migration');
    mapCheck((int)$db->query("SELECT public_visible FROM site_menu_sections WHERE section_id='existing'")->fetchColumn()===0,'Preserve editorial choice');
    mapCheck((int)$db->query("SELECT sort_order FROM site_menu_sections WHERE section_id='star_map'")->fetchColumn()===120,'Append to existing order');
} else echo "PDO SQLite isolated migration test skipped (extension absent).\n";
echo "OK: {$count} public contract assertions.\n";
