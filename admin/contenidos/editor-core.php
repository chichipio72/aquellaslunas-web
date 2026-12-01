<?php

require_once __DIR__ . '/../../includes/content-system.php';
require_once __DIR__ . '/../../includes/web-database.php';

require_once __DIR__ . '/identity-core.php';
require_once __DIR__ . '/package-widgets.php';

const CONTENT_EDITOR_CSRF_KEY = 'content_editor_csrf';
const CONTENT_PACKAGE_FORMAT_VERSION = 1;
const CONTENT_REVIEW_FORMAT_VERSION = 1;

/**
 * @return array{version: int, articulos: array<int, array{slug: string, titulo: string, visible: bool, resumen: string, palabras_clave: array<int, string>, relaciones: array<int, string>}>}
 */
function contentEditorDbReviewExport(PDO $connection): array
{
    $statement = $connection->query(
        'SELECT id, slug, titulo, visible, resumen FROM contenido_articulos ORDER BY titulo ASC, slug ASC'
    );
    $words = $connection->prepare(
        'SELECT palabra_clave FROM contenido_articulos_palabras_clave WHERE articulo_id = :id ORDER BY orden ASC, palabra_clave ASC'
    );
    $relations = $connection->prepare(
        'SELECT slug_relacionado FROM contenido_articulos_relaciones WHERE articulo_id = :id ORDER BY orden ASC, slug_relacionado ASC'
    );
    $publicationMap = astronomyContentPublicationMap($connection);
    $articles = [];
    foreach ($statement as $row) {
        $articleId = (int) $row['id'];
        $words->execute(['id' => $articleId]);
        $relations->execute(['id' => $articleId]);
        $articles[] = [
            'slug' => (string) $row['slug'],
            'titulo' => (string) $row['titulo'],
            'visible' => (int) $row['visible'] === 1,
            'resumen' => (string) $row['resumen'],
            'products' => ($publicationMap === null ? array_keys(astronomyContentProducts()) : $publicationMap[$articleId]),
            'topics' => astronomyContentDbTopics($connection, $articleId),
            'palabras_clave' => array_map('strval', $words->fetchAll(PDO::FETCH_COLUMN)),
            'relaciones' => array_map('strval', $relations->fetchAll(PDO::FETCH_COLUMN)),
        ];
    }
    return ['version' => CONTENT_REVIEW_FORMAT_VERSION, 'articulos' => $articles];
}

function contentEditorReviewJson(PDO $connection): string
{
    $json = json_encode(
        contentEditorDbReviewExport($connection),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    if (!is_string($json)) {
        throw new RuntimeException('No se pudo generar el JSON de revisión editorial.');
    }
    return $json . "\n";
}

/** @return array<int, string>|null */
function contentEditorReviewStringList($value): ?array
{
    if (!is_array($value) || !array_is_list($value)) {
        return null;
    }
    $result = [];
    $seen = [];
    foreach ($value as $item) {
        if (!is_string($item)) {
            return null;
        }
        $item = trim($item);
        if ($item === '' || isset($seen[$item])) {
            continue;
        }
        $seen[$item] = true;
        $result[] = $item;
    }
    return $result;
}

/** @return array<int, string>|null */
function contentEditorReviewRelationList($value, array &$duplicates): ?array
{
    $duplicates = [];
    if (!is_array($value) || !array_is_list($value)) {
        return null;
    }
    $result = [];
    $seen = [];
    foreach ($value as $item) {
        if (!is_string($item)) {
            return null;
        }
        $item = trim($item);
        if ($item === '') {
            continue;
        }
        if (isset($seen[$item])) {
            $duplicates[] = $item;
            continue;
        }
        $seen[$item] = true;
        $result[] = $item;
    }
    return $result;
}

/**
 * @return array{valid: bool, errors: array<int, array{field: string, message: string}>, changes: array<int, array>, summary: array}
 */
function contentEditorDbPreviewReview(PDO $connection, string $json): array
{
    $errors = [];
    try {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        return ['valid' => false, 'errors' => [astronomyContentError('json', 'El JSON no es válido: ' . $exception->getMessage())], 'changes' => [], 'summary' => []];
    }
    if (!is_array($decoded) || array_is_list($decoded)) {
        $errors[] = astronomyContentError('json', 'La raíz debe ser un objeto JSON.');
    }
    if (($decoded['version'] ?? null) !== CONTENT_REVIEW_FORMAT_VERSION) {
        $errors[] = astronomyContentError('version', 'La versión de formato no está soportada. Se esperaba la versión ' . CONTENT_REVIEW_FORMAT_VERSION . '.');
    }
    if (!isset($decoded['articulos']) || !is_array($decoded['articulos']) || !array_is_list($decoded['articulos'])) {
        $errors[] = astronomyContentError('articulos', 'articulos debe ser un array.');
    }
    $rootKeys = is_array($decoded) ? array_diff(array_keys($decoded), ['version', 'articulos']) : [];
    if ($rootKeys !== []) {
        $errors[] = astronomyContentError('json', 'La raíz contiene campos no admitidos: ' . implode(', ', $rootKeys) . '.');
    }
    if ($errors !== []) {
        return ['valid' => false, 'errors' => $errors, 'changes' => [], 'summary' => []];
    }

    $catalog = [];
    foreach (contentEditorDbReviewExport($connection)['articulos'] as $article) {
        $catalog[$article['slug']] = $article;
    }
    $allowed = ['slug', 'titulo', 'visible', 'resumen', 'palabras_clave', 'relaciones', 'topics', 'products'];
    $seenSlugs = [];
    $changes = [];
    $missing = [];
    $unchanged = 0;
    $wordsAdded = $wordsRemoved = $relationsAdded = $relationsRemoved = 0;
    foreach ($decoded['articulos'] as $index => $article) {
        $field = 'articulos.' . $index;
        if (!is_array($article) || array_is_list($article)) {
            $errors[] = astronomyContentError($field, 'Cada artículo debe ser un objeto.');
            continue;
        }
        $unknown = array_diff(array_keys($article), $allowed);
        if ($unknown !== []) {
            $errors[] = astronomyContentError($field, 'Contiene campos no admitidos: ' . implode(', ', $unknown) . '.');
        }
        $slug = $article['slug'] ?? null;
        if (!is_string($slug) || trim($slug) === '') {
            $errors[] = astronomyContentError($field . '.slug', 'slug debe ser un string no vacío.');
            continue;
        }
        $slug = trim($slug);
        if (isset($seenSlugs[$slug])) {
            $errors[] = astronomyContentError($field . '.slug', 'El slug está repetido en el archivo.');
            continue;
        }
        $seenSlugs[$slug] = true;
        $newWords = contentEditorReviewStringList($article['palabras_clave'] ?? null);
        $relationDuplicates = [];
        $newRelations = contentEditorReviewRelationList($article['relaciones'] ?? null, $relationDuplicates);
        if ($newWords === null) {
            $errors[] = astronomyContentError($field . '.palabras_clave', 'Debe ser un array de strings.');
        }
        if ($newRelations === null) {
            $errors[] = astronomyContentError($field . '.relaciones', 'Debe ser un array de strings.');
        }
        foreach ($relationDuplicates as $duplicate) {
            $errors[] = astronomyContentError($field . '.relaciones', 'La relación “' . $duplicate . '” está duplicada.');
        }
        if (!isset($catalog[$slug])) {
            $missing[] = $slug;
            $errors[] = astronomyContentError($field . '.slug', 'No existe un artículo con el slug “' . $slug . '”.');
            continue;
        }
        if ($newWords === null || $newRelations === null) {
            continue;
        }
        foreach ($newRelations as $relationIndex => $relatedSlug) {
            if ($relatedSlug === $slug) {
                $errors[] = astronomyContentError($field . '.relaciones.' . $relationIndex, 'No se permite relacionar un artículo consigo mismo.');
            } elseif (!isset($catalog[$relatedSlug])) {
                $errors[] = astronomyContentError($field . '.relaciones.' . $relationIndex, 'No existe un artículo con el slug relacionado “' . $relatedSlug . '”.');
            }
        }
        if ($errors !== []) {
            continue;
        }
        $current = $catalog[$slug];
        $newProducts = $article['products'] ?? $current['products'];
        if (array_key_exists('products', $article) && !astronomyContentProductsValid($article['products'])) {
            $errors[] = astronomyContentError($field . '.products', 'Productos de publicación inválidos.');
            continue;
        }
        $newTopics = $article['topics'] ?? $current['topics'];
        if (array_key_exists('topics', $article) && !astronomyContentTopicsValid($article['topics'])) {
            $errors[] = astronomyContentError($field . '.topics', 'Debe ser una lista de identificadores únicos del catálogo de temas.');
            continue;
        }
        if ($current['palabras_clave'] === $newWords && $current['relaciones'] === $newRelations && $current['topics'] === $newTopics && $current['products'] === $newProducts) {
            $unchanged++;
            continue;
        }
        $addedWords = array_values(array_diff($newWords, $current['palabras_clave']));
        $removedWords = array_values(array_diff($current['palabras_clave'], $newWords));
        $addedRelations = array_values(array_diff($newRelations, $current['relaciones']));
        $removedRelations = array_values(array_diff($current['relaciones'], $newRelations));
        $wordsAdded += count($addedWords);
        $wordsRemoved += count($removedWords);
        $relationsAdded += count($addedRelations);
        $relationsRemoved += count($removedRelations);
        $changes[] = [
            'slug' => $slug,
            'topics' => array_key_exists('topics', $article) ? $newTopics : null,
            'products' => array_key_exists('products', $article) && $newProducts !== $current['products'] ? $newProducts : null,
            'products_agregados' => array_values(array_diff($newProducts,$current['products'])),
            'products_eliminados' => array_values(array_diff($current['products'],$newProducts)),
            'topics_agregados' => array_values(array_diff($newTopics, $current['topics'])),
            'topics_eliminados' => array_values(array_diff($current['topics'], $newTopics)),
            'palabras_clave' => $newWords,
            'relaciones' => $newRelations,
            'palabras_agregadas' => $addedWords,
            'palabras_eliminadas' => $removedWords,
            'relaciones_agregadas' => $addedRelations,
            'relaciones_eliminadas' => $removedRelations,
        ];
    }
    return [
        'valid' => $errors === [],
        'errors' => $errors,
        'changes' => $changes,
        'summary' => [
            'encontrados' => count($decoded['articulos']) - count($missing),
            'sin_cambios' => $unchanged,
            'modificados' => count($changes),
            'slugs_inexistentes' => $missing,
            'palabras_agregadas' => $wordsAdded,
            'palabras_eliminadas' => $wordsRemoved,
            'relaciones_agregadas' => $relationsAdded,
            'relaciones_eliminadas' => $relationsRemoved,
        ],
    ];
}

function contentEditorDbApplyReview(PDO $connection, string $json): array
{
    $preview = contentEditorDbPreviewReview($connection, $json);
    if (!$preview['valid']) {
        return ['applied' => false, 'errors' => $preview['errors'], 'summary' => $preview['summary']];
    }
    try {
        $connection->beginTransaction();
        foreach ($preview['changes'] as $change) {
            $articleId = contentEditorDbFindArticleIdBySlug($connection, $change['slug']);
            if ($articleId === null) {
                throw new RuntimeException('El artículo ' . $change['slug'] . ' dejó de existir antes de confirmar.');
            }
            $connection->prepare('DELETE FROM contenido_articulos_palabras_clave WHERE articulo_id = :id')->execute(['id' => $articleId]);
            $connection->prepare('DELETE FROM contenido_articulos_relaciones WHERE articulo_id = :id')->execute(['id' => $articleId]);
            contentEditorDbInsertWords($connection, $articleId, $change['palabras_clave']);
            contentEditorDbInsertRelations($connection, $articleId, $change['relaciones']);
            if ($change['products'] !== null) astronomyContentSaveProducts($connection, $articleId, $change['products']);
            if ($change['topics'] !== null) contentEditorDbSaveTopics($connection, $articleId, $change['topics']);
        }
        $connection->commit();
        return ['applied' => true, 'errors' => [], 'summary' => $preview['summary']];
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        return ['applied' => false, 'errors' => [astronomyContentError('mysql', 'No se aplicó ningún cambio. Detalle: ' . $exception->getMessage())], 'summary' => $preview['summary']];
    }
}

/**
 * @return array<int, array{slug: string, titulo: string, resumen: string, visible: bool, has_main_image: bool, actualizado_en: string, trivias_count: int, sabias_que_count: int}>
 */
function contentEditorDbListArticles(PDO $connection): array
{
    $statement = $connection->query(
        'SELECT '
        . 'a.slug, a.titulo, a.resumen, a.visible, a.imagen_principal, '
        . 'DATE_FORMAT(a.actualizado_en, "%Y-%m-%d %H:%i:%s") AS actualizado_en, '
        . 'COALESCE(t.cantidad, 0) AS trivias_count, '
        . 'COALESCE(s.cantidad, 0) AS sabias_que_count '
        . 'FROM contenido_articulos a '
        . 'LEFT JOIN (SELECT articulo_id, COUNT(*) AS cantidad FROM contenido_trivias GROUP BY articulo_id) t ON t.articulo_id = a.id '
        . 'LEFT JOIN (SELECT articulo_id, COUNT(*) AS cantidad FROM contenido_sabias_que GROUP BY articulo_id) s ON s.articulo_id = a.id '
        . 'ORDER BY a.slug ASC'
    );
    $articles = [];
    foreach ($statement as $row) {
        $articles[] = [
            'slug' => (string) $row['slug'],
            'titulo' => (string) $row['titulo'],
            'resumen' => (string) $row['resumen'],
            'visible' => ((int) $row['visible']) === 1,
            'has_main_image' => trim((string) ($row['imagen_principal'] ?? '')) !== '',
            'actualizado_en' => (string) $row['actualizado_en'],
            'trivias_count' => (int) $row['trivias_count'],
            'sabias_que_count' => (int) $row['sabias_que_count'],
        ];
    }
    return $articles;
}

function contentEditorDbSetArticleVisibility(PDO $connection, string $slug, bool $visible): bool
{
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
        return false;
    }
    $statement = $connection->prepare('UPDATE contenido_articulos SET visible = :visible WHERE slug = :slug');
    $statement->execute(['visible' => $visible ? 1 : 0, 'slug' => $slug]);
    return $statement->rowCount() === 1;
}

