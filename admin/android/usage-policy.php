<?php
declare(strict_types=1);
define('STORE_ADMIN_LOGIN_PATH','../login.php');
require_once __DIR__.'/../../includes/store-admin-auth.php';
require_once __DIR__.'/../../includes/store-admin-navigation.php';
require_once __DIR__.'/../../includes/asset-url.php';
require_once __DIR__.'/../../includes/favicon-links.php';
require_once __DIR__.'/../../includes/android/usage-policy.php';
sendStoreAdminHeaders();startStoreAdminSession();requireStoreAdminAuthentication();
$html=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$levels=['basic'=>'Básico','photography'=>'Fotografía','complete'=>'Completo'];
$categories=['CONJUNCTION'=>'Encuentros y conjunciones','PHASE'=>'Fases principales','ECLIPSE'=>'Eclipses','EARTHSHINE'=>'Luna fina y luz cenicienta','SOLAR_NEARNESS'=>'Luna al amanecer/atardecer','APSIS'=>'Perigeo y apogeo','NODE'=>'Nodos orbitales','LIBRATION'=>'Libración'];
// Presentation only: each catalog entry appears once, grouped by its primary screen.
$areas=['home'=>'Inicio','events'=>'Eventos','explore'=>'Explorar'];
$groups=[];
foreach(androidUsageCatalog() as $id=>$label) {
    $prefix=explode('.', $id, 2);
    $screen=$prefix[0]==='screen'?$prefix[1]:['home'=>'home','day'=>'day','night'=>'night','map'=>'sky-map'][$prefix[0]];
    $area=in_array($screen,['home','day','night'],true)?'home':(in_array($screen,['calendar','lunar','eclipses'],true)?'events':'explore');
    $groups[$area][$screen][$id]=$label;
}
$error=null;$state=null;$draft=null;
try {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');http_response_code(405);throw new InvalidArgumentException('Método no permitido.');}
    if ($method==='POST') {
        if (!storeAdminCsrfIsValid($_POST['csrf_token']??null)) {http_response_code(403);throw new InvalidArgumentException('La sesión expiró. Recargá la página.');}
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>65536) throw new InvalidArgumentException('Formulario demasiado grande.');
        $expected=androidPositiveInt($_POST['expected_revision']??null);
        $store=AndroidUsageStore::live();$current=androidUsageProject($store->read()['current'],2);
        if (($_POST['action']??'')==='restore') {
            $store->publish($current,$expected,androidPositiveInt($_POST['restore_revision']??null));
        }elseif (($_POST['action']??'')==='publish') {
            $rules=$_POST['rules']??null;$inputFilters=$_POST['filters']??null;
            if (!is_array($rules) || !is_array($inputFilters) || array_diff_key($rules,androidUsageCatalog()) || array_diff_key(androidUsageCatalog(),$rules) || array_diff(array_keys($inputFilters),array_keys($levels))) throw new InvalidArgumentException('Formulario incompleto o funcionalidades desconocidas.');
            foreach (androidUsageCatalog() as $id=>$_) {
                if (!is_array($rules[$id])) throw new InvalidArgumentException('Regla inválida.');
                $current['rules'][$id]=['minimum_level'=>$rules[$id]['minimum_level']??null,'hidden'=>isset($rules[$id]['hidden'])];
            }
            foreach ($levels as $level=>$_) $current['lunar_default_filters'][$level]=array_values($inputFilters[$level]??[]);
            $draft=$current;androidUsageValidate($draft);$store->publish($current,$expected);
        }else throw new InvalidArgumentException('Acción desconocida.');
        header('Location: usage-policy.php?saved=1',true,303);exit;
    }
}catch(InvalidArgumentException $e){if(http_response_code()!==403 && http_response_code()!==405)http_response_code(422);$error=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$error='No se pudo leer o guardar la política. Se conserva la revisión anterior.';}
try {$state=AndroidUsageStore::live()->read();}catch(Throwable $e){$error='No se pudo leer la política guardada.';}
$current=$draft??(isset($state['current'])?androidUsageProject($state['current'],2):null);
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title>Niveles de uso · Android</title>
<?php renderFaviconLinks('../../'); ?>
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/styles.css')) ?>"><link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/android-admin.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/admin-presentation.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/android-usage-admin.css')) ?>">
<script defer src="<?= $html('../../'.versionedAssetUrl('assets/js/android-usage-admin.js')) ?>"></script>
</head><body class="store-admin"><?php renderStoreAdminNavigation('android','Niveles de uso'); ?>
<main class="store-admin-main android-admin">
<section class="card"><h1>Niveles de uso</h1><a class="button compact-secondary-button" href="index.php">Volver a Android</a>
<?php if($error!==null): ?><p role="alert" class="api-error-notice"><?= $html($error) ?></p><?php elseif(isset($_GET['saved'])): ?><p role="status" class="status-info">Nueva revisión publicada.</p><?php endif; ?>
<p>Política independiente. Los niveles son acumulativos. Ocultar para todos impide ofrecer la función en cualquier nivel. El nivel elegido por cada persona no cambia.</p></section>
<?php if($current!==null && $state!==null): ?>
<section class="card"><h2>Revisión vigente <?= $html($state['current']['revision']) ?></h2><p>Catálogo 2 · esquema 1 · mapa desde código 12. Los clientes anteriores conservan la proyección de catálogo 1 (código 9). La app consulta al recuperar primer plano, como máximo cada 12 horas después de un éxito. Los cambios se aplican al volver a ingresar a una pantalla.</p>
<p>Los grupos del mapa habilitan controles. Sin permiso: magnitud 4, suelo visible y Vía Láctea activa al usar fondo realista (intensidad 70 %). Figuras/nombres, fondos, detalles y fecha manual siguen disponibles. No se reescriben preferencias guardadas.</p>
<form method="post" class="store-admin-form android-admin__form">
<input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>"><input type="hidden" name="expected_revision" value="<?= $html($state['current']['revision']) ?>"><input type="hidden" name="action" value="publish">
<div class="usage-tabs" data-usage-tabs hidden role="tablist" aria-label="Área de capacidades">
<?php foreach($areas as $area=>$name): ?><button type="button" class="button compact-secondary-button" id="usage-tab-<?= $html($area) ?>" role="tab" aria-controls="usage-panel-<?= $html($area) ?>" aria-selected="<?= $area==='home'?'true':'false' ?>" tabindex="<?= $area==='home'?'0':'-1' ?>"><?= $html($name) ?></button><?php endforeach; ?>
</div>
<?php foreach($areas as $area=>$name): ?>
<section id="usage-panel-<?= $html($area) ?>" data-usage-panel aria-labelledby="usage-tab-<?= $html($area) ?>">
<h2 class="usage-area-title"><?= $html($name) ?></h2>
<?php foreach($groups[$area]??[] as $screen=>$entries): ?>
<details class="presentation-category usage-group">
<summary><span><?= $html(androidUsageCatalog()['screen.'.$screen]) ?> <small><?= count($entries) ?> capacidades</small></span><span class="presentation-category__indicator" aria-hidden="true"></span></summary>
<div class="presentation-category__content">
<?php foreach($entries as $id=>$label): $controlId='usage-'.str_replace('.','-',$id); ?>
<div class="usage-row" data-usage-row>
<label for="<?= $html($controlId) ?>" title="<?= $html($id) ?>"><?= $html(explode(' · ',$label,2)[1]??$label) ?></label>
<div class="usage-level"><label for="<?= $html($controlId) ?>">Nivel mínimo</label><select id="<?= $html($controlId) ?>" name="rules[<?= $html($id) ?>][minimum_level]">
<?php foreach($levels as $level=>$levelName): ?><option value="<?= $html($level) ?>"<?= $current['rules'][$id]['minimum_level']===$level?' selected':'' ?>><?= $html($levelName) ?></option><?php endforeach; ?></select></div>
<label class="android-admin__check usage-hidden"><input type="checkbox" name="rules[<?= $html($id) ?>][hidden]" value="1"<?= $current['rules'][$id]['hidden']?' checked':'' ?>> Ocultar para todos</label>
</div>
<?php endforeach; ?></div></details>
<?php endforeach; ?>
<?php if($area==='events'): ?>
<h2>Filtros predeterminados de Eventos lunares</h2><p>No restringen categorías: cualquier persona puede cambiarlas. Guardar el nivel en Android restablece sus filtros; una descarga remota no reemplaza su selección manual.</p>
<?php foreach($levels as $level=>$name): ?><fieldset><legend><?= $html($name) ?></legend>
<?php foreach($categories as $category=>$label): ?><label class="android-admin__check"><input type="checkbox" name="filters[<?= $html($level) ?>][]" value="<?= $html($category) ?>"<?= in_array($category,$current['lunar_default_filters'][$level],true)?' checked':'' ?>><?= $html($label) ?></label><?php endforeach; ?></fieldset><?php endforeach; ?>
<?php endif; ?></section><?php endforeach; ?>
<button class="button" type="submit">Publicar nueva revisión</button></form></section>
<section class="card"><h2>Historial y restauración</h2><p>Restaurar conserva el historial y publica una revisión nueva. Últimas 100 revisiones anteriores.</p>
<?php foreach($state['history'] as $entry): ?><form method="post" class="android-admin__history"><input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="expected_revision" value="<?= $html($state['current']['revision']) ?>"><input type="hidden" name="restore_revision" value="<?= $html($entry['revision']) ?>"><span>Revisión <?= $html($entry['revision']) ?> · <?= $html($entry['issued_at']) ?></span><button class="button compact-secondary-button" type="submit">Restaurar como nueva revisión</button></form><?php endforeach; ?></section>
<?php endif; ?></main></body></html>
