<?php
declare(strict_types=1);
require getenv('IMPORT_CORE')?:__DIR__.'/../admin/contenidos/editor-core.php';
$packages=[];$packages['legacy']=contentEditorPackageExample();
$packages['legacy']['articulo']['relaciones']=[];
foreach([['aquellas-lunas'],['aquellos-cielos'],['aquellas-lunas','aquellos-cielos'],[]] as $i=>$products){$packages['products-'.$i]=$packages['legacy'];$packages['products-'.$i]['articulo']['products']=$products;}
$packages['general']=$packages['products-1'];$packages['general']['articulo']['topics']=['astronomy.stars','astronomy.galaxies'];
$packages['old-embed']=$packages['legacy'];$packages['old-embed']['articulo']['markdown'].="\n[[embed url=\"https://chichipiosblog.com.ar/astronomia/sol-tierra-luna/?embed=1\"]]\n";
$packages['invalid-embed']=$packages['legacy'];$packages['invalid-embed']['articulo']['markdown'].="\n[[embed url=\"https://evil.example/\"]]\n";
$fixture=getenv('IMPORT_PACKAGES');if(is_string($fixture)&&$fixture!=='')$packages=json_decode(file_get_contents($fixture),true,64,JSON_THROW_ON_ERROR);
$result=[];
foreach($packages as $name=>$package){$r=contentEditorValidatePackageJson(json_encode($package,JSON_THROW_ON_ERROR));$result[$name]=array_intersect_key($r,array_flip(['valid','errors','slug','raw']));}
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