/**
 * @return array<int, array{field: string, message: string}>
 */
function contentEditorDbGlobalWarnings(PDO $connection): array
{
    $warnings = [];
    $checks = [
        'contenido_trivias' => 'SELECT COUNT(*) FROM contenido_trivias t LEFT JOIN contenido_articulos a ON a.id = t.articulo_id WHERE a.id IS NULL',
        'contenido_sabias_que' => 'SELECT COUNT(*) FROM contenido_sabias_que s LEFT JOIN contenido_articulos a ON a.id = s.articulo_id WHERE a.id IS NULL',
        'contenido_trivia_opciones' => 'SELECT COUNT(*) FROM contenido_trivia_opciones o LEFT JOIN contenido_trivias t ON t.id = o.trivia_id WHERE t.id IS NULL',
    ];
    foreach ($checks as $field => $sql) {
        $count = (int) $connection->query($sql)->fetchColumn();
        if ($count > 0) {
            $warnings[] = astronomyContentError($field, 'Se detectaron ' . $count . ' registros huérfanos.');
        }
    }
    return $warnings;
}

/**
 * @return array{raw: array, metadata: array{slug: string, actualizado_en: string}, warnings: array<int, array{field: string, message: string}>}|null
 */
function contentEditorDbLoadArticleRaw(PDO $connection, string $slug, array|false|null $publicationMap = false): ?array
{
    $articleStatement = $connection->prepare(
        'SELECT id, slug, version, visible, titulo, resumen, markdown, imagen_principal, '
        . 'DATE_FORMAT(actualizado_en, "%Y-%m-%d %H:%i:%s") AS actualizado_en '
        . 'FROM contenido_articulos WHERE slug = :slug LIMIT 1'
    );
    $articleStatement->execute(['slug' => $slug]);
    $article = $articleStatement->fetch();
    if (!is_array($article)) {
        return null;
    }
    $articleId = (int) $article['id'];
    if ($publicationMap === false) $publicationMap = astronomyContentPublicationMap($connection);

    $wordsStatement = $connection->prepare(
        'SELECT palabra_clave FROM contenido_articulos_palabras_clave WHERE articulo_id = :articulo_id ORDER BY orden ASC, palabra_clave ASC'
    );
    $wordsStatement->execute(['articulo_id' => $articleId]);
    $palabrasClave = array_map(static fn(array $row): string => (string) $row['palabra_clave'], $wordsStatement->fetchAll());

    $relationsStatement = $connection->prepare(
        'SELECT slug_relacionado FROM contenido_articulos_relaciones WHERE articulo_id = :articulo_id ORDER BY orden ASC, slug_relacionado ASC'
    );
    $relationsStatement->execute(['articulo_id' => $articleId]);
    $relaciones = array_map(static fn(array $row): string => (string) $row['slug_relacionado'], $relationsStatement->fetchAll());

    $triviaStatement = $connection->prepare(
        'SELECT id, codigo, pregunta, imagen, visible, orden FROM contenido_trivias WHERE articulo_id = :articulo_id ORDER BY orden ASC, id ASC'
    );
    $triviaStatement->execute(['articulo_id' => $articleId]);
    $triviaRows = $triviaStatement->fetchAll();

    $optionStatement = $connection->prepare(
        'SELECT id, texto, correcta, explicacion, orden FROM contenido_trivia_opciones WHERE trivia_id = :trivia_id ORDER BY orden ASC, id ASC'
    );
    $trivias = [];
    foreach ($triviaRows as $triviaRow) {
        $triviaId = (int) $triviaRow['id'];
        $optionStatement->execute(['trivia_id' => $triviaId]);
        $optionRows = $optionStatement->fetchAll();
        $options = [];
        foreach ($optionRows as $optionRow) {
            $option = ['texto' => (string) $optionRow['texto'], '_database_id' => (int)$optionRow['id']];
            if ((int) $optionRow['correcta'] === 1) {
                $option['explicacion'] = $optionRow['explicacion'] !== null ? (string) $optionRow['explicacion'] : '';
            }
            $options[] = $option;
        }
        $trivias[] = [
            'id' => (string) $triviaRow['codigo'],
            '_database_id' => (int)$triviaRow['id'],
            'visible' => ((int) $triviaRow['visible']) === 1,
            'pregunta' => (string) $triviaRow['pregunta'],
            'imagen' => contentEditorNullableText($triviaRow['imagen'] ?? null),
            'opciones' => $options,
            '_orden' => (int) $triviaRow['orden'],
        ];
    }

    $factStatement = $connection->prepare(
        'SELECT id, codigo, frase, detalle, imagen, visible, orden FROM contenido_sabias_que WHERE articulo_id = :articulo_id ORDER BY orden ASC, id ASC'
    );
    $factStatement->execute(['articulo_id' => $articleId]);
    $factRows = $factStatement->fetchAll();
    $sabiasQue = [];
    foreach ($factRows as $factRow) {
        $sabiasQue[] = [
            'id' => (string) $factRow['codigo'],
            '_database_id' => (int)$factRow['id'],
            'visible' => ((int) $factRow['visible']) === 1,
            'titulo' => (string) $factRow['frase'],
            'respuesta' => (string) $factRow['detalle'],
            'imagen' => contentEditorNullableText($factRow['imagen'] ?? null),
            '_orden' => (int) $factRow['orden'],
        ];
    }

    $raw = [
        'version' => (int) $article['version'],
        'visible' => ((int) $article['visible']) === 1,
        'imagen' => contentEditorNullableText($article['imagen_principal'] ?? null),
        'imagen_posicion_x' => 50,
        'imagen_posicion_y' => 50,
        'titulo' => (string) $article['titulo'],
        'resumen' => (string) $article['resumen'],
        'products' => ($publicationMap === null ? array_keys(astronomyContentProducts()) : $publicationMap[$articleId]),
            'topics' => astronomyContentDbTopics($connection, $articleId),
        'palabras_clave' => $palabrasClave,
        'relaciones' => $relaciones,
        'sabias_que' => $sabiasQue,
        'trivias' => $trivias,
        'articulo' => (string) $article['markdown'],
    ];

    if ($publicationMap === null) unset($raw['products']);
    $warnings = contentEditorDbValidateLoadedArticle($slug, $raw);

    return [
        'raw' => $raw,
        'metadata' => [
            'slug' => (string) $article['slug'],
            'actualizado_en' => (string) $article['actualizado_en'],
        ],
        'warnings' => $warnings,
    ];
}

