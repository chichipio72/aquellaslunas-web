<?php

declare(strict_types=1);
require_once __DIR__ . '/../includes/site-navigation.php';

function navigationAssert(bool $value, string $message): void
{
    if (!$value) throw new RuntimeException($message);
}

// Request-local fixture: do not write to WEB_DB or run migrations against a shared database.
$groups = astronomySiteMenuDefaultGroups();
$groups['custom'] = ['id' => 'custom', 'label' => 'Experiencias', 'sort_order' => 50];
$assignments = [];
foreach (astronomySiteSectionCatalog() as $id => $definition) {
    if ($id === 'home') continue;
    $assignments[$id] = ['group_id' => 'events', 'sort_order' => 10, 'public_visible' => true, 'admin_visible' => true];
}
$assignments['planner']['group_id'] = 'explore';
$assignments['planner']['sort_order'] = 5;
$assignments['interactive_moon']['group_id'] = 'explore';
$assignments['interactive_moon']['sort_order'] = 10;
$assignments['gallery']['public_visible'] = false;
$assignments['today']['admin_visible'] = false;
$assignments['photography']['group_id'] = 'custom';
$cache = &astronomySiteMenuRuntimeCache();
$cache['menu'] = ['groups' => $groups, 'sections' => $assignments, 'source' => 'test'];

navigationAssert(array_keys(astronomyNavigationDestinations()) === ['home', 'events', 'explore', 'configuration', 'about'], 'Los cinco destinos estables cambiaron.');
navigationAssert(array_column(astronomyNavigationDestinations(), 'label') === ['Inicio', 'Eventos', 'Explorar', 'Ajustes', 'Sobre'], 'Nombres principales incorrectos.');
navigationAssert(astronomyNavigationDefaultFavorites() === ['tonight', 'events', 'planner', 'interactive_moon', 'sun_moon'], 'Orden de predeterminados incorrecto.');
navigationAssert(astronomyNavigationGroupUrl('home') === 'index.php', 'Inicio debe ir directamente a su contenido.');
navigationAssert(astronomyNavigationGroupUrl('explore', '../') === '../seccion.php?grupo=explore', 'Prefijo de subdirectorio incorrecto.');
$public = astronomyNavigationTools(false);
$admin = astronomyNavigationTools(true);
navigationAssert(!isset($public['gallery']) && isset($admin['gallery']), 'No se respeta la visibilidad pública/admin.');
navigationAssert(isset($public['today']) && !isset($admin['today']), 'No se respeta la visibilidad administrativa independiente.');
navigationAssert($public['planner']['group_id'] === 'explore', 'El traslado de Planificador no llega a navegación.');
$explore = array_filter($public, static fn(array $tool): bool => $tool['group_id'] === 'explore');
navigationAssert(array_keys($explore) === ['planner', 'interactive_moon'], 'El orden administrado no llega a las tarjetas.');
navigationAssert(astronomyNavigationPrimaryGroup('custom') === 'explore', 'Grupos adicionales inaccesibles.');
ob_start(); renderAstronomyResponsiveNavigation('planner', '../'); $html = ob_get_clean();
navigationAssert(str_contains($html, 'data-navigation-group="explore" aria-current="true"'), 'La herramienta trasladada no activa Explorar.');
navigationAssert(str_contains($html, '../seccion.php?grupo=explore'), 'El regreso no respeta el grupo actual.');
navigationAssert(!str_contains($html, 'data-favorite-id="administration"'), 'Administración no es una herramienta favorita.');
navigationAssert(!str_contains($html, '<details') && !str_contains($html, 'data-favorites-open'), 'La barra conserva un desplegable o un editor.');
navigationAssert(!str_contains($html, 'data-favorites-dialog'), 'La gestión se renderiza fuera de Ajustes.');
ob_start(); renderAstronomyResponsiveNavigation('', '', 'configuration'); $settings = ob_get_clean();
navigationAssert(str_contains($settings, 'data-favorites-dialog'), 'Ajustes perdió el editor de favoritos.');
navigationAssert(substr_count($html, 'data-favorites-links') === 1, 'Hay más de una lista de favoritos.');
navigationAssert(str_contains($html, 'data-navigation-tool-icon="') && str_contains($html, '<span>Planificador</span>'), 'Los favoritos perdieron el icono o el nombre.');

ob_start(); renderAstronomyNavigationCard($public['planner']); $card = ob_get_clean();
navigationAssert(str_contains($card, 'href="planificador.php"') && str_contains($card, '<svg') && str_contains($card, '<strong>Planificador</strong>') && str_contains($card, '<small>'), 'La tarjeta perdió URL o metadatos.');
ob_start(); renderAstronomyNavigationCard($public['install']); $install = ob_get_clean();
navigationAssert(str_contains($install, 'data-install-trigger data-install-source="menu"'), 'La instalación perdió su contrato progresivo.');
$unsafe = $public['planner'];
$unsafe['label'] = '<script>alert(1)</script>';
$unsafe['description'] = '<b>Descripción</b>';
ob_start(); renderAstronomyNavigationCard($unsafe); $escaped = ob_get_clean();
navigationAssert(!str_contains($escaped, '<script>') && str_contains($escaped, '&lt;b&gt;'), 'Metadatos editoriales sin escape.');
echo "site-navigation: ok (sin escrituras en base de datos)\n";
