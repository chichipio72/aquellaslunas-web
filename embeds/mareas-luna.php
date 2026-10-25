<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/asset-url.php';
require_once __DIR__ . '/../includes/favicon-links.php';
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store');
// Sin versión, preservar el significado de los tres pasos de URLs existentes.
$isVersionTwo = ($_GET['v'] ?? null) === '2';
$validSteps = $isVersionTwo ? ['1', '2', '3', '4'] : ['1', '2', '3'];
$step = is_string($_GET['step'] ?? null) && in_array($_GET['step'], $validSteps, true) ? (int) $_GET['step'] : 1;
if (!$isVersionTwo && $step > 1) $step++;

$steps = [
    1 => ['Atracción gravitatoria', 'La Luna atrae toda la Tierra hacia ella. Tomamos B como referencia: A tiene una aceleración menor en Δ y C, mayor en el mismo Δ. Las longitudes y diferencias están exageradas para verlas.', ['A = B − Δ · Menor →', 'B · Intermedia →', 'C = B + Δ · Mayor →']],
    2 => ['El baricentro Tierra–Luna', 'La Tierra y la Luna orbitan alrededor de un centro de masa común, llamado baricentro. Ese punto se encuentra dentro de la Tierra, pero desplazado hacia la Luna. Por eso la Tierra también experimenta una aceleración orbital. Para estudiar la deformación, restamos la aceleración del centro a la de cada región.', ['', '', '']],
    3 => ['Aceleración relativa', 'Restamos B a las tres aceleraciones. El centro es atraído más que A y menos que C: respecto del centro, quedan −Δ y +Δ, iguales y opuestas. La Luna sigue atrayendo ambos lados; no hay repulsión.', ['A − B = −Δ ←', 'B − B = 0', 'C − B = +Δ →']],
    4 => ['Deformación idealizada', 'En un océano global en equilibrio, el efecto diferencial redistribuiría el agua en dos abultamientos opuestos e iguales en el modelo de primer orden. La deformación está muy exagerada.', ['Abultamiento lejano', 'Centro terrestre', 'Abultamiento cercano']],
];
// IDs v=2 estables: el baricentro (2) es complementario; 1, 3 y 4 son el recorrido.
$mainStepNumbers = [1 => 1, 3 => 2, 4 => 3];
$previousStep = [1 => 1, 3 => 1, 4 => 3];
$nextStep = [1 => 3, 3 => 4, 4 => 4];
// Escala didáctica en unidades SVG, deliberadamente exagerada.
// La misma Δ dibuja las diferencias absolutas y los vectores relativos.
$referenceAcceleration = 52;
$accelerationDifference = 32;
$html = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>La Luna y las dos mareas altas</title>
    <?php renderFaviconLinks('../'); ?>
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/styles.css')) ?>">
    <link rel="stylesheet" href="<?= $html('../' . versionedAssetUrl('assets/css/lunar-widgets.css')) ?>">
