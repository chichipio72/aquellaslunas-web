<?php
declare(strict_types=1);

require_once __DIR__ . '/content-topics.php';

require_once __DIR__ . '/photography-initial-scene.php';
require_once __DIR__ . '/star-map-links.php';

/** Shared eligibility and exact context for event actions; never persists location. */
function astronomyEventToolContext(array $event, array $location,?array &$plannedTasks=null): ?array
{
    static $cache = [];
    $key = hash('sha256', serialize([$event, $location]));
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $type = (string) ($event['type'] ?? '');
        $subtype = strtolower((string) ($event['subtype'] ?? ''));
        $details = is_array($event['details'] ?? null) ? $event['details'] : [];
        $kind = $type === 'full_moon_observation' ? (string) ($details['moon_event'] ?? '') : $type;
        $value = $type === 'full_moon_observation' ? ($details['moon_event_time'] ?? null) : ($event['datetime'] ?? null);
        if (!is_string($value) || trim($value) === '') return $cache[$key] = null;
        $canonical = (new DateTimeImmutable($value))->setTimezone(new DateTimeZone((string) $location['timezone']));
        $moment = $canonical; $objects = []; $horizon = false; $geometry = null;
        if ($kind === 'conjunction') {
            if (!in_array($subtype, photographySelectableObjectIds(), true)) return $cache[$key] = null;
            if($plannedTasks!==null){$plannedTasks[]=['class'=>'PhotographyPlanner','method'=>'photographyConjunctionObservableMoment','arguments'=>[$canonical,$location,$subtype]];return null;}
            $observation = photographyConjunctionObservableMoment($canonical, $location, $subtype);
            if ($observation === null) return $cache[$key] = null;
            $moment = $observation['moment']; $geometry = $observation['geometry']; $objects = [$subtype];
        } elseif (in_array($kind, ['moonrise', 'moonset'], true)) {
            if($plannedTasks!==null){$plannedTasks[]=['class'=>'PhotographyPlanner','method'=>'photographyMoonHorizonMoment','arguments'=>[$canonical,$location,$kind]];return null;}
            $moment = photographyMoonHorizonMoment($canonical, $location, $kind);
            if ($moment === null) return $cache[$key] = null;
            $horizon = true;
        } elseif ($kind === 'eclipse' && in_array($subtype, ['solar_eclipse', 'lunar_eclipse'], true)) {
            $local = $details[$subtype === 'solar_eclipse' ? 'solar_eclipse_local' : 'eclipse_local'] ?? [];
            $classification = strtolower((string) ($local['visibility_classification'] ?? ''));
            $allowed = ['visible_total','visible_partial','visible_annular','visible_hybrid','visible_penumbral_only','total','partial','annular','hybrid','penumbral'];
            if (!in_array($classification, $allowed, true)) return $cache[$key] = null;
            foreach (['first_visible_instant', 'last_visible_instant'] as $field) {
                if (!is_string($local[$field] ?? null) || trim($local[$field]) === '') return $cache[$key] = null;
            }
            $start = new DateTimeImmutable($local['first_visible_instant']); $end = new DateTimeImmutable($local['last_visible_instant']);
            if ($end <= $start) return $cache[$key] = null;
            $moment = ($canonical < $start ? $start : ($canonical > $end ? $end : $canonical))->setTimezone($canonical->getTimezone());
        } else return $cache[$key] = null;
        if ($canonical->format('Y-m-d') < '1900-01-01' || $canonical->format('Y-m-d') > '2050-12-31'
            || $moment->format('Y-m-d') < '1900-01-01' || $moment->format('Y-m-d') > '2050-12-31') return $cache[$key] = null;
        return $cache[$key] = compact('canonical', 'moment', 'kind', 'objects', 'horizon', 'geometry');
    } catch (Throwable) { return $cache[$key] = null; }
}

function astronomyEventToolParameters(array $context, array $event, array $location, bool $photography): array
{
    $horizon = $context['horizon'];
    $base = $photography && !$horizon ? $context['moment'] : $context['canonical'];
    $p = ['date' => $base->format('Y-m-d'), 'time' => $base->format('H:i:s'),
        'lat' => (float) $location['latitude'], 'lon' => (float) $location['longitude'],
        'elevation' => (float) ($location['elevation_meters'] ?? 0), 'event_type' => $context['kind'],
        'event_time' => $context['canonical']->format(DateTimeInterface::ATOM),
        'observation_time' => $context['moment']->format(DateTimeInterface::ATOM)];
    if (is_scalar($event['id'] ?? null)) $p['event_id'] = (string) $event['id'];
    if ($context['objects'] !== []) $p['event_object'] = $context['objects'][0];
    if ($photography) {
        $p += ['horizon' => $horizon ? 1 : 0, 'objects' => implode(',', $context['objects']),
            'aim' => ($horizon || $context['objects'] !== []) ? 'automatic' : 'moon',
            'scene' => $horizon ? 'moon_with_horizon' : ($context['objects'] !== [] ? 'moon_with_objects' : 'eclipse'),
            'time_offset' => $horizon ? (int) round(($context['moment']->getTimestamp() - $context['canonical']->getTimestamp()) / 60) : 0];
        if ($context['geometry'] !== null) foreach (['moon_altitude','target_altitude','sun_altitude','separation'] as $field) {
            $p['observation_' . ($field === 'target_altitude' ? 'object_altitude' : $field)] = round((float) $context['geometry'][$field . '_degrees'], 3);
        }
    }
    return $p;
}
function astronomyPlannerEventUrl(array $event, array $location): ?string
{
    $context = astronomyEventToolContext($event, $location);
    return $context === null ? null : astronomyInternalUrl('planificador.php?' . http_build_query(astronomyEventToolParameters($context, $event, $location, false), '', '&', PHP_QUERY_RFC3986));
}
function renderAstronomyPlannerLink(?string $url, string $className = ''): void
{
    if ($url === null) return;
    $label = 'Abrir en Planificador';
    ?><a class="calendar-action context-action planner-event-link <?= htmlspecialchars($className, ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>"><span class="planner-event-link__icon" aria-hidden="true"></span><span class="context-action__label">Planificador</span></a><?php
}
function renderAstronomyEventToolLinks(array $event, array $location, string $className = ''): void
{
    renderAstronomyStarMapLink(astronomyStarMapEventUrl($event, $location), $className);
    renderAstronomyEventReadingLink($event, $className);
    renderAstronomyPlannerLink(astronomyPlannerEventUrl($event, $location), $className);
    renderPhotographyEventLink(photographyEventUrl($event, $location), $className);
}
function astronomyTonightPlannerUrl(?string $photographyUrl): ?string
{
    if ($photographyUrl === null) return null;
    parse_str((string) parse_url($photographyUrl, PHP_URL_QUERY), $p);
    $p = array_intersect_key($p, array_flip(['date','time','lat','lon','elevation','event_type','event_time','observation_time','event_object','event_id']));
    return astronomyInternalUrl('planificador.php?' . http_build_query($p, '', '&', PHP_QUERY_RFC3986));
}
