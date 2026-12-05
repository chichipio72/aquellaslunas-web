<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__ . '/../../includes/api-config.php';
// Defense in depth: no production route, no public menu, existing admin identity and CSRF.
if (!isLocalEnvironment()) { http_response_code(404); exit; }
define('STORE_ADMIN_LOGIN_PATH', '../../admin/login.php');
require_once __DIR__ . '/../../includes/store-admin-auth.php';
sendStoreAdminHeaders(); startStoreAdminSession(); requireStoreAdminAuthentication();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: frame-ancestors 'none'");
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !storeAdminCsrfIsValid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('CSRF inválido.'); }
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) { http_response_code(413); exit; }
require_once __DIR__ . '/../../includes/assistant/prototype.php';
require_once __DIR__ . '/../../includes/location-context.php';
require_once __DIR__ . '/../../includes/current-datetime.php';
require_once __DIR__ . '/../../includes/asset-url.php';
$html = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$json = static fn($v): string => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$root = dirname(__DIR__, 2);
$cases = json_decode(file_get_contents($root . '/docs/asistente-astronomico/preguntas-prototipo.json'), true, 16, JSON_THROW_ON_ERROR)['cases'];
$caseMap = array_column($cases, null, 'id');
$report = json_decode(file_get_contents($root . '/docs/asistente-astronomico/openai-models-2026-12-05.json'), true, 16, JSON_THROW_ON_ERROR);
$prices = assistantPriceReferences();
$configError = false;
try { $config = assistantPrivateConfig(); }
catch (Throwable) {
    $configError = true;
    $config = ['enabled' => false, 'generation_enabled' => false, 'openai_api_key' => '', 'approved_prices' => []];
}
$ledger = new AssistantLedger($root . '/storage/assistant-prototype');
$location = astronomyLocationContext();
$now = get_current_datetime($location['timezone'])->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
$values = ['question' => '', 'model' => '', 'reference_instant' => $now, 'latitude' => $location['latitude'],
    'longitude' => $location['longitude'], 'elevation_meters' => $location['elevation_meters'], 'timezone' => $location['timezone'], 'case_id' => 'phase_now'];
