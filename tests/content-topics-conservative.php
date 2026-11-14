<?php
declare(strict_types=1);
require_once __DIR__ . '/../scripts/migrations/curate-content-topics-conservative.php';
function conservativeAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function conservativeFixture(): PDO {
    $d = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $d->exec('CREATE TABLE contenido_articulos (id INTEGER PRIMARY KEY,slug TEXT,titulo TEXT); CREATE TABLE contenido_articulos_topics (articulo_id INTEGER,topic_id TEXT,PRIMARY KEY(articulo_id,topic_id));');
    foreach (contentTopicsConservativePlan() as [$id, $slug, $before]) {
        $d->prepare('INSERT INTO contenido_articulos VALUES(?,?,?)')->execute([$id,$slug,'Texto sin cambios']);
        contentEditorDbSaveTopics($d, $id, $before);
    }
    return $d;
}
$d = conservativeFixture();
runContentTopicsConservativeMigration($d);
$counts = $d->query('SELECT topic_id,COUNT(*) FROM contenido_articulos_topics GROUP BY topic_id')->fetchAll(PDO::FETCH_KEY_PAIR);
conservativeAssert(count($counts) === 10 && max($counts) <= 3 && array_sum($counts) === 13, 'Theme limits or coverage failed');
conservativeAssert((int) $d->query('SELECT MAX(n) FROM (SELECT COUNT(*) n FROM contenido_articulos_topics GROUP BY articulo_id)')->fetchColumn() <= 2, 'Article cap exceeded');
conservativeAssert((int) $d->query("SELECT COUNT(*) FROM contenido_articulos WHERE titulo <> 'Texto sin cambios'")->fetchColumn() === 0, 'Article text modified');
foreach (contentTopicsConservativePlan() as [$id,$slug,$before,$after]) {
    sort($after);
    conservativeAssert(astronomyContentDbTopics($d,$id) === $after, 'Incorrect selection');
}
foreach (['concurrent', 'identity', 'write-failure'] as $scenario) {
    $d = conservativeFixture();
    if ($scenario === 'concurrent') $d->exec("INSERT INTO contenido_articulos_topics VALUES(52,'moon.phases')");
    if ($scenario === 'identity') $d->exec("UPDATE contenido_articulos SET slug='changed' WHERE id=52");
    if ($scenario === 'write-failure') $d->exec("CREATE TRIGGER reject_topic BEFORE INSERT ON contenido_articulos_topics WHEN NEW.articulo_id=52 BEGIN SELECT RAISE(ABORT,'fixture'); END");
    $before = $d->query('SELECT * FROM contenido_articulos_topics ORDER BY articulo_id,topic_id')->fetchAll();
    try { runContentTopicsConservativeMigration($d); throw new LogicException('Expected abort'); }
    catch (RuntimeException $e) { conservativeAssert(!$e instanceof LogicException, 'Unsafe editorial update accepted'); }
    conservativeAssert(!$d->inTransaction() && $before === $d->query('SELECT * FROM contenido_articulos_topics ORDER BY articulo_id,topic_id')->fetchAll(), 'Partial editorial update escaped rollback');
}
echo "PASS conservative selection: 13 assignments, 11 articles, 10 topics, caps 3/2, unchanged texts, concurrent edit/identity guards and atomic rollback (isolated SQLite)\n";
