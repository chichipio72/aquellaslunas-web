<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/android-app-promotion.php';
require_once __DIR__ . '/../includes/site-menu.php';
require_once __DIR__ . '/../scripts/migrations/register-android-app-menu.php';

function appPromoAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$defaults = astronomySiteConfigDefaults();
foreach (['launch', 'permanent', 'off'] as $mode) {
    appPromoAssert(astronomySiteConfigNormalizeValue('app.android.mode', $mode) === $mode, 'Valid mode rejected.');
}
appPromoAssert(astronomySiteConfigNormalizeValue('app.android.mode', 'invalid') === 'launch', 'Invalid mode accepted.');
foreach (['https://evil.example/', 'javascript:alert(1)', 'http://play.google.com/store/apps/details?id=com.aquellaslunas.app',
    'https://play.google.com.evil.example/store/apps/details?id=com.aquellaslunas.app',
    'https://play.google.com/store/apps/details?id=other.app',
    'https://user@play.google.com/store/apps/details?id=com.aquellaslunas.app',
    'https://play.google.com:443/store/apps/details?id=com.aquellaslunas.app',
    'https://play.google.com/store/apps/details?id[]=com.aquellaslunas.app',
    "https://play.google.com/store/apps/details?id=com.aquellaslunas.app\n"] as $url) {
    appPromoAssert(astronomySiteConfigNormalizeValue('app.android.play_url', $url) === $defaults['app.android.play_url'], 'Unsafe store URL accepted.');
}
$url = $defaults['app.android.play_url'] . '&hl=es_AR&referrer=utm_source%3Dweb';
appPromoAssert(astronomySiteConfigNormalizeValue('app.android.play_url', $url) === $url, 'Valid localized/attributed store URL rejected.');
appPromoAssert(astronomySiteConfigNormalizeValue('app.android.title', str_repeat('á', 100)) === str_repeat('á', 100), 'Unicode limit uses bytes.');
foreach (['', str_repeat('á', 101), "invalid\xFF", "invalid\x00text", "invalid\ntext"] as $text) {
    appPromoAssert(astronomySiteConfigNormalizeValue('app.android.title', $text) === $defaults['app.android.title'], 'Invalid title accepted.');
}
$cache = &astronomySiteConfigRuntimeCache();
$cache['loaded'] = true;
$cache['values'] = $defaults;
$cache['values']['app.android.title'] = '<script>alert("x")</script>';
ob_start(); renderAstronomyAndroidAppBanner('home', '../'); $html = ob_get_clean();
appPromoAssert(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>'), 'Promotion text is not escaped.');
appPromoAssert(str_contains($html, 'data-android-app-banner hidden'), 'Banner flashes before platform detection.');
appPromoAssert(str_contains($html, '../assets/images/app-android/icon.png?v='), 'Nested root prefix broken.');
appPromoAssert(str_contains($html, 'app-android.php?source=banner'), 'Banner origin missing.');
ob_start(); renderAstronomyAndroidAppBanner('android_app'); $html = ob_get_clean();
appPromoAssert($html === '', 'Presentation duplicates banner.');
$cache['values']['app.android.mode'] = 'off';
ob_start(); renderAstronomyAndroidAppBanner('home'); $html = ob_get_clean();
appPromoAssert($html === '', 'Disabled banner rendered.');
foreach (astronomyAndroidAppScreenshots() as $shot) {
    appPromoAssert(is_file(__DIR__ . '/../assets/images/app-android/' . $shot['file']), 'Missing real screenshot.');
}
appPromoAssert(astronomySiteSectionCatalog()['android_app']['label'] === 'App para Android', 'Common menu catalog missing app.');
appPromoAssert(astronomySiteMenuDefaultAssignments()['android_app']['group_id'] === 'about', 'Default app menu group wrong.');
appPromoAssert(is_file(__DIR__ . '/../assets/images/app-android/install-qr.svg'), 'Missing installation QR.');
echo "OK app promotion validation, escaping, resources and menu defaults (PHP base)\n";

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "SKIP persistence tests: PDO SQLite unavailable (expected under php -n)\n";
    exit;
}

// Only the MySQL insert-if-absent syntax is adapted; storage and transactions are real SQLite.
class AppPromoTestPDO extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $query = str_replace('ON DUPLICATE KEY UPDATE clave = clave', 'ON CONFLICT(clave) DO NOTHING', $query);
        return parent::prepare($query, $options);
    }
}
$db = new AppPromoTestPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE admin_configuracion_sitio (clave TEXT PRIMARY KEY, valor TEXT, descripcion TEXT);
    CREATE TABLE site_menu_groups (id TEXT PRIMARY KEY, label TEXT, sort_order INTEGER);
    CREATE TABLE site_menu_sections (section_id TEXT PRIMARY KEY,group_id TEXT,sort_order INTEGER,public_visible INTEGER,admin_visible INTEGER);
    INSERT INTO site_menu_groups VALUES ("about","Sobre",40);
    INSERT INTO site_menu_sections VALUES ("about","about",100,1,1)');
foreach (['off', 'permanent', 'launch'] as $mode) {
    astronomySiteConfigUpdateValues($db, ['app.android.mode' => $mode, 'app.android.title' => 'Título actualizado', 'app.android.play_url' => $url]);
    $loaded = astronomySiteConfigLoadAll(static fn(): PDO => $db);
    appPromoAssert($loaded['app.android.mode'] === $mode && $loaded['app.android.title'] === 'Título actualizado' && $loaded['app.android.play_url'] === $url, 'Settings did not survive reload.');
}
runAndroidAppMenuMigration($db);
appPromoAssert((int) $db->query('SELECT sort_order FROM site_menu_sections WHERE section_id="android_app"')->fetchColumn() === 110, 'Migration did not append to current order.');
$db->exec('UPDATE site_menu_sections SET public_visible=0,sort_order=500 WHERE section_id="android_app"');
runAndroidAppMenuMigration($db);
appPromoAssert((int) $db->query('SELECT public_visible FROM site_menu_sections WHERE section_id="android_app"')->fetchColumn() === 0, 'Migration overwrote visibility.');
appPromoAssert((int) $db->query('SELECT COUNT(*) FROM site_menu_sections')->fetchColumn() === 2, 'Migration is not idempotent.');
echo "OK settings persistence and idempotent menu migration (isolated SQLite)\n";
