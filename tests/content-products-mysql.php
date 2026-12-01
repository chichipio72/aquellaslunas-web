<?php
declare(strict_types=1);
// Dedicated ephemeral MariaDB only. This test NEVER uses getWebDatabaseConnection().
require_once __DIR__.'/../admin/contenidos/editor-core.php';
require_once __DIR__.'/../includes/content-export.php';
require_once __DIR__.'/../scripts/migrations/create-content-products.php';
ob_start(); require __DIR__.'/content-export.php'; ob_end_clean();
$settings=&astronomyEditorialCache();
$settings['parameters_loaded']=$settings['parameters_available']=true;
$settings['parameters']=['event.supermoon.min_percent'=>95];
$db = new PDO('mysql:host=127.0.0.1;port=13379;dbname=editorial_central_test;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'editorial_central_test') throw new RuntimeException('Not an isolated database.');
$db->exec(file_get_contents(__DIR__.'/fixtures/editorial-schema.sql'));
$source=exportFixtureDatabase();
$source->exec('CREATE TABLE contenido_articulos_topics (articulo_id INTEGER,topic_id TEXT)');
$source->exec("INSERT INTO contenido_articulos_topics VALUES(1,'moon.phases')");
foreach(['contenido_articulos','contenido_articulos_palabras_clave','contenido_articulos_relaciones','contenido_trivias','contenido_trivia_opciones','contenido_sabias_que','contenido_articulos_topics'] as $table) {
    foreach($source->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC) as $row){
        $db->prepare('INSERT INTO '.$table.' (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
    }
}
$before=[];
foreach([1,2] as $schema)$before[$schema]=astronomyContentExportEncode(astronomyContentExportRead($db,true,$schema));
runContentProductsMigration($db);
foreach([1,2] as $schema)exportAssert($before[$schema]===astronomyContentExportEncode(astronomyContentExportRead($db,true,$schema)),'Migration changed MariaDB legacy export.');
// Re-running the additive body must preserve editorial publication decisions.
$db->exec('UPDATE contenido_articulos_publicacion SET aquellas_lunas=0 WHERE articulo_id=2');
runContentProductsMigration($db);
exportAssert(astronomyContentArticleProducts($db,2)===[CONTENT_PRODUCT_CIELOS],'Migration overwrote existing publication.');
$raw=contentEditorDbLoadArticleRaw($db,'luna-ejemplo')['raw'];
$noOp=astronomyContentExportEncode(astronomyContentExportRead($db));
$saved=contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$raw,false);
exportAssert($saved['saved'],'MariaDB save failed: '.json_encode($saved['errors']));
exportAssert($noOp===astronomyContentExportEncode(astronomyContentExportRead($db)),'No-op edit changed identity, timestamp or revision.');
$raw['trivias'][0]['opciones']=array_reverse($raw['trivias'][0]['opciones']);
$raw['trivias'][0]['pregunta']='¿Nueva redacción?';
$raw['sabias_que'][0]['titulo']='Dato corregido';
exportAssert(contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$raw,false)['saved'],'Reorder failed with real indexes.');
$data=astronomyContentExportData(astronomyContentExportRead($db));
exportAssert($data['trivias'][0]['id']===11 && $data['facts'][0]['id']===21 && array_column($data['trivias'][0]['options'],'id')===[102,101],'MariaDB edit renumbered IDs.');
$raw['trivias'][0]['opciones'][]=['texto'=>'Opción nueva'];
exportAssert(contentEditorDbSaveArticle($db,'luna-ejemplo','luna-ejemplo',$raw,false)['saved'],'Append option failed.');
$data=astronomyContentExportData(astronomyContentExportRead($db));
exportAssert(array_column($data['trivias'][0]['options'],'id')===[102,101,103],'AUTO_INCREMENT identities not preserved.');
$db->exec('UPDATE contenido_articulos SET visible=1 WHERE id=2');
exportAssert(count(astronomyContentExportData(astronomyContentExportRead($db))['articles'])===1 && count(astronomyContentExportData(astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS))['articles'])===2,'MariaDB product isolation failed.');
echo "PASS actual MariaDB DDL/FKs/AUTO_INCREMENT, additive/idempotent migration, exact v1/v2 snapshots/revisions, no-op timestamps, edited/reordered IDs, appended IDs, product isolation\n";
