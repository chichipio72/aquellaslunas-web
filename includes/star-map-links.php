<?php
declare(strict_types=1);
require_once __DIR__ . '/current-datetime.php';
require_once __DIR__ . '/location-context.php';
require_once __DIR__ . '/site-navigation.php';

/** Independent of photography/planner availability: event's canonical instant. */
function astronomyStarMapEventUrl(array $event, array $location, ?string $return = null): ?string
{
    $type = $event['type'] ?? null;
    $subtype = $event['subtype'] ?? '';
    if (($type !== 'conjunction' && !($type === 'eclipse' && in_array($subtype, ['solar_eclipse','lunar_eclipse'], true))) || !is_string($event['datetime'] ?? null)) return null;
    try {
        $time = new DateTimeImmutable($event['datetime']);
        $local = $time->setTimezone(new DateTimeZone((string) $location['timezone']));
        if ($local->format('Y-m-d') < '1900-01-02' || $local->format('Y-m-d') > '2100-12-30') return null;
        $query = ['event_time' => $time->format('Y-m-d\TH:i:s.uP'), 'event_type' => $type === 'eclipse' ? $subtype : 'conjunction'];
        if ($type === 'conjunction' && is_string($subtype) && preg_match('/^[a-z_]{1,40}$/D', $subtype)) $query['event_object'] = $subtype;
        if (is_scalar($event['id'] ?? null)) $query['event_id'] = (string) $event['id'];
        $safeReturn = astronomyLocationReturnPath($return ?? ($_SERVER['REQUEST_URI'] ?? null));
        if ($safeReturn !== null) $query['return'] = $safeReturn;
        return astronomyInternalUrl('mapa-estelar.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    } catch (Throwable) { return null; }
}
function renderAstronomyStarMapLink(?string $url, string $className = ''): void
{
    if ($url === null) return;
    ?><a class="calendar-action context-action <?= htmlspecialchars($className, ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" aria-label="Abrir en Mapa del cielo" title="Abrir en Mapa del cielo"><?= astronomyNavigationIcon('stars') ?><span class="context-action__label">Mapa del cielo</span></a><?php
}
