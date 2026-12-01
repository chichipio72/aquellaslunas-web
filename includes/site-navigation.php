<?php

declare(strict_types=1);

require_once __DIR__ . '/site-sections.php';

/** Stable destinations; tool membership, order and visibility always come from site_menu_*. */
function astronomyNavigationDestinations(): array
{
    return [
        'home' => ['label' => 'Inicio', 'icon' => 'home'],
        'events' => ['label' => 'Eventos', 'icon' => 'calendar'],
        'explore' => ['label' => 'Explorar', 'icon' => 'compass'],
        'configuration' => ['label' => 'Ajustes', 'icon' => 'settings'],
        'about' => ['label' => 'Sobre', 'icon' => 'info'],
    ];
}

function astronomyNavigationGroupUrl(string $groupId, string $rootPrefix = ''): string
{
    return astronomyInternalUrl($rootPrefix . ($groupId === 'home' ? 'index.php' : 'seccion.php?grupo=' . rawurlencode($groupId)));
}

function astronomyNavigationPrimaryGroup(?string $groupId): string
{
    return isset(astronomyNavigationDestinations()[$groupId ?? '']) ? $groupId : 'explore';
}

function astronomyNavigationGroupLabel(string $groupId): string
{
    return astronomyNavigationDestinations()[$groupId]['label']
        ?? astronomySiteMenuLoad()['groups'][$groupId]['label'] ?? 'Explorar';
}

function astronomyNavigationTools(?bool $adminContext = null): array
{
    return array_filter(astronomySiteSections($adminContext), static fn(array $section): bool =>
        $section['id'] !== 'home' && $section['menu_enabled'] === true);
}

function astronomyNavigationDefaultFavorites(): array
{
    return ['tonight', 'events', 'planner', 'interactive_moon', 'sun_moon'];
}

function astronomyNavigationIcon(string $icon): string
{
    $paths = [
        'home' => '<path d="m3 10 9-7 9 7v10H3zM9 20v-7h6v7"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18m-14 4h3m4 0h3"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="m16 8-3 5-5 3 3-5z"/>',
        'settings' => '<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="8" cy="6" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="10" cy="18" r="2"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-11v1"/>',
        'moon' => '<path d="M20 15a9 9 0 0 1-11-11A9 9 0 1 0 20 15Z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/>',
        'stars' => '<path d="m9 3 2 6 6 2-6 2-2 6-2-6-6-2 6-2zm10 12 1 3 3 1-3 1-1 3-1-3-3-1 3-1z"/>',
        'eclipse' => '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 0 0 16 9 9 0 0 1 0-16Z"/>',
        'camera' => '<path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="4"/>',
        'book' => '<path d="M12 5v16M3 3l9 2 9-2v16l-9 2-9-2z"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'music' => '<path d="M9 18V5l11-2v13M9 9l11-2"/><ellipse cx="6" cy="18" rx="3" ry="2"/><ellipse cx="17" cy="16" rx="3" ry="2"/>',
        'pin' => '<path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 0 1 14 0Z"/><circle cx="12" cy="10" r="2"/>',
        'bell' => '<path d="M4 17h16l-2-3V9a6 6 0 0 0-12 0v5zm6 3h4"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
    ];
    return '<svg class="navigation-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$icon] ?? $paths['compass']) . '</svg>';
}

function renderAstronomyNavigationCard(array $section, string $rootPrefix = ''): void
{
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $body = astronomyNavigationIcon($section['icon'] ?? 'compass')
        . '<span><strong>' . $escape($section['label']) . '</strong><small>' . $escape($section['description'] ?? '') . '</small></span>'
        . '<span class="navigation-card__arrow" aria-hidden="true">→</span>';
    if (($section['type'] ?? '') === 'install') {
        ?><button class="navigation-card" type="button" data-install-trigger data-install-source="menu" hidden><?= $body ?></button><?php
    } else {
        ?><a class="navigation-card" href="<?= $escape(astronomySiteSectionUrl($section['id'], $rootPrefix)) ?>"><?= $body ?></a><?php
    }
}

