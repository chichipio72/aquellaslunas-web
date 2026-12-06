<?php declare(strict_types=1); ?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive">
<title>Registro del asistente · Aquellas Lunas</title><?php renderFaviconLinks('../../'); ?>
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/styles.css')) ?>">
<link rel="stylesheet" href="<?= $html('../../'.versionedAssetUrl('assets/css/android-admin.css')) ?>">
</head><body class="store-admin"><?php renderStoreAdminNavigation('astronomy_assistant','Registro del asistente'); ?>
<main class="store-admin-main android-admin">
<section class="card"><h2>Registro y cuotas</h2><p><a class="button" href="index.php">Instrucciones e historial del prompt</a></p><p>Registro central privado de análisis. Es independiente de la conversación guardada en el teléfono. Fechas de esta página en UTC.</p></section>
<?php if($error!==null||isset($_GET['saved'])): ?><section class="card"><p role="status"><?= $html($error??'Cambio guardado.') ?></p></section><?php endif; ?>
<?php if($state!==null): ?><section class="card"><h2>Cuota diaria por instalación</h2>
<p><?= $state['daily_limit']===null?'Consultas ilimitadas. El contador de Android debe permanecer oculto.':'Límite vigente: '.$html($state['daily_limit']).' por instalación.' ?></p>
<p><?= $state['renewal_approved']?'Renovación acordada: '.$html($state['renewal_zone']).'.':'Renovación pendiente de acuerdo. La activación de un límite finito está bloqueada.' ?></p>
<form method="post" class="store-admin-form android-admin__form">
<input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>"><input type="hidden" name="revision" value="<?= $html($state['revision']) ?>">
<label>Modalidad <select name="quota_mode"><option value="unlimited" <?= $state['daily_limit']===null?'selected':'' ?>>Sin límite diario</option><option value="finite" <?= $state['daily_limit']!==null?'selected':'' ?> <?= !$state['renewal_approved']?'disabled':'' ?>>Límite diario</option></select></label>
<label>Valor preparado para el futuro <input name="draft_daily_limit" type="number" min="1" max="10000" value="<?= $html($state['draft_daily_limit']) ?>" required></label>
<p>El valor preparado sólo se aplica al elegir un límite diario con renovación acordada. El presupuesto global, la autenticación y el vencimiento del piloto se administran por separado.</p>
<button class="button" name="action" value="settings">Guardar configuración</button></form></section><?php endif; ?>
<?php if($data!==null): ?><section class="card"><h2>Buscar consultas</h2>
<form method="get" class="store-admin-form android-admin__form">
<label>Texto literal de pregunta o respuesta <input name="q" maxlength="200" value="<?= $html($fields['q']) ?>"></label>
<div class="android-admin__dates"><label>Desde (UTC) <input type="date" name="from" value="<?= $html($fields['from']) ?>"></label><label>Hasta inclusive (UTC) <input type="date" name="to" value="<?= $html($fields['to']) ?>"></label></div>
<div class="android-admin__dates"><label>Categoría <input name="category" maxlength="40" value="<?= $html($fields['category']) ?>" placeholder="lunar_observation, app_usage…"></label>
<label>Materialización <select name="status"><option value="">Todas</option><?php foreach(['pending','complete','partial','failed'] as $v): ?><option <?= $fields['status']===$v?'selected':'' ?>><?= $html($v) ?></option><?php endforeach; ?></select></label></div>
<div class="android-admin__dates"><label>Costo mínimo USD <input name="min_cost" inputmode="decimal" value="<?= $html($fields['min_cost']) ?>"></label><label>Costo máximo USD <input name="max_cost" inputmode="decimal" value="<?= $html($fields['max_cost']) ?>"></label></div>
<label>Canal <select name="channel"><option value="">Todos</option><?php foreach(['android','admin'] as $v): ?><option <?= $fields['channel']===$v?'selected':'' ?>><?= $html($v) ?></option><?php endforeach; ?></select></label>
<button class="button">Aplicar filtros</button><a class="button" href="registro.php">Limpiar</a></form></section>
<section class="card"><h2>Estadísticas del período filtrado</h2>
<p><?= $html($data['totals']['total']) ?> consultas · <?= $html($money($data['totals']['total_nano'])) ?> conocidos · Promedio entre costos conocidos: <?= $html($money($data['totals']['average_nano'])) ?>.</p>
<p>Costos confirmados: <?= $html($data['totals']['known_costs']) ?> · Pendientes: <?= $html($data['totals']['pending']??0) ?> · Parciales: <?= $html($data['totals']['partial']??0) ?> · Fallidas: <?= $html($data['totals']['failed']??0) ?> · Contenidos suprimidos: <?= $html($data['totals']['redacted']??0) ?>.</p>
<p>Los importes nulos siguen sin confirmar; no equivalen a cero. Sólo incluye consultas registradas desde la activación, también las pruebas administrativas.</p>
<?php if($global!==null): ?><p>Control económico independiente del filtro: <?= $html($money($global['estimated_cost_nano_usd'])) ?> registrados en el ledger, <?= $html($global['calls']) ?> recibos, <?= $html($global['uncertain_calls']) ?> inciertos. Incluye antecedentes fuera de este registro.</p><?php endif; ?>
<ul><?php foreach($data['categories'] as $r): ?><li><?= $html($r['category']) ?>: <?= $html($r['total']) ?></li><?php endforeach; ?></ul></section>
<section class="card"><h2>Preguntas y respuestas</h2>
<?php if(!$data['rows']): ?><p>No hay consultas para estos filtros.</p><?php endif; ?>
<?php foreach($data['rows'] as $r): ?><article class="android-admin__notice"><p><a href="?<?= $html(http_build_query(array_merge($fields,['id'=>$r['request_id']]))) ?>"><?= $html($r['request_id']) ?></a> · <?= $html($r['created_at_utc']) ?> UTC · <?= $html($r['channel']) ?></p>
<p class="android-admin__text"><?= $html($r['question']??'Contenido suprimido') ?></p><p><?= $html($r['category'].' · '.$r['materialization_status'].' · '.$r['result_status'].' · '.$money($r['cost_nano_usd'])) ?></p></article><?php endforeach; ?>
<p>Página <?= $html($filters['page']) ?> · Hasta 25 consultas por página.</p><div class="android-admin__actions"><?php if($filters['page']>1): ?><a class="button" href="?<?= $html(http_build_query(array_merge($fields,['page'=>$filters['page']-1]))) ?>">Anterior</a><?php endif; ?><?php if($filters['page']*25<(int)$data['totals']['total']): ?><a class="button" href="?<?= $html(http_build_query(array_merge($fields,['page'=>$filters['page']+1]))) ?>">Siguiente</a><?php endif; ?></div></section>
<section class="card"><h2>Preguntas frecuentes</h2><p>Agrupación por pregunta normalizada idéntica; no es agrupación semántica ni utiliza IA.</p><ul><?php foreach($data['frequent'] as $r): ?><li><?= $html($r['total'].' × '.$r['question']) ?></li><?php endforeach; ?></ul></section>
<?php foreach(['unresolved'=>'Consultas pendientes o no resueltas','opportunities'=>'Señales para revisar contenidos y funcionalidades'] as $key=>$title): ?><section class="card"><h2><?= $html($title) ?></h2><?php if($key==='opportunities'): ?><p>Señales deterministas para revisión manual. No demuestran ausencia de contenido ni una necesidad de ampliar el catálogo. Se excluyen las consultas fuera del ámbito.</p><?php endif; ?><ul><?php foreach($data[$key] as $r): ?><li><a href="?id=<?= $html($r['request_id']) ?>"><?= $html($r['question']) ?></a> · <?= $html($r['review_signal']??$r['materialization_status']) ?></li><?php endforeach; ?></ul></section><?php endforeach; ?>
<?php endif; ?>
<?php if($detail!==null): ?><section class="card"><h2>Detalle <?= $html($detail['request_id']) ?></h2>
<p><?= $html($detail['created_at_utc']) ?> UTC · <?= $html($detail['category'].' · '.$detail['result_status'].' · '.$detail['materialization_status']) ?></p>
<h3>Pregunta original</h3><p class="android-admin__text"><?= $html($detail['question']??'Contenido suprimido') ?></p>
<h3>Respuesta final</h3><p>Procedencia: <?= $html($detail['final_source']??'pendiente') ?>. android_reported identifica el texto informado por el cliente, sin certificar el cálculo local.</p><p class="android-admin__text"><?= $html($detail['final_text']??'Sin texto final registrado') ?></p>
<h3>Texto enviado desde el servidor</h3><p class="android-admin__text"><?= $html($detail['server_text']??'Sin texto') ?></p>
<p>Modelo <?= $html($detail['model_id']??'sin registrar') ?> · Prompt <?= $html($detail['prompt_version']??'—') ?> · <?= $html($money($detail['cost_nano_usd'])) ?></p>
<p>Tokens entrada/salida/razonamiento: <?= $html(($detail['input_tokens']??'—').'/'.($detail['output_tokens']??'—').'/'.($detail['reasoning_tokens']??'—')) ?>. Milisegundos proveedor/servidor/Android: <?= $html(($detail['provider_ms']??'—').'/'.($detail['server_ms']??'—').'/'.($detail['android_ms']??'—')) ?>. Cuota: <?= $html($detail['quota_state']) ?>.</p>
<?php foreach(['manifest_json'=>'Operaciones y referencias seleccionadas','metadata_json'=>'Versión de Android, proveedores, tokens, errores y limitaciones','continuation_json'=>'Continuaciones verificadas por servidor'] as $key=>$title): ?><details><summary><?= $html($title) ?></summary><pre class="android-admin__text"><?= $html($pretty($detail[$key])) ?></pre></details><?php endforeach; ?>
<?php foreach($detail['reports'] as $r): ?><details><summary>Materialización <?= $html($r['revision'].' · '.$r['status'].' · '.$r['received_at_utc']) ?> UTC</summary><pre class="android-admin__text"><?= $html($pretty($r['report_json'])) ?></pre></details><?php endforeach; ?>
<form method="post" class="store-admin-form android-admin__form"><input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>"><input type="hidden" name="request_id" value="<?= $html($detail['request_id']) ?>"><button class="button" name="action" value="reconcile">Conciliar con el recibo económico existente</button><p>No realiza llamadas a OpenAI ni modifica cuota o presupuesto.</p></form>
<?php if($detail['redacted_at_utc']===null): ?><form method="post" class="store-admin-form android-admin__form"><input type="hidden" name="csrf_token" value="<?= $html($csrf) ?>"><input type="hidden" name="request_id" value="<?= $html($detail['request_id']) ?>">
<label class="android-admin__check"><input type="checkbox" name="confirm_erasure" value="yes" required> Confirmo suprimir pregunta, respuestas, referencias, materializaciones y vínculo con la instalación.</label><p>Se conservan el comprobante económico mínimo y la idempotencia. No se borra el chat del teléfono ni se reinician las cuotas consumidas.</p><button class="button" name="action" value="redact">Suprimir contenido de esta consulta</button></form><?php endif; ?>
</section><?php endif; ?>
</main></body></html>
