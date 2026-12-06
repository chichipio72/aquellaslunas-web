<?php
declare(strict_types=1);

define('STORE_ADMIN_LOGIN_PATH','../login.php');
require_once __DIR__.'/../../includes/store-admin-auth.php';
require_once __DIR__.'/../../includes/store-admin-navigation.php';
require_once __DIR__.'/../../includes/asset-url.php';
require_once __DIR__.'/../../includes/favicon-links.php';
sendStoreAdminHeaders();
startStoreAdminSession();
requireStoreAdminAuthentication();
require_once __DIR__.'/../../includes/assistant/mobile.php';
require_once __DIR__.'/../../includes/assistant/registry-service.php';

$html=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$positive=static function(mixed $v):int {
    if (!is_string($v) || !preg_match('/\A[1-9][0-9]{0,8}\z/',$v)) throw new InvalidArgumentException('Elegí una versión válida.');
    return (int)$v;
};
$promptStore=assistantMobilePrompts();
$state=$selected=$preview=null;
$error=null;
$draft=null;
$question='';
try {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if (!in_array($method,['GET','POST'],true)) {
        header('Allow: GET, POST');http_response_code(405);exit;
    }
    if ($method==='POST' && !storeAdminCsrfIsValid($_POST['csrf_token']??null)) {
        http_response_code(403);exit;
    }
    $state=$promptStore->state();
    $selected=$state['versions'][$state['active']];
    if ($method==='POST') {
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>65536) throw new InvalidArgumentException('El formulario es demasiado extenso.');
        $action=$_POST['action']??null;
        $version=$action==='draft'?null:$positive($_POST['version']??null);
        if ($action==='preview') {
            $selected=$promptStore->version($version);
            $question=assistantText($_POST['question']??null,2000);
            $submission=$_POST['preview_id']??null;
            if (!is_string($submission) || !preg_match('/\A[a-f0-9]{32}\z/',$submission)) throw new InvalidArgumentException('Recargá el formulario de prueba.');
            $previewHash=hash('sha256','assistant-admin-preview:'.$submission);
            $request=assistantMobileRequest(['schema_version'=>1,'request_id'=>substr($previewHash,0,32),
                'question'=>$question,'context'=>['reference_instant'=>gmdate('Y-m-d\TH:i:s\Z'),'observer'=>[
                    'latitude'=>-34.6037,'longitude'=>-58.3816,'elevation_meters'=>25,'timezone'=>'America/Argentina/Buenos_Aires']],
                'history'=>[],'client'=>['product'=>'aquellas_lunas','package'=>'com.aquellaslunas.app.debug',
                    'version_code'=>ASSISTANT_MOBILE_VERSION_CODE,'registry_revision'=>ASSISTANT_MOBILE_REGISTRY,
                    'level'=>'complete','visibility'=>'NAKED_EYE','policy_revision'=>0,'actions'=>assistantMobileActions()]]);
            $request['body_hash']=hash('sha256',assistantJson(['preview'=>$previewHash,'version'=>$version,'question'=>$question]));
            // Avoid holding the admin session lock during provider requests.
            session_write_close();
            $preview=assistantRegisteredRun($request,assistantMobileConfig(),$selected,hostingAll:true);
        } else {
            if ($action==='draft') $draft=is_string($_POST['instructions']??null)?$_POST['instructions']:null;
            $id=$promptStore->change(is_string($action)?$action:'',$positive($_POST['expected_active']??null),$version,$draft);
            header('Location: index.php?version='.$id.'&saved=1',true,303);exit;
        }
    } elseif (isset($_GET['version'])) {
        $selected=$state['versions'][$positive($_GET['version'])]??throw new InvalidArgumentException('Esa versión no existe.');
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(422);$error=$exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    $error=match($exception->getMessage()){
        'generation_disabled','price_or_model_not_approved','experimental_budget_exhausted','request_already_in_progress'
            =>assistantErrorText($exception->getMessage()),
        default=>'No pude completar la operación del asistente.'};
}
$csrf=storeAdminCsrfToken();
$zone=new DateTimeZone('America/Argentina/Buenos_Aires');
$stamp=static fn(string $at):string=>(new DateTimeImmutable($at))->setTimezone($zone)->format('d/m/Y H:i:s P');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive"><title>Asistente astronómico · Aquellas Lunas</title>
    <?php renderFaviconLinks('../../'); ?>
    <link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/android-admin.css')) ?>">
