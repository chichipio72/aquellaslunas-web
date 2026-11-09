<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/api-client.php';
require_once __DIR__ . '/includes/location-context.php';
require_once __DIR__ . '/includes/site-header.php';
require_once __DIR__ . '/includes/site-footer.php';
require_once __DIR__ . '/includes/asset-url.php';
require_once __DIR__ . '/includes/favicon-links.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/star-map.php';
sendDynamicNoCacheHeaders();
$location = astronomyLocationContext();
$config = astronomyStarMapConfiguration($location, $_GET);
$pageSeo = aquellasLunasSeoPage('Mapa del cielo | Aquellas Lunas', 'Explorá el cielo de tu lugar: estrellas, planetas y constelaciones en un mapa circular o direccional.', 'mapa-estelar.php');
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<?php renderSeoHead($pageSeo); renderFaviconLinks(); renderAnalyticsTracking(); ?>
<link rel="stylesheet" href="<?= $h(versionedAssetUrl('assets/css/styles.css')) ?>">
<link rel="stylesheet" href="<?= $h(versionedAssetUrl('assets/css/star-map.css')) ?>">
</head><body class="star-map-page">
<?php renderAstronomySiteHeader('star_map', $location); ?>
<main class="star-map" data-swipe-navigation-ignore>
<script type="application/json" id="star-map-config"><?= json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<div class="star-map-heading"><a class="button compact-secondary-button" href="<?= $h($config['return']) ?>" data-map-back aria-label="Volver">←</a><h1>Mapa del cielo</h1></div>
<?php if (!$config['hasLocation']): ?>
<section class="card"><p>Elegí un lugar para ver su cielo.</p><a class="button button-primary" href="ubicacion.php?return=<?= rawurlencode((string) ($_SERVER['SCRIPT_NAME'] ?? '/mapa-estelar.php')) ?>">Configurar lugar</a></section>
<?php else: ?>
<div class="star-map-time" data-time-bar><div class="star-map-clock"><time data-map-date></time><button type="button" data-play hidden>Reproducir</button><span data-play-status></span></div><div class="star-map-time-buttons">
<?php foreach ([['M',-1,'mes'],['D',-1,'día'],['H',-1,'hora'],['m',-1,'minuto'],['now',0,'Ahora'],['m',1,'minuto'],['H',1,'hora'],['D',1,'día'],['M',1,'mes']] as [$unit,$direction,$label]): ?>
<button type="button" data-step="<?= $h($unit) ?>" data-direction="<?= $direction ?>" aria-label="<?= $h($unit === 'now' ? 'Ahora; mantener para elegir fecha y hora' : ($direction < 0 ? 'Retroceder un ' : 'Avanzar un ') . $label) ?>"><?= $unit === 'now' ? 'Ahora' : ($direction < 0 ? '−' : '+') . $unit ?></button>
<?php endforeach; ?></div></div>
<div class="star-map-views" role="group" aria-label="Vista del mapa"><button type="button" data-view="circular" aria-pressed="true">Mapa circular</button><button type="button" data-view="directional" aria-pressed="false">Vista direccional</button></div>
<section class="star-map-stage" aria-label="Cielo del observador" aria-busy="true">
<canvas tabindex="0" aria-label="Mapa del cielo. Arrastrá para mirar, rueda o pellizco para ampliar. Flechas para desplazar; más y menos para zoom."></canvas>
<div class="star-map-top"><button type="button" data-options aria-expanded="false" aria-controls="map-options">Opciones</button><div><button type="button" data-restore-ground hidden>Mostrar suelo</button><button type="button" data-reset hidden>Vista completa</button><button type="button" data-fullscreen hidden>Pantalla completa</button></div></div>
<div class="star-map-options" id="map-options" hidden>
<nav aria-label="Opciones del cielo"><button type="button" data-tab="references" aria-pressed="true">Referencias</button><button type="button" data-locate>Localizar</button><button type="button" data-tab="display" aria-pressed="false">Visualización</button><button type="button" data-tab="time" aria-pressed="false">Tiempo</button><button type="button" data-tab="paths" aria-pressed="false">Trayectorias</button></nav>
<div data-panel="time" hidden><fieldset><legend>Modo temporal</legend><button type="button" data-time-mode="manual">Manual</button><button type="button" data-time-mode="real">Tiempo real</button><button type="button" data-time-mode="accelerated">Acelerado</button></fieldset><fieldset data-rates hidden><legend>Velocidad</legend><button type="button" data-rate="60">60×</button><button type="button" data-rate="600">600×</button><button type="button" data-rate="3600">3600×</button></fieldset><button type="button" data-choose-date>Elegir fecha y hora</button></div>
<div data-panel="paths" hidden><fieldset><legend>Trayectorias planetarias</legend><?php foreach (["Mercury"=>"Mercurio","Venus"=>"Venus","Mars"=>"Marte","Jupiter"=>"Júpiter","Saturn"=>"Saturno","Uranus"=>"Urano","Neptune"=>"Neptuno"] as $id=>$name): ?><label><input type="checkbox" data-planet="<?= $id ?>"> <?= $name ?></label><?php endforeach; ?></fieldset><fieldset><legend>Intervalo total</legend><?php foreach ([1,3,6,12] as $period): ?><button type="button" data-period="<?= $period ?>"><?= $period ?> <?= $period === 1 ? "mes" : "meses" ?></button><?php endforeach; ?></fieldset><small>Color del planeta: directo · Ámbar: retrógrado<br>Tenue: pasado · Brillante: futuro. Tocá la curva para cambiar la fecha.</small><small data-path-status role="status"></small></div>
<div data-panel="references">
<?php foreach (['Cuadrícula horizontal','Cuadrícula ecuatorial','Ecuador celeste','Eclíptica','Meridiano local','Figuras de constelaciones','Nombres de constelaciones'] as $i=>$name): ?><label><input type="checkbox" data-layer="<?= $i ?>"<?= $i >= 5 ? ' checked' : '' ?>> <?= $h($name) ?></label><?php endforeach; ?>
</div><div data-panel="display" hidden>
<label class="star-map-slider">Magnitud límite: <output data-magnitude-value>6,5</output><input type="range" min="-1.5" max="6.5" step="0.1" value="6.5" data-magnitude></label><small data-magnitude-status>Valor predeterminado · sin estimación local</small><button type="button" data-magnitude-default>Usar valor predeterminado</button>
<fieldset><legend>Observación</legend><button type="button" data-instruments="false" aria-pressed="true">Simple vista</button><button type="button" data-instruments="true" aria-pressed="false">Con instrumentos</button></fieldset>
<fieldset><legend>Fondo</legend><button type="button" data-background="black" aria-pressed="false">Negro</button><button type="button" data-background="realistic" aria-pressed="true">Realista</button></fieldset>
<label><input type="checkbox" data-ground checked> Mostrar suelo</label>
<label><input type="checkbox" data-milky-way checked> Vía Láctea</label><label class="star-map-slider">Intensidad de la Vía Láctea<input type="range" min="0" max="1" step="0.01" value="0.65" data-intensity></label><button type="button" data-background-info>Información del fondo</button>
</div></div>
<p class="star-map-status" role="status" data-map-status>Cargando catálogo…</p><div class="star-map-layer-error" role="status" hidden></div>
<aside class="star-map-selection" aria-live="polite" hidden><div><strong data-selection-title></strong><p data-selection-description></p><button type="button" data-show-below hidden>Ocultar suelo y mostrar objeto</button><p data-eclipse-note hidden>Los tamaños del Sol y la Luna son ilustrativos. Para los contactos del eclipse, consultá su diagrama específico.</p></div><button type="button" data-center>Centrar</button><button type="button" data-clear aria-label="Cerrar selección">×</button></aside>
</section>
<p class="star-map-help" data-map-help>Mirá hacia arriba · Tocá un astro</p>
<dialog class="star-map-dialog" data-search-dialog><h2>Localizar</h2><label>Nombre o identificador<input type="search" placeholder="Estrella, constelación o planeta" aria-label="Buscar objetos del cielo" autocomplete="off" data-search></label><div class="star-map-results" data-results></div><p data-search-status role="status"></p><button type="button" data-close-dialog>Cerrar</button></dialog>
<dialog class="star-map-dialog" data-date-dialog><h2>Fecha y hora</h2><form data-date-form><label>Fecha<input type="date" min="1900-01-02" max="2100-12-30" required data-date></label><label>Hora<input type="time" required data-clock></label><p data-date-error role="alert"></p><button type="submit">Aplicar</button><button type="button" data-close-dialog>Cancelar</button></form></dialog>
<dialog class="star-map-dialog" data-info-dialog><h2>Fondo del cielo</h2><div class="star-map-credits"><p>El fondo realista es una representación aproximada de un cielo despejado. Su luminosidad también atenúa las estrellas y la Vía Láctea.</p><p>Vía Láctea: NASA/Goddard Space Flight Center Scientific Visualization Studio · Gaia DR2: ESA/Gaia/DPAC.</p><p>Deep Star Maps 2020, fondo galáctico sin estrellas brillantes. Conversión sRGB y WebP 4096×2048 sin desenfoque; variante 2048×1024 para equipos limitados. Contiene estrellas débiles no resueltas.</p><p><a href="https://svs.gsfc.nasa.gov/4851/" target="_blank" rel="noopener noreferrer">Recurso y créditos NASA</a> · <a href="https://www.nasa.gov/nasa-brand-center/images-and-media/" target="_blank" rel="noopener noreferrer">Condiciones de uso</a> · <a href="assets/data/star-map/milky-way-nasa-NOTICE.txt">Procedencia y adaptación</a></p><p>Figuras adaptadas de Stellarium Modern 26.3, equipo Stellarium · <a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener noreferrer">CC BY-SA 4.0</a>. Anclas y centros adaptados para Aquellas Lunas. <a href="assets/data/star-map/constellations-NOTICE.txt">Aviso y procedencia</a>.</p><p>Efemérides: Astronomy Engine 2.1.19, Don Cross, MIT. Catálogo fijo de prueba: épocas mixtas y magnitudes estáticas. <a href="assets/data/star-map/catalog-NOTICE.txt">Fuentes y limitaciones del catálogo</a>.</p></div><button type="button" data-close-dialog>Cerrar</button></dialog>
<noscript><section class="card"><p>Activá JavaScript para explorar el mapa del cielo.</p></section></noscript>
<?php endif; ?></main>
<?php renderAstronomySiteFooter(); ?>
<?php if ($config['hasLocation']): ?><script src="<?= $h(versionedAssetUrl('assets/js/star-map-core.js')) ?>"></script><script src="<?= $h(versionedAssetUrl('assets/js/star-map-time.js')) ?>"></script><script src="<?= $h(versionedAssetUrl('assets/js/star-map-background.js')) ?>"></script><script src="<?= $h(versionedAssetUrl('assets/js/star-map.js')) ?>" defer></script><?php endif; ?>
</body></html>
