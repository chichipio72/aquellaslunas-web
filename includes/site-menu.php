<?php

declare(strict_types=1);

require_once __DIR__ . '/web-database.php';
require_once __DIR__ . '/store-admin-auth.php';

/** @return array<string,array{id:string,label:string,icon:string,description:string,url:?string,swipe_enabled:bool,swipe_order?:int,type?:string}> */
function astronomySiteSectionCatalog(): array
{
    return [
        'home' => ['id' => 'home', 'icon' => 'home', 'description' => 'El cielo y los próximos acontecimientos desde tu ubicación.', 'label' => 'Inicio', 'url' => 'index.php', 'swipe_enabled' => true, 'swipe_order' => 10],
        'today' => ['id' => 'today', 'icon' => 'sun', 'description' => 'Luna, Sol y luz del día desde donde observás.', 'label' => 'El cielo hoy', 'url' => 'cielo-de-hoy.php', 'swipe_enabled' => true, 'swipe_order' => 20],
        'tonight' => ['id' => 'tonight', 'icon' => 'stars', 'description' => 'Planetas, estrellas y recomendaciones para observar esta noche.', 'label' => 'El cielo esta noche', 'url' => 'cielo-de-esta-noche.php', 'swipe_enabled' => true, 'swipe_order' => 30],
        'sun_moon' => ['id' => 'sun_moon', 'icon' => 'calendar', 'description' => 'Horarios del Sol y la Luna y próximas fases.', 'label' => 'Calendario solar y lunar', 'url' => 'sol-y-luna.php', 'swipe_enabled' => true, 'swipe_order' => 40],
        'events' => ['id' => 'events', 'icon' => 'moon', 'description' => 'Conjunciones, fases y momentos lunares destacados.', 'label' => 'Eventos lunares', 'url' => 'eventos.php', 'swipe_enabled' => true, 'swipe_order' => 50],
        'eclipses' => ['id' => 'eclipses', 'icon' => 'eclipse', 'description' => 'Próximos eclipses y su visibilidad desde tu ubicación.', 'label' => 'Eclipses', 'url' => 'eclipses.php', 'swipe_enabled' => true, 'swipe_order' => 60],
        'planner' => ['id' => 'planner', 'icon' => 'compass', 'description' => 'Direcciones y horarios para planificar tus observaciones y fotos.', 'label' => 'Planificador', 'url' => 'planificador.php', 'swipe_enabled' => true, 'swipe_order' => 70],
        'photography' => ['id' => 'photography', 'icon' => 'camera', 'description' => 'Prepará una fotografía con el Sol o la Luna en tu escena.', 'label' => 'Fotografía', 'url' => 'fotografia.php', 'swipe_enabled' => false],
        'favorite_moon' => ['id' => 'favorite_moon', 'icon' => 'moon', 'description' => 'Descubrí la Luna de una fecha especial y creá tu wallpaper.', 'label' => 'La Luna de tu fecha favorita', 'url' => 'luna-fecha-favorita.php', 'swipe_enabled' => false],
        'star_map' => ['id' => 'star_map', 'icon' => 'stars', 'description' => 'Explorá las estrellas, planetas y constelaciones de tu cielo.', 'label' => 'Mapa del cielo', 'url' => 'mapa-estelar.php', 'swipe_enabled' => false],
        'interactive_moon' => ['id' => 'interactive_moon', 'icon' => 'moon', 'description' => 'Recorré el relieve lunar, sus cráteres y los alunizajes.', 'label' => 'Luna interactiva', 'url' => 'luna-interactiva.php', 'swipe_enabled' => false],
        'satellite_stations' => ['id' => 'satellite_stations', 'icon' => 'stars', 'description' => 'Seguí la ISS y Tiangong y sus próximos pasos visibles.', 'label' => 'ISS y Tiangong', 'url' => 'iss-y-tiangong.php', 'swipe_enabled' => false],
        'explorer' => ['id' => 'explorer', 'icon' => 'compass', 'description' => 'Compará ciclos, posiciones y eventos del Sol y la Luna.', 'label' => 'Explorador astronómico', 'url' => 'explorador/', 'swipe_enabled' => false],
        'content' => ['id' => 'content', 'icon' => 'book', 'description' => 'Artículos y curiosidades para entender el cielo.', 'label' => 'Contenidos', 'url' => 'contenidos.php', 'swipe_enabled' => false],
        'gallery' => ['id' => 'gallery', 'icon' => 'camera', 'description' => 'Fotografías del cielo y de la Luna.', 'label' => 'Galería', 'url' => 'galeria.php', 'swipe_enabled' => false],
        'visual_tests' => ['id' => 'visual_tests', 'icon' => 'eye', 'description' => 'Experiencias para explorar tu percepción visual.', 'label' => 'Pruebas visuales', 'url' => 'pruebas-visuales.php', 'swipe_enabled' => false],
        'moon_songs' => ['id' => 'moon_songs', 'icon' => 'music', 'description' => 'Una selección de canciones inspiradas en la Luna.', 'label' => 'Canciones a la Luna', 'url' => 'canciones-a-la-luna.php', 'swipe_enabled' => false],
        'location' => ['id' => 'location', 'icon' => 'pin', 'description' => 'Elegí desde dónde observás para ajustar los datos del sitio.', 'label' => 'Ubicación', 'url' => 'ubicacion.php', 'swipe_enabled' => false],
        'notifications' => ['id' => 'notifications', 'icon' => 'bell', 'description' => 'Configurá los avisos astronómicos de este navegador.', 'label' => 'Configurar notificaciones', 'url' => 'notificaciones.php', 'swipe_enabled' => false],
        'install' => ['id' => 'install', 'icon' => 'download', 'description' => 'Tené Aquellas Lunas a mano en tu dispositivo.', 'label' => 'Instalar Aquellas Lunas', 'url' => null, 'type' => 'install', 'swipe_enabled' => false],
        'android_app' => ['id' => 'android_app', 'icon' => 'download', 'description' => 'Conocé e instalá la aplicación oficial de Aquellas Lunas.', 'label' => 'App para Android', 'url' => 'app-android.php?source=menu', 'swipe_enabled' => false],
        'capabilities' => ['id' => 'capabilities', 'icon' => 'compass', 'description' => 'Conocé las herramientas y posibilidades del sitio.', 'label' => 'Qué ofrece Aquellas Lunas', 'url' => 'que-podes-hacer.php', 'swipe_enabled' => false],
        'sources_credits' => ['id' => 'sources_credits', 'icon' => 'book', 'description' => 'Consultá las fuentes de datos y los créditos del proyecto.', 'label' => 'Fuentes y créditos', 'url' => 'fuentes-y-creditos.php', 'swipe_enabled' => false],
        'about' => ['id' => 'about', 'icon' => 'info', 'description' => 'La historia y el propósito de Aquellas Lunas.', 'label' => 'Acerca del sitio', 'url' => 'acerca-del-sitio.php', 'swipe_enabled' => false],
        'administration' => ['id' => 'administration', 'icon' => 'settings', 'description' => 'Accedé a las herramientas de administración del sitio.', 'label' => 'Administración', 'url' => 'admin/', 'swipe_enabled' => false],
    ];
}