/**
 * @return array<int, array{field: string, message: string}>
 */
function contentEditorDbValidateLoadedArticle(string $slug, array $raw): array
{
    $warnings = [];

    $article = astronomyContentValidateArticle($slug, $raw, $slug . '.php');
    foreach ($article['errors'] as $error) {
        $warnings[] = astronomyContentError((string) ($error['field'] ?? 'contenido'), (string) ($error['message'] ?? 'Error'));
    }

    $triviaIds = [];
    foreach (array_values(is_array($raw['trivias'] ?? null) ? $raw['trivias'] : []) as $index => $triviaRaw) {
        $trivia = astronomyContentValidateTrivia($triviaRaw, $slug, $index);
        foreach ($trivia['errors'] as $error) {
            $warnings[] = astronomyContentError((string) ($error['field'] ?? 'trivia'), (string) ($error['message'] ?? 'Error'));
        }

        $correctCount = 0;
        foreach (is_array($triviaRaw['opciones'] ?? null) ? $triviaRaw['opciones'] : [] as $option) {
            if (is_array($option) && array_key_exists('explicacion', $option)) {
                $correctCount++;
            }
        }
        if ($correctCount !== 1) {
            $warnings[] = astronomyContentError(
                'trivias.' . $index . '.opciones',
                'La trivia debe tener exactamente una opción correcta y actualmente tiene ' . $correctCount . '.'
            );
        }
        $triviaIds[(string) ($triviaRaw['id'] ?? '')] = true;

        if (array_key_exists('_orden', $triviaRaw) && (int) $triviaRaw['_orden'] !== $index) {
            $warnings[] = astronomyContentError(
                'trivias.' . $index . '._orden',
                'El orden guardado en base de datos no coincide con la posición actual (' . (int) $triviaRaw['_orden'] . ' vs ' . $index . ').'
            );
        }
        foreach (array_values(is_array($triviaRaw['opciones'] ?? null) ? $triviaRaw['opciones'] : []) as $optionIndex => $option) {
            if (is_array($option) && array_key_exists('_orden', $option) && (int) $option['_orden'] !== $optionIndex) {
                $warnings[] = astronomyContentError(
                    'trivias.' . $index . '.opciones.' . $optionIndex . '._orden',
                    'El orden de opciones no coincide con la posición actual.'
                );
            }
        }
    }

    foreach (array_values(is_array($raw['sabias_que'] ?? null) ? $raw['sabias_que'] : []) as $index => $factRaw) {
        $fact = astronomyContentValidateFact($factRaw, $slug, $index);
        foreach ($fact['errors'] as $error) {
            $warnings[] = astronomyContentError((string) ($error['field'] ?? 'sabias_que'), (string) ($error['message'] ?? 'Error'));
        }
        if (array_key_exists('_orden', $factRaw) && (int) $factRaw['_orden'] !== $index) {
            $warnings[] = astronomyContentError(
                'sabias_que.' . $index . '._orden',
                'El orden guardado en base de datos no coincide con la posición actual (' . (int) $factRaw['_orden'] . ' vs ' . $index . ').'
            );
        }
    }

    $components = astronomyContentMarkdownComponents((string) ($raw['articulo'] ?? ''));
    foreach ($components as $index => $component) {
        if (($component['type'] ?? '') !== 'trivia' || !is_array($component['attributes'] ?? null)) {
            continue;
        }
        $componentTriviaId = (string) ($component['attributes']['id'] ?? '');
        if (!isset($triviaIds[$componentTriviaId])) {
            $warnings[] = astronomyContentError(
                'articulo.componentes.' . $index,
                'El Markdown referencia la trivia “' . $componentTriviaId . '” pero no existe en la base para este artículo.'
            );
        }
    }

    array_walk_recursive($raw, static function ($value, $field) use (&$warnings): void {
        if (!is_string($value)) {
            return;
        }
        $isValidUtf8 = function_exists('mb_check_encoding')
            ? mb_check_encoding($value, 'UTF-8')
            : preg_match('//u', $value) === 1;
        if (!$isValidUtf8) {
            $warnings[] = astronomyContentError((string) $field, 'El valor contiene bytes fuera de UTF-8.');
        }
    });

    return $warnings;
}

function contentEditorEmptyArticle(): array
{
    return [
        'version' => 1,
        'visible' => false,
        'imagen' => null,
        'imagen_posicion_x' => 50,
        'imagen_posicion_y' => 50,
        'titulo' => '',
        'resumen' => '',
        'products' => array_keys(astronomyContentProducts()),
        'topics' => [],
        'palabras_clave' => [],
        'relaciones' => [],
        'sabias_que' => [],
        'trivias' => [],
        'articulo' => "# Título\n",
    ];
}

function contentEditorLines($value): array
{
    if (is_array($value)) {
        return array_values(array_filter(array_map('trim', $value), static fn(string $line): bool => $line !== ''));
    }
    $lines = preg_split('/\R/', (string) $value) ?: [];
    return array_values(array_filter(array_map('trim', $lines), static fn(string $line): bool => $line !== ''));
}

function contentEditorNullableText($value): ?string
{
    $text = trim((string) $value);
    return $text === '' ? null : $text;
}

