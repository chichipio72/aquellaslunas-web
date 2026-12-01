<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/solar-eclipse-simulation.php';
function simulationAssert(bool $condition,string $message):void { if (!$condition) throw new RuntimeException($message); }
$catalog=new SolarGeometryCatalog();
$_SERVER['SCRIPT_NAME']='/astro/eclipse-simulacion.php';
foreach ($catalog->catalog['events'] as $entry) {
    $event=['subtype'=>'solar_eclipse','datetime'=>$entry['maximum_utc'],'details'=>['solar_eclipse_global'=>['global_type'=>$entry['type']]]];
    simulationAssert(solarSimulationEntryForEvent($event,$catalog)['id']===$entry['id'],'Web contract join');
    simulationAssert(solarSimulationEntryForEvent($event+['id'=>$entry['id']],$catalog)['id']===$entry['id'],'UUID');
    simulationAssert(solarSimulationEntryForEvent($event+['event_key'=>$entry['event_key']],$catalog)['id']===$entry['id'],'Event key');
    simulationAssert(solarSimulationEntryForEvent($event+['source_id'=>$entry['source_id']],$catalog)['id']===$entry['id'],'Source ID');
}
$entry=$catalog->catalog['events'][0];
$event=['subtype'=>'solar_eclipse','datetime'=>$entry['maximum_utc']];
$offsetEvent=['subtype'=>'solar_eclipse','datetime'=>(new DateTimeImmutable($entry['maximum_utc']))->setTimezone(new DateTimeZone('+14:00'))->format(DATE_ATOM)];
simulationAssert(solarSimulationEntryForEvent($offsetEvent,$catalog)['id']===$entry['id'],'Used local calendar date');
simulationAssert(solarSimulationEntryForEvent($event+['id'=>'00000000-0000-0000-0000-000000000000'],$catalog)===null,'Unknown UUID fallback');
simulationAssert(solarSimulationEntryForEvent(['subtype'=>'lunar_eclipse','datetime'=>$entry['maximum_utc']],$catalog)===null,'Lunar match');
simulationAssert(solarSimulationEntryForEvent(['subtype'=>'solar_eclipse','datetime'=>'2026-01-01T00:00:00Z'],$catalog)===null,'Non-event date');
$correct='/astro/eclipses.php?filters_submitted=1&start_date=1900-05-27&end_date=1900-05-29';
simulationAssert(solarSimulationReturnUrl($entry,$correct)===$correct.'#solar-eclipse-'.$entry['id'],'Lost filter context');
foreach (['https://evil.test/astro/eclipses.php','//evil.test/eclipses.php','/astro/admin/index.php','/astro/../eclipses.php','/eclipses.php','/astro/eclipses.php#evil', ['bad']] as $return) {
    $safe=solarSimulationReturnUrl($entry,$return);
    simulationAssert(str_starts_with($safe,'eclipses.php?filters_submitted=1&'),'Unsafe return accepted');
    simulationAssert(str_ends_with($safe,'#solar-eclipse-'.$entry['id']),'Wrong return identity');
}
echo "Solar simulation: 340 identities/joins, lunar/unknown rejection, internal return guards passed\n";