$error = $configError ? 'No se pudo cargar la configuración privada; generación bloqueada.' : null;
$output = null; $catalog = null; $catalogError = false;
if (isset($_SESSION['assistant_lab']) && ($_SESSION['assistant_lab']['expires_at'] ?? 0) < time()) unset($_SESSION['assistant_lab']);
try { $catalog = assistantEditorialSnapshot(); } catch (Throwable) { $catalogError = true; $catalog = ['revision' => null, 'articles' => []]; }
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        foreach (array_keys($values) as $key) if (isset($_POST[$key])) {
            if (!is_string($_POST[$key])) throw new InvalidArgumentException('invalid_form');
            $values[$key] = $_POST[$key];
        }
        $action = $_POST['action'] ?? '';
        if ($action === 'clear') { unset($_SESSION['assistant_lab']); }
        elseif ($action === 'load_case') {
            if (!isset($caseMap[$values['case_id']])) throw new InvalidArgumentException('unknown_case');
            $values['question'] = $caseMap[$values['case_id']]['question'];
        } elseif ($action === 'models') {
            $output = ['model_diagnostic' => (new AssistantOpenAI($config['openai_api_key']))->models()];
        } elseif ($action === 'hosting') {
            $saved = $_SESSION['assistant_lab'] ?? null;
            if (!is_array($saved)) throw new RuntimeException('context_expired');
            // Release session lock while computing; saved input is immutable and server-side.
            session_write_close();
            $output = ['evaluated_context' => $saved['context'],
                'references' => assistantReferences($saved['intent'], $catalog),
                'hosting_evaluation' => assistantEvaluateHosting($saved['intent'], $saved['context'])];
        } elseif (in_array($action, ['prepare', 'synthetic', 'generate'], true)) {
            foreach (['latitude','longitude','elevation_meters'] as $key) if (!is_numeric($values[$key])) throw new InvalidArgumentException('invalid_observer');
            $context = assistantContext(['reference_instant' => $values['reference_instant'], 'observer' => [
                'latitude' => (float)$values['latitude'], 'longitude' => (float)$values['longitude'], 'elevation_meters' => (float)$values['elevation_meters'], 'timezone' => $values['timezone']]]);
            $question = assistantText($values['question'], 2000);
            $candidates = assistantArticleCandidates($catalog, $question);
            $request = assistantBuildRequest($question, $context, $values['model'] ?: 'preview-model', $candidates);
            $output = ['mode' => $action, 'request_without_credentials' => $request, 'context' => $context,
                'editorial_status' => $catalogError ? 'unavailable' : 'validated_al_snapshot', 'candidate_ids' => array_column($candidates, 'id')];
            $intent = null;
            if ($action === 'generate') {
                if ($catalogError) throw new RuntimeException('editorial_snapshot_unavailable');
                $id = assistantText($_POST['request_id'] ?? null, 32);
                $output['generation'] = assistantGenerate($config, new AssistantOpenAI($config['openai_api_key']), $ledger,
                    $id, $question, $context, $values['model'], $candidates);
                $intent = $output['generation']['interpretation'] ?? null;
            } elseif ($action === 'synthetic') {
                $raw = json_decode(assistantText($_POST['interpretation_json'] ?? '', 4000), true, 16, JSON_THROW_ON_ERROR);
                if (!is_array($raw)) throw new InvalidArgumentException('invalid_intent');
                $intent = assistantValidateIntent($raw, $context, array_column($candidates, 'id'));
                $output['synthetic_notice'] = 'Interpretación cargada manualmente. No fue generada por un modelo; no mide su calidad.';
            }
            if ($intent !== null) {
                if (!$intent['article_ids'] && $intent['article_search_terms'] && !$catalogError && !in_array($intent['kind'], ['out_of_scope', 'clarification'], true)) {
                    $more = assistantArticleCandidates($catalog, '', $intent['article_search_terms']);
                    if ($more) $intent['article_ids'] = [$more[0]['id']];
                    $output['editorial_post_search'] = true;
                }
                $output['interpretation'] = $intent; $output['plan'] = assistantPlan($intent);
                $output['references'] = assistantReferences($intent, $catalog);
                $output['final_text'] = match ($intent['kind']) {
                    'out_of_scope' => 'Puedo ayudarte con astronomía y con el uso de Aquellas Lunas.',
                    'clarification' => $intent['clarification']['question'],
                    'calculation' => null,
                    default => $intent['explanation'],
                };
                $_SESSION['assistant_lab'] = ['expires_at' => time() + 600, 'context' => $context, 'intent' => $intent];
            }
        } else throw new InvalidArgumentException('unknown_action');
    }
} catch (Throwable $e) {
    // A controlled message only: no provider body, stack, paths or configuration values.
    $known = ['generation_disabled','price_or_model_not_approved','experimental_budget_exhausted','idempotency_conflict',
        'request_already_in_progress','context_expired','model_not_visible','editorial_snapshot_unavailable','civil_day_skipped'];
    $error = in_array($e->getMessage(), $known, true) ? $e->getMessage() : 'La operación fue rechazada o no pudo completarse. Revisá los tipos, límites y el diagnóstico.';
    http_response_code($e instanceof InvalidArgumentException || $e instanceof JsonException ? 422 : 503);
}
$ledgerReady = true;
try { $summary = $ledger->summary(); }
catch (Throwable) {
    $ledgerReady = false;
    $summary = ['status' => 'ledger_unavailable', 'budget_micro_usd' => ASSISTANT_BUDGET_MICRO_USD];
    $error ??= 'El directorio privado del ledger no está provisionado para el usuario PHP. La generación queda bloqueada.';
}
$sample = ['kind' => 'calculation', 'explanation' => '', 'article_search_terms' => [], 'article_ids' => [], 'action_ids' => [],
    'tasks' => [['operation_id' => 'moon.phase_at', 'time_basis' => 'reference', 'instant' => null, 'date' => null, 'day_offset' => 0, 'bodies' => []]],
    'clarification' => ['question' => '', 'options' => []]];
