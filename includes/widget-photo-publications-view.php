<?php
declare(strict_types=1);
require_once __DIR__.'/widget-photo-publications.php';
function widgetPublicationDisplay(?string $value): string
{
    return $value === null ? 'Sin fecha de finalización' : widgetPublicationTime($value)->setTimezone(new DateTimeZone(WIDGET_PUBLICATION_ZONE))->format('d/m/Y H:i');
}
function widgetPublicationInput(string $value): string
{
    return widgetPublicationTime($value)->setTimezone(new DateTimeZone(WIDGET_PUBLICATION_ZONE))->format('Y-m-d\TH:i');
}
function widgetPublicationOptions(array $active, ?string $selected = null): void
{
    foreach ($active as $photo) {
        echo '<option value="'.htmlspecialchars($photo['id'], ENT_QUOTES, 'UTF-8').'"'.($photo['id'] === $selected ? ' selected' : '').'>'.htmlspecialchars($photo['original_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
    }
}
function widgetPublicationPanel(?array $state, string $csrf, ?array $flash = null): void
{
    $h = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $modes = ['automatic'=>'Automática','manual'=>'Manual','scheduled'=>'Programada'];
    ?>
<section class="card" id="publicaciones"><h2>Publicaciones</h2>
<p>Todas las fechas y horas corresponden a Buenos Aires (America/Argentina/Buenos_Aires). La selección automática cambia diariamente a las 00:00 y sólo usa fotografías activas.</p>
<?php if ($flash !== null): ?><p role="<?= !empty($flash['error']) ? 'alert' : 'status' ?>"><?= $h($flash['message']) ?></p><?php endif; ?>
<?php if ($state === null): ?><p role="status">La gestión de publicaciones todavía no está preparada o no está disponible. La biblioteca sigue siendo independiente.</p></section><?php return; endif; ?>
<?php $current = $state['current']; ?>
<h3>Fotografía actualmente publicada</h3>
<?php if ($current === null): ?><p data-publication-empty>No hay fotografías activas disponibles para publicar.</p>
<?php else: ?>
<div class="widget-publication-current" data-current-publication data-mode="<?= $h($current['mode']) ?>" data-photo="<?= $h($current['photo_id']) ?>">
<a class="widget-photo-preview" href="image.php?id=<?= $h($current['photo_id']) ?>&amp;variant=full" data-photo-enlarge data-photo-name="<?= $h($current['photo_name']) ?>"><img src="image.php?id=<?= $h($current['photo_id']) ?>&amp;variant=thumb" alt="<?= $h($current['photo_name']) ?>"></a>
<div><h4><?= $h($current['photo_name']) ?></h4><p><strong><?= $h($modes[$current['mode']]) ?></strong></p>
<p>Desde <?= $h(widgetPublicationDisplay($current['started_at_utc'])) ?><br>Hasta <?= $h(widgetPublicationDisplay($current['mode'] === 'automatic' ? widgetPublicationUtc(widgetPublicationNextDay(widgetPublicationTime($current['started_at_utc']))) : $current['planned_end_utc'])) ?></p>
<?php if ($current['publication_id'] !== null): ?>
<form method="post" action="publications.php" class="widget-photo-actions"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="finish"><input type="hidden" name="publication_id" value="<?= $h($current['publication_id']) ?>"><label><input type="checkbox" name="confirm" value="yes" required>Finalizar esta publicación especial y retomar la automática</label><button class="editor-button">Finalizar ahora</button></form>
<?php endif; ?></div></div><?php endif; ?>
</section>
<section class="card"><h2>Publicación manual inmediata</h2>
<p>Las publicaciones especiales prevalecen sobre la automática. Si hay otra publicación especial en ese período, ajustá o finalizá la otra antes de guardar.</p>
<?php if ($state['active'] === []): ?><p>No hay fotografías activas.</p><?php else: ?>
<form method="post" action="publications.php" class="store-admin-form android-admin__form widget-publication-form" data-manual-publication>
<input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="manual"><input type="hidden" name="publication_id" value="<?= $h(bin2hex(random_bytes(16))) ?>">
<label>Fotografía<select name="photo_id" required><?php widgetPublicationOptions($state['active']); ?></select></label>
<label>Duración<select name="duration"><option value="daily">Hasta el próximo cambio diario (00:00)</option><option value="fixed">Hasta una fecha y hora</option><option value="indefinite">Indefinidamente</option></select></label>
<label>Fecha y hora de finalización<input type="datetime-local" name="ends_at" aria-describedby="publication-manual-end-help"></label><p id="publication-manual-end-help">Completá este dato sólo si elegiste «Hasta una fecha y hora».</p>
<button class="editor-button" type="submit">Publicar ahora</button></form><?php endif; ?></section>
<section class="card"><h2>Programar una publicación</h2>
<?php if ($state['active'] === []): ?><p>Activá una fotografía para programarla.</p><?php else: ?>
<form method="post" action="publications.php" class="store-admin-form android-admin__form widget-publication-form" data-schedule-publication>
<input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="schedule"><input type="hidden" name="publication_id" value="<?= $h(bin2hex(random_bytes(16))) ?>">
<label>Fotografía<select name="photo_id" required><?php widgetPublicationOptions($state['active']); ?></select></label>
<label>Inicio<input type="datetime-local" name="starts_at" required></label><label>Finalización<input type="datetime-local" name="ends_at" required></label>
<button class="editor-button" type="submit">Guardar programación</button></form><?php endif; ?></section>
<section class="card"><h2>Próximas publicaciones programadas</h2>
<?php if ($state['upcoming'] === []): ?><p>No hay publicaciones futuras.</p><?php endif; ?>
<div class="widget-publication-list"><?php foreach ($state['upcoming'] as $plan): ?>
<article class="widget-photo-card" data-planned-publication="<?= $h($plan['id']) ?>"><h3><?= $h($plan['photo_name']) ?></h3><p><?= $h(widgetPublicationDisplay($plan['starts_at_utc'])) ?> → <?= $h(widgetPublicationDisplay($plan['ends_at_utc'])) ?></p>
<details><summary>Modificar programación</summary><form method="post" action="publications.php" class="store-admin-form android-admin__form widget-publication-form">
<input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="publication_id" value="<?= $h($plan['id']) ?>"><input type="hidden" name="revision" value="<?= $h($plan['revision']) ?>">
<label>Fotografía<select name="photo_id" required><?php widgetPublicationOptions($state['active'], $plan['photo_id']); ?></select></label>
<label>Inicio<input type="datetime-local" name="starts_at" value="<?= $h(widgetPublicationInput($plan['starts_at_utc'])) ?>" required></label><label>Finalización<input type="datetime-local" name="ends_at" value="<?= $h(widgetPublicationInput($plan['ends_at_utc'])) ?>" required></label>
<button class="editor-button">Guardar cambios</button></form></details>
<form method="post" action="publications.php" class="widget-photo-actions"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="publication_id" value="<?= $h($plan['id']) ?>"><input type="hidden" name="revision" value="<?= $h($plan['revision']) ?>"><label><input type="checkbox" name="confirm" value="yes" required>Confirmar cancelación</label><button class="editor-button">Cancelar programación</button></form>
</article><?php endforeach; ?></div>
<nav class="widget-photo-actions" aria-label="Páginas de programaciones"><?php if ($state['plan_page'] > 1): ?><a class="editor-button" href="?plan_page=<?= $h($state['plan_page']-1) ?>#publicaciones">Anterior</a><?php endif; ?><span>Página <?= $h($state['plan_page']) ?> de <?= $h($state['plan_pages']) ?></span><?php if ($state['plan_page'] < $state['plan_pages']): ?><a class="editor-button" href="?plan_page=<?= $h($state['plan_page']+1) ?>#publicaciones">Siguiente</a><?php endif; ?></nav>
</section>
<section class="card"><h2>Historial de publicaciones</h2>
<?php if ($state['history'] === []): ?><p>Todavía no hubo publicaciones.</p><?php endif; ?>
<div class="widget-publication-list"><?php foreach ($state['history'] as $row): ?>
<article class="widget-photo-card"><h3><?= $h($row['photo_name']) ?></h3><p><?= $h($modes[$row['mode']]) ?> · <?= $h(widgetPublicationDisplay($row['started_at_utc'])) ?> → <?= $row['ended_at_utc'] === null ? 'Vigente' : $h(widgetPublicationDisplay($row['ended_at_utc'])) ?></p><?php if ($row['deleted_at_utc'] === null): ?><a class="editor-button" href="image.php?id=<?= $h($row['photo_id']) ?>&amp;variant=full" data-photo-enlarge data-photo-name="<?= $h($row['photo_name']) ?>">Ver fotografía</a><?php else: ?><p>Fotografía eliminada de la biblioteca.</p><?php endif; ?></article><?php endforeach; ?></div>
<nav class="widget-photo-actions" aria-label="Páginas del historial"><?php if ($state['page'] > 1): ?><a class="editor-button" href="?history_page=<?= $h($state['page']-1) ?>#publicaciones">Anterior</a><?php endif; ?><span>Página <?= $h($state['page']) ?> de <?= $h($state['pages']) ?></span><?php if ($state['page'] < $state['pages']): ?><a class="editor-button" href="?history_page=<?= $h($state['page']+1) ?>#publicaciones">Siguiente</a><?php endif; ?></nav>
<?php if ($state['recent'] !== []): ?><details><summary>Programaciones finalizadas, canceladas o no ejecutadas</summary>
<?php $statuses=['finished'=>'Finalizada','cancelled'=>'Cancelada','invalid'=>'Foto desactivada o eliminada','missed'=>'No ejecutada: venció durante una interrupción']; foreach ($state['recent'] as $row): ?><p><?= $h($row['photo_name'] ?: 'Fotografía eliminada') ?> · <?= $h($statuses[$row['status']]) ?> · <?= $h(widgetPublicationDisplay($row['starts_at_utc'])) ?> → <?= $h(widgetPublicationDisplay($row['ends_at_utc'])) ?></p><?php endforeach; ?></details><?php endif; ?>
</section>
<?php
}