/** @return array<string,array{id:string,label:string,sort_order:int}> */
function astronomySiteMenuDefaultGroups(): array
{
    return [
        'events' => ['id' => 'events', 'label' => 'Eventos', 'sort_order' => 10],
        'explore' => ['id' => 'explore', 'label' => 'Explorar', 'sort_order' => 20],
        'configuration' => ['id' => 'configuration', 'label' => 'Configuración', 'sort_order' => 30],
        'about' => ['id' => 'about', 'label' => 'Sobre Aquellas Lunas', 'sort_order' => 40],
    ];
}

/** @return array<string,array{group_id:string,sort_order:int,public_visible:bool,admin_visible:bool}> */
function astronomySiteMenuDefaultAssignments(): array
{
    $rows = [];
    $groups = [
        'events' => ['today', 'tonight', 'sun_moon', 'events', 'eclipses', 'planner'],
        'explore' => ['photography', 'favorite_moon', 'star_map', 'interactive_moon', 'satellite_stations', 'explorer', 'content', 'gallery', 'visual_tests', 'moon_songs'],
        'configuration' => ['location', 'notifications', 'install', 'administration'],
        'about' => ['capabilities', 'sources_credits', 'about', 'android_app'],
    ];
    foreach ($groups as $groupId => $sectionIds) {
        foreach ($sectionIds as $index => $sectionId) {
            $publicVisible = $sectionId === 'visual_tests' ? false : true;
            if (!in_array($sectionId, ['install', 'visual_tests'], true) && function_exists('astronomySiteMenuEntryEnabled')) {
                $publicVisible = astronomySiteMenuEntryEnabled($sectionId);
            }
            if ($sectionId === 'content' && function_exists('isContentEnabled')) {
                $publicVisible = $publicVisible && isContentEnabled();
            }
            $rows[$sectionId] = [
                'group_id' => $groupId,
                'sort_order' => ($index + 1) * 10,
                'public_visible' => $publicVisible,
                'admin_visible' => true,
            ];
        }
    }
    return $rows;
}

