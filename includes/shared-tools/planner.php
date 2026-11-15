<?php $plannerTargets=$plannerTargets??["sun"=>"Sol","moon"=>"Luna"]; ?>
    <main id="contenido" tabindex="-1" class="page planner-page">
        <div class="container public-page-container planner-container">
            <header class="hero planner-heading atmosphere-card--mixed">
                <p class="eyebrow"><?=htmlspecialchars($plannerEyebrow??'PLANIFICACIÓN FOTOGRÁFICA')?></p>
                <h1><?= htmlspecialchars(($plannerTitle??astronomySiteSectionLabel('planner'))) ?></h1>
                <p class="hero-subtitle"><?= htmlspecialchars($plannerDescription??'Prepará tus fotos con las direcciones del Sol y la Luna para el lugar y momento elegidos.') ?></p>
            </header>
            <section class="card planner-controls" aria-labelledby="planner-controls-title">
                <h2 id="planner-controls-title" class="visually-hidden">Fecha y hora</h2>
                <fieldset class="planner-location-choice">
                    <legend>Ubicación de la planificación</legend>
                    <label><input type="radio" name="planner-location-mode" value="usual"<?= $location['mode'] !== 'url' ? ' checked' : '' ?>> Usar ubicación habitual</label>
                    <label><input type="radio" name="planner-location-mode" value="custom"<?= $location['mode'] === 'url' ? ' checked' : '' ?>> Usar ubicación personalizada</label>
                </fieldset>
                <p class="planner-location">Observador: <strong><?= htmlspecialchars($location['name'], ENT_QUOTES, 'UTF-8') ?></strong> · <?= htmlspecialchars($location['timezone'], ENT_QUOTES, 'UTF-8') ?></p>
                <div id="planner-custom-location"<?= $location['mode'] === 'url' ? '' : ' hidden' ?>>
                    <form id="planner-location-search" class="planner-action-row">
                        <label class="control-field"><span>Buscar localidad</span><input name="place" type="search" maxlength="200" placeholder="Ciudad o lugar" required></label>
                        <button class="button compact-secondary-button" type="submit">Buscar</button>
                    </form>
                    <form id="planner-location-coordinates" class="planner-action-row">
                        <label class="control-field"><span>Latitud</span><input name="latitude" type="number" min="-90" max="90" step="any" value="<?= htmlspecialchars((string) $location['latitude'], ENT_QUOTES, 'UTF-8') ?>" required></label>
                        <label class="control-field"><span>Longitud</span><input name="longitude" type="number" min="-180" max="180" step="any" value="<?= htmlspecialchars((string) $location['longitude'], ENT_QUOTES, 'UTF-8') ?>" required></label>
                        <button class="button compact-secondary-button" type="submit">Usar coordenadas</button>
                        <button id="planner-pick-location" class="button compact-secondary-button" type="button" aria-pressed="false">Elegir en el mapa</button>
                    </form>
                    <p class="card-note">Esta ubicación se usa sólo en la planificación. Al aplicarla se conserva la fecha y hora local elegida y se resuelve su zona horaria automáticamente.</p>
                </div>
                <p id="planner-location-status" class="card-note" role="status"></p>
                <form id="planner-form"
                    data-profile="<?=htmlspecialchars($plannerProfile??'solar_lunar',ENT_QUOTES)?>" data-elevation="<?=htmlspecialchars((string)($location['elevation_meters']??0),ENT_QUOTES)?>" data-targets="<?=htmlspecialchars(json_encode($plannerTargets),ENT_QUOTES)?>" data-directions-url="<?=htmlspecialchars($directionsUrl??'astronomy-directions.php',ENT_QUOTES)?>" data-usual-latitude="<?= htmlspecialchars((string) $usualLocation['latitude'], ENT_QUOTES, 'UTF-8') ?>"
                    data-usual-longitude="<?= htmlspecialchars((string) $usualLocation['longitude'], ENT_QUOTES, 'UTF-8') ?>"
                    data-latitude="<?= htmlspecialchars((string) $location['latitude'], ENT_QUOTES, 'UTF-8') ?>"
                    data-longitude="<?= htmlspecialchars((string) $location['longitude'], ENT_QUOTES, 'UTF-8') ?>"
                    data-timezone="<?= htmlspecialchars($location['timezone'], ENT_QUOTES, 'UTF-8') ?>"
                    data-location-name="<?= htmlspecialchars($location['name'], ENT_QUOTES, 'UTF-8') ?>"
                    data-current-date="<?= $now->format('Y-m-d') ?>"
                    data-current-time="<?= $now->format('H:i') ?>">
                    <?php if(isset($plannerTargetControls))echo $plannerTargetControls; ?><label class="control-field"><span>Fecha</span><input type="date" name="date" min="1900-01-01" max="2050-12-31" value="<?= $initialMoment->format('Y-m-d') ?>" required></label>
                    <label class="control-field"><span>Hora</span><input type="time" name="time" step="1" value="<?= $initialMoment->format('H:i:s') ?>" required></label>
                    <div class="control-field planner-featured-field">
                        <label for="planner-featured-date">Ir a una fecha destacada</label>
                        <select id="planner-featured-date"<?= $featuredDatesAvailable ? '' : ' disabled' ?>>
                            <option value=""><?= $featuredDatesAvailable ? 'Elegir fecha destacada…' : 'Fechas destacadas no disponibles' ?></option>
                            <?php foreach (['upcoming' => 'Próximos eventos', 'recent' => 'Eventos recientes'] as $groupKey => $groupLabel): ?>
                                <?php if (($featuredDates[$groupKey] ?? []) !== []): ?><optgroup label="<?= $groupLabel ?>">
                                    <?php foreach ($featuredDates[$groupKey] as $event): ?>
                                        <?php $dateParts = explode('-', $event['date']); $visibleDate = implode('/', array_reverse($dateParts)); ?>
                                        <option value="<?= htmlspecialchars($event['date'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($event['label'] . ' — ' . $visibleDate, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </optgroup><?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <div id="planner-featured-enhancement" class="planner-featured-enhancement" hidden>
                            <button id="planner-featured-trigger" class="planner-featured-trigger" type="button" aria-expanded="false" aria-controls="planner-featured-panel">Elegir fecha destacada…</button>
                            <div id="planner-featured-backdrop" class="planner-featured-backdrop" hidden></div>
                            <section id="planner-featured-panel" class="planner-featured-panel" role="dialog" aria-modal="true" aria-labelledby="planner-featured-title" hidden>
                                <header><h3 id="planner-featured-title">Elegir fecha destacada</h3><button type="button" data-featured-close aria-label="Cerrar selector">×</button></header>
                                <div class="planner-featured-options"></div>
                            </section>
                        </div>
                    </div>
                    <div id="planner-quick-times" class="planner-quick-times" hidden>
                        <span>Horarios del día aplicado</span>
                        <div data-quick-time-buttons></div>
                    </div>
                    <button id="planner-use-now" class="button compact-secondary-button" type="button">Usar ahora</button>
                    <button id="planner-submit" class="button button-primary" type="submit">Mostrar direcciones</button>
                </form>
                <div class="planner-quick-times">
                    <div class="planner-action-row">
                        <button id="planner-share" class="button compact-secondary-button" type="button">Compartir planificación</button>
                        <button id="planner-add-reference" class="button compact-secondary-button" type="button" aria-pressed="false">Marcar referencia</button>
                    </div>
                    <p class="card-note">El observador principal es azul; las referencias son rombos numerados con direcciones propias para el mismo instante. Podés arrastrarlas o tocarlas para eliminarlas.</p>
                    <p id="planner-share-status" class="card-note" role="status"></p>
                    <div id="planner-share-fallback" hidden><label class="control-field"><span>Enlace para copiar</span><input id="planner-share-url" type="text" readonly></label></div>
                </div>
                <p id="planner-pending" class="planner-pending" role="status" hidden>Hay cambios sin aplicar.</p>
                <p id="planner-loading" class="planner-loading" role="status" hidden>Cargando direcciones…</p>
                <p id="planner-error" class="api-error-notice" role="alert" hidden></p>
            </section>
            <p id="planner-summary" class="planner-summary" aria-live="polite"></p>
            <noscript><p class="api-error-notice">El mapa y las direcciones requieren JavaScript.</p></noscript>
            <div id="planner-map-shell" class="planner-map-shell" data-swipe-navigation-ignore>
                <?php renderAstronomyLocationMap($location, 'Mapa de direcciones del Sol y la Luna', ['data-directions-map' => 'true']); ?>
                <div id="planner-map-overlay" class="planner-map-overlay" aria-live="polite" aria-atomic="true" hidden>
                    <div class="planner-map-overlay__content">
                        <span class="planner-map-spinner" aria-hidden="true" hidden></span>
                        <strong id="planner-map-overlay-title"></strong>
                        <p id="planner-map-overlay-detail"></p>
                        <button id="planner-map-update" class="button button-primary" type="button">Actualizar mapa</button>
                    </div>
                </div>
            </div>
            <p class="card-note planner-map-note">Las líneas indican azimut desde el observador. Su longitud es visual y no representa distancia a los astros.</p>
            <section id="planner-legend" class="card planner-legend" aria-labelledby="planner-legend-title">
                <h2 id="planner-legend-title">Capas del mapa</h2>
<?php foreach($plannerTargets as$id=>$label):?><fieldset><legend><?=htmlspecialchars($label)?></legend><?php foreach(['rise'=>'Salida','instant'=>'Posición','set'=>'Puesta']as$event=>$text):?><label><input type="checkbox" data-layer-toggle="<?=htmlspecialchars($id.'-'.$event)?>" checked> <span class="direction-swatch <?=htmlspecialchars($id.'-'.$event)?>"></span><?=htmlspecialchars($text)?></label><?php endforeach;?></fieldset><?php endforeach;?>
</section><section class="planner-results" aria-label="Datos de direcciones"><?php foreach($plannerTargets as$id=>$label):?><article id="planner-<?=htmlspecialchars($id)?>-card" class="card planner-body-card"><h2><?=htmlspecialchars($label)?></h2><div data-body-results="<?=htmlspecialchars($id)?>">Esperando datos…</div></article><?php endforeach;?></section>
            <?php renderAstronomyExploreSky('planner'); ?>
        </div>
    </main>
