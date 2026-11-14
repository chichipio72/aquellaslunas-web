<?php
declare(strict_types=1);
require_once __DIR__ . '/../admin/contenidos/editor-core.php';
require_once __DIR__ . '/../includes/content-export.php';

function topicAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
// Isolate editorial settings too: never connect these tests to shared WEB_DB.
$settings = &astronomyEditorialCache();
$settings['parameters_loaded'] = true;
$settings['parameters_available'] = true;
$settings['parameters'] = ['event.supermoon.min_percent' => 95];

topicAssert(astronomyContentTopicsValid([]), 'Empty list rejected');
foreach ([null, 'moon.phases', ['moon.phases', 'moon.phases'], ['Moon.Phases'], ['unknown'], ['x' => 'moon.phases'], [2]] as $invalid) {
    topicAssert(!astronomyContentTopicsValid($invalid), 'Invalid topics accepted');
}
$package = contentEditorPackageExample();
topicAssert(contentEditorValidatePackageJson(json_encode($package))['valid'], 'Legacy package rejected');
$package['articulo']['topics'] = ['moon.phases', 'moon.horizon'];
$valid = contentEditorValidatePackageJson(json_encode($package));
topicAssert($valid['valid'] && $valid['raw']['topics'] === $package['articulo']['topics'], 'Multiple topics lost on import');
$roundtrip = contentEditorValidatePackageJson(contentEditorPackageJson($valid['slug'], $valid['raw']));
topicAssert($roundtrip['valid'] && $roundtrip['raw']['topics'] === $valid['raw']['topics'], 'Package roundtrip lost topics');
foreach ([null, ['unknown'], ['moon.phases', 'moon.phases'], 'moon.phases'] as $invalid) {
    $package['articulo']['topics'] = $invalid;
    topicAssert(!contentEditorValidatePackageJson(json_encode($package))['valid'], 'Invalid package topic accepted');
}
foreach (astronomyContentEventTopicRules() as $rule) {
    topicAssert(astronomyContentEventTopic($rule) === $rule['topic'], 'Event rule mismatch');
}
topicAssert(astronomyContentEventTopic(['type' => 'eclipse', 'subtype' => 'unknown', 'title' => 'Eclipse solar']) === null, 'Title-based or generic eclipse fallback');
topicAssert(astronomyContentEventTopic(['type' => 'moon_phase', 'subtype' => 'full_moon', 'details' => ['apparent_size_percent' => 96]]) === 'moon.supermoon', 'Supermoon not selected');
topicAssert(astronomyContentEventTopic(['type' => 'moon_phase', 'subtype' => 'full_moon', 'details' => ['apparent_size_percent' => 94]]) === 'moon.phases', 'Regular phase misclassified');
topicAssert(astronomyContentEventTopic(['type' => 'unrelated']) === null, 'Unknown event got a topic');
topicAssert(astronomyContentTopicUrl('') === 'contenidos.php', 'General URL changed');
ob_start(); renderAstronomyContentBreadcrumb('Artículo', 'moon.libration', 'Luna'); $breadcrumb = ob_get_clean();
topicAssert(str_contains($breadcrumb, 'topic=moon.libration&amp;q=Luna'), 'Breadcrumb lost context');
ob_start(); renderAstronomyReadingLink(null); topicAssert(ob_get_clean() === '', 'Empty link rendered');
ob_start(); renderAstronomyReadingLink(astronomyContentTopicUrl('moon.libration')); $link = ob_get_clean();
topicAssert(str_contains($link, 'aria-label="Leer sobre este fenómeno"') && str_contains($link, '<svg') && str_contains($link, 'context-action'), 'Book action lost accessible name/icon/styles');
if (($argv[1] ?? '') === '--pure') { echo "PASS topic catalog, optional legacy JSON, strict validation, roundtrip, event/subtype rules, supermoon, contextual breadcrumb (base PHP)\n"; exit; }

