<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/admin/contenidos/editor-core.php';

/** Reviewed editorial snapshot: [article ID, stable slug, before, after]. */
function contentTopicsConservativePlan(): array
{
    return [
        [1, 'eclipses-lunares', ['moon.eclipse.lunar', 'moon.nodes'], ['moon.eclipse.lunar']],
        [2, 'fases-de-la-luna', ['moon.horizon', 'moon.phases'], ['moon.phases']],
        [5, 'superluna', ['moon.apsis', 'moon.supermoon'], ['moon.apsis', 'moon.supermoon']],
        [31, 'por-que-vemos-la-luna-de-dia', ['moon.horizon', 'moon.phases'], ['moon.horizon']],
        [35, 'por-que-la-luna-y-el-sol-se-ven-del-mismo-tamano', ['moon.eclipse.solar'], []],
        [36, 'distintos-meses-lunares', ['moon.apsis', 'moon.nodes', 'moon.phases'], []],
        [38, 'que-es-la-luz-cenicienta', ['moon.earthshine'], ['moon.earthshine']],
        [40, 'por-que-la-luna-cambia-de-lugar', ['moon.encounter', 'moon.horizon'], ['moon.encounter']],
        [41, 'que-es-un-ciclo-de-saros', ['moon.eclipse.lunar', 'moon.eclipse.solar', 'moon.nodes'], []],
        [42, 'que-son-los-nodos-de-la-orbita-lunar', ['moon.eclipse.lunar', 'moon.eclipse.solar', 'moon.nodes'], ['moon.nodes']],
        [48, 'por-que-gira-la-linea-de-los-apsides-de-la-luna', ['moon.apsis'], ['moon.apsis']],
        [51, 'por-que-no-hay-eclipses-todos-los-meses', ['moon.eclipse.lunar', 'moon.eclipse.solar', 'moon.nodes'], ['moon.eclipse.lunar', 'moon.eclipse.solar']],
        [52, 'vemos-siempre-la-misma-cara-de-la-luna', ['moon.libration'], ['moon.libration']],
        [53, 'la-tierra-tambien-tiene-fases', ['moon.earthshine', 'moon.phases'], []],
        [55, 'como-se-produce-un-eclipse-solar', ['moon.eclipse.solar'], ['moon.eclipse.solar']],
        [56, 'por-que-pueden-pasar-varios-dias-sin-ver-la-luna', ['moon.earthshine', 'moon.horizon', 'moon.phases'], []],
        [64, 'nombres-de-las-lunas-llenas', ['moon.apsis', 'moon.eclipse.lunar', 'moon.phases', 'moon.supermoon'], []],
        [66, 'eje-de-rotacion-y-polos-de-la-luna', ['moon.libration'], []],
    ];
}

/** One-time editorial update. Never reseed or truncate the public list on reads. */
function runContentTopicsConservativeMigration(PDO $connection): void
{
    if ($connection->inTransaction()) throw new RuntimeException('La revisión requiere su propia transacción.');
    $plan = contentTopicsConservativePlan();
    $expected = []; $counts = [];
    foreach ($plan as [$id, $slug, $before, $after]) {
        if (!astronomyContentTopicsValid($after) || count($after) > 2) throw new RuntimeException('Plan editorial inválido.');
        foreach ($before as $topic) $expected[$id][] = $topic;
        foreach ($after as $topic) $counts[$topic] = ($counts[$topic] ?? 0) + 1;
    }
    if (max($counts) > 3) throw new RuntimeException('Demasiados artículos para un tema.');
    ksort($expected);
    $lock = $connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $connection->beginTransaction();
    try {
        $articles = $connection->query('SELECT id,slug FROM contenido_articulos ORDER BY id' . $lock)->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($plan as [$id, $slug]) {
            if (($articles[$id] ?? null) !== $slug) throw new RuntimeException('Cambió la identidad de un artículo revisado.');
        }
        $current = [];
        foreach ($connection->query('SELECT articulo_id,topic_id FROM contenido_articulos_topics ORDER BY articulo_id,topic_id' . $lock) as $row) {
            $current[(int) $row['articulo_id']][] = $row['topic_id'];
        }
        // Abort, rather than overwrite editorial changes made after review.
        if ($current !== $expected) throw new RuntimeException('Las asignaciones cambiaron desde la revisión; volver a revisarlas.');
        foreach ($plan as [$id, $slug, $before, $after]) contentEditorDbSaveTopics($connection, $id, $after);
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}
