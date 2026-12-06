<?php
declare(strict_types=1);

require_once __DIR__.'/api-client.php';

/** Presentation identity from the global instant, independent of local visibility. */
function lunarSimulationEntryForEvent(array $event): ?array
{
    if (($event['subtype'] ?? '') !== 'lunar_eclipse') return null;
    $instant = $event['details']['eclipse_global']['maximum'] ?? $event['datetime'] ?? null;
    if (!is_string($instant) || !preg_match('/^\d{4}-\d{2}-\d{2}T/', $instant)) return null;
    try { $date = (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'); }
    catch (Throwable) { return null; }
    if ($date < '1900-01-01' || $date > '2050-12-31') return null;
    return ['id'=>'lunar-'.$date, 'date'=>$date, 'kind'=>'lunar'];
}

/** Positions are calculated on request; no polygons or persistent visibility cache. */
function lunarSimulationConfig(string $dateText): array
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateText, new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d') !== $dateText || $dateText < '1900-01-01' || $dateText > '2050-12-31') throw new InvalidArgumentException('Fecha inválida.');
    // One owner-side series replaces the remote call formerly made for every frame.
    $remote=aquellosCielosOwnerOperation('lunar-simulation',['date'=>$dateText],180);
    if($remote!==null)return $remote;
    $events = (new AstronomyEngine\LunarEclipseCalculator())->events($date, $date->modify('+1 day'));
    if (count($events) !== 1) throw new OutOfBoundsException('No existe un eclipse lunar en esa fecha.');
    $event = $events[0];
    $contacts = [];
    foreach ($event->contacts->all() as $code=>$at) $contacts[$code] = $at?->format(DateTimeInterface::ATOM);
    $geometry = new AstronomyEngine\SolarEclipseShadowGeometry();
    $sample = static function (DateTimeImmutable $at) use ($geometry): array {
        $g = $geometry->calculate($at);
        return ['utc'=>$at->format(DateTimeInterface::ATOM), 'moon'=>$g['moon_position_earth_fixed_km'], 'sun'=>$g['sun_position_earth_fixed_km']];
    };
    $start = $event->contacts->P1->getTimestamp() - 600;
    $end = $event->contacts->P4->getTimestamp() + 600;
    $frames = [];
    for ($time=$start; $time<=$end; $time+=30) $frames[] = $sample($date->setTimestamp($time));
    // Exact interval endpoints supplement the regular timeline for the fixed union.
    $contactSamples = [];
    foreach ($event->contacts->all() as $at) if ($at !== null) $contactSamples[] = $sample($at);
    return ['mode'=>'public','kind'=>'lunar', 'identity'=>['id'=>'lunar-'.$dateText,'date'=>$dateText,'type'=>$event->classification,
        'maximum_utc'=>$event->maximum->format(DateTimeInterface::ATOM)], 'lunar'=>['frames'=>$frames,'contact_samples'=>$contactSamples,'contacts'=>$contacts]];
}