$sampleJson = is_string($_POST['interpretation_json'] ?? null) ? $_POST['interpretation_json'] : $json($sample);
$live = $config['enabled'] && $config['generation_enabled'] && $config['openai_api_key'] !== '' && $ledgerReady;
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Laboratorio privado del asistente</title>
<link rel="stylesheet" href="<?= $html('../../' . versionedAssetUrl('assets/css/styles.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../' . versionedAssetUrl('assets/css/android-admin.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../' . versionedAssetUrl('assets/css/admin-presentation.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../' . versionedAssetUrl('assets/css/assistant-prototype.css')) ?>">
</head><body><main class="container android-admin assistant-lab">
<section class="card"><h1>Laboratorio privado del asistente</h1><p>Prototipo local · sesión administrativa · consultas independientes. Generación: <strong><?= $live ? 'habilitada por configuración privada' : 'deshabilitada' ?></strong>.</p>
<p>Preparar una solicitud o cargar una interpretación sintética no llama a OpenAI. La evaluación del hosting usa AC y está separada del plan Android; todavía no acredita equivalencia científica.</p>
<p>Registro editorial: <?= $catalogError ? 'no disponible; no equivale a catálogo vacío' : count($catalog['articles']) . ' artículos AL validados' ?>. Listado OpenAI: <?= (int)($report['model_count'] ?? 0) ?> modelos visibles en el diagnóstico; no todos son aptos para Responses estructurado.</p>
<?php if($error !== null): ?><p class="assistant-error" role="alert"><?= $html($error) ?></p><?php endif; ?>
</section>
<section class="card"><h2>Consulta y contexto</h2><form method="post" class="android-admin__form">
<input type="hidden" name="csrf_token" value="<?= $html(storeAdminCsrfToken()) ?>"><input type="hidden" name="request_id" value="<?= bin2hex(random_bytes(16)) ?>">
<label>Caso de comparación<select name="case_id"><?php foreach($cases as $case): ?><option value="<?= $html($case['id']) ?>"<?= $values['case_id']===$case['id']?' selected':'' ?>><?= $html($case['id'] . ' · ' . $case['question']) ?></option><?php endforeach; ?></select></label>
<button class="button compact-secondary-button" name="action" value="load_case">Cargar pregunta</button>
<label>Pregunta<textarea name="question" rows="3" maxlength="2000"><?= $html($values['question']) ?></textarea></label>
<label>Modelo<select name="model"><option value="">Elegir modelo para revisar</option><?php foreach($report['models'] ?? [] as $model): ?><option value="<?= $html($model) ?>"<?= $values['model']===$model?' selected':'' ?>><?= $html($model . (isset($prices['models'][$model])?' · precio de referencia disponible':' · precio/capacidad por revisar')) ?></option><?php endforeach; ?></select></label>
<div class="assistant-context">
<?php foreach(['reference_instant'=>'Instante UTC (segundos, Z)','latitude'=>'Latitud','longitude'=>'Longitud','elevation_meters'=>'Elevación (m)','timezone'=>'Zona IANA del observador'] as $key=>$label): ?>
<label><?= $html($label) ?><input name="<?= $html($key) ?>" value="<?= $html($values[$key]) ?>" required></label><?php endforeach; ?>
</div><p>El contexto inicial reutiliza ubicación y reloj del sitio. Editarlo afecta sólo esta prueba y no guarda cambios en la ubicación general. Evitá preguntas con datos personales.</p>
<div class="android-admin__actions"><button class="button" name="action" value="prepare">Preparar solicitud sin enviar</button>
<button class="button compact-secondary-button" name="action" value="models">Consultar modelos (sin generación)</button>
<button class="button" name="action" value="generate"<?= $live?'':' disabled' ?>>Generar una respuesta (consume crédito)</button></div>
<details><summary>Interpretación sintética para probar validación y cálculos</summary><p>Este JSON lo aporta el evaluador; no representa una interpretación del modelo. Podés editarlo para ensayar otros tipos, errores y referencias.</p>
<textarea name="interpretation_json" rows="12" spellcheck="false"><?= $html($sampleJson) ?></textarea>
<button class="button compact-secondary-button" name="action" value="synthetic">Validar interpretación sintética</button></details>
<div class="android-admin__actions"><button class="button compact-secondary-button" name="action" value="hosting"<?= isset($_SESSION['assistant_lab'])?'':' disabled' ?>>Evaluar operaciones guardadas en hosting</button>
<button class="button compact-secondary-button" name="action" value="clear">Borrar contexto temporal</button></div>
</form></section>
<section class="card"><h2>Presupuesto experimental</h2><p>USD 5 de techo local. No se verificó un límite estricto en la cuenta OpenAI. Importes estimados sin descuentos por caché; las reservas inciertas permanecen comprometidas.</p>
<pre><?= $html($json($summary)) ?></pre><h3>Precios de referencia · USD por millón de tokens · Standard</h3><div class="assistant-table"><table><thead><tr><th>Modelo</th><th>Entrada</th><th>Salida</th></tr></thead><tbody>
<?php foreach($prices['models'] as $model=>$price): ?><tr><td><?= $html($model) ?></td><td><?= number_format($price['input_micro_usd_per_million']/1000000,2) ?></td><td><?= number_format($price['output_micro_usd_per_million']/1000000,2) ?></td></tr><?php endforeach; ?></tbody></table></div>
<p>Fuente y revisión: <?= $html($prices['source'] . ' · ' . $prices['checked_at']) ?>. Ninguna tarifa quedó aprobada para generar.</p></section>
<?php if($output !== null): ?><section class="card"><h2>Resultado y diagnóstico</h2>
<?php $final=$output['final_text']??$output['hosting_evaluation']['text']??null; if(is_string($final)&&$final!==''): ?><p class="android-admin__text"><?= $html($final) ?></p><?php endif; ?>
<?php if(!empty($output['references']['articles'])||!empty($output['references']['actions'])): ?><div class="android-admin__actions" aria-label="Referencias validadas para revisar">
<?php foreach($output['references']['articles']??[] as $article): ?><a class="button compact-secondary-button" href="<?= $html($article['canonical_url']) ?>" target="_blank" rel="noopener noreferrer"><?= $html($article['title']) ?></a><?php endforeach; ?>
<?php foreach($output['references']['actions']??[] as $action): ?><a class="button compact-secondary-button" href="<?= $html('../../'.$action['path']) ?>" target="_blank" rel="noopener noreferrer"><?= $html($action['label']) ?> · web</a><?php endforeach; ?>
</div><?php endif; ?>
<details open><summary>Interpretación, plan, proveedores, referencias y uso</summary><pre><?= $html($json($output)) ?></pre></details></section><?php endif; ?>
</main></body></html>
