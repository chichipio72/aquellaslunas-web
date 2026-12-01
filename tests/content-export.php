<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/content-export.php';

function exportAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

// These tests NEVER call getWebDatabaseConnection(). No shared or production writes.
function exportFixtureDatabase(string $class = PDO::class): PDO
{
    $db = new $class('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->sqliteCreateFunction('DATE_FORMAT', static fn(string $date, string $format): string => $date, 2);
    $db->exec('CREATE TABLE contenido_articulos (id INTEGER PRIMARY KEY,slug TEXT,version INTEGER,visible INTEGER,titulo TEXT,resumen TEXT,markdown TEXT,imagen_principal TEXT,actualizado_en TEXT);
        CREATE TABLE contenido_articulos_palabras_clave (articulo_id INTEGER,palabra_clave TEXT,orden INTEGER);
        CREATE TABLE contenido_articulos_relaciones (articulo_id INTEGER,slug_relacionado TEXT,orden INTEGER);
        CREATE TABLE contenido_trivias (id INTEGER PRIMARY KEY,articulo_id INTEGER,codigo TEXT,pregunta TEXT,imagen TEXT,visible INTEGER,orden INTEGER);
        CREATE TABLE contenido_trivia_opciones (id INTEGER PRIMARY KEY,trivia_id INTEGER,texto TEXT,correcta INTEGER,explicacion TEXT,orden INTEGER);
        CREATE TABLE contenido_sabias_que (id INTEGER PRIMARY KEY,articulo_id INTEGER,codigo TEXT,frase TEXT,detalle TEXT,imagen TEXT,visible INTEGER,orden INTEGER);');
    $article = $db->prepare('INSERT INTO contenido_articulos VALUES (?,?,?,?,?,?,?,?,?)');
    $article->execute([1,'luna-ejemplo',1,1,'La Luna de prueba','Resumen simulado',"# La Luna de prueba\n\nTexto **editorial**.\n\n[[embed url=\"https://aquellaslunas.com.ar/astro/embeds/fases-tierra-luna.php\"]]\n\n[[embed url=\"https://chichipiosblog.com.ar/astronomia/sol-tierra-luna/\"]]\n\n[[embed url=\"https://evil.example/widget\"]]",null,'2026-10-23 12:00:00']);
    $article->execute([2,'otro-ejemplo',1,0,'Otro artículo simulado','Otro resumen','Cuerpo de otro artículo',null,'2026-10-23 12:00:00']);
    $db->exec("INSERT INTO contenido_articulos_palabras_clave VALUES(1,'Luna',0);
        INSERT INTO contenido_articulos_relaciones VALUES(1,'otro-ejemplo',0),(2,'luna-ejemplo',0);
        INSERT INTO contenido_trivias VALUES(11,1,'quiz-luna','¿Pregunta simulada?',NULL,1,0);
        INSERT INTO contenido_trivia_opciones VALUES(101,11,'Correcta',1,'Explicación completa',0),(102,11,'Incorrecta',0,'También conserva este texto',1);
        INSERT INTO contenido_sabias_que VALUES(21,1,'dato-luna','¿Sabías que?','Detalle completo de prueba',NULL,1,0);");
    $db->exec('CREATE TABLE contenido_articulos_publicacion (articulo_id INTEGER PRIMARY KEY,aquellas_lunas INTEGER,aquellos_cielos INTEGER)');
    $db->exec('INSERT INTO contenido_articulos_publicacion SELECT id,1,1 FROM contenido_articulos');
    return $db;
}

$revision = str_repeat('a', 64);
exportAssert(astronomyContentExportMatches('W/"' . $revision . '", "other"', $revision), 'ETag weak/list failed');
exportAssert(!astronomyContentExportMatches('"other"', $revision), 'Different ETag matched');
if (($argv[1] ?? '') === '--pure') {
    exportAssert(str_contains(astronomyContentRenderMarkdown('[[embed url="https://chichipiosblog.com.ar/astronomia/widget/"]]'), '<iframe'), 'Controlled renderer failed');
    exportAssert(!str_contains(astronomyContentRenderMarkdown('[[embed url="https://evil.example/widget/"]]'), '<iframe'), 'Uncontrolled embed escaped allowlist');
    echo "PASS pure ETag and controlled renderer without configured extensions\n";
    exit;
}

$db = exportFixtureDatabase();
$first = astronomyContentExportRead($db);
$r1 = astronomyContentExportRevision($first);
$data = astronomyContentExportData($first);
exportAssert(count($data['articles']) === 1 && count($data['trivias']) === 1 && count($data['facts']) === 1, 'Published selection failed');
exportAssert($data['articles'][0]['related_article_ids'] === [], 'Hidden related article leaked');
exportAssert($data['articles'][0]['id'] === 1 && $data['trivias'][0]['id'] === 11 && $data['trivias'][0]['options'][0]['id'] === 101, 'Original IDs changed');
exportAssert($data['trivias'][0]['options'][1]['explanation'] === 'También conserva este texto', 'Incomplete option export');
exportAssert(substr_count($data['articles'][0]['body_html'], '<iframe') === 2, 'Embeds did not reuse renderer allowlist');
exportAssert(!str_contains($data['articles'][0]['body_html'], 'evil.example'), 'Invalid embed exported');
exportAssert(str_contains($data['articles'][0]['body_html'], '<strong>editorial</strong>'), 'HTML body missing');
exportAssert(astronomyContentExportEncode($first) === astronomyContentExportEncode($first), 'Snapshot is nondeterministic');

$db->exec('UPDATE contenido_articulos SET visible=1 WHERE id=2');
$published = astronomyContentExportRead($db);
exportAssert(astronomyContentExportRevision($published) !== $r1, 'Publication did not change revision');
exportAssert(astronomyContentExportData($published)['articles'][0]['related_article_ids'] === [2], 'Directed relation missing');
$r2 = astronomyContentExportRevision($published);
$db->exec("UPDATE contenido_trivia_opciones SET explicacion='Corrección sin tocar la fecha del artículo' WHERE id=101");
$corrected = astronomyContentExportRead($db);
exportAssert(astronomyContentExportRevision($corrected) !== $r2, 'Associated correction did not change revision');
$r3 = astronomyContentExportRevision($corrected);
$db->exec('UPDATE contenido_trivias SET visible=0 WHERE id=11');
$hiddenTrivia = astronomyContentExportRead($db);
exportAssert(astronomyContentExportRevision($hiddenTrivia) !== $r3 && astronomyContentExportData($hiddenTrivia)['trivias'] === [], 'Trivia withdrawal missed');
$db->exec('UPDATE contenido_articulos SET visible=0 WHERE id=1');
$hidden = astronomyContentExportData(astronomyContentExportRead($db));
exportAssert(count($hidden['articles']) === 1 && $hidden['articles'][0]['related_article_ids'] === [] && $hidden['facts'] === [], 'Article withdrawal left orphan data');
exportAssert(astronomyContentExportData(astronomyContentExportRead($db, false))['articles'] === [], 'Global publication gate failed');

$broken = exportFixtureDatabase();
$broken->exec('UPDATE contenido_trivia_opciones SET correcta=1 WHERE id=102');
try { astronomyContentExportEncode(astronomyContentExportRead($broken)); throw new LogicException('Expected invalid snapshot rejection'); }
catch (RuntimeException $expected) { exportAssert(!$expected instanceof LogicException, 'Invalid full export accepted'); }
$broken->exec('DROP TABLE contenido_sabias_que');
try { astronomyContentExportRead($broken); throw new LogicException('Expected SQL failure'); }
catch (PDOException $expected) { exportAssert(!$broken->inTransaction(), 'Failed read transaction was not rolled back'); }

if (($argv[1] ?? '') === '--fixture') {
    $fixture = exportFixtureDatabase();
    $fixture->exec('UPDATE contenido_articulos SET visible=1 WHERE id=2');
    echo astronomyContentExportEncode(astronomyContentExportRead($fixture));
} else {
    echo "PASS publication, correction, withdrawals, original IDs/options, directed relations, complete snapshots, deterministic rendering, ETag and SQL failure rollback (isolated SQLite only)\n";
}
