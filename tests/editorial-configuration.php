<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/editorial-configuration.php';
require_once __DIR__ . '/../includes/home-sky.php';
require_once __DIR__ . '/../includes/event-presentation.php';

function editorialAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function editorialRejects(callable $callback, string $message): void { try { $callback(); } catch (InvalidArgumentException) { return; } throw new RuntimeException($message); }

$unavailable = static function (): PDO { throw new RuntimeException('unavailable'); };
editorialAssert(astronomyEditorialNumber('home.altitude.very_low_max', $unavailable) === 15.0, 'El fallback no devolvió el umbral histórico.');
editorialAssert(astronomyEditorialText('event.conjunction.visible', [], $unavailable) === 'Se podrán ver juntos alrededor de esa hora.', 'El fallback no devolvió el texto histórico.');
editorialAssert(astronomyEditorialText('event.conjunction.visible_nearby', [], $unavailable) === 'Podrán verse juntos durante la noche.', 'El fallback no devolvió el texto para la ventana observable.');
editorialAssert(astronomyEditorialText('event.node.ascending.title', [], $unavailable) === 'La Luna cruza hacia el norte', 'El fallback editorial perdió el título del nodo ascendente.');
editorialAssert(astronomyEditorialText('event.node.descending.label', [], $unavailable) === 'Nodo descendente', 'El fallback editorial perdió la etiqueta corta del nodo descendente.');
editorialAssert(astronomyEditorialText('tonight.moon_encounter.section_title', [], $unavailable) === 'Objetos cerca de la Luna', 'El título de encuentros lunares no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.moon_encounter.title', ['objeto' => 'Venus'], $unavailable) === 'Venus cerca de la Luna', 'El título de tarjeta lunar no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.moon_encounter.text', ['objeto' => 'Venus', 'separacion' => '7,1'], $unavailable) === 'Esta noche Venus y la Luna se verán separados por unos 7,1°.', 'La descripción lunar no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.moon_encounter.two_planets_text', ['primer_objeto' => 'Venus', 'primera_separacion' => '3,2', 'segundo_objeto' => 'Marte', 'segunda_separacion' => '6,4'], $unavailable) === 'Esta noche la Luna estará cerca de Venus (3,2°) y de Marte (6,4°).', 'El texto para dos planetas no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.card.lunar_eclipse', ['eclipse' => 'un eclipse lunar parcial', 'hora' => '01:12'], $unavailable) === 'Esta noche será visible un eclipse lunar parcial desde tu ubicación. Máximo: 01:12.', 'El resumen protagonista del eclipse no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.lunar_eclipse.section_title', [], $unavailable) === 'Eclipse lunar esta noche', 'El título de sección del eclipse no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.lunar_eclipse.card_title', [], $unavailable) === 'Eclipse visible desde tu ubicación', 'El título de tarjeta del eclipse no quedó disponible en la configuración editorial.');
editorialAssert(astronomyEditorialText('tonight.card.connector.and', [], $unavailable) === 'y', 'El conector final del resumen no quedó disponible en la configuración editorial.');
editorialRejects(fn() => astronomyEditorialValidateText('event.conjunction.very_close', '{objeto} y {planeta}'), 'Se aceptó un placeholder desconocido.');
editorialRejects(fn() => astronomyEditorialValidateText('event.conjunction.very_close', 'Estarán muy juntas'), 'Se eliminó un placeholder obligatorio.');
editorialRejects(fn() => astronomyEditorialValidateText('cloud.today.best_moon', 'Mirar {codigo}'), 'La recomendación de nubosidad aceptó lógica o placeholders libres.');
editorialRejects(fn() => astronomyEditorialValidateValues(['home.altitude.very_low_max' => 40, 'home.altitude.low_max' => 30], []), 'Se aceptaron bandas fuera de orden.');
editorialRejects(fn() => astronomyEditorialValidateValues(['event.supermoon.min_percent' => 200], []), 'Se aceptó un límite físico inválido.');

