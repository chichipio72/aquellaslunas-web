<?php

declare(strict_types=1);

/** Additive: preserve all existing menu choices, including an explicitly hidden entry. */
function runAndroidAppMenuMigration(PDO $connection): void
{
    $existing = $connection->prepare('SELECT section_id FROM site_menu_sections WHERE section_id = :id');
    $existing->execute(['id' => 'android_app']);
    if ($existing->fetchColumn() !== false) return;
    $group = $connection->prepare('SELECT id FROM site_menu_groups WHERE id = :id');
    $group->execute(['id' => 'about']);
    if ($group->fetchColumn() === false) {
        throw new RuntimeException('Asigná App para Android a un grupo desde la configuración del menú.');
    }
    $next = $connection->query("SELECT COALESCE(MAX(sort_order),0)+10 FROM site_menu_sections WHERE group_id='about'")->fetchColumn();
    $insert = $connection->prepare('INSERT INTO site_menu_sections (section_id,group_id,sort_order,public_visible,admin_visible) VALUES (:id,:group_id,:sort_order,1,1)');
    $insert->execute(['id' => 'android_app', 'group_id' => 'about', 'sort_order' => (int) $next]);
}
