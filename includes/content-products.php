<?php
declare(strict_types=1);

const CONTENT_PRODUCT_LUNAS = 'aquellas-lunas';
const CONTENT_PRODUCT_CIELOS = 'aquellos-cielos';

function astronomyContentProducts(): array
{
    return [CONTENT_PRODUCT_LUNAS => 'Aquellas Lunas', CONTENT_PRODUCT_CIELOS => 'Aquellos Cielos'];
}

function astronomyContentProductsValid(mixed $products): bool
{
    if (!is_array($products) || !array_is_list($products)) return false;
    $seen = [];
    foreach ($products as $product) {
        if (!is_string($product) || !isset(astronomyContentProducts()[$product]) || isset($seen[$product])) return false;
        $seen[$product] = true;
    }
    return true;
}

/** Missing table is supported ONLY during the legacy AL rollout. Other SQL failures propagate. */
function astronomyContentPublicationMap(PDO $db, bool $required = false): ?array
{
    try {
        $rows = $db->query('SELECT articulo_id, aquellas_lunas, aquellos_cielos FROM contenido_articulos_publicacion')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        if (!$required && ($error->getCode() === '42S02' || str_contains($error->getMessage(), 'no such table: contenido_articulos_publicacion'))) {
            // Legacy rollout is allowed only until the migration is recorded. Losing the
            // publication table afterwards must fail closed, never expose AC-only rows.
            try {
                $record = $db->query("SELECT migration_id FROM application_schema_migrations WHERE migration_id = '20261121_content_products'")->fetchColumn();
            } catch (PDOException $ledgerError) {
                if ($ledgerError->getCode() !== '42S02' && !str_contains($ledgerError->getMessage(), 'no such table: application_schema_migrations')) throw $ledgerError;
                $record = false;
            }
            if ($record !== false) throw new RuntimeException('Publication schema lost after migration.');
            return null;
        }
        throw $error;
    }
    $map = [];
    foreach ($rows as $row) {
        $id = (int) $row['articulo_id'];
        if ($id < 1 || isset($map[$id]) || !in_array((string)$row['aquellas_lunas'], ['0','1'], true)
            || !in_array((string)$row['aquellos_cielos'], ['0','1'], true)) throw new RuntimeException('Invalid publication data.');
        $map[$id] = [];
        if ((int)$row['aquellas_lunas'] === 1) $map[$id][] = CONTENT_PRODUCT_LUNAS;
        if ((int)$row['aquellos_cielos'] === 1) $map[$id][] = CONTENT_PRODUCT_CIELOS;
    }
    // Do not turn missing publication rows into a valid empty or partial catalog.
    foreach ($db->query('SELECT id FROM contenido_articulos')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (!array_key_exists((int)$id, $map)) throw new RuntimeException('Incomplete publication assignments.');
    }
    return $map;
}

function astronomyContentArticleProducts(PDO $db, int $id): array
{
    $map = astronomyContentPublicationMap($db);
    return $map === null ? array_keys(astronomyContentProducts()) : ($map[$id] ?? throw new RuntimeException('Missing publication identity.'));
}

function astronomyContentPublicationSql(PDO $db, string $alias = 'a', string $product = CONTENT_PRODUCT_LUNAS): string
{
    if (!isset(astronomyContentProducts()[$product]) || !preg_match('/^[a-z]+$/D', $alias)) throw new InvalidArgumentException('Unknown editorial product.');
    $map = astronomyContentPublicationMap($db, $product === CONTENT_PRODUCT_CIELOS);
    if ($map === null) return '';
    $column = $product === CONTENT_PRODUCT_LUNAS ? 'aquellas_lunas' : 'aquellos_cielos';
    return " AND EXISTS (SELECT 1 FROM contenido_articulos_publicacion cp WHERE cp.articulo_id = $alias.id AND cp.$column = 1)";
}

function astronomyContentSaveProducts(PDO $db, int $id, array $products): void
{
    if (!astronomyContentProductsValid($products)) throw new InvalidArgumentException('Productos de publicación inválidos.');
    // Requires the migration and never provisions tables from an admin request.
    try {
        $db->prepare('DELETE FROM contenido_articulos_publicacion WHERE articulo_id = ?')->execute([$id]);
    } catch (PDOException $error) {
        if (($error->getCode() === '42S02' || str_contains($error->getMessage(), 'no such table: contenido_articulos_publicacion'))
            && count($products) === 2 && astronomyContentPublicationMap($db) === null) return;
        throw $error;
    }
    $db->prepare('INSERT INTO contenido_articulos_publicacion (articulo_id, aquellas_lunas, aquellos_cielos) VALUES (?, ?, ?)')
        ->execute([$id, (int)in_array(CONTENT_PRODUCT_LUNAS,$products,true), (int)in_array(CONTENT_PRODUCT_CIELOS,$products,true)]);
}