function contentEditorImageGallery(?string $imageDirectory = null): array
{
    $imageDirectory ??= ASTRONOMY_CONTENT_IMAGE_DIRECTORY;
    $gallery = [];
    foreach (astronomyContentAvailableImages($imageDirectory) as $filename) {
        $size = @getimagesize($imageDirectory . '/' . $filename);
        $gallery[] = [
            'filename' => $filename,
            'url' => ASTRONOMY_CONTENT_IMAGE_URL_PREFIX . rawurlencode($filename),
            'width' => is_array($size) ? (int) $size[0] : 0,
            'height' => is_array($size) ? (int) $size[1] : 0,
            'hero_compatible' => is_array($size) && astronomyContentImageHasHeroAspectRatio((int) $size[0], (int) $size[1]),
            'vertical' => is_array($size) && (int) $size[1] > (int) $size[0],
            'format_label' => is_array($size) && astronomyContentImageHasHeroAspectRatio((int) $size[0], (int) $size[1])
                ? '16:9'
                : (is_array($size) && $size[0] > $size[1]
                    ? 'Horizontal'
                    : (is_array($size) && $size[0] === $size[1] ? 'Cuadrada' : 'Vertical')),
        ];
    }
    return $gallery;
}

function contentEditorImageRequiresFocalPoint(int $width, int $height): bool
{
    if ($width <= 0 || $height <= 0) {
        return false;
    }
    return !astronomyContentImageHasHeroAspectRatio($width, $height);
}

function contentEditorCatalogArticleIssues(array $catalog, string $slug, string $kind): array
{
    $key = $kind === 'warnings' ? 'warnings' : 'errors';
    $issues = $catalog['articles'][$slug][$key] ?? [];
    foreach (array_merge($catalog['trivias'] ?? [], $catalog['facts'] ?? []) as $entry) {
        if (($entry['source_slug'] ?? null) === $slug) {
            $issues = array_merge($issues, $entry[$key] ?? []);
        }
    }
    return $issues;
}

function contentEditorArticleStatus(array $catalog, string $slug): array
{
    $errors = contentEditorCatalogArticleIssues($catalog, $slug, 'errors');
    $warnings = contentEditorCatalogArticleIssues($catalog, $slug, 'warnings');
    return [
        'state' => $errors !== [] ? 'invalid' : ($warnings !== [] ? 'warning' : 'valid'),
        'errors' => $errors,
        'warnings' => $warnings,
    ];
}

function contentEditorArticleIsReadable(array $article): bool
{
    return ($article['valid'] ?? false) === true && ($article['visible'] ?? false) === true;
}

function contentEditorNormalizePost(array $post): array
{
    $raw = [
        'version' => filter_var($post['version'] ?? null, FILTER_VALIDATE_INT),
        'visible' => isset($post['visible']),
        'imagen' => contentEditorNullableText($post['imagen'] ?? null),
        'imagen_posicion_x' => astronomyContentImagePosition($post['imagen_posicion_x'] ?? 50),
        'imagen_posicion_y' => astronomyContentImagePosition($post['imagen_posicion_y'] ?? 50),
        'titulo' => trim((string) ($post['titulo'] ?? '')),
        'resumen' => trim((string) ($post['resumen'] ?? '')),
        'products' => $post['products'] ?? [],
        'topics' => $post['topics'] ?? [],
        'palabras_clave' => contentEditorLines($post['palabras_clave'] ?? ''),
        'relaciones' => contentEditorLines($post['relaciones'] ?? ''),
        'sabias_que' => [],
        'trivias' => [],
        'articulo' => rtrim((string) ($post['articulo'] ?? '')) . "\n",
    ];

    foreach (array_values(is_array($post['trivias'] ?? null) ? $post['trivias'] : []) as $trivia) {
        if (!is_array($trivia)) {
            continue;
        }
        $correctIndex = filter_var($trivia['correct_option'] ?? null, FILTER_VALIDATE_INT);
        $options = [];
        foreach ((is_array($trivia['opciones'] ?? null) ? $trivia['opciones'] : []) as $index => $option) {
            $option = is_array($option) ? $option : [];
            $normalized = ['texto' => trim((string) ($option['texto'] ?? '')), '_database_id' => $option['_database_id'] ?? null];
            if ($correctIndex !== false && $correctIndex === (int) $index) {
                $normalized['explicacion'] = trim((string) ($trivia['explicacion'] ?? ''));
            }
            $options[] = $normalized;
        }
        $raw['trivias'][] = [
            'id' => trim((string) ($trivia['id'] ?? '')),
            '_database_id' => $trivia['_database_id'] ?? null,
            'visible' => isset($trivia['visible']),
            'pregunta' => trim((string) ($trivia['pregunta'] ?? '')),
            'imagen' => contentEditorNullableText($trivia['imagen'] ?? null),
            'opciones' => $options,
        ];
    }

    foreach (array_values(is_array($post['sabias_que'] ?? null) ? $post['sabias_que'] : []) as $fact) {
        if (!is_array($fact)) {
            continue;
        }
        $raw['sabias_que'][] = [
            'id' => trim((string) ($fact['id'] ?? '')),
            '_database_id' => $fact['_database_id'] ?? null,
            'visible' => isset($fact['visible']),
            'titulo' => trim((string) ($fact['titulo'] ?? '')),
            'respuesta' => trim((string) ($fact['respuesta'] ?? '')),
            'imagen' => contentEditorNullableText($fact['imagen'] ?? null),
        ];
    }
    // Forms opened before product controls existed must preserve their assignments.
    if (!array_key_exists('products', $post) && ($post['products_present'] ?? null) !== '1') unset($raw['products']);
    return $raw;
}

function contentEditorExportValue($value, int $level = 1): string
{
    if (is_string($value)) {
        return var_export($value, true);
    }
    if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
        return var_export($value, true);
    }
    if (!is_array($value)) {
        throw new InvalidArgumentException('El contenido contiene un valor no serializable.');
    }
    if ($value === []) {
        return '[]';
    }
    $indent = str_repeat('    ', $level);
    $closing = str_repeat('    ', $level - 1);
    $isList = array_is_list($value);
    $lines = [];
    foreach ($value as $key => $entry) {
        $prefix = $isList ? '' : var_export((string) $key, true) . ' => ';
        $lines[] = $indent . $prefix . contentEditorExportValue($entry, $level + 1) . ',';
    }
    return "[\n" . implode("\n", $lines) . "\n" . $closing . ']';
}

function contentEditorSerialize(array $raw): string
{
    foreach (['trivias', 'sabias_que'] as $collection) {
        foreach (is_array($raw[$collection] ?? null) ? $raw[$collection] : [] as $index => $entry) {
            if (is_array($entry)) {
                unset($entry['referencia']);
                $raw[$collection][$index] = $entry;
            }
        }
    }
    $markdown = rtrim((string) ($raw['articulo'] ?? ''));
    if (preg_match('/^MD;?$/m', $markdown) === 1) {
        throw new InvalidArgumentException('El artículo contiene una línea reservada “MD” que impide usar el heredoc.');
    }
    $orderedKeys = ['version', 'visible', 'imagen', 'imagen_posicion_x', 'imagen_posicion_y', 'titulo', 'resumen', 'palabras_clave', 'relaciones', 'sabias_que', 'trivias'];
    $lines = ["<?php", '', 'return ['];
    foreach ($orderedKeys as $key) {
        $lines[] = '    ' . var_export($key, true) . ' => ' . contentEditorExportValue($raw[$key] ?? null, 2) . ',';
        $lines[] = '';
    }
    $lines[] = "    'articulo' => <<<'MD'";
    $lines[] = $markdown;
    $lines[] = 'MD,';
    $lines[] = '';
    $lines[] = '];';
    return implode("\n", $lines) . "\n";
}

function contentEditorValidateSelectedImages(array $raw, ?string $imageDirectory = null): array
{
    $available = array_fill_keys(astronomyContentAvailableImages($imageDirectory), true);
    $errors = [];
    $check = static function ($value, string $field) use (&$errors, $available): void {
        if ($value === null) {
            return;
        }
        if (!is_string($value) || !isset($available[$value])) {
            $errors[] = astronomyContentError($field, 'La imagen seleccionada no pertenece a la galería disponible.');
        }
    };
    $check($raw['imagen'] ?? null, 'imagen');
    foreach (is_array($raw['trivias'] ?? null) ? $raw['trivias'] : [] as $index => $trivia) {
        $check(is_array($trivia) ? ($trivia['imagen'] ?? null) : null, 'trivias.' . $index . '.imagen');
    }
    foreach (is_array($raw['sabias_que'] ?? null) ? $raw['sabias_que'] : [] as $index => $fact) {
        $check(is_array($fact) ? ($fact['imagen'] ?? null) : null, 'sabias_que.' . $index . '.imagen');
    }
    return $errors;
}

function contentEditorSession(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }
    return session_start();
}