</head>
<body class="store-admin">
<?php renderStoreAdminNavigation('astronomy_assistant','Asistente astronómico'); ?>
<main class="store-admin-main android-admin">
    <section class="card"><h2>Registro y cuotas</h2><p><a class="button" href="registro.php">Consultas, estadísticas y cuota diaria</a></p><p>El historial del prompt se administra debajo y se conserva por separado.</p></section>
    <?php if ($error!==null || isset($_GET['saved'])): ?>
    <section class="card" aria-label="Resultado">
        <?php if ($error!==null): ?><p role="alert"><?= $html($error) ?></p>
        <?php else: ?><p role="status">Cambio guardado.</p><?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($state!==null && $selected!==null): ?>
    <section class="card">
        <h2>Instrucciones</h2>
        <p><a href="index.php">Versión activa <?= $html($state['active']) ?></a> · Viendo versión <?= $html($selected['id']) ?></p>
        <form method="post" class="store-admin-form android-admin__form">
            <input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>">
            <input type="hidden" name="expected_active" value="<?= $html($state['active']) ?>">
            <input type="hidden" name="version" value="<?= $html($selected['id']) ?>">
            <label>Instrucciones generales
                <textarea name="instructions" rows="20" maxlength="6000" required><?= $html($draft??$selected['text']) ?></textarea>
            </label>
            <p>Guardá los cambios como versión antes de probarlos o activarlos. El sistema agrega el contrato, los datos de la consulta y los catálogos.</p>
            <button class="button" name="action" value="draft">Guardar borrador</button>
            <?php if ($selected['id']!==$state['active']): ?>
                <button class="button" name="action" value="activate" formnovalidate>Activar versión guardada</button>
                <button class="button" name="action" value="restore" formnovalidate>Recuperar como nueva versión activa</button>
            <?php endif; ?>
        </form>
    </section>
    <section class="card">
        <h2>Probar versión <?= $html($selected['id']) ?></h2>
        <p>Usa la hora actual de Buenos Aires y el presupuesto compartido del piloto privado. Cada envío puede tener costo.</p>
        <form method="post" class="store-admin-form android-admin__form">
            <input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>">
            <input type="hidden" name="version" value="<?= $html($selected['id']) ?>">
            <input type="hidden" name="preview_id" value="<?= $html(bin2hex(random_bytes(16))) ?>">
            <label>Pregunta <textarea name="question" rows="3" maxlength="2000" required><?= $html($question) ?></textarea></label>
            <button class="button" name="action" value="preview">Enviar consulta de prueba</button>
        </form>
        <?php if ($preview!==null): ?>
            <p role="status"><?= $html($preview['text']??(isset($preview['error'])?assistantErrorText($preview['error']):'La versión devolvió un plan para Android.')) ?></p>
            <?php if (!empty($preview['tasks'])): ?><ul>
                <?php foreach ($preview['tasks'] as $task): ?>
                <li><?= $html(implode(', ',$task['requested_fields']).' · '.($task['date']??$task['instant'])) ?></li>
                <?php endforeach; ?>
            </ul><?php endif; ?>
            <p>Versión <?= $html($preview['diagnostics']['prompt_version']??'—') ?> · Backend <?= $html($preview['diagnostics']['backend_revision']??'—') ?> · USD <?= $html(isset($preview['diagnostics']['cost_nano_usd'])?number_format($preview['diagnostics']['cost_nano_usd']/1e9,9,'.',''):'sin confirmar') ?></p>
            <details><summary>Interpretación y resultados astronómicos</summary><pre><?= $html(json_encode($preview['diagnostics'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) ?></pre></details>
        <?php endif; ?>
    </section>
    <section class="card">
        <h2>Historial de versiones</h2>
        <ul>
        <?php foreach (array_reverse($state['versions']) as $row): ?>
            <li><a href="?version=<?= $html($row['id']) ?>">Versión <?= $html($row['id']) ?></a>
                · <?= $html($stamp($row['created_at'])) ?>
                <?php if ($row['id']===$state['active']): ?> · Activa<?php endif; ?>
                <?php if ($row['restored_from']!==null): ?> · Recuperada de la versión <?= $html($row['restored_from']) ?><?php endif; ?>
                <?php if (isset($row['last_activated_at'])): ?> · Activada <?= $html($stamp($row['last_activated_at'])) ?><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