function astronomySiteMenuResetCache(): void
{
    $cache = &astronomySiteMenuRuntimeCache();
    $cache = [];
}

function &astronomySiteMenuRuntimeCache(): array
{
    static $cache = [];
    return $cache;
}

/** @return array{groups:array<string,array<string,mixed>>,sections:array<string,array<string,mixed>>,source:string} */
function astronomySiteMenuLoad(?callable $connectionFactory = null): array
{
    $cache = &astronomySiteMenuRuntimeCache();
    if ($connectionFactory === null && isset($cache['menu'])) return $cache['menu'];
    $groups = astronomySiteMenuDefaultGroups();
    $sections = astronomySiteMenuDefaultAssignments();
    $source = 'fallback';
    try {
        $connection = $connectionFactory !== null ? $connectionFactory() : getWebDatabaseConnection();
        if (!$connection instanceof PDO) throw new RuntimeException('El menú requiere una conexión PDO válida.');
        $storedGroups = $connection->query('SELECT id,label,sort_order FROM site_menu_groups ORDER BY sort_order,id')->fetchAll(PDO::FETCH_ASSOC);
        $storedSections = $connection->query('SELECT section_id,group_id,sort_order,public_visible,admin_visible FROM site_menu_sections ORDER BY group_id,sort_order,section_id')->fetchAll(PDO::FETCH_ASSOC);
        if ($storedGroups !== []) {
            $groups = [];
            foreach ($storedGroups as $row) $groups[(string) $row['id']] = ['id' => (string) $row['id'], 'label' => (string) $row['label'], 'sort_order' => (int) $row['sort_order']];
        }
        if ($storedSections !== []) {
            $sections = [];
            foreach ($storedSections as $row) $sections[(string) $row['section_id']] = [
                'group_id' => (string) $row['group_id'], 'sort_order' => (int) $row['sort_order'],
                'public_visible' => (bool) $row['public_visible'], 'admin_visible' => (bool) $row['admin_visible'],
            ];
        }
        $source = 'database';
    } catch (Throwable $exception) {
        error_log('Aquellas Lunas site menu load error: ' . $exception->getMessage());
    }
    uasort($groups, static fn(array $a, array $b): int => [$a['sort_order'], $a['id']] <=> [$b['sort_order'], $b['id']]);
    $result = ['groups' => $groups, 'sections' => $sections, 'source' => $source];
    if ($connectionFactory === null) $cache['menu'] = $result;
    return $result;
}

