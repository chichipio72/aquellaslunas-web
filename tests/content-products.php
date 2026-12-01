<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/contenidos/editor-core.php';
require_once __DIR__.'/../includes/content-export.php';
require_once __DIR__.'/../includes/content-widgets.php';
ob_start(); require __DIR__.'/content-export.php'; ob_end_clean();
function productsAssert(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function productsThrows(callable $operation): void {
    try { $operation(); } catch (Throwable) { return; }
    throw new RuntimeException('Expected explicit failure.');
}
$settings = &astronomyEditorialCache();
$settings['parameters_loaded'] = $settings['parameters_available'] = true;
$settings['parameters'] = ['event.supermoon.min_percent'=>95];
class FaultyPublicationQuery extends PDO {
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        if (str_contains($query,'COALESCE(t.cantidad')) $query = 'SELECT slug,titulo,resumen,visible,actualizado_en,0 AS trivias_count,0 AS sabias_que_count FROM contenido_articulos WHERE 0';
        return $fetchMode === null ? parent::query($query) : parent::query($query,$fetchMode,...$args);
    }
}
productsThrows(fn()=>astronomyContentExportRead(exportFixtureDatabase(FaultyPublicationQuery::class)));
$db = exportFixtureDatabase();
$db->exec('CREATE TABLE contenido_articulos_topics (articulo_id INTEGER,topic_id TEXT,PRIMARY KEY(articulo_id,topic_id))');
$db->exec("INSERT INTO contenido_articulos_topics VALUES(1,'moon.phases')");
$before = [];
foreach ([1,2] as $schema) $before[$schema] = astronomyContentExportEncode(astronomyContentExportRead($db,true,$schema));
$db->exec('DROP TABLE contenido_articulos_publicacion');
productsThrows(fn()=>astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS));
productsAssert(count(astronomyContentExportData(astronomyContentExportRead($db,true,1))['articles']) === 1, 'Pre-migration AL rollout failed.');
$db->exec('CREATE TABLE application_schema_migrations (migration_id TEXT PRIMARY KEY)');
$db->exec("INSERT INTO application_schema_migrations VALUES ('20261121_content_products')");
productsThrows(fn()=>astronomyContentExportRead($db,true,1));
$db->exec('CREATE TABLE contenido_articulos_publicacion (articulo_id INTEGER PRIMARY KEY,aquellas_lunas INTEGER NOT NULL,aquellos_cielos INTEGER NOT NULL)');
$db->exec('INSERT INTO contenido_articulos_publicacion SELECT id,1,1 FROM contenido_articulos');
foreach ([1,2] as $schema) productsAssert($before[$schema] === astronomyContentExportEncode(astronomyContentExportRead($db,true,$schema)), 'Migration changed legacy bytes or revision.');
$alRevision = astronomyContentExportRevision(astronomyContentExportRead($db,true,2));
$db->exec('UPDATE contenido_articulos_publicacion SET aquellas_lunas=0 WHERE articulo_id=2');
$db->exec('UPDATE contenido_articulos SET visible=1 WHERE id=2');
$db->exec("INSERT INTO contenido_articulos_topics VALUES(2,'astronomy.stars')");
$al = astronomyContentExportRead($db,true,2);
$ac = astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS);
productsAssert(astronomyContentExportRevision($al) === $alRevision, 'AC-only changes invalidated AL.');
productsAssert(count(astronomyContentExportData($al)['articles']) === 1 && count(astronomyContentExportData($ac)['articles']) === 2, 'Wrong publication filter.');
productsAssert(astronomyContentExportRevision($al) !== astronomyContentExportRevision($ac), 'Shared ETag namespace.');
productsAssert(astronomyContentExportData($ac)['articles'][1]['canonical_url'] === 'https://aquelloscielos.com.ar/contenido.php?slug=otro-ejemplo', 'Exclusive canonical points at unpublished AL page.');
productsAssert(astronomyContentAvailableTopicIds($db) === ['moon.phases'=>true], 'AC topics leaked into lunar event navigation.');
$raw = contentEditorDbLoadArticleRaw($db,'luna-ejemplo')['raw'];
$beforeEdit = astronomyContentExportData(astronomyContentExportRead($db,true,2));
$saved = contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$raw,false);
productsAssert($saved['saved'], 'No-op save failed: '.json_encode($saved['errors']));
productsAssert($beforeEdit === astronomyContentExportData(astronomyContentExportRead($db,true,2)), 'No-op save changed IDs, options or references.');
$post = $raw;
$post['palabras_clave'] = implode("\n",$raw['palabras_clave']);
$post['relaciones'] = implode("\n",$raw['relaciones']);
$post['trivias'][0]['correct_option'] = 0;
$post['trivias'][0]['explicacion'] = $raw['trivias'][0]['opciones'][0]['explicacion'];
$normalized = contentEditorNormalizePost($post);
$legacyPost=$post; unset($legacyPost['products']);
productsAssert(!array_key_exists('products',contentEditorNormalizePost($legacyPost)), 'Legacy open form would withdraw product publication.');
$explicitWithdrawal=$legacyPost; $explicitWithdrawal['products_present']='1';
productsAssert(contentEditorNormalizePost($explicitWithdrawal)['products'] === [], 'Explicit product withdrawal lost its meaning.');
productsAssert($normalized['trivias'][0]['_database_id'] === 11 && $normalized['sabias_que'][0]['_database_id'] === 21 && array_column($normalized['trivias'][0]['opciones'],'_database_id') === [101,102], 'Authenticated form lost row identities.');
$raw['trivias'][0]['pregunta'] = '¿Pregunta corregida?';
$raw['trivias'][0]['id'] = 'quiz-renombrado';
$raw['trivias'][0]['opciones'] = array_reverse($raw['trivias'][0]['opciones']);
$raw['sabias_que'][0]['titulo'] = 'Dato corregido';
productsAssert(contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$raw,false)['saved'], 'Identity edit failed.');
$edited = astronomyContentExportData(astronomyContentExportRead($db,true,2));
productsAssert($edited['trivias'][0]['id'] === 11 && $edited['facts'][0]['id'] === 21 && array_column($edited['trivias'][0]['options'],'id') === [102,101], 'Edit or reorder renumbered IDs.');
$bad = $raw; $bad['trivias'][0]['opciones'][0]['_database_id'] = 999;
productsAssert(!contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$bad,false)['saved'], 'Foreign identity accepted.');
productsAssert($edited === astronomyContentExportData(astronomyContentExportRead($db,true,2)), 'Failed edit did not roll back.');
$package = contentEditorPackageFromRaw('luna-ejemplo',$raw);
$roundtrip = contentEditorValidatePackageJson(json_encode($package));
productsAssert($roundtrip['valid'] && $roundtrip['raw']['products'] === $raw['products'], 'Package lost publication rules.');
$review = contentEditorDbReviewExport($db);
foreach ($review['articulos'] as &$entry) unset($entry['products']); unset($entry);
productsAssert(contentEditorDbApplyReview($db,json_encode($review))['applied'], 'Legacy review failed.');
productsAssert(astronomyContentArticleProducts($db,2) === [CONTENT_PRODUCT_CIELOS], 'Legacy review overwrote publication.');
$fixture = astronomyContentExportEncode(astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS));
productsAssert(astronomyContentExportData(astronomyContentExportRead($db,false,2,CONTENT_PRODUCT_CIELOS))['publication_state'] === 'disabled', 'Global visibility state changed.');
$retired = $raw; $retired['trivias'] = $retired['sabias_que'] = [];
productsAssert(contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$retired,false)['saved'], 'Block retirement failed.');
productsAssert((int)$db->query('SELECT visible FROM contenido_trivias WHERE id=11')->fetchColumn() === 0 && (int)$db->query('SELECT visible FROM contenido_sabias_que WHERE id=21')->fetchColumn() === 0, 'Retirement deleted or exposed existing identities.');
productsAssert(astronomyContentExportData(astronomyContentExportRead($db))['trivias'] === [], 'Retired block leaked into export.');
$db->exec('UPDATE contenido_articulos_publicacion SET aquellos_cielos=0');
productsAssert(astronomyContentExportData(astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS))['publication_state'] === 'empty', 'Intentional empty catalog rejected.');
$db->exec('DELETE FROM contenido_articulos_publicacion WHERE articulo_id=2');
productsThrows(fn()=>astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS));
productsThrows(fn()=>astronomyContentExportRead($db,true,1));
$descriptors = astronomyContentWidgetDescriptors('[[embed url="https://aquellaslunas.com.ar/astro/embeds/fases-tierra-luna.php"]]');
productsAssert(count($descriptors) === 1 && $descriptors[0]['requires_network'] === true, 'Controlled widget descriptor missing.');
productsAssert(astronomyContentWidgetDescriptors('[[embed url="https://evil.example/"]]') === [], 'Arbitrary widget allowed.');
if (($argv[1] ?? '') === '--fixture') echo $fixture;
else echo "PASS product isolation, exact legacy snapshots/revisions, identities/reordering, rollback, canonical URLs, topics, legacy imports/reviews, explicit empty/error states, widget descriptors (SQLite isolated)\n";