// Reuse the existing isolated fixture and run its export regression tests.
require __DIR__ . '/content-export.php';
$db = exportFixtureDatabase();
try { astronomyContentExportRead($db, true, 2); throw new LogicException('v2 accepted missing migration'); }
catch (PDOException $expected) { topicAssert(!$db->inTransaction(), 'Missing migration left transaction open'); }
$db->exec('CREATE TABLE contenido_articulos_topics (articulo_id INTEGER NOT NULL, topic_id TEXT NOT NULL, PRIMARY KEY(articulo_id,topic_id))');
$db->exec("INSERT INTO contenido_articulos_topics VALUES (1,'moon.phases'),(1,'moon.horizon'),(2,'moon.libration')");
$raw = contentEditorDbLoadArticleRaw($db, 'luna-ejemplo')['raw'];
$raw['topics'] = ['moon.phases', 'moon.earthshine'];
$result = contentEditorDbSaveArticle($db, 'luna-ejemplo', 'luna-ejemplo', $raw, false);
topicAssert($result['saved'], 'Save failed: ' . json_encode($result['errors']));
topicAssert(astronomyContentDbTopics($db, 1) === ['moon.earthshine', 'moon.phases'], 'Multiple topics not persisted');
$loaded = contentEditorDbLoadArticleRaw($db, 'luna-ejemplo')['raw'];
topicAssert($loaded['topics'] === ['moon.earthshine', 'moon.phases'], 'Admin loader lost assignments');
unset($loaded['topics']);
topicAssert(contentEditorDbSaveArticle($db, 'luna-ejemplo', 'luna-ejemplo', $loaded, false)['saved'], 'Legacy save failed');
topicAssert(count(astronomyContentDbTopics($db, 1)) === 2, 'Legacy save erased topics');
$cleared = contentEditorDbLoadArticleRaw($db, 'luna-ejemplo')['raw'];
$cleared['topics'] = [];
topicAssert(contentEditorDbSaveArticle($db, 'luna-ejemplo', 'luna-ejemplo', $cleared, false)['saved'] && astronomyContentDbTopics($db, 1) === [], 'Explicit removal failed');
$cleared['topics'] = ['moon.earthshine', 'moon.phases'];
topicAssert(contentEditorDbSaveArticle($db, 'luna-ejemplo', 'luna-ejemplo', $cleared, false)['saved'], 'Reassignment failed');
$cleared['topics'] = ['unknown'];
topicAssert(!contentEditorDbSaveArticle($db, 'luna-ejemplo', 'luna-ejemplo', $cleared, false)['saved'] && count(astronomyContentDbTopics($db, 1)) === 2, 'Invalid edit changed topics');
$review = contentEditorDbReviewExport($db);
foreach ($review['articulos'] as &$entry) unset($entry['topics']); unset($entry);
topicAssert(contentEditorDbApplyReview($db, json_encode($review))['applied'], 'Legacy review failed');
topicAssert(count(astronomyContentDbTopics($db, 1)) === 2, 'Legacy review erased assignments');
$review['articulos'][0]['topics'] = null;
topicAssert(!contentEditorDbPreviewReview($db, json_encode($review))['valid'], 'Review accepted null');
$review = contentEditorDbReviewExport($db);
foreach ($review['articulos'] as &$entry) if ($entry['slug'] === 'luna-ejemplo') $entry['topics'] = ['moon.libration']; unset($entry);
topicAssert(contentEditorDbApplyReview($db, json_encode($review))['applied'], 'Topic-only review failed');
topicAssert(astronomyContentDbTopics($db, 1) === ['moon.libration'], 'Review did not persist');
$newPackage = contentEditorPackageExample();
$newPackage['articulo']['slug'] = 'nuevo-tematico';
$newPackage['articulo']['relaciones'] = [];
$newPackage['articulo']['topics'] = ['moon.apsis', 'moon.nodes'];
$newPackage['articulo']['visible'] = false;
$newImport = contentEditorDbImportPackage($db, json_encode($newPackage));
topicAssert($newImport['imported'], 'New thematic import failed: ' . json_encode($newImport['errors']));
topicAssert(count(astronomyContentDbTopics($db, contentEditorDbFindArticleIdBySlug($db, 'nuevo-tematico'))) === 2, 'New import lost topics');
$newPackage['articulo']['slug'] = 'nuevo-heredado'; unset($newPackage['articulo']['topics']);
topicAssert(contentEditorDbImportPackage($db, json_encode($newPackage))['imported'], 'Legacy new import failed');
$db->exec("UPDATE contenido_articulos SET actualizado_en='2026-11-08 00:00:00' WHERE actualizado_en IS NULL");
$v1 = astronomyContentExportRead($db);
$v2 = astronomyContentExportRead($db, true, 2);
$data = astronomyContentExportData($v2);
topicAssert(!isset(astronomyContentExportData($v1)['topics']) && !isset(astronomyContentExportData($v1)['articles'][0]['topics']), 'v1 gained fields');
topicAssert($data['articles'][0]['topics'] === ['moon.libration'] && count($data['topics']) === 10, 'v2 associations missing');
$envelope = json_decode(astronomyContentExportEncode($v2), true);
topicAssert($envelope['schema_version'] === 2 && hash('sha256', base64_decode($envelope['payload'])) === $envelope['payload_sha256'], 'v2 envelope/checksum invalid');
$r1 = astronomyContentExportRevision($v1); $r2 = astronomyContentExportRevision($v2);
$db->exec("INSERT INTO contenido_articulos_topics VALUES (1,'moon.phases')");
topicAssert(astronomyContentExportRevision(astronomyContentExportRead($db)) === $r1, 'Topic changes forced legacy revision');
topicAssert(astronomyContentExportRevision(astronomyContentExportRead($db, true, 2)) !== $r2, 'Topic change missed by v2 revision');
$public = astronomyContentVisibleArticles(astronomyLoadContentCatalogFromDatabase(static fn() => $db));
topicAssert(count(astronomyContentTopicFilter($public, 'moon.libration')) === 1, 'Hidden article leaked');
topicAssert(count(astronomyContentSearchArticles(astronomyContentTopicFilter($public, 'moon.libration'), 'Luna')) === 1, 'Combined search/filter failed');
topicAssert(astronomyContentSearchArticles(astronomyContentTopicFilter($public, 'moon.libration'), 'zzznothing') === [], 'Text query ignored');
topicAssert(astronomyContentTopicFilter($public, 'moon.apsis') === [], 'Empty topic returned articles');
topicAssert(isset(astronomyContentAvailableTopicIds($db)['moon.libration']), 'Published topic unavailable');
ob_start(); renderAstronomyContentIndexCard($public[0], 'moon.libration', 'Luna'); $card = ob_get_clean();
topicAssert(str_contains($card, 'topic=moon.libration&amp;q=Luna'), 'Article link lost filter/search');
$db->exec('UPDATE contenido_articulos SET visible=0 WHERE id=1');
topicAssert(astronomyContentAvailableTopicIds($db) === [], 'Withdrawn articles still provide event links');
$db->exec('UPDATE contenido_articulos SET visible=1 WHERE id=2');
topicAssert(isset(astronomyContentAvailableTopicIds($db)['moon.libration']), 'Newly published assignment required code changes');
$db->exec("UPDATE contenido_articulos SET titulo='' WHERE id=2");
topicAssert(astronomyContentAvailableTopicIds($db) === [], 'Invalid article enables action');
// Any storage failure must roll back the whole edit.
$db->exec("CREATE TRIGGER reject_topic BEFORE INSERT ON contenido_articulos_topics BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
$raw['topics'] = ['moon.phases']; $raw['titulo'] = 'This must roll back';
$failed = contentEditorDbSaveArticle($db, 'luna-ejemplo', 'luna-ejemplo', $raw, false);
topicAssert(!$failed['saved'] && $db->query('SELECT titulo FROM contenido_articulos WHERE id=1')->fetchColumn() !== $raw['titulo'], 'Partial write escaped rollback');
echo "PASS isolated topic persistence, legacy preservation, optional review, v1/v2 snapshots/checksum/revisions, combined filtering, hidden/invalid/withdrawn articles, new publications and atomic rollback\n";
