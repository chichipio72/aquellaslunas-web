<?php
declare(strict_types=1);

require_once __DIR__ . '/content-products.php';
require_once __DIR__ . '/content-system.php';
require_once __DIR__ . '/content-widgets.php';
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/event-presentation.php';

const ASTRONOMY_CONTENT_EXPORT_SCHEMA = 1;

function astronomyContentExportJson(array $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/** One read-only database snapshot. No public loader's error-to-empty fallback is allowed here. */
function astronomyContentExportRead(PDO $connection, bool $enabled = true, int $schema = 1, string $product = CONTENT_PRODUCT_LUNAS, bool $withWidgets = false): array
{
    if($withWidgets&&($product!==CONTENT_PRODUCT_CIELOS||$schema!==2))throw new InvalidArgumentException('Widgets require the AC opt-in schema2 profile.');
    if (!isset(astronomyContentProducts()[$product])) throw new InvalidArgumentException('Unsupported product.');
    if (!in_array($schema, [1, 2], true)) throw new InvalidArgumentException('Unsupported content schema.');
    if ($connection->inTransaction()) {
        throw new RuntimeException('Export requires its own consistent read transaction.');
    }
    if ($connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $connection->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $connection->exec('SET TRANSACTION READ ONLY');
    }
    $connection->beginTransaction();
    try {
        if ($schema === 2) $connection->query('SELECT topic_id FROM contenido_articulos_topics LIMIT 0');
        $publications = astronomyContentPublicationMap($connection, $product === CONTENT_PRODUCT_CIELOS);
        $articles = [];
        if ($enabled) {
            foreach (astronomyContentDbListArticles($connection, $product) as $row) {
                if (!$row['visible']) {
                    continue;
                }
                $loaded = astronomyContentDbLoadArticleRaw($connection, $row['slug']);
                if ($loaded === null) {
                    throw new RuntimeException('Incomplete editorial snapshot.');
                }
                if ($product === CONTENT_PRODUCT_CIELOS && !in_array(CONTENT_PRODUCT_LUNAS, $publications[$loaded['metadata']['article_id']], true)) {
                    $loaded['metadata']['canonical_url'] = 'https://aquelloscielos.com.ar/contenido.php?slug=' . rawurlencode($row['slug']);
                }
                if ($schema === 2 && !astronomyContentTopicsValid($loaded['raw']['topics'])) throw new RuntimeException('Invalid published topics.');
                if ($product === CONTENT_PRODUCT_LUNAS && $schema === 2) $loaded['raw']['topics'] = array_values(array_filter($loaded['raw']['topics'], static fn($topic) => isset(astronomyContentTopics(false)[$topic])));
                if ($schema === 1) unset($loaded['raw']['topics']);
                $articles[] = $loaded;
            }
        }
        // Independently check completeness against root rows and publication assignments.
        // A faulty filter must not become a valid empty/partial replacement on Android.
        $expected = 0;
        if ($enabled) foreach ($connection->query('SELECT id, visible FROM contenido_articulos')->fetchAll(PDO::FETCH_ASSOC) as $root) {
            if ((int)$root['visible'] === 1 && ($publications === null || in_array($product, $publications[(int)$root['id']], true))) $expected++;
        }
        if (count($articles) !== $expected) throw new RuntimeException('Editorial publication selection is incomplete.');
        $snapshot = ['enabled' => $enabled, 'articles' => $articles] + ($schema === 2 ? [
            'schema' => 2, 'topics' => astronomyContentTopics($product === CONTENT_PRODUCT_CIELOS),
            'event_topic_rules' => astronomyContentEventTopicRules(),
            'supermoon_min_percent' => astronomySupermoonMinApparentSizePercent(),
        ] : []);
        if ($product === CONTENT_PRODUCT_CIELOS) {
            $snapshot['product'] = $product;
            $snapshot['publication_state'] = !$enabled ? 'disabled' : ($articles === [] ? 'empty' : 'published');
        }
        if($withWidgets){$snapshot['widget_contract_version']=1;$snapshot['widget_contract_hash']=hash_file('sha256',__DIR__.'/shared-widgets/widget-contract.php').hash_file('sha256',__DIR__.'/content-widgets.php');}
        $connection->commit();
        return $snapshot;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

/** Hash actual rows, including associations, rather than MAX(updated_at) or row counts. */
function astronomyContentExportRevision(array $snapshot): string
{
    $images = [];
    foreach (astronomyContentAvailableImages() as $image) {
        $path = ASTRONOMY_CONTENT_IMAGE_DIRECTORY . '/' . $image;
        $images[] = [$image, filesize($path), filemtime($path)];
    }
    return hash('sha256', astronomyContentExportJson([
        'schema' => ASTRONOMY_CONTENT_EXPORT_SCHEMA,
        'base' => aquellasLunasPublicBaseUrl() . '/',
        'renderer' => hash_file('sha256', __DIR__ . '/content-system.php'),
        'exporter' => hash_file('sha256', __FILE__),
        'images' => $images,
        'snapshot' => $snapshot,
    ]));
}

function astronomyContentExportMatches(string $header, string $revision): bool
{
    foreach (explode(',', $header) as $tag) {
        $tag = trim($tag);
        if ($tag === '*' || preg_replace('/^W\//', '', $tag) === '"' . $revision . '"') {
            return true;
        }
    }
    return false;
}

function astronomyContentExportImage(array $image): ?string
{
    return $image['url'] === null ? null : aquellasLunasPublicBaseUrl() . '/' . ltrim($image['url'], '/');
}

/** Snapshot schema v1. All IDs are original DB IDs; codes and ordered associations are preserved. */
function astronomyContentExportData(array $snapshot): array
{
    // The public page keeps its random missing-image fallback. Exports must be deterministic.
    $previous = $GLOBALS['astronomy_content_deterministic_images'] ?? false;
    $GLOBALS['astronomy_content_deterministic_images'] = true;
    try {
        $articles = []; $trivias = []; $facts = []; $slugs = [];
        foreach ($snapshot['articles'] as $loaded) {
            $raw = $loaded['raw'];
            $metadata = $loaded['metadata'];
            $slug = $metadata['slug'];
            $article = astronomyContentValidateArticle($slug, $raw, $slug . '.php');
            if (!$article['valid'] || !$article['visible'] || $metadata['article_id'] < 1 || isset($slugs[$slug])) {
                throw new RuntimeException('Invalid published article; snapshot is not complete.');
            }
            $id = $metadata['article_id'];
            $slugs[$slug] = $id;
            $triviaIds = []; $factIds = [];
            foreach ($raw['trivias'] as $index => $entry) {
                if (!$entry['visible']) { continue; }
                $trivia = astronomyContentValidateTrivia($entry, $slug, $index);
                if (!$trivia['valid'] || ($entry['_database_id'] ?? 0) < 1) { throw new RuntimeException('Invalid published trivia.'); }
                $options = [];
                foreach ($entry['opciones'] as $option) {
                    if (($option['_database_id'] ?? 0) < 1) { throw new RuntimeException('Missing option identity.'); }
                    $options[] = ['id' => $option['_database_id'], 'text' => $option['texto'],
                        'correct' => $option['_correct'], 'explanation' => $option['_explanation'], 'order' => $option['_orden']];
                }
                $triviaIds[] = $entry['_database_id'];
                $trivias[] = ['id' => $entry['_database_id'], 'code' => $entry['id'], 'article_id' => $id,
                    'question' => $entry['pregunta'], 'image_url' => astronomyContentExportImage($trivia['image']),
                    'order' => $entry['_orden'], 'options' => $options];
            }
            foreach ($raw['sabias_que'] as $index => $entry) {
                if (!$entry['visible']) { continue; }
                $fact = astronomyContentValidateFact($entry, $slug, $index);
                if (!$fact['valid'] || ($entry['_database_id'] ?? 0) < 1) { throw new RuntimeException('Invalid published fact.'); }
                $factIds[] = $entry['_database_id'];
                $facts[] = ['id' => $entry['_database_id'], 'code' => $entry['id'], 'article_id' => $id,
                    'title' => $entry['titulo'], 'body' => $entry['respuesta'], 'image_url' => astronomyContentExportImage($fact['image']), 'order' => $entry['_orden']];
            }
            $articles[] = ['id' => $id, 'slug' => $slug, 'content_version' => $raw['version'],
                'title' => $raw['titulo'], 'summary' => $raw['resumen'], 'updated_at' => $metadata['actualizado_en'],
                'canonical_url' => $metadata['canonical_url'] ?? aquellasLunasCanonicalUrl('/contenido.php?slug=' . rawurlencode($slug)),
                'image_url' => astronomyContentExportImage($article['image']),
                'image_position_x' => $article['image_position_x'], 'image_position_y' => $article['image_position_y'],
                'keywords' => $raw['palabras_clave'], 'related_slugs' => $raw['relaciones'],
                'trivia_ids' => $triviaIds, 'fact_ids' => $factIds,
                'body_html' => astronomyContentRenderMarkdown(astronomyContentArticleBodyMarkdown($raw['articulo']))];
        }
        if (($snapshot['schema'] ?? 1) === 2) {
            foreach ($articles as $index => &$entry) $entry['topics'] = $snapshot['articles'][$index]['raw']['topics'] ?? [];
            unset($entry);
        }
        if(isset($snapshot['widget_contract_version']))foreach($articles as $index=>&$entry){
            $entry['widgets']=array_values(array_filter(astronomyContentWidgetDescriptors($snapshot['articles'][$index]['raw']['articulo']),static fn($widget)=>($widget['kind']??'')==='interactive-widget'));
            foreach($entry['widgets'] as &$widget)if($widget['parameters']===[])$widget['parameters']=(object)[];unset($widget);
        }
        unset($entry);
        foreach ($articles as &$article) {
            $article['related_slugs'] = array_values(array_unique(array_filter($article['related_slugs'],
                static fn(string $slug): bool => isset($slugs[$slug]) && $slug !== $article['slug'])));
            $article['related_article_ids'] = array_map(static fn(string $slug): int => $slugs[$slug], $article['related_slugs']);
        }
        unset($article);
        return (isset($snapshot['widget_contract_version'])?['widget_contract_version'=>1]:[]) + (isset($snapshot['product']) ? ['product' => $snapshot['product'], 'publication_state' => $snapshot['publication_state']] : []) + (($snapshot['schema'] ?? 1) === 2 ? [
            'topics' => array_map(static fn($id, $label) => ['id' => $id, 'label' => $label], array_keys($snapshot['topics']), array_values($snapshot['topics'])),
            'event_topic_rules' => $snapshot['event_topic_rules'],
            'supermoon_rule' => ['type' => 'moon_phase', 'subtype' => 'full_moon', 'field' => 'details.apparent_size_percent', 'min_percent' => $snapshot['supermoon_min_percent'], 'topic' => 'moon.supermoon', 'priority' => 'before_event_topic_rules'],
        ] : []) + ['base_url' => aquellasLunasPublicBaseUrl() . '/', 'articles' => $articles, 'trivias' => $trivias, 'facts' => $facts,
            'counts' => ['articles' => count($articles), 'trivias' => count($trivias), 'facts' => count($facts),
                'options' => array_sum(array_map(static fn(array $t): int => count($t['options']), $trivias))]];
    } finally {
        $GLOBALS['astronomy_content_deterministic_images'] = $previous;
    }
}

function astronomyContentExportEncode(array $snapshot, ?string $revision = null): string
{
    $payload = astronomyContentExportJson(astronomyContentExportData($snapshot));
    return astronomyContentExportJson(['schema_version' => $snapshot['schema'] ?? ASTRONOMY_CONTENT_EXPORT_SCHEMA,
        'revision' => $revision ?? astronomyContentExportRevision($snapshot), 'complete' => true,
        'payload_sha256' => hash('sha256', $payload), 'payload' => base64_encode($payload)]);
}