</head>
<body class="lunar-widget lunar-widget--tides">
<main class="lunar-widget__frame tides-widget" data-tides-widget data-step="<?= $step ?>">
    <header><h1>La Luna y las dos mareas altas</h1><p>Una misma atracción, distinta en cada lado</p></header>
    <nav class="tides-widget__steps" aria-label="Pasos de la explicación" data-tides-static <?= $step === 2 ? 'hidden' : '' ?>>
        <?php foreach ($mainStepNumbers as $number => $displayNumber): $content = $steps[$number]; ?>
        <a href="?v=2&amp;step=<?= $number ?>" data-tides-step="<?= $number ?>" <?= $step === $number ? 'aria-current="step"' : '' ?>><?= $displayNumber ?>. <?= $html($content[0]) ?></a>
        <?php endforeach; ?>
    </nav>
    <svg class="tides-widget__diagram" viewBox="0 0 640 280" role="img" aria-labelledby="tides-title tides-desc">
        <title id="tides-title">Tierra y Luna: <?= $html($steps[$step][0]) ?></title>
        <desc id="tides-desc"><?= $step === 2 ? 'Ambos cuerpos orbitan alrededor del baricentro fijo dentro de la Tierra. El círculo pequeño marca la órbita del centro terrestre. La orientación terrestre permanece fija; distancia lunar comprimida.' : 'La Luna está a la derecha. A es el lado lejano, B el centro terrestre y C el lado cercano. Tamaños y distancia no están a escala.' ?></desc>
        <defs>
            <radialGradient id="tides-earth"><stop stop-color="#316d9a"/><stop offset="1" stop-color="#122e50"/></radialGradient>
            <radialGradient id="tides-moon"><stop stop-color="#dadde5"/><stop offset="1" stop-color="#7d8495"/></radialGradient>
            <marker id="tides-arrow" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="3.5" markerHeight="3.5" orient="auto-start-reverse"><path d="M0 0 L10 5 L0 10Z" fill="#f4d985"/></marker>
        </defs>
        <g data-tides-static <?= $step === 2 ? 'hidden' : '' ?>>
        <line x1="65" y1="140" x2="560" y2="140" stroke="#8393b0" stroke-opacity=".35" stroke-dasharray="5 6"/>
        <ellipse data-tides-ocean cx="260" cy="140" rx="145" ry="98" fill="#38bdf8" fill-opacity=".25" stroke="#77d6ff" stroke-width="2" <?= $step !== 4 ? 'hidden' : '' ?>/>
        <circle data-tides-earth cx="260" cy="140" r="88" fill="url(#tides-earth)" stroke="#6e9fc0" stroke-width="2"/>
        <circle data-tides-moon cx="560" cy="140" r="32" fill="url(#tides-moon)"/>
        <g fill="#657085" opacity=".4"><circle cx="550" cy="132" r="8"/><circle cx="570" cy="153" r="6"/><circle cx="568" cy="124" r="4"/></g>
        <g data-tides-layer="1" <?= $step !== 1 ? 'hidden' : '' ?> stroke="#f4d985" stroke-width="4" marker-end="url(#tides-arrow)">
            <line data-tides-arrow="far" x1="172" y1="140" x2="<?= 172 + $referenceAcceleration - $accelerationDifference ?>" y2="140"/>
            <line data-tides-arrow="center" x1="260" y1="140" x2="<?= 260 + $referenceAcceleration ?>" y2="140"/>
            <line data-tides-arrow="near" x1="348" y1="140" x2="<?= 348 + $referenceAcceleration + $accelerationDifference ?>" y2="140"/>
        </g>
        <g data-tides-layer="3" <?= $step !== 3 ? 'hidden' : '' ?> stroke="#f4d985" stroke-width="4" marker-end="url(#tides-arrow)">
            <line data-tides-arrow="far" x1="172" y1="140" x2="<?= 172 - $accelerationDifference ?>" y2="140"/>
            <line data-tides-arrow="near" x1="348" y1="140" x2="<?= 348 + $accelerationDifference ?>" y2="140"/>
        </g>
        <g fill="#fff"><circle cx="172" cy="140" r="4"/><circle cx="260" cy="140" r="4"/><circle cx="348" cy="140" r="4"/></g>
        <g class="tides-widget__svg-labels" text-anchor="middle"><text x="172" y="119">A</text><text x="260" y="119">B</text><text x="348" y="119">C</text><text x="260" y="262">Tierra</text><text x="560" y="199">Luna</text></g>
        </g>
        <g data-tides-layer="2" <?= $step !== 2 ? 'hidden' : '' ?> data-tides-orbit>
            <!-- Distancia lunar comprimida; radio terrestre y desplazamiento relativo
                 del baricentro conservan aproximadamente 4670 / 6371. -->
            <g fill="#8d9bb5"><circle cx="130" cy="45" r="2"/><circle cx="510" cy="225" r="2"/><circle cx="180" cy="235" r="2"/></g>
            <circle cx="320" cy="140" r="112" fill="none" stroke="#8393b0" stroke-dasharray="4 5"/>
            <line data-orbit-axis x1="282" y1="140" x2="432" y2="140" stroke="#8393b0" stroke-dasharray="4 5"/>
            <g data-orbit-ocean transform="translate(282 140) rotate(0)">
                <ellipse rx="66" ry="54" fill="#38bdf8" fill-opacity=".14" stroke="#77d6ff" stroke-opacity=".45" stroke-width="1.5"/>
            </g>
            <g data-orbit-earth transform="translate(282 140)">
                <circle r="52" fill="url(#tides-earth)" stroke="#6e9fc0" stroke-width="2"/>
                <path d="M-22 -18 L-10 -27 L3 -18 L-4 -6 L7 6 L-3 24 L-16 8Z" fill="#578c86" opacity=".65"/>
                <line x1="0" y1="-12" x2="0" y2="-42" stroke="#eef2ff" stroke-width="2"/>
                <g class="tides-widget__svg-labels" text-anchor="middle"><text x="0" y="-61">Tierra</text><text x="13" y="-31" font-size="17">N</text></g>
                <circle r="4" fill="#fff"/>
            </g>
            <circle cx="320" cy="140" r="38" fill="none" stroke="#9ee4ff" stroke-width="2" stroke-dasharray="3 4"/>
            <g data-orbit-moon transform="translate(432 140)">
                <circle r="14" fill="url(#tides-moon)"/>
                <text data-orbit-moon-label class="tides-widget__svg-labels" x="0" y="33" text-anchor="middle">Luna</text>
            </g>
            <path d="M320 133 L327 140 L320 147 L313 140Z" fill="#f4d985" stroke="#02050c" stroke-width="2"/>
            <text class="tides-widget__svg-labels" x="450" y="66" style="fill:#f4d985">◆ Baricentro</text>
            <text class="tides-widget__svg-labels" x="20" y="270" text-anchor="start" style="font-size:18px">Norte fijo · sin giro diario</text>
        </g>
    </svg>
    <div class="tides-widget__legend" data-tides-static <?= $step === 2 ? 'hidden' : '' ?>>
        <?php foreach (['A · Lado lejano', 'B · Centro', 'C · Lado cercano'] as $index => $label): ?>
        <div><strong><?= $label ?></strong><?php foreach ($steps as $number => $content): ?><span data-tides-layer="<?= $number ?>" <?= $step !== $number ? 'hidden' : '' ?>><?= $html($content[2][$index]) ?></span><?php endforeach; ?></div>
        <?php endforeach; ?>
    </div>
    <div class="tides-widget__legend" data-tides-layer="2" <?= $step !== 2 ? 'hidden' : '' ?>>
        <div><strong>● Centro terrestre</strong><span>Órbita pequeña</span></div>
        <div><strong>◆ Baricentro</strong><span>A ≈ 4.670 km del centro</span></div>
        <div><button type="button" data-orbit-toggle hidden aria-pressed="false">Reproducir</button><noscript>Esquema estático</noscript></div>
    </div>
    <section class="tides-widget__explanation" aria-live="polite" aria-atomic="true">
        <?php foreach ($steps as $number => $content): ?>
        <div data-tides-layer="<?= $number ?>" <?= $step !== $number ? 'hidden' : '' ?>><h2><?= isset($mainStepNumbers[$number]) ? $mainStepNumbers[$number] . '. ' : '' ?><?= $html($content[0]) ?></h2><p><?= $html($content[1]) ?></p></div>
        <?php endforeach; ?>
    </section>
    <nav class="tides-widget__navigation" aria-label="Avanzar o retroceder" data-tides-static <?= $step === 2 ? 'hidden' : '' ?>>
        <a href="?v=2&amp;step=<?= $previousStep[$step] ?? 1 ?>" data-tides-previous>← Anterior</a><span data-tides-counter>Paso <?= $mainStepNumbers[$step] ?? 1 ?> de 3</span><a href="?v=2&amp;step=<?= $nextStep[$step] ?? 1 ?>" data-tides-next>Siguiente →</a>
    </nav>
    <section class="tides-widget__explanation tides-widget__supplement" aria-label="Explicación complementaria">
        <div data-tides-static <?= $step === 2 ? 'hidden' : '' ?>>
            <h2>Otra forma de entender las mareas</h2>
            <p>La Tierra también se mueve alrededor del baricentro que comparte con la Luna. Mirá cómo ese movimiento ayuda a entender las aceleraciones relativas.</p>
            <a href="?v=2&amp;step=2" data-tides-complement>Ver animación del baricentro</a>
        </div>
        <div data-tides-layer="2" <?= $step !== 2 ? 'hidden' : '' ?>>
            <h2>El recorrido en tres pasos</h2>
            <p>Atracción, aceleración relativa y deformación idealizada.</p>
            <a href="?v=2&amp;step=1" data-tides-return>← Volver al recorrido principal</a>
        </div>
    </section>
    <footer><p data-tides-layer="2" <?= $step !== 2 ? 'hidden' : '' ?>>Órbitas circulares. Distancia lunar comprimida; sin escala. Se omite el giro diario.</p><p data-tides-static <?= $step === 2 ? 'hidden' : '' ?>>Tamaños, distancia y deformación no están a escala.</p><p>Modelo idealizado. Las mareas reales dependen también de los continentes, la profundidad oceánica, la rotación terrestre y la influencia del Sol.</p></footer>
</main>
<script src="<?= $html('../' . versionedAssetUrl('assets/js/lunar-tides-widget.js')) ?>" defer></script>
</body>
</html>