function astronomySiteMenuCreateGroup(PDO $connection, string $label): string
{
    $label = trim($label);
    if ($label === '' || strlen($label) > 120) throw new InvalidArgumentException('El nombre del grupo debe tener entre 1 y 120 caracteres.');
    $id = 'group_' . bin2hex(random_bytes(6));
    $nextOrder = (int) $connection->query('SELECT COALESCE(MAX(sort_order),0)+10 FROM site_menu_groups')->fetchColumn();
    $statement = $connection->prepare('INSERT INTO site_menu_groups (id,label,sort_order) VALUES (:id,:label,:sort_order)');
    $statement->execute(['id' => $id, 'label' => $label, 'sort_order' => $nextOrder]);
    astronomySiteMenuResetCache();
    return $id;
}

function astronomySiteMenuDeleteGroup(PDO $connection, string $groupId): void
{
    $count = $connection->prepare('SELECT COUNT(*) FROM site_menu_sections WHERE group_id=:group_id');
    $count->execute(['group_id' => $groupId]);
    if ((int) $count->fetchColumn() > 0) throw new InvalidArgumentException('Mové primero las secciones del grupo antes de eliminarlo.');
    $delete = $connection->prepare('DELETE FROM site_menu_groups WHERE id=:id');
    $delete->execute(['id' => $groupId]);
    if ($delete->rowCount() !== 1) throw new InvalidArgumentException('El grupo indicado no existe.');
    astronomySiteMenuResetCache();
}

function astronomySiteMenuUpdate(PDO $connection, array $groupUpdates, array $sectionUpdates): void
{
    $current = astronomySiteMenuLoad(static fn(): PDO => $connection);
    $catalog = astronomySiteSectionCatalog();
    unset($catalog['home']);
    if (array_diff_key($current['groups'], $groupUpdates) !== [] || array_diff_key($groupUpdates, $current['groups']) !== []) throw new InvalidArgumentException('La lista de grupos no coincide con la configuración vigente.');
    if (array_diff_key($catalog, $sectionUpdates) !== [] || array_diff_key($sectionUpdates, $catalog) !== []) throw new InvalidArgumentException('La lista de secciones no coincide con el catálogo vigente.');
    foreach ($groupUpdates as $id => $row) {
        $label = trim((string) ($row['label'] ?? ''));
        if ($label === '' || strlen($label) > 120 || !is_numeric($row['sort_order'] ?? null)) throw new InvalidArgumentException('Los datos de grupo no son válidos.');
    }
    foreach ($sectionUpdates as $sectionId => $row) {
        if (!isset($groupUpdates[(string) ($row['group_id'] ?? '')]) || !is_numeric($row['sort_order'] ?? null)) throw new InvalidArgumentException('La asignación de sección no es válida.');
    }
    $connection->beginTransaction();
    try {
        $updateGroup = $connection->prepare('UPDATE site_menu_groups SET label=:label,sort_order=:sort_order WHERE id=:id');
        foreach ($groupUpdates as $id => $row) $updateGroup->execute(['id' => $id, 'label' => trim((string) $row['label']), 'sort_order' => (int) $row['sort_order']]);
        $updateSection = $connection->prepare(
            'INSERT INTO site_menu_sections (section_id,group_id,sort_order,public_visible,admin_visible) '
            . 'VALUES (:section_id,:group_id,:sort_order,:public_visible,:admin_visible) '
            . 'ON DUPLICATE KEY UPDATE group_id=VALUES(group_id),sort_order=VALUES(sort_order),'
            . 'public_visible=VALUES(public_visible),admin_visible=VALUES(admin_visible)'
        );
        foreach ($sectionUpdates as $sectionId => $row) $updateSection->execute([
            'section_id' => $sectionId, 'group_id' => (string) $row['group_id'], 'sort_order' => (int) $row['sort_order'],
            'public_visible' => !empty($row['public_visible']) ? 1 : 0, 'admin_visible' => !empty($row['admin_visible']) ? 1 : 0,
        ]);
        $connection->commit();
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $exception;
    }
    astronomySiteMenuResetCache();
}
