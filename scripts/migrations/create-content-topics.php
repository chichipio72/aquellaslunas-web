<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/web-database.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function runContentTopicsMigration(PDO $connection): void
{
    $connection->exec('CREATE TABLE IF NOT EXISTS contenido_articulos_topics (
        articulo_id BIGINT UNSIGNED NOT NULL,
        topic_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        PRIMARY KEY (articulo_id, topic_id), KEY idx_content_topic (topic_id, articulo_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // Guard IDs by verified slugs. This migration is registered once; never reseed on reads.
    $seeds = [
        [1, 'eclipses-lunares', ['moon.eclipse.lunar']],
        [2, 'fases-de-la-luna', ['moon.phases', 'moon.horizon']],
        [5, 'superluna', ['moon.supermoon', 'moon.apsis']],
        [31, 'por-que-vemos-la-luna-de-dia', ['moon.phases', 'moon.horizon']],
        [35, 'por-que-la-luna-y-el-sol-se-ven-del-mismo-tamano', ['moon.eclipse.solar']],
        [36, 'distintos-meses-lunares', ['moon.phases', 'moon.apsis', 'moon.nodes']],
        [38, 'que-es-la-luz-cenicienta', ['moon.earthshine']],
        [40, 'por-que-la-luna-cambia-de-lugar', ['moon.encounter', 'moon.horizon']],
        [41, 'que-es-un-ciclo-de-saros', ['moon.eclipse.lunar', 'moon.eclipse.solar', 'moon.nodes']],
        [42, 'que-son-los-nodos-de-la-orbita-lunar', ['moon.nodes', 'moon.eclipse.lunar', 'moon.eclipse.solar']],
        [48, 'por-que-gira-la-linea-de-los-apsides-de-la-luna', ['moon.apsis']],
        [51, 'por-que-no-hay-eclipses-todos-los-meses', ['moon.nodes', 'moon.eclipse.lunar', 'moon.eclipse.solar']],
        [52, 'vemos-siempre-la-misma-cara-de-la-luna', ['moon.libration']],
        [53, 'la-tierra-tambien-tiene-fases', ['moon.phases', 'moon.earthshine']],
        [55, 'como-se-produce-un-eclipse-solar', ['moon.eclipse.solar']],
        [56, 'por-que-pueden-pasar-varios-dias-sin-ver-la-luna', ['moon.phases', 'moon.earthshine', 'moon.horizon']],
        [64, 'nombres-de-las-lunas-llenas', ['moon.phases', 'moon.supermoon', 'moon.apsis', 'moon.eclipse.lunar']],
        [66, 'eje-de-rotacion-y-polos-de-la-luna', ['moon.libration']],
    ];
    $insert = $connection->prepare('INSERT IGNORE INTO contenido_articulos_topics (articulo_id, topic_id)
        SELECT id, :topic FROM contenido_articulos WHERE id = :id AND slug = :slug');
    foreach ($seeds as [$id, $slug, $topics]) {
        foreach ($topics as $topic) $insert->execute(['id' => $id, 'slug' => $slug, 'topic' => $topic]);
    }
}

// Direct hosting CLI entrypoint: use the same lock and ledger as the cron.
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (webDatabaseReadOnly()) {
        fwrite(STDERR, "La conexión es de sólo lectura. Ejecutá esta migración desde la terminal del hosting; no habilites escritura local sobre la base compartida.\n");
        exit(1);
    }
    require_once dirname(__DIR__, 2) . '/includes/scheduled-tasks.php';
    $lock = null;
    try {
        $lock = scheduledTaskAcquireLock();
        if ($lock === null) throw new RuntimeException('Otra instancia conserva el lock.');
        $connection = getWebDatabaseConnection();
        scheduledTaskBootstrap($connection);
        $registry = require __DIR__ . '/registry.php';
        $registry = array_values(array_filter($registry, static fn(array $entry): bool => $entry['id'] === '20261108_content_topics'));
        if (count($registry) !== 1) throw new RuntimeException('Falta el registro de la migración.');
        $result = scheduledTaskRunMigrations($connection, $registry);
        fwrite(STDOUT, $result['applied'] === [] ? "La migración de temas ya estaba aplicada.\n" : "Migración de temas aplicada y registrada.\n");
    } catch (Throwable $error) {
        fwrite(STDERR, "No se pudo aplicar la migración de temas [" . get_class($error) . "].\n");
        exit(1);
    } finally {
        if (is_resource($lock)) scheduledTaskReleaseLock($lock);
    }
}