function contentEditorCsrfToken(): string
{
    contentEditorSession();
    if (!isset($_SESSION[CONTENT_EDITOR_CSRF_KEY])) {
        $_SESSION[CONTENT_EDITOR_CSRF_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CONTENT_EDITOR_CSRF_KEY];
}

function contentEditorCsrfValid($token): bool
{
    contentEditorSession();
    return is_string($token)
        && isset($_SESSION[CONTENT_EDITOR_CSRF_KEY])
        && hash_equals($_SESSION[CONTENT_EDITOR_CSRF_KEY], $token);
}

/**
 * @return array{saved: bool, slug: string, errors: array<int, array{field: string, message: string}>}
 */
function contentEditorDbSaveArticle(PDO $connection, string $originalSlug, string $slug, array $raw, bool $isNew): array
{
    $slug = trim($slug);
    $originalSlug = trim($originalSlug);
    $errors = contentEditorValidateDbCandidate($slug, $raw);
    $errors = array_merge($errors, contentEditorDbValidateRelations(
        $connection,
        $slug,
        is_array($raw['relaciones'] ?? null) ? $raw['relaciones'] : [],
        $isNew ? null : $originalSlug
    ));
    if (!$isNew && $originalSlug === '') {
        $errors[] = astronomyContentError('original_slug', 'Falta el slug original para actualizar el artículo.');
    }

    if ($errors !== []) {
        return ['saved' => false, 'slug' => $slug, 'errors' => $errors];
    }

    $articleId = null;
    if ($isNew) {
        if (contentEditorDbSlugExists($connection, $slug)) {
            return ['saved' => false, 'slug' => $slug, 'errors' => [astronomyContentError('slug', 'Ya existe un artículo con ese slug.')]];
        }
    } else {
        $articleId = contentEditorDbFindArticleIdBySlug($connection, $originalSlug);
        if ($articleId === null) {
            return ['saved' => false, 'slug' => $slug, 'errors' => [astronomyContentError('slug', 'El artículo original no existe.')]];
        }
        if ($slug !== $originalSlug && contentEditorDbSlugExists($connection, $slug)) {
            return ['saved' => false, 'slug' => $slug, 'errors' => [astronomyContentError('slug', 'Ya existe un artículo con ese slug.')]];
        }
    }

    try {
        $connection->beginTransaction();

        if ($isNew) {
            $insert = $connection->prepare(
                'INSERT INTO contenido_articulos (slug, version, visible, titulo, resumen, markdown, imagen_principal) '
                . 'VALUES (:slug, :version, :visible, :titulo, :resumen, :markdown, :imagen_principal)'
            );
            $insert->execute([
                'slug' => $slug,
                'version' => (int) $raw['version'],
                'visible' => ($raw['visible'] ?? false) ? 1 : 0,
                'titulo' => (string) $raw['titulo'],
                'resumen' => (string) $raw['resumen'],
                'markdown' => (string) $raw['articulo'],
                'imagen_principal' => contentEditorNullableText($raw['imagen'] ?? null),
            ]);
            $articleId = (int) $connection->lastInsertId();
        } else {
            $update = $connection->prepare(
                'UPDATE contenido_articulos '
                . 'SET slug = :slug, version = :version, visible = :visible, titulo = :titulo, resumen = :resumen, markdown = :markdown, imagen_principal = :imagen_principal '
                . 'WHERE id = :id'
            );
            $update->execute([
                'id' => $articleId,
                'slug' => $slug,
                'version' => (int) $raw['version'],
                'visible' => ($raw['visible'] ?? false) ? 1 : 0,
                'titulo' => (string) $raw['titulo'],
                'resumen' => (string) $raw['resumen'],
                'markdown' => (string) $raw['articulo'],
                'imagen_principal' => contentEditorNullableText($raw['imagen'] ?? null),
            ]);
            $connection->prepare('DELETE FROM contenido_articulos_palabras_clave WHERE articulo_id = ?')->execute([$articleId]);
            $connection->prepare('DELETE FROM contenido_articulos_relaciones WHERE articulo_id = ?')->execute([$articleId]);
        }

        if (array_key_exists('products', $raw)) {
            astronomyContentSaveProducts($connection, (int)$articleId, $raw['products']);
        } elseif ($isNew) {
            // Historical packages retain their original AL publication and are shared with AC.
            try { $connection->query('SELECT articulo_id FROM contenido_articulos_publicacion LIMIT 0');
                astronomyContentSaveProducts($connection, (int)$articleId, array_keys(astronomyContentProducts()));
            } catch (PDOException $error) {
                if ($error->getCode() !== '42S02' && !str_contains($error->getMessage(), 'no such table: contenido_articulos_publicacion')) throw $error;
            }
        }
        if (array_key_exists('topics', $raw)) contentEditorDbSaveTopics($connection, (int) $articleId, $raw['topics']);
        contentEditorDbInsertWords($connection, (int) $articleId, is_array($raw['palabras_clave'] ?? null) ? $raw['palabras_clave'] : []);
        contentEditorDbInsertRelations($connection, (int) $articleId, is_array($raw['relaciones'] ?? null) ? $raw['relaciones'] : []);
        contentEditorDbSyncCollections($connection, (int)$articleId, $raw['trivias'] ?? [], $raw['sabias_que'] ?? []);

        $connection->commit();
        return ['saved' => true, 'slug' => $slug, 'errors' => []];
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        return [
            'saved' => false,
            'slug' => $slug,
            'errors' => [astronomyContentError('mysql', 'No se pudo guardar en MySQL. Detalle: ' . $exception->getMessage())],
        ];
    }
}

/** @return array<int, array{field:string,message:string}> */
function contentEditorDbValidateRelations(PDO $connection, string $sourceSlug, array $relations, ?string $originalSlug = null): array
{
    $errors = [];
    $seen = [];
    $exists = $connection->prepare('SELECT 1 FROM contenido_articulos WHERE slug = :slug LIMIT 1');
    foreach (array_values($relations) as $index => $relatedSlug) {
        $relatedSlug = trim((string) $relatedSlug);
        $field = 'relaciones.' . $index;
        if ($relatedSlug === $sourceSlug || ($originalSlug !== null && $relatedSlug === $originalSlug)) {
            $errors[] = astronomyContentError($field, 'No se permite relacionar un artículo consigo mismo.');
            continue;
        }
        if (isset($seen[$relatedSlug])) {
            $errors[] = astronomyContentError($field, 'La relación está duplicada.');
            continue;
        }
        $seen[$relatedSlug] = true;
        $exists->execute(['slug' => $relatedSlug]);
        if ($exists->fetchColumn() === false) {
            $errors[] = astronomyContentError($field, 'No existe un artículo con el slug “' . $relatedSlug . '”.');
        }
    }
    return $errors;
}

/**
 * @return array<int, array{field: string, message: string}>
 */
function contentEditorValidateDbCandidate(string $slug, array $raw): array
{
    $errors = [];
    if (array_key_exists('products', $raw) && !astronomyContentProductsValid($raw['products'])) {
        $errors[] = astronomyContentError('products', 'Productos de publicación inválidos.');
    }

    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
        $errors[] = astronomyContentError('slug', 'El slug debe usar minúsculas, números y guiones.');
    }

    $version = filter_var($raw['version'] ?? null, FILTER_VALIDATE_INT);
    if ($version === false || (int) $version < 1) {
        $errors[] = astronomyContentError('version', 'La versión debe ser un entero mayor o igual a 1.');
    }

    $articleValidationRaw = $raw;
    $articleValidationRaw['version'] = 1;
    $article = astronomyContentValidateArticle($slug, $articleValidationRaw, $slug . '.php');
    foreach (($article['errors'] ?? []) as $error) {
        if (($error['field'] ?? '') === 'version') {
            continue;
        }
        $errors[] = astronomyContentError((string) ($error['field'] ?? 'contenido'), (string) ($error['message'] ?? 'Error de contenido.'));
    }

    $errors = array_merge($errors, contentEditorValidateSelectedImages($raw));

    foreach (array_values(is_array($raw['trivias'] ?? null) ? $raw['trivias'] : []) as $index => $triviaRaw) {
        $trivia = astronomyContentValidateTrivia($triviaRaw, $slug, $index);
        foreach (($trivia['errors'] ?? []) as $error) {
            $errors[] = astronomyContentError((string) ($error['field'] ?? 'trivias.' . $index), (string) ($error['message'] ?? 'Error en la trivia.'));
        }

        $correctCount = 0;
        foreach (is_array($triviaRaw['opciones'] ?? null) ? $triviaRaw['opciones'] : [] as $option) {
            if (is_array($option) && array_key_exists('explicacion', $option)) {
                $correctCount++;
            }
        }
        if ($correctCount !== 1) {
            $errors[] = astronomyContentError(
                'trivias.' . $index . '.opciones',
                'La trivia debe tener exactamente una opción correcta y actualmente tiene ' . $correctCount . '.'
            );
        }
    }

    foreach (array_values(is_array($raw['sabias_que'] ?? null) ? $raw['sabias_que'] : []) as $index => $factRaw) {
        $fact = astronomyContentValidateFact($factRaw, $slug, $index);
        foreach (($fact['errors'] ?? []) as $error) {
            $errors[] = astronomyContentError((string) ($error['field'] ?? 'sabias_que.' . $index), (string) ($error['message'] ?? 'Error en el bloque “Sabías que…”.'));
        }
    }

    array_walk_recursive($raw, static function ($value, $field) use (&$errors): void {
        if (!is_string($value)) {
            return;
        }
        $isValidUtf8 = function_exists('mb_check_encoding')
            ? mb_check_encoding($value, 'UTF-8')
            : preg_match('//u', $value) === 1;
        if (!$isValidUtf8) {
            $errors[] = astronomyContentError((string) $field, 'El valor contiene bytes fuera de UTF-8.');
        }
    });

    return $errors;
}

