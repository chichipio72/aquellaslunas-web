<?php
declare(strict_types=1);

/** Stable editorial IDs. Extend this catalog without renaming published IDs. */
function astronomyContentTopics(bool $general = true): array
{
    return [
        'moon.phases' => 'Fases lunares',
        'moon.supermoon' => 'Superluna',
        'moon.apsis' => 'Perigeo y apogeo',
        'moon.nodes' => 'Nodos lunares',
        'moon.libration' => 'Libraciones',
        'moon.encounter' => 'Encuentros de la Luna',
        'moon.earthshine' => 'Luna fina y luz cenicienta',
        'moon.horizon' => 'La Luna al amanecer y al atardecer',
        'moon.eclipse.lunar' => 'Eclipses lunares',
        'moon.eclipse.solar' => 'Eclipses solares',
    ] + ($general ? [
        'astronomy.observation' => 'Observación del cielo',
        'astronomy.solar-system' => 'Sistema Solar',
        'astronomy.sun' => 'El Sol',
        'astronomy.stars' => 'Estrellas',
        'astronomy.double-stars' => 'Estrellas dobles y múltiples',
        'astronomy.clusters' => 'Cúmulos estelares',
        'astronomy.nebulae' => 'Nebulosas y remanentes',
        'astronomy.galaxies' => 'Galaxias',
        'astronomy.cosmology' => 'Universo y cosmología',
        'astronomy.meteors' => 'Meteoros y cometas',
    ] : []);
}

function astronomyContentTopicsValid(mixed $topics): bool
{
    if (!is_array($topics) || !array_is_list($topics)) return false;
    $catalog = astronomyContentTopics();
    foreach ($topics as $topic) {
        if (!is_string($topic) || !isset($catalog[$topic])) return false;
    }
    return count(array_unique($topics)) === count($topics);
}

/** Transitional read support until the additive migration has been deployed. */
function astronomyContentDbTopics(PDO $connection, int $articleId): array
{
    try {
        $statement = $connection->prepare('SELECT topic_id FROM contenido_articulos_topics WHERE articulo_id = :id ORDER BY topic_id');
        $statement->execute(['id' => $articleId]);
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $error) {
        if ($error->getCode() === '42S02' || str_contains($error->getMessage(), 'no such table: contenido_articulos_topics')) return [];
        throw $error;
    }
}

/** Rules use normalized event fields, never titles or keywords. Exported for Android. */
function astronomyContentEventTopicRules(): array
{
    return [
        ['type' => 'moon_phase', 'topic' => 'moon.phases'],
        ['type' => 'apsis', 'topic' => 'moon.apsis'],
        ['type' => 'lunar_nodes', 'topic' => 'moon.nodes'],
        ['type' => 'libration', 'topic' => 'moon.libration'],
        ['type' => 'conjunction', 'topic' => 'moon.encounter'],
        ['type' => 'earthshine', 'topic' => 'moon.earthshine'],
        ['type' => 'full_moon_observation', 'topic' => 'moon.horizon'],
        ['type' => 'moonrise', 'topic' => 'moon.horizon'],
        ['type' => 'moonset', 'topic' => 'moon.horizon'],
        ['type' => 'eclipse', 'subtype' => 'lunar_eclipse', 'topic' => 'moon.eclipse.lunar'],
        ['type' => 'eclipse', 'subtype' => 'solar_eclipse', 'topic' => 'moon.eclipse.solar'],
    ];
}

function astronomyContentEventTopic(array $event): ?string
{
    $size = $event['details']['apparent_size_percent'] ?? null;
    if (($event['type'] ?? '') === 'moon_phase' && ($event['subtype'] ?? '') === 'full_moon'
        && is_numeric($size) && is_finite((float) $size)) {
        require_once __DIR__ . '/event-presentation.php';
        if ((float) $size >= astronomySupermoonMinApparentSizePercent()) return 'moon.supermoon';
    }
    foreach (astronomyContentEventTopicRules() as $rule) {
        if (($event['type'] ?? '') === $rule['type']
            && (!isset($rule['subtype']) || ($event['subtype'] ?? '') === $rule['subtype'])) return $rule['topic'];
    }
    return null;
}

function astronomyContentTopicFilter(array $articles, string $topic): array
{
    return $topic === '' ? $articles : array_values(array_filter($articles,
        static fn(array $article): bool => in_array($topic, $article['raw']['topics'] ?? [], true)));
}

function astronomyContentTopicUrl(string $topic, string $query = ''): string
{
    $parameters = http_build_query(array_filter(['topic' => $topic, 'q' => $query], static fn($v) => $v !== ''), '', '&', PHP_QUERY_RFC3986);
    return astronomyInternalUrl('contenidos.php' . ($parameters === '' ? '' : '?' . $parameters));
}

/** Read only assigned, visible candidates; do not load the full catalog on Home. */
function astronomyContentAvailableTopicIds(PDO $connection): array
{
    $rows = $connection->query('SELECT DISTINCT a.slug FROM contenido_articulos a INNER JOIN contenido_articulos_topics t ON t.articulo_id = a.id WHERE a.visible = 1' . astronomyContentPublicationSql($connection) . ' ORDER BY a.slug')->fetchAll(PDO::FETCH_COLUMN);
    $available = [];
    foreach ($rows as $slug) {
        $loaded = astronomyContentDbLoadArticleRaw($connection, $slug);
        if ($loaded === null) continue;
        $article = astronomyContentValidateArticle($slug, $loaded['raw'], $slug . '.php');
        if (!$article['valid'] || !$article['visible']) continue;
        foreach ($loaded['raw']['topics'] as $topic) $available[$topic] = true;
    }
    return $available;
}

function astronomyContentEventTopicUrl(array $event): ?string
{
    $topic = astronomyContentEventTopic($event);
    if ($topic === null) return null;
    require_once __DIR__ . '/content-system.php';
    if (!isContentEnabled()) return null;
    static $available = null;
    if ($available === null) {
        $available = [];
        try {
            $available = astronomyContentAvailableTopicIds(getWebDatabaseConnection());
        } catch (Throwable $error) {
            error_log('Editorial topic links unavailable [' . get_class($error) . ']');
        }
    }
    return isset($available[$topic]) ? astronomyContentTopicUrl($topic) : null;
}

function renderAstronomyEventReadingLink(array $event, string $className = ''): void
{
    renderAstronomyReadingLink(astronomyContentEventTopicUrl($event), $className);
}

function renderAstronomyReadingLink(?string $url, string $className = ''): void
{
    if ($url === null) return;
    ?><a class="calendar-action context-action <?= htmlspecialchars($className, ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" aria-label="Leer sobre este fenómeno" title="Leer sobre este fenómeno"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M12 5C9 3 5 3 2 4v15c3-1 7-1 10 1 3-2 7-2 10-1V4c-3-1-7-1-10 1Zm0 0v15"/></svg><span class="context-action__label">Leer</span></a><?php
}
