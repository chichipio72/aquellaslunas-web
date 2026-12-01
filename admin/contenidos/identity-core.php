<?php
declare(strict_types=1);

/** Resolve only identities owned by this parent. Never accept foreign or duplicate IDs. */
function contentEditorOwnedIdentity(array $entry, array $existing, array &$used, ?string $code = null): ?int
{
    $hint = $entry['_database_id'] ?? null;
    if ($hint !== null && $hint !== '' && $hint !== 0 && $hint !== '0') {
        $id = filter_var($hint, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !isset($existing[$id])) throw new RuntimeException('Identidad editorial ajena o desactualizada. Volvé a cargar el editor.');
    } else {
        $id = null;
        if ($code !== null) foreach ($existing as $candidate => $row) {
            if ($row['codigo'] === $code) { $id = $candidate; break; }
        }
    }
    if ($id !== null) {
        if (isset($used[$id])) throw new RuntimeException('Identidad editorial duplicada.');
        $used[$id] = true;
    }
    return $id;
}

function contentEditorDbSyncCollections(PDO $db, int $articleId, array $trivias, array $facts): void
{
    foreach (['contenido_trivias' => $trivias, 'contenido_sabias_que' => $facts] as $table => $entries) {
        $q = $db->prepare("SELECT * FROM $table WHERE articulo_id = ? ORDER BY orden, id");
        $q->execute([$articleId]);
        $existing = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $existing[(int)$row['id']] = $row;
        $used = [];
        foreach (array_values($entries) as $order => $entry) {
            $id = contentEditorOwnedIdentity($entry, $existing, $used, $entry['id']);
            $values = ['codigo' => $entry['id'], 'imagen' => contentEditorNullableText($entry['imagen'] ?? null),
                'visible' => (int)$entry['visible'], 'orden' => $order];
            if ($table === 'contenido_trivias') $values['pregunta'] = $entry['pregunta'];
            else { $values['frase'] = $entry['titulo']; $values['detalle'] = $entry['respuesta']; }
            if ($id === null) {
                $values['articulo_id'] = $articleId;
                $columns = array_keys($values);
                $db->prepare("INSERT INTO $table (" . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0,count($values),'?')) . ')')->execute(array_values($values));
                $id = (int)$db->lastInsertId();
            } else {
                $sets = array_map(static fn($column) => "$column = ?", array_keys($values));
                $db->prepare("UPDATE $table SET " . implode(',', $sets) . ' WHERE id = ? AND articulo_id = ?')->execute([...array_values($values), $id, $articleId]);
            }
            if ($table === 'contenido_trivias') contentEditorDbSyncOptions($db, $id, $entry['opciones']);
        }
        // Retired blocks retain their identities and content; no ID is recycled.
        foreach ($existing as $id => $_) if (!isset($used[$id])) {
            $db->prepare("UPDATE $table SET visible = 0 WHERE id = ? AND articulo_id = ?")->execute([$id,$articleId]);
        }
    }
}

function contentEditorDbSyncOptions(PDO $db, int $triviaId, array $options): void
{
    $q = $db->prepare('SELECT * FROM contenido_trivia_opciones WHERE trivia_id = ? ORDER BY orden, id');
    $q->execute([$triviaId]);
    $existing = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $existing[(int)$row['id']] = $row;
    $hasIdentities = false;
    foreach ($options as $entry) if (($entry['_database_id'] ?? 0) > 0) $hasIdentities = true;
    // Programmatic legacy callers may omit IDs only for an unchanged-size ordered collection.
    if (!$hasIdentities && $existing !== [] && count($options) !== count($existing)) {
        throw new RuntimeException('Cambió la colección de opciones sin identidades. Volvé a cargar el editor.');
    }
    $oldIds = array_keys($existing); $used = [];
    foreach (array_values($options) as $order => $entry) {
        if (!$hasIdentities && isset($oldIds[$order])) $entry['_database_id'] = $oldIds[$order];
        $id = contentEditorOwnedIdentity($entry, $existing, $used);
        $correct = array_key_exists('explicacion',$entry);
        $explanation = $correct ? $entry['explicacion'] : ($id !== null ? $existing[$id]['explicacion'] : null);
        $values = [$entry['texto'],(int)$correct,$explanation,$order];
        if ($id === null) {
            $db->prepare('INSERT INTO contenido_trivia_opciones (texto,correcta,explicacion,orden,trivia_id) VALUES (?,?,?,?,?)')->execute([...$values,$triviaId]);
        } else {
            $db->prepare('UPDATE contenido_trivia_opciones SET texto=?,correcta=?,explicacion=?,orden=? WHERE id=? AND trivia_id=?')->execute([...$values,$id,$triviaId]);
        }
    }
    foreach ($existing as $id => $_) if (!isset($used[$id])) {
        $db->prepare('DELETE FROM contenido_trivia_opciones WHERE id = ? AND trivia_id = ?')->execute([$id,$triviaId]);
    }
}