function contentEditorDbFindArticleIdBySlug(PDO $connection, string $slug): ?int
{
    $statement = $connection->prepare('SELECT id FROM contenido_articulos WHERE slug = :slug LIMIT 1');
    $statement->execute(['slug' => $slug]);
    $articleId = $statement->fetchColumn();
    return $articleId === false ? null : (int) $articleId;
}

function contentEditorDbSlugExists(PDO $connection, string $slug): bool
{
    return contentEditorDbFindArticleIdBySlug($connection, $slug) !== null;
}

function contentEditorDbDeleteArticleCollections(PDO $connection, int $articleId): void
{
    $listTrivias = $connection->prepare('SELECT id FROM contenido_trivias WHERE articulo_id = :articulo_id');
    $listTrivias->execute(['articulo_id' => $articleId]);

    $deleteOptions = $connection->prepare('DELETE FROM contenido_trivia_opciones WHERE trivia_id = :trivia_id');
    foreach ($listTrivias->fetchAll(PDO::FETCH_COLUMN) as $triviaId) {
        $deleteOptions->execute(['trivia_id' => (int) $triviaId]);
    }

    $connection->prepare('DELETE FROM contenido_trivias WHERE articulo_id = :articulo_id')->execute(['articulo_id' => $articleId]);
    $connection->prepare('DELETE FROM contenido_sabias_que WHERE articulo_id = :articulo_id')->execute(['articulo_id' => $articleId]);
    $connection->prepare('DELETE FROM contenido_articulos_palabras_clave WHERE articulo_id = :articulo_id')->execute(['articulo_id' => $articleId]);
    $connection->prepare('DELETE FROM contenido_articulos_relaciones WHERE articulo_id = :articulo_id')->execute(['articulo_id' => $articleId]);
}

function contentEditorDbSaveTopics(PDO $connection, int $articleId, array $topics): void
{
    if (!astronomyContentTopicsValid($topics)) throw new InvalidArgumentException('Temas inválidos.');
    $connection->prepare('DELETE FROM contenido_articulos_topics WHERE articulo_id = :id')->execute(['id' => $articleId]);
    $statement = $connection->prepare('INSERT INTO contenido_articulos_topics (articulo_id, topic_id) VALUES (:id, :topic)');
    foreach ($topics as $topic) $statement->execute(['id' => $articleId, 'topic' => $topic]);
}

function contentEditorDbInsertWords(PDO $connection, int $articleId, array $words): void
{
    if ($words === []) {
        return;
    }
    $insert = $connection->prepare(
        'INSERT INTO contenido_articulos_palabras_clave (articulo_id, palabra_clave, orden) '
        . 'VALUES (:articulo_id, :palabra_clave, :orden)'
    );
    foreach (array_values($words) as $index => $word) {
        $insert->execute([
            'articulo_id' => $articleId,
            'palabra_clave' => (string) $word,
            'orden' => $index,
        ]);
    }
}

function contentEditorDbInsertRelations(PDO $connection, int $articleId, array $relations): void
{
    if ($relations === []) {
        return;
    }
    $insert = $connection->prepare(
        'INSERT INTO contenido_articulos_relaciones (articulo_id, slug_relacionado, orden) '
        . 'VALUES (:articulo_id, :slug_relacionado, :orden)'
    );
    foreach (array_values($relations) as $index => $relatedSlug) {
        $insert->execute([
            'articulo_id' => $articleId,
            'slug_relacionado' => (string) $relatedSlug,
            'orden' => $index,
        ]);
    }
}

function contentEditorDbInsertTrivias(PDO $connection, int $articleId, array $trivias): void
{
    if ($trivias === []) {
        return;
    }

    $insertTrivia = $connection->prepare(
        'INSERT INTO contenido_trivias (articulo_id, codigo, pregunta, imagen, visible, orden) '
        . 'VALUES (:articulo_id, :codigo, :pregunta, :imagen, :visible, :orden)'
    );
    $insertOption = $connection->prepare(
        'INSERT INTO contenido_trivia_opciones (trivia_id, texto, correcta, explicacion, orden) '
        . 'VALUES (:trivia_id, :texto, :correcta, :explicacion, :orden)'
    );

    foreach (array_values($trivias) as $triviaIndex => $trivia) {
        $trivia = is_array($trivia) ? $trivia : [];
        $insertTrivia->execute([
            'articulo_id' => $articleId,
            'codigo' => (string) ($trivia['id'] ?? ''),
            'pregunta' => (string) ($trivia['pregunta'] ?? ''),
            'imagen' => contentEditorNullableText($trivia['imagen'] ?? null),
            'visible' => ($trivia['visible'] ?? false) ? 1 : 0,
            'orden' => $triviaIndex,
        ]);

        $triviaId = (int) $connection->lastInsertId();
        foreach (array_values(is_array($trivia['opciones'] ?? null) ? $trivia['opciones'] : []) as $optionIndex => $option) {
            $option = is_array($option) ? $option : [];
            $isCorrect = array_key_exists('explicacion', $option);
            $insertOption->execute([
                'trivia_id' => $triviaId,
                'texto' => (string) ($option['texto'] ?? ''),
                'correcta' => $isCorrect ? 1 : 0,
                'explicacion' => $isCorrect ? (string) ($option['explicacion'] ?? '') : null,
                'orden' => $optionIndex,
            ]);
        }
    }
}

function contentEditorDbInsertFacts(PDO $connection, int $articleId, array $facts): void
{
    if ($facts === []) {
        return;
    }

    $insert = $connection->prepare(
        'INSERT INTO contenido_sabias_que (articulo_id, codigo, frase, detalle, imagen, visible, orden) '
        . 'VALUES (:articulo_id, :codigo, :frase, :detalle, :imagen, :visible, :orden)'
    );

    foreach (array_values($facts) as $index => $fact) {
        $fact = is_array($fact) ? $fact : [];
        $insert->execute([
            'articulo_id' => $articleId,
            'codigo' => (string) ($fact['id'] ?? ''),
            'frase' => (string) ($fact['titulo'] ?? ''),
            'detalle' => (string) ($fact['respuesta'] ?? ''),
            'imagen' => contentEditorNullableText($fact['imagen'] ?? null),
            'visible' => ($fact['visible'] ?? false) ? 1 : 0,
            'orden' => $index,
        ]);
    }
}

function contentEditorPackageExample(): array
{
    return [
        'version' => CONTENT_PACKAGE_FORMAT_VERSION,
        'articulo' => [
            'slug' => 'ejemplo-luna',
            'version' => 1,
            'visible' => true,
            'titulo' => 'Lorem ipsum sobre la Luna',
            'resumen' => 'Resumen breve del artículo.',
            'imagen_principal' => null,
            'palabras_clave' => ['luna', 'astronomía'],
            'relaciones' => ['fases-de-la-luna'],
            'markdown' => "# Lorem ipsum\n\nContenido completo del artículo en Markdown.\n",
        ],
        'trivias' => [
            [
                'codigo' => 'ejemplo-trivia-1', 'visible' => true,
                'pregunta' => '¿Pregunta de ejemplo?', 'imagen' => null,
                'opciones' => [
                    ['texto' => 'Respuesta correcta', 'correcta' => true, 'explicacion' => 'Explicación de la respuesta correcta.'],
                    ['texto' => 'Respuesta incorrecta', 'correcta' => false, 'explicacion' => null],
                ],
            ],
            [
                'codigo' => 'ejemplo-trivia-2', 'visible' => true,
                'pregunta' => '¿Segunda pregunta de ejemplo?', 'imagen' => null,
                'opciones' => [
                    ['texto' => 'Primera opción', 'correcta' => false, 'explicacion' => null],
                    ['texto' => 'Segunda opción', 'correcta' => true, 'explicacion' => 'Explicación correspondiente.'],
                ],
            ],
        ],
        'sabias_que' => [
            ['codigo' => 'ejemplo-sabias-1', 'visible' => true, 'frase' => '¿Sabías que la Luna se aleja lentamente de la Tierra?', 'detalle' => 'Detalle completo del dato curioso.', 'imagen' => null],
            ['codigo' => 'ejemplo-sabias-2', 'visible' => true, 'frase' => '¿Sabías que siempre vemos casi la misma cara de la Luna?', 'detalle' => 'Detalle completo del segundo dato curioso.', 'imagen' => null],
        ],
    ];
}