function renderAstronomyResponsiveNavigation(string $currentSectionId, string $rootPrefix = '', ?string $indexGroup = null, ?bool $adminContext = null): void
{
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $sections = astronomySiteSections($adminContext);
    $current = $sections[$currentSectionId] ?? null;
    $group = $indexGroup ?? ($currentSectionId === 'home' ? 'home' : ($current['group_id'] ?? 'explore'));
    $primaryGroup = astronomyNavigationPrimaryGroup($group);
    $tools = array_filter(astronomyNavigationTools($adminContext), static fn(array $tool): bool =>
        is_string($tool['url']) && $tool['id'] !== 'administration');
    $clientTools = [];
    foreach ($tools as $id => $tool) {
        $clientTools[$id] = ['label' => $tool['label'], 'url' => astronomySiteSectionUrl($id, $rootPrefix), 'icon' => $tool['icon']];
    }
    $defaultIds = array_values(array_filter(astronomyNavigationDefaultFavorites(), static fn(string $id): bool => isset($clientTools[$id])));
    $renderDefaults = static function () use ($defaultIds, $clientTools, $escape): void {
        foreach ($defaultIds as $id) {
            ?><a href="<?= $escape($clientTools[$id]['url']) ?>" data-favorite-id="<?= $escape($id) ?>"><?= astronomyNavigationIcon($clientTools[$id]['icon']) ?><span><?= $escape($clientTools[$id]['label']) ?></span></a><?php
        }
    };
    ?>
    <div class="responsive-navigation" data-site-navigation data-section="<?= $escape($currentSectionId) ?>" data-group="<?= $escape($primaryGroup) ?>" data-label="<?= $escape($indexGroup !== null ? astronomyNavigationGroupLabel($indexGroup) : ($current['label'] ?? 'Aquellas Lunas')) ?>">
        <nav class="primary-navigation" aria-label="Navegación principal" data-swipe-navigation-ignore>
            <?php foreach (astronomyNavigationDestinations() as $id => $destination): ?>
            <a href="<?= $escape(astronomyNavigationGroupUrl($id, $rootPrefix)) ?>" data-navigation-group="<?= $id ?>"<?= $id === $primaryGroup ? ' aria-current="' . ($indexGroup === $id || $currentSectionId === 'home' ? 'page' : 'true') . '"' : '' ?>><?= astronomyNavigationIcon($destination['icon']) ?><span><?= $destination['label'] ?></span></a>
            <?php endforeach; ?>
        </nav>
        <nav class="navigation-favorites" aria-label="Accesos favoritos" data-swipe-navigation-ignore>
            <div class="navigation-favorites__inline" data-favorites-links><?php $renderDefaults(); ?></div>
        </nav>
        <?php if ($indexGroup === null && $currentSectionId !== 'home'): ?>
        <div class="navigation-return container"><a href="<?= $escape(astronomyNavigationGroupUrl($group, $rootPrefix)) ?>" data-navigation-back>← Volver a <?= $escape(astronomyNavigationGroupLabel($group)) ?></a></div>
        <?php endif; ?>
        <?php if ($indexGroup === 'configuration'): ?>
        <dialog class="favorites-dialog" aria-labelledby="favorites-title" data-favorites-dialog>
            <div class="favorites-dialog__heading"><h2 id="favorites-title">Tus favoritos</h2><button type="button" class="navigation-control" data-favorites-close aria-label="Cerrar favoritos">×</button></div>
            <p id="favorites-help">Elegí hasta cinco herramientas y ordenalas. Tus elecciones aparecen primero; los predeterminados completan los lugares libres. Al quitar una elección, puede volver a aparecer como predeterminada.</p>
            <ol data-favorites-selected aria-describedby="favorites-help"></ol>
            <form data-favorites-add><label for="favorite-tool">Agregar una herramienta</label><div class="favorites-dialog__add"><select id="favorite-tool" name="tool"></select><button class="navigation-control" type="submit">Agregar</button></div></form>
            <p class="favorites-dialog__preview" data-favorites-preview></p>
            <p role="status" aria-live="polite" data-favorites-status></p>
            <button type="button" class="navigation-control" data-favorites-reset>Restablecer predeterminados</button>
        </dialog>
        <?php endif; ?>
        <?php foreach (array_unique(array_column($clientTools, 'icon')) as $icon): ?>
        <template data-navigation-tool-icon="<?= $escape($icon) ?>"><?= astronomyNavigationIcon($icon) ?></template>
        <?php endforeach; ?>
        <script type="application/json" data-navigation-catalog><?= json_encode(['tools' => $clientTools, 'defaults' => $defaultIds], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    </div>
    <script src="<?= $escape($rootPrefix . versionedAssetUrl('assets/js/site-navigation.js')) ?>" defer></script>
    <?php
}
