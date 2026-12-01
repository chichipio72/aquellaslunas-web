<?php
declare(strict_types=1);
require_once __DIR__.'/solar-geometry-catalog.php';
require_once __DIR__.'/location-context.php';
require_once __DIR__.'/site-navigation.php';
require_once __DIR__.'/lunar-eclipse-simulation.php';

/** One catalog read per request; missing optional data must not break eclipse cards. */
function solarSimulationCatalog(): ?SolarGeometryCatalog
{
    static $loaded=false, $catalog=null;
    if (!$loaded) {
        $loaded=true;
        try { $catalog=new SolarGeometryCatalog(); }
        catch (Throwable) { error_log('Solar simulation catalog unavailable'); }
    }
    return $catalog;
}

/** Resolve an existing identity, never create an ID from a date or filename. */
function solarSimulationEntryForEvent(array $event, ?SolarGeometryCatalog $catalog=null): ?array
{
    if (($event['subtype'] ?? '')!=='solar_eclipse') return null;
    $catalog ??= solarSimulationCatalog(); if ($catalog===null) return null;
    $entry=null;
    $id=$event['id'] ?? null; $key=$event['event_key'] ?? null;
    if (is_string($key) && $key!=='') $entry=$catalog->find(null,$key);
    elseif (is_string($id) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)) $entry=$catalog->find($id);
    elseif (isset($event['source_id'])) {
        foreach ($catalog->catalog['events'] as $candidate) if ($candidate['source_id']===(string)$event['source_id']) { $entry=$candidate; break; }
    } else {
        // The current web contract may omit stable IDs (PHP/API/database sources).
        // Join the unique solar event on its supplied GLOBAL UTC date/type; copy
        // the catalog UUID. No local visibility/date, nearest-event guess or ID synthesis.
        $global=is_array($event['details']['solar_eclipse_global'] ?? null) ? $event['details']['solar_eclipse_global'] : [];
        $instant=is_string($global['maximum'] ?? null) ? $global['maximum'] : ($event['datetime'] ?? null);
        if (!is_string($instant) || !preg_match('/^\d{4}-\d{2}-\d{2}T/',$instant)) return null;
        try { $date=(new DateTimeImmutable($instant))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'); }
        catch (Throwable) { return null; }
        $type=$global['global_type'] ?? null;
        $matches=array_values(array_filter($catalog->catalog['events'],static fn(array $e):bool=>
            $e['date']===$date && (!in_array($type,['total','annular','partial','hybrid'],true) || $e['type']===$type)));
        if (count($matches)===1) $entry=$matches[0];
    }
    return $entry!==null && $catalog->available($entry) ? $entry : null;
}

/** Only an internal eclipses.php query is a valid return target. Fragment is ours. */
function solarSimulationReturnUrl(array $entry, mixed $requested=null): string
{
    $base=rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/eclipse-simulacion.php')),'/.');
    $safe=astronomyLocationReturnPath($requested);
    if ($safe===null || (parse_url($safe,PHP_URL_PATH) ?? '')!==$base.'/eclipses.php' || strlen($safe)>2048) {
        $date=new DateTimeImmutable($entry['date'],new DateTimeZone('UTC'));
        $safe='eclipses.php?'.http_build_query(['filters_submitted'=>'1','start_date'=>$date->modify('-1 day')->format('Y-m-d'),
            'end_date'=>$date->modify('+1 day')->format('Y-m-d'),'type_filter'=>($entry['kind'] ?? '') === 'lunar' ? 'lunar' : 'solar','visibility_filter'=>'all'],'','&',PHP_QUERY_RFC3986);
    }
    return $safe.'#solar-eclipse-'.$entry['id'];
}

/** Shared presentation availability; solar UUIDs and lunar UTC dates stay separate. */
function eclipseSimulationEntryForEvent(array $event): ?array
{
    return lunarSimulationEntryForEvent($event) ?? solarSimulationEntryForEvent($event);
}

// Historical name retained for existing call sites and solar integrations.
function renderSolarSimulationLink(array $event, bool $card = false): void
{
    $entry=eclipseSimulationEntryForEvent($event); if ($entry===null) return;
    $query=['id'=>$entry['id']];
    $return=astronomyLocationReturnPath($_SERVER['REQUEST_URI'] ?? null);
    if ($return!==null && basename((string)parse_url($return,PHP_URL_PATH))==='eclipses.php' && strlen($return)<=2048) $query['return']=$return;
    $url='eclipse-simulacion.php?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    echo '<a class="calendar-action context-action solar-simulation-link" aria-label="Simulación 3D" title="Simulación 3D" data-solar-simulation-id="'.htmlspecialchars($entry['id'],ENT_QUOTES,'UTF-8').'" href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.astronomyNavigationIcon('globe').'</a>';
}