function contentEditorPackageFromRaw(string $slug, array $raw): array
{
    $trivias = [];
    foreach (array_values(is_array($raw['trivias'] ?? null) ? $raw['trivias'] : []) as $trivia) {
        if (!is_array($trivia)) {
            continue;
        }
        $options = [];
        foreach (array_values(is_array($trivia['opciones'] ?? null) ? $trivia['opciones'] : []) as $option) {
            if (!is_array($option)) {
                continue;
            }
            $correct = array_key_exists('explicacion', $option);
            $options[] = [
                'texto' => (string) ($option['texto'] ?? ''),
                'correcta' => $correct,
                'explicacion' => $correct ? (string) ($option['explicacion'] ?? '') : null,
            ];
        }
        $trivias[] = [
            'codigo' => (string) ($trivia['id'] ?? ''),
            'visible' => (bool) ($trivia['visible'] ?? false),
            'pregunta' => (string) ($trivia['pregunta'] ?? ''),
            'imagen' => contentEditorNullableText($trivia['imagen'] ?? null),
            'opciones' => $options,
        ];
    }

    $facts = [];
    foreach (array_values(is_array($raw['sabias_que'] ?? null) ? $raw['sabias_que'] : []) as $fact) {
        if (!is_array($fact)) {
            continue;
        }
        $facts[] = [
            'codigo' => (string) ($fact['id'] ?? ''),
            'visible' => (bool) ($fact['visible'] ?? false),
            'frase' => (string) ($fact['titulo'] ?? ''),
            'detalle' => (string) ($fact['respuesta'] ?? ''),
            'imagen' => contentEditorNullableText($fact['imagen'] ?? null),
        ];
    }

    return [
        'version' => CONTENT_PACKAGE_FORMAT_VERSION,
        'articulo' => [
            'slug' => $slug,
            'version' => max(1, (int) ($raw['version'] ?? 1)),
            'visible' => (bool) ($raw['visible'] ?? false),
            'titulo' => (string) ($raw['titulo'] ?? ''),
            'resumen' => (string) ($raw['resumen'] ?? ''),
            'imagen_principal' => contentEditorNullableText($raw['imagen'] ?? null),
            'topics' => array_values($raw['topics'] ?? []),
            'products' => array_values($raw['products'] ?? array_keys(astronomyContentProducts())),
            'palabras_clave' => array_values(is_array($raw['palabras_clave'] ?? null) ? $raw['palabras_clave'] : []),
            'relaciones' => array_values(is_array($raw['relaciones'] ?? null) ? $raw['relaciones'] : []),
            'markdown' => (string) ($raw['articulo'] ?? ''),
        ],
        'trivias' => $trivias,
        'sabias_que' => $facts,
    ];
}

