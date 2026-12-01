<?php
if (!isset($eclipseViewConfig) || !is_array($eclipseViewConfig)) { http_response_code(404); exit; }
$lunarView = ($eclipseViewConfig['kind'] ?? '') === 'lunar';
$publicView = $eclipseViewConfig['mode'] === 'public';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($publicView): renderSeoHead($pageSeo); else: ?><meta name="robots" content="noindex,nofollow,noarchive"><?php endif; ?>
    <?php if (!$publicView): ?><title>Globo de eclipses solares · Experimento local</title><?php endif; ?>
    <?php if ($publicView) { renderFaviconLinks(); renderAnalyticsTracking(); } ?>
    <link rel="stylesheet" href="<?= $asset('assets/css/styles.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/solar-eclipse-simulation.css') ?>">
    <script type="module" src="<?= $asset('assets/js/solar-eclipse/viewer.js') ?>"></script>
<?php if ($publicView): ?><script src="<?= $asset('assets/js/location.js') ?>" defer></script><?php endif; ?>
</head>
<body class="eclipse-experiment<?= $publicView ? ' eclipse-simulation-public' : '' ?>">
<?php if ($publicView) renderAstronomySiteHeader('eclipses', $location); ?>
<main class="experiment" data-state="loading" data-catalog-mode="<?= in_array($eclipseViewConfig['mode'], ['catalog','public'], true) ? 'true' : 'false' ?>">
    <script type="application/json" id="eclipse-config"><?= json_encode($eclipseViewConfig, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <section class="experiment-heading">
        <p class="eyebrow">Aquellas Lunas · <?= $publicView ? 'Eclipses' : 'Laboratorio local' ?></p>
        <?php if ($publicView): ?><p><a class="button" id="eclipse-detail-return" href="<?= htmlspecialchars($eclipseViewReturn, ENT_QUOTES, 'UTF-8') ?>">← Volver a la ficha del eclipse</a></p><?php endif; ?>
        <h1 id="eclipse-title">Eclipses <?= $lunarView ? 'lunares' : 'solares' ?> · Globo 3D</h1>
        <p id="eclipse-description"><?= $lunarView ? 'Visibilidad geográfica sobre la Tierra' : 'Trayectoria y sombras sobre la Tierra' ?></p>
        <p class="card-note"><?= $lunarView ? 'Visibilidad geográfica del eclipse lunar. Las regiones de color permanecen fijas; el horizonte lunar se desplaza.' : 'Datos experimentales. La precisión de la penumbra polar todavía no está certificada.' ?></p>
    </section>
    <section class="experiment-view" aria-label="Globo terrestre animado del eclipse">
        <?php if ($eclipseViewConfig['mode'] === 'catalog'): ?>
        <div class="experiment-catalog">
            <label for="eclipse-select">Eclipse solar</label>
            <select id="eclipse-select"><?php foreach ($eclipseViewEvents as $entry): ?>
                <option value="<?= htmlspecialchars($entry['id'], ENT_QUOTES, 'UTF-8') ?>" <?= $entry['id'] === $eclipseViewConfig['identity']['id'] ? 'selected' : '' ?>><?= htmlspecialchars($entry['date'].' · '.$eclipseViewTypes[$entry['type']], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?></select>
            <?php if ($eclipseViewNext !== null): ?><a class="button" id="next-global" href="?id=<?= htmlspecialchars($eclipseViewNext['id'], ENT_QUOTES, 'UTF-8') ?>">Próximo mundial · <?= htmlspecialchars($eclipseViewNext['date'], ENT_QUOTES, 'UTF-8') ?></a><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="experiment-readout">
            <label class="geometry-source">Datos <select id="geometry-source" aria-label="Formato de geometría"><option value="alsg">ALSG 1.0 optimizado</option><option value="original">Original JSON v1</option></select></label>
            <time id="instant">Cargando muestras…</time>
            <span id="frame-state" role="status">Preparando el globo</span>
        </div>
        <div id="eclipse-map" tabindex="0" role="group" aria-label="Globo terrestre 3D. Arrastrá o usá las flechas para rotar; más y menos para acercar o alejar."><p class="globe-loading">Preparando la Tierra 3D…</p></div>
        <div class="globe-navigation" aria-label="Exploración del globo">
            <span>Arrastrá para rotar la Tierra</span>
            <button class="button" id="zoom-out" aria-label="Alejar el globo">−</button>
            <button class="button" id="zoom-in" aria-label="Acercar el globo">+</button>
            <button class="button" id="follow-shadow" aria-pressed="false" disabled>Seguir sombra</button>
            <small id="follow-status" role="status">Orientación manual</small>
            <button class="button" id="reset-view">Volver al eclipse</button>
        </div>
        <div class="experiment-controls">
            <div class="experiment-actions">
                <button class="button button-primary" id="play" disabled>Reproducir</button>
                <button class="button" id="previous" disabled aria-label="Muestra anterior, 30 segundos">−30 s</button>
                <button class="button" id="next" disabled aria-label="Muestra siguiente, 30 segundos">+30 s</button>
                <button class="button" id="maximum" disabled>Ir al máximo</button>
                <label>Velocidad <select id="speed" disabled>
                    <option value="30">30×</option><option value="120" selected>120×</option>
                    <option value="300">300×</option><option value="600">600×</option>
                </select></label>
            </div>
            <label class="experiment-timeline" for="timeline">Instante representado · pasos de 30 segundos
                <input id="timeline" type="range" min="0" max="0" value="0" step="1" disabled>
            </label>
            <div class="experiment-range"><span id="start-time"></span><span id="sample-count"></span><span id="end-time"></span></div>
        </div>
        <fieldset class="experiment-layers"><legend>Capas · <?= $lunarView ? 'visibilidad acumulada e instantánea' : 'eclipse solar' ?></legend>
        <?php if ($lunarView): ?>
            <label><input type="checkbox" id="totality" data-layer="totality" checked><i class="key lunar-totality"></i>Totalidad visible</label>
            <label><input type="checkbox" id="partial" data-layer="partial" checked><i class="key lunar-partial"></i>Parcialidad sin totalidad</label>
            <label><input type="checkbox" id="penumbra" data-layer="penumbra" checked><i class="key lunar-penumbra"></i>Sólo penumbra</label>
            <label><input type="checkbox" id="horizon" data-layer="horizon" checked><i class="key lunar-horizon"></i>Luna sobre el horizonte ahora</label>
            <input type="checkbox" id="central" hidden><input type="checkbox" id="umbra" hidden>
        <?php else: ?>
            <label><input type="checkbox" id="central" data-layer="central" checked><i class="key central"></i>Línea central</label>
            <label><input type="checkbox" id="totality" data-layer="totality" checked><i class="key totality"></i>Franja central</label>
            <label><input type="checkbox" id="partial" data-layer="partial" checked><i class="key partial"></i>Límite de visibilidad parcial</label>
            <label><input type="checkbox" id="umbra" data-layer="umbra" checked><i class="key umbra"></i>Núcleo (umbra/antumbra)</label>
            <label><input type="checkbox" id="penumbra" data-layer="penumbra" checked><i class="key penumbra"></i>Penumbra</label>
        <?php endif; ?>
            <label><input type="checkbox" id="cities" data-layer="cities">Ciudades</label>
            <label><input type="checkbox" id="relief" data-layer="relief" checked>Relieve topográfico</label>
        </fieldset>
        <p id="load-status" class="card-note" role="status">Cargando geometrías precalculadas…</p>
        <?php if (!$publicView): ?><details class="experiment-metrics"><summary>Mediciones de esta carga</summary><pre id="load-metrics">Esperando los datos…</pre></details><?php endif; ?>
        <noscript><p class="card-note">Esta simulación necesita JavaScript.</p></noscript>
    </section>
    <section class="card experiment-notes">
        <?php if ($lunarView): ?>
        <h2>Cómo leer la visibilidad lunar</h2>
        <p>Rosa: se ve al menos una parte de la totalidad. Ámbar: se ve alguna parte de la fase parcial, sin totalidad. Verde: sólo se ve la penumbra. Cada lugar conserva el color de la fase más profunda observable durante todo el eclipse, aunque en el instante seleccionado la Luna esté bajo su horizonte. Apagar una capa no reclasifica las regiones.</p>
        <p>El borde blanco delimita la región donde el centro de la Luna está sobre el horizonte en el instante indicado; el interior tiene un leve realce blanco. Ese límite se mueve con la reproducción. La iluminación azul de la noche y la luz del día representan al Sol, no la visibilidad del eclipse.</p>
        <p>Las posiciones y los contactos se calculan al abrir el eclipse con el motor PHP existente. Las regiones se forman dinámicamente con muestras cada 30 segundos y los contactos exactos; no se guardan polígonos precalculados. La máscara gráfica tiene resolución de 0,5°. Tierra WGS84, observadores a nivel del mar y horizonte geométrico del centro lunar, con paralaje y sin refracción ni obstáculos. Por eso el borde puede diferir de la ficha local, que considera el limbo y la refracción. La visibilidad geométrica no garantiza apreciar la penumbra o superar el brillo del cielo.</p>
        <p>La barra y las flechas recorren muestras de 30 segundos. La velocidad indica segundos del eclipse por segundo real. Mover la barra o cambiar de pestaña pausa la reproducción. Rotar o acercar sólo cambia la cámara. Hora UTC. Predicciones: motor Meeus del proyecto · Texturas: NASA Blue Marble y GEBCO · Three.js local.</p>
        <?php else: ?>
        <h2>Cómo leer el experimento</h2>
        <p>La animación cambia directamente entre las muestras disponibles cada 30 segundos, sin interpolar polígonos. La velocidad indica segundos del eclipse por segundo real. Al mover la barra o cambiar de pestaña, la reproducción se pausa.</p>
        <p>La esfera es una representación de los polígonos precalculados: rotar o acercar sólo cambia la cámara. Las zonas del hemisferio posterior quedan ocultas; girá el globo para explorarlas. No se conserva una vista 2D visible.</p>
        <p>El límite parcial y el relleno de la franja proceden del barrido discreto suministrado; no son una envolvente temporal continua. Los límites de la franja central suministrados cubren el intervalo del eje central. No se corrigen ni recalculan las geometrías.</p>
        <p>Hora rotulada UTC según los datos: UT1 representado como UTC con DUT1 = 0 y ΔT precalculado del paquete. Horizonte geométrico, sin refracción.</p>
        <p>Predicciones: Fred Espenak, NASA/GSFC · Texturas: NASA Blue Marble y topografía GEBCO · Render: Three.js local. El relieve es visual, sin desplazar la superficie. La iluminación usa la orientación del eje precalculado como aproximación solar, sin calcular efemérides. La noche se aclara en azul para leer la superficie y las trayectorias; ese brillo es visual. El seguimiento suaviza sólo la cámara y usa un foco visual de la huella cuando no hay centro suministrado; arrastrar recupera el control manual. Las sombras son zonas uniformes de cobertura, no una medición de oscuridad. Los bordes muy finos pueden perder detalle al rasterizarse sobre la esfera.</p>
        <?php endif; ?>
    </section>
</main>
<?php if ($publicView) renderAstronomySiteFooter(); ?>
</body>
</html>