$connection = getWebDatabaseConnection();
astronomyEditorialInitialize($connection);
$parameterRows = $connection->query('SELECT clave,valor_decimal FROM admin_parametros_editoriales')->fetchAll(PDO::FETCH_KEY_PAIR);
$textRows = $connection->query('SELECT clave,valor_texto FROM admin_textos_editoriales')->fetchAll(PDO::FETCH_KEY_PAIR);
try {
    astronomyEditorialRestoreBlock($connection, 'home_moon');
    $defaultState = astronomyEditorialValueState('texts', 'home.moon.very_low');
    editorialAssert($defaultState === ['value' => 'Está visible, muy baja hacia {direccion}.', 'modified' => false, 'status' => 'Predeterminado'], 'El control no recibe el default efectivo sin override.');
    astronomyEditorialSave($connection, ['event.conjunction.very_close_degrees' => 2.0], ['event.conjunction.very_close' => '{objeto} y la Luna, pegadísimas']);
    $modifiedParameterState = astronomyEditorialValueState('parameters', 'event.conjunction.very_close_degrees');
    $modifiedTextState = astronomyEditorialValueState('texts', 'event.conjunction.very_close');
    editorialAssert($modifiedParameterState['value'] === 2.0 && $modifiedParameterState['modified'] && $modifiedParameterState['status'] === 'Modificado', 'El parámetro guardado no figura como override efectivo.');
    editorialAssert($modifiedTextState['value'] === '{objeto} y la Luna, pegadísimas' && $modifiedTextState['modified'] && $modifiedTextState['status'] === 'Modificado', 'El mensaje guardado no figura como override efectivo.');
    editorialAssert((int) $connection->query("SELECT COUNT(*) FROM admin_textos_editoriales WHERE clave='event.conjunction.very_close'")->fetchColumn() === 1, 'Guardar no creó el override de texto.');
    editorialAssert(astronomyEditorialNumber('event.conjunction.very_close_degrees') === 2.0, 'No se aplicó el override numérico.');
    $presentation = astronomyEventPresentation(['type' => 'conjunction', 'subtype' => 'venus', 'title' => 'Conjunción Luna–Venus', 'datetime' => '2026-01-01T20:00:00Z', 'details' => ['separation_degrees' => 1.5]], 'UTC');
    editorialAssert($presentation['title'] === 'Venus y la Luna, pegadísimas', 'El texto editado no llegó a la presentación pública.');
    astronomyEditorialSave($connection, [], ['event.node.ascending.title' => 'La Luna pasa al hemisferio norte']);
    $nodePresentation = astronomyEventPresentation(['type' => 'lunar_nodes', 'subtype' => 'ascending_node', 'title' => 'Nodo lunar ascendente', 'datetime' => '2026-01-02T20:00:00Z', 'details' => ['moon_distance_km' => 380000]], 'UTC');
    editorialAssert($nodePresentation['title'] === 'La Luna pasa al hemisferio norte', 'El override editorial del nodo no llegó a la presentación pública.');
    astronomyEditorialRestoreBlock($connection, 'events');
    $restoredState = astronomyEditorialValueState('texts', 'event.conjunction.very_close');
    editorialAssert(!$restoredState['modified'] && $restoredState['status'] === 'Predeterminado' && $restoredState['value'] === '{objeto} y la Luna estarán muy juntas', 'Restaurar no volvió a exponer el default en el control.');
    editorialAssert((int) $connection->query("SELECT COUNT(*) FROM admin_textos_editoriales WHERE clave='event.conjunction.very_close'")->fetchColumn() === 0, 'Restaurar no eliminó el override.');
    editorialAssert(astronomyEditorialNumber('event.conjunction.very_close_degrees') === 1.0, 'La restauración no recuperó el umbral predeterminado.');
    editorialAssert(astronomyEditorialText('event.conjunction.very_close', ['objeto' => 'Venus']) === 'Venus y la Luna estarán muy juntas', 'La restauración no recuperó el texto predeterminado.');
    editorialAssert(astronomyEditorialNumber('today.venus_belt.max_cloud_percent') === 80.0, 'Cambió el umbral histórico de nubosidad del cinturón de Venus.');
    editorialAssert(astronomyEditorialFrontendConfiguration()['today']['cloudBestMoon'] === 'La menor nubosidad mientras la Luna esté sobre el horizonte se prevé cerca de las {hora}:00 ({porcentaje} %).', 'El frontend no recibió el mensaje validado de nubosidad.');
    astronomyEditorialSave($connection, ['tonight.highlights.planets_max' => 1], []);
    editorialAssert(astronomyEditorialNumber('tonight.highlights.planets_max') === 1.0, 'El cupo editable de planetas no creó un override.');
    astronomyEditorialRestoreBlock($connection, 'tonight');
    editorialAssert(astronomyEditorialNumber('tonight.highlights.planets_max') === 2.0, 'Restaurar no recuperó el cupo nocturno histórico.');
    $precedence = homeMoonSituationPresentation(['above_horizon' => true, 'altitude_degrees' => 85.0, 'azimuth_degrees' => 90.0, 'instant' => new DateTimeImmutable('2026-01-01T20:00:00Z')], .5);
    editorialAssert($precedence['text'] === 'Está sobre el horizonte, pero es prácticamente imposible verla.', 'Una regla posterior de altura desplazó la precedencia de Luna nueva.');
} finally {
    $connection->exec('DELETE FROM admin_parametros_editoriales');
    $connection->exec('DELETE FROM admin_textos_editoriales');
    $parameterInsert = $connection->prepare('INSERT INTO admin_parametros_editoriales (clave,valor_decimal) VALUES (:key,:value)');
    foreach ($parameterRows as $key => $value) $parameterInsert->execute(['key' => $key, 'value' => $value]);
    $textInsert = $connection->prepare('INSERT INTO admin_textos_editoriales (clave,valor_texto) VALUES (:key,:value)');
    foreach ($textRows as $key => $value) $textInsert->execute(['key' => $key, 'value' => $value]);
    astronomyEditorialResetCache();
}
echo "Editorial configuration checks passed.\n";