function contentEditorPackageJson(string $slug, array $raw): string
{
    return json_encode(
        contentEditorPackageFromRaw($slug, $raw),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
}

function contentEditorPackageExampleJson(): string
{
    return json_encode(contentEditorPackageExample(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function contentEditorPackageError(string $path, string $message): array
{
    return astronomyContentError($path, $message);
}

function contentEditorPackageValidateKeys(array $value, array $allowed, string $path, array &$errors): void
{
    foreach (array_keys($value) as $key) {
        if (!is_string($key) || !in_array($key, $allowed, true)) {
            $errors[] = contentEditorPackageError($path === '' ? (string) $key : $path . '.' . $key, 'La clave no pertenece al formato admitido.');
        }
    }
}

function contentEditorPackageString(mixed $value, string $path, array &$errors, bool $nullable = false): ?string
{
    if ($nullable && $value === null) {
        return null;
    }
    if (!is_string($value)) {
        $errors[] = contentEditorPackageError($path, $nullable ? 'Debe ser texto o null.' : 'Debe ser texto.');
        return $nullable ? null : '';
    }
    if (preg_match('//u', $value) !== 1) {
        $errors[] = contentEditorPackageError($path, 'El texto no es UTF-8 válido.');
        return $nullable ? null : '';
    }
    return trim($value);
}

function contentEditorPackageStringList(mixed $value, string $path, array &$errors): array
{
    if (!is_array($value) || !array_is_list($value)) {
        $errors[] = contentEditorPackageError($path, 'Debe ser una lista JSON.');
        return [];
    }
    $result = [];
    foreach ($value as $index => $entry) {
        $text = contentEditorPackageString($entry, $path . '[' . $index . ']', $errors);
        if ($text !== '') {
            $result[] = $text;
        }
    }
    return $result;
}

/**
 * @return array{valid:bool,errors:array,slug:string,raw:array,summary:?array}
 */
function contentEditorValidatePackageJson(string $json, ?string $imageDirectory = null): array
{
    $errors = [];
    if (preg_match('//u', $json) !== 1) {
        $errors[] = contentEditorPackageError('json', 'El texto no es UTF-8 válido.');
        return ['valid' => false, 'errors' => $errors, 'slug' => '', 'raw' => [], 'summary' => null];
    }
    try {
        $document = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        $package = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        $errors[] = contentEditorPackageError('json', 'JSON inválido: ' . $exception->getMessage());
        return ['valid' => false, 'errors' => $errors, 'slug' => '', 'raw' => [], 'summary' => null];
    }
    if (!is_array($package) || array_is_list($package)) {
        $errors[] = contentEditorPackageError('json', 'La raíz debe ser un objeto JSON.');
        return ['valid' => false, 'errors' => $errors, 'slug' => '', 'raw' => [], 'summary' => null];
    }
    contentEditorPackageValidateKeys($package, ['version', 'articulo', 'trivias', 'sabias_que'], '', $errors);
    if (($package['version'] ?? null) !== CONTENT_PACKAGE_FORMAT_VERSION) {
        $errors[] = contentEditorPackageError('version', 'Versión no soportada. Se admite únicamente la versión ' . CONTENT_PACKAGE_FORMAT_VERSION . '.');
    }

    $article = $package['articulo'] ?? null;
    if (!is_array($article) || array_is_list($article)) {
        $errors[] = contentEditorPackageError('articulo', 'Debe ser un objeto JSON.');
        $article = [];
    }
    contentEditorPackageValidateKeys($article, ['slug', 'version', 'visible', 'titulo', 'resumen', 'imagen_principal', 'palabras_clave', 'relaciones', 'topics', 'products', 'markdown', 'widgets'], 'articulo', $errors);
    $slug = contentEditorPackageString($article['slug'] ?? null, 'articulo.slug', $errors) ?? '';
    if (array_key_exists('products', $article) && !astronomyContentProductsValid($article['products'])) $errors[] = contentEditorPackageError('articulo.products', 'Productos inválidos.');
    $articleVersion = $article['version'] ?? null;
    if (!is_int($articleVersion) || $articleVersion < 1) {
        $errors[] = contentEditorPackageError('articulo.version', 'Debe ser un entero mayor o igual a 1.');
        $articleVersion = 1;
    }
    if (!is_bool($article['visible'] ?? null)) {
        $errors[] = contentEditorPackageError('articulo.visible', 'Debe ser true o false.');
    }
    $raw = [
        'version' => $articleVersion,
        'visible' => is_bool($article['visible'] ?? null) ? $article['visible'] : false,
        'imagen' => contentEditorPackageString($article['imagen_principal'] ?? null, 'articulo.imagen_principal', $errors, true),
        'imagen_posicion_x' => 50,
        'imagen_posicion_y' => 50,
        'titulo' => contentEditorPackageString($article['titulo'] ?? null, 'articulo.titulo', $errors) ?? '',
        'resumen' => contentEditorPackageString($article['resumen'] ?? null, 'articulo.resumen', $errors) ?? '',
        'palabras_clave' => contentEditorPackageStringList($article['palabras_clave'] ?? null, 'articulo.palabras_clave', $errors),
        'relaciones' => contentEditorPackageStringList($article['relaciones'] ?? null, 'articulo.relaciones', $errors),
        'articulo' => rtrim(contentEditorPackageString($article['markdown'] ?? null, 'articulo.markdown', $errors) ?? '') . "\n",
        'trivias' => [],
        'sabias_que' => [],
    ];
    if (array_key_exists('widgets', $article)) {
        $directives = contentEditorPackageWidgetDirectives($document->articulo->widgets, $errors);
        if ($directives !== []) $raw['articulo'] = rtrim($raw['articulo']) . "\n\n" . implode("\n\n", $directives) . "\n";
    }
    if (array_key_exists('products', $article) && astronomyContentProductsValid($article['products'])) $raw['products'] = $article['products'];
    if (array_key_exists('topics', $article)) {
        $raw['topics'] = $article['topics'];
        if (!astronomyContentTopicsValid($raw['topics'])) {
            $errors[] = contentEditorPackageError('articulo.topics', 'Debe ser una lista de identificadores únicos del catálogo de temas.');
            $raw['topics'] = [];
        }
    }
    foreach ($raw['relaciones'] as $index => $relation) {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $relation) !== 1) {
            $errors[] = contentEditorPackageError('articulo.relaciones[' . $index . ']', 'Debe tener formato de slug válido.');
        }
    }

    $trivias = $package['trivias'] ?? null;
    if (!is_array($trivias) || !array_is_list($trivias)) {
        $errors[] = contentEditorPackageError('trivias', 'Debe ser una lista JSON.');
        $trivias = [];
    }
    $triviaCodes = [];
    foreach ($trivias as $index => $trivia) {
        $path = 'trivias[' . $index . ']';
        if (!is_array($trivia) || array_is_list($trivia)) {
            $errors[] = contentEditorPackageError($path, 'Debe ser un objeto JSON.');
            continue;
        }
        contentEditorPackageValidateKeys($trivia, ['codigo', 'visible', 'pregunta', 'imagen', 'opciones'], $path, $errors);
        $code = contentEditorPackageString($trivia['codigo'] ?? null, $path . '.codigo', $errors) ?? '';
        if ($code !== '' && isset($triviaCodes[$code])) {
            $errors[] = contentEditorPackageError($path . '.codigo', 'El código está duplicado dentro del paquete.');
        }
        $triviaCodes[$code] = true;
        if (!is_bool($trivia['visible'] ?? null)) {
            $errors[] = contentEditorPackageError($path . '.visible', 'Debe ser true o false.');
        }
        $optionsInput = $trivia['opciones'] ?? null;
        if (!is_array($optionsInput) || !array_is_list($optionsInput)) {
            $errors[] = contentEditorPackageError($path . '.opciones', 'Debe ser una lista JSON.');
            $optionsInput = [];
        }
        if (count($optionsInput) < 2) {
            $errors[] = contentEditorPackageError($path . '.opciones', 'Debe contener al menos dos opciones.');
        }
        $options = [];
        $correctCount = 0;
        foreach ($optionsInput as $optionIndex => $option) {
            $optionPath = $path . '.opciones[' . $optionIndex . ']';
            if (!is_array($option) || array_is_list($option)) {
                $errors[] = contentEditorPackageError($optionPath, 'Debe ser un objeto JSON.');
                continue;
            }
            contentEditorPackageValidateKeys($option, ['texto', 'correcta', 'explicacion'], $optionPath, $errors);
            $correct = $option['correcta'] ?? null;
            if (!is_bool($correct)) {
                $errors[] = contentEditorPackageError($optionPath . '.correcta', 'Debe ser true o false.');
                $correct = false;
            }
            $explanation = contentEditorPackageString($option['explicacion'] ?? null, $optionPath . '.explicacion', $errors, true);
            $normalized = ['texto' => contentEditorPackageString($option['texto'] ?? null, $optionPath . '.texto', $errors) ?? ''];
            if ($correct) {
                $correctCount++;
                if ($explanation === null || $explanation === '') {
                    $errors[] = contentEditorPackageError($optionPath . '.explicacion', 'Es obligatoria para la respuesta correcta.');
                }
                $normalized['explicacion'] = $explanation ?? '';
            }
            $options[] = $normalized;
        }
        if ($correctCount !== 1) {
            $errors[] = contentEditorPackageError($path . '.opciones', 'Debe existir exactamente una respuesta correcta.');
        }
        $raw['trivias'][] = [
            'id' => $code,
            'visible' => is_bool($trivia['visible'] ?? null) ? $trivia['visible'] : false,
            'pregunta' => contentEditorPackageString($trivia['pregunta'] ?? null, $path . '.pregunta', $errors) ?? '',
            'imagen' => contentEditorPackageString($trivia['imagen'] ?? null, $path . '.imagen', $errors, true),
            'opciones' => $options,
        ];
    }

    $facts = $package['sabias_que'] ?? null;
    if (!is_array($facts) || !array_is_list($facts)) {
        $errors[] = contentEditorPackageError('sabias_que', 'Debe ser una lista JSON.');
        $facts = [];
    }
    $factCodes = [];
    foreach ($facts as $index => $fact) {
        $path = 'sabias_que[' . $index . ']';
        if (!is_array($fact) || array_is_list($fact)) {
            $errors[] = contentEditorPackageError($path, 'Debe ser un objeto JSON.');
            continue;
        }
        contentEditorPackageValidateKeys($fact, ['codigo', 'visible', 'frase', 'detalle', 'imagen'], $path, $errors);
        $code = contentEditorPackageString($fact['codigo'] ?? null, $path . '.codigo', $errors) ?? '';
        if ($code !== '' && isset($factCodes[$code])) {
            $errors[] = contentEditorPackageError($path . '.codigo', 'El código está duplicado dentro del paquete.');
        }
        $factCodes[$code] = true;
        if (!is_bool($fact['visible'] ?? null)) {
            $errors[] = contentEditorPackageError($path . '.visible', 'Debe ser true o false.');
        }
        $raw['sabias_que'][] = [
            'id' => $code,
            'visible' => is_bool($fact['visible'] ?? null) ? $fact['visible'] : false,
            'titulo' => contentEditorPackageString($fact['frase'] ?? null, $path . '.frase', $errors) ?? '',
            'respuesta' => contentEditorPackageString($fact['detalle'] ?? null, $path . '.detalle', $errors) ?? '',
            'imagen' => contentEditorPackageString($fact['imagen'] ?? null, $path . '.imagen', $errors, true),
        ];
    }

    foreach (contentEditorValidateDbCandidate($slug, $raw) as $error) {
        $field = (string) ($error['field'] ?? 'contenido');
        $field = match (true) {
            $field === 'slug' => 'articulo.slug',
            $field === 'titulo' => 'articulo.titulo',
            $field === 'resumen' => 'articulo.resumen',
            $field === 'articulo' => 'articulo.markdown',
            $field === 'imagen' => 'articulo.imagen_principal',
            default => preg_replace('/^(trivias|sabias_que)\.(\d+)/', '$1[$2]', $field) ?? $field,
        };
        $errors[] = contentEditorPackageError($field, (string) ($error['message'] ?? 'Contenido inválido.'));
    }
    $articleWarningsRaw=$raw;$articleWarningsRaw['version']=1;
    $warnings=astronomyContentValidateArticle($slug,$articleWarningsRaw,$slug.'.php')['warnings']??[];
    $widgetCount=0;
    foreach(astronomyContentMarkdownComponents($raw['articulo']) as $component){
        if(($component['type']??'')==='embed'&&is_array($component['attributes']??null)&&array_keys($component['attributes'])===['url']&&acWidgetFromUrl((string)($component['attributes']['url']??''),true)!==null)$widgetCount++;
    }
    $summary = $errors === [] ? [
        'products' => $raw['products'] ?? array_keys(astronomyContentProducts()),
        'topics' => $raw['topics'] ?? [],
        'widgets' => $widgetCount,
        'warnings' => $warnings,
        'slug' => $slug,
        'titulo' => $raw['titulo'],
        'palabras_clave' => count($raw['palabras_clave']),
        'relaciones' => count($raw['relaciones']),
        'trivias' => count($raw['trivias']),
        'sabias_que' => count($raw['sabias_que']),
    ] : null;
    return ['valid' => $errors === [], 'errors' => $errors, 'slug' => $slug, 'raw' => $raw, 'summary' => $summary];
}

/** @return array{imported:bool,slug:string,errors:array} */
function contentEditorDbImportPackage(PDO $connection, string $json, ?string $imageDirectory = null): array
{
    $validated = contentEditorValidatePackageJson($json, $imageDirectory);
    if (!$validated['valid']) {
        return ['imported' => false, 'slug' => $validated['slug'], 'errors' => $validated['errors']];
    }
    if (contentEditorDbSlugExists($connection, $validated['slug'])) {
        return [
            'imported' => false,
            'slug' => $validated['slug'],
            'errors' => [contentEditorPackageError('articulo.slug', 'Ya existe un artículo con ese slug. Editalo desde el editor normal; la importación nunca sobrescribe contenido.')],
        ];
    }
    $saved = contentEditorDbSaveArticle($connection, $validated['slug'], $validated['slug'], $validated['raw'], true);
    return ['imported' => $saved['saved'], 'slug' => $saved['slug'], 'errors' => $saved['errors']];
}
