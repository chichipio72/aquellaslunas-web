<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/contenidos/editor-core.php';
require_once __DIR__.'/../includes/content-widgets.php';
ob_start();require __DIR__.'/content-export.php';ob_end_clean();
function importAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function importJson(array $package):string{return json_encode($package,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
$settings=&astronomyEditorialCache();$settings['parameters_loaded']=$settings['parameters_available']=true;$settings['parameters']=['event.supermoon.min_percent'=>95];
$example=contentEditorPackageCielosExample();$validated=contentEditorValidatePackageJson(importJson($example));
importAssert($validated['valid'],json_encode($validated['errors']));
importAssert($validated['summary']['products']===['aquellos-cielos']&&$validated['summary']['widgets']===1,'Incorrect summary.');
importAssert(str_contains($validated['raw']['articulo'],'[[embed url="https://aquelloscielos.com.ar/widgets/hr-diagram/?v=1&hr=2491"]]'),'Descriptor not compiled.');
importAssert(!isset($validated['raw']['widgets']),'Structured data leaked into persisted schema.');
$badCases=[
 ['id'=>'unknown'],['id'=>'hr-diagram','version'=>'1'],['id'=>'hr-diagram','version'=>2],
 ['id'=>'hr-diagram','parameters'=>[]],['id'=>'hr-diagram','parameters'=>null],
 ['id'=>'hr-diagram','parameters'=>(object)['script'=>'bad']],['id'=>'hr-diagram','parameters'=>(object)['hr'=>[]]],
 ['id'=>'hr-diagram','url'=>'https://evil.example/'],['id'=>'hr-diagram','parameters'=>(object)['v'=>1]],
 ['id'=>'constellations-time','parameters'=>(object)['years'=>500001]],
 ['id'=>'sun-earth-moon','parameters'=>(object)['fecha'=>'2026-02-30']],
 ['id'=>'galaxy-collision-3d','parameters'=>(object)['quality'=>'huge']],
];
foreach($badCases as $widget){$p=$example;$p['articulo']['widgets']=[$widget];importAssert(!contentEditorValidatePackageJson(importJson($p))['valid'],'Invalid widget accepted.');}
foreach([null,'hr-diagram',(object)['id'=>'hr-diagram'],[null],[[]]] as $widgets){$p=$example;$p['articulo']['widgets']=$widgets;importAssert(!contentEditorValidatePackageJson(importJson($p))['valid'],'Invalid widget list accepted.');}
foreach([['unknown'],['aquellos-cielos','aquellos-cielos'],null,'aquellos-cielos'] as $products){$p=$example;$p['articulo']['products']=$products;importAssert(!contentEditorValidatePackageJson(importJson($p))['valid'],'Invalid products accepted.');}
foreach([['unknown'],['astronomy.stars','astronomy.stars'],null] as $topics){$p=$example;$p['articulo']['topics']=$topics;importAssert(!contentEditorValidatePackageJson(importJson($p))['valid'],'Invalid topics accepted.');}
$p=$example;$p['articulo']['topics']=array_keys(astronomyContentTopics());importAssert(contentEditorValidatePackageJson(importJson($p))['valid'],'Existing topic catalog unsupported.');
$p=$example;unset($p['articulo']['imagen_principal'],$p['articulo']['topics'],$p['articulo']['products'],$p['articulo']['widgets'],$p['trivias'][0]['imagen'],$p['trivias'][0]['opciones'][1]['explicacion'],$p['sabias_que'][0]['imagen']);importAssert(contentEditorValidatePackageJson(importJson($p))['valid'],'Optional fields became mandatory.');
$p=$example;$p['articulo']['widgets']=[];importAssert(contentEditorValidatePackageJson(importJson($p))['valid'],'Empty list rejected.');
foreach(array_keys(acWidgetDefinitions()) as $id){$p=$example;$p['articulo']['widgets']=[['id'=>$id]];importAssert(contentEditorValidatePackageJson(importJson($p))['valid'],'Default widget parameters rejected.');}
$p=$example;unset($p['articulo']['widgets']);$p['articulo']['markdown'].="\n[[embed url=\"".acWidgetUrl('hr-diagram',['hr'=>2491])."\"]]\n";
importAssert(contentEditorValidatePackageJson(importJson($p))['summary']['widgets']===1,'Existing directive unsupported.');
$p['articulo']['markdown'].="\n[[embed url=\"https://evil.example/\"]]\n";$r=contentEditorValidatePackageJson(importJson($p));importAssert($r['valid']&&$r['summary']['warnings']!==[],'Legacy invalid embeds must warn without becoming a new error.');
$db=exportFixtureDatabase();$db->exec("CREATE TRIGGER import_timestamp AFTER INSERT ON contenido_articulos BEGIN UPDATE contenido_articulos SET actualizado_en='2026-11-22 00:00:00' WHERE id=NEW.id; END");$db->exec('CREATE TABLE contenido_articulos_topics (articulo_id INTEGER,topic_id TEXT,PRIMARY KEY(articulo_id,topic_id))');
$before=[];foreach([1,2] as $schema)$before[$schema]=astronomyContentExportEncode(astronomyContentExportRead($db,true,$schema));
$import=contentEditorDbImportPackage($db,importJson($example));importAssert($import['imported'],json_encode($import['errors']));
$raw=contentEditorDbLoadArticleRaw($db,$example['articulo']['slug'])['raw'];
importAssert($raw['products']===['aquellos-cielos']&&$raw['topics']===['astronomy.stars'],'Products/topics did not persist.');
importAssert(count($raw['trivias'])===1&&count($raw['sabias_que'])===1&&count($raw['trivias'][0]['opciones'])===2,'Blocks/options did not persist.');
importAssert($raw['trivias'][0]['opciones'][0]['texto']===$example['trivias'][0]['opciones'][0]['texto'],'Option order changed.');
foreach([1,2] as $schema)importAssert(astronomyContentExportEncode(astronomyContentExportRead($db,true,$schema))===$before[$schema],'AC-exclusive import altered AL export.');
$ac=astronomyContentExportData(astronomyContentExportRead($db,true,2,CONTENT_PRODUCT_CIELOS,true));
$article=array_values(array_filter($ac['articles'],fn($a)=>$a['slug']===$example['articulo']['slug']))[0];importAssert(count($article['widgets'])===1,'Opt-in descriptor missing.');
$legacy=astronomyContentRenderMarkdown($raw['articulo']);$web=astronomyContentRenderMarkdownForWeb($raw['articulo']);
importAssert(!str_contains($legacy,'<iframe')&&str_contains($legacy,'content-widget-link')&&str_contains($web,'data-ac-widget'),'Reader/web separation broken.');
$round=contentEditorValidatePackageJson(contentEditorPackageJson($example['articulo']['slug'],$raw));importAssert($round['valid']&&$round['raw']['articulo']===$raw['articulo'],'Portable JSON round trip changed compiled Markdown.');
$beforeDuplicate=$db->query('SELECT * FROM contenido_articulos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);importAssert(!contentEditorDbImportPackage($db,importJson($example))['imported'],'Existing article overwritten.');importAssert($db->query('SELECT * FROM contenido_articulos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$beforeDuplicate,'Duplicate modified rows.');
foreach([null,['aquellas-lunas'],['aquellos-cielos'],['aquellas-lunas','aquellos-cielos'],[]] as $i=>$products){
 $p=$example;$p['articulo']['slug']='import-products-'.$i;unset($p['articulo']['products']);if($products!==null)$p['articulo']['products']=$products;
 $p['trivias'][0]['codigo'].='-'.$i;$p['sabias_que'][0]['codigo'].='-'.$i;
 importAssert(contentEditorDbImportPackage($db,importJson($p))['imported'],'Product import failed.');$raw=contentEditorDbLoadArticleRaw($db,$p['articulo']['slug'])['raw'];importAssert($raw['products']===($products??['aquellas-lunas','aquellos-cielos']),'Default publication changed.');
}
$p=$example;$p['articulo']['slug']='import-failure';$p['articulo']['relaciones']=['missing-relation'];importAssert(!contentEditorDbImportPackage($db,importJson($p))['imported']&&!contentEditorDbSlugExists($db,'import-failure'),'Invalid relation left partial rows.');
$beforeFailure=[];
foreach(['contenido_articulos','contenido_articulos_publicacion','contenido_articulos_topics','contenido_trivias','contenido_trivia_opciones','contenido_sabias_que'] as $table)$beforeFailure[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
$db->exec("CREATE TRIGGER import_fail_option BEFORE INSERT ON contenido_trivia_opciones BEGIN SELECT RAISE(ABORT,'isolated intentional failure'); END");
$p=$example;$p['articulo']['slug']='import-sql-failure';importAssert(!contentEditorDbImportPackage($db,importJson($p))['imported'],'SQL failure accepted.');
foreach($beforeFailure as $table=>$rows)importAssert($db->query('SELECT * FROM '.$table.' ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC)===$rows,'SQL failure left partial data in '.$table);
echo "PASS isolated imports, products/defaults/topics, blocks/options/order, all widget IDs, strict descriptors, legacy directives/warnings, duplicate protection, portable roundtrip, Android bytes/revision unchanged\n";
