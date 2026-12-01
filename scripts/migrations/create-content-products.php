<?php
declare(strict_types=1);

/** Additive, registered manual migration. Must run under the scheduler lock after backup. */
function runContentProductsMigration(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS contenido_articulos_publicacion (
        articulo_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        aquellas_lunas TINYINT UNSIGNED NOT NULL DEFAULT 0,
        aquellos_cielos TINYINT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $db->exec('INSERT INTO contenido_articulos_publicacion (articulo_id, aquellas_lunas, aquellos_cielos)
        SELECT a.id, 1, 1 FROM contenido_articulos a
        LEFT JOIN contenido_articulos_publicacion p ON p.articulo_id = a.id WHERE p.articulo_id IS NULL');
}
