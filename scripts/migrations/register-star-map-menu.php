<?php
declare(strict_types=1);
/** Additive, explicit installation step. Never run against the shared DB in local tests. */
function runStarMapMenuMigration(PDO $connection): void
{
    $existing = $connection->prepare('SELECT section_id FROM site_menu_sections WHERE section_id = :id');
    $existing->execute(['id' => 'star_map']);
    if ($existing->fetchColumn() !== false) return;
    $group = $connection->prepare('SELECT id FROM site_menu_groups WHERE id = :id');
    $group->execute(['id' => 'explore']);
    if ($group->fetchColumn() === false) throw new RuntimeException('El grupo Explorar no existe. Asigná el mapa desde la configuración del menú.');
    $next = $connection->query("SELECT COALESCE(MAX(sort_order),0)+10 FROM site_menu_sections WHERE group_id='explore'")->fetchColumn();
    $insert = $connection->prepare('INSERT INTO site_menu_sections (section_id,group_id,sort_order,public_visible,admin_visible) VALUES (:id,:group_id,:sort_order,1,1)');
    $insert->execute(['id' => 'star_map', 'group_id' => 'explore', 'sort_order' => (int) $next]);
}
