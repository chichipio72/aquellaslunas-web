<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/lunar-eclipse-simulation.php';
require_once __DIR__.'/../includes/solar-eclipse-simulation.php';
function lunarSimulationAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach (['2026-03-03'=>'total','2026-08-28'=>'partial','2027-02-20'=>'penumbral'] as $day=>$type) {
    $config=lunarSimulationConfig($day);
    lunarSimulationAssert($config['identity']['type']===$type, 'Tipo de eclipse');
    $frames=$config['lunar']['frames'];
    lunarSimulationAssert(count($frames)>20, 'Muestras temporales');
    foreach ($frames as $i=>$frame) if ($i) lunarSimulationAssert(strtotime($frame['utc'])-strtotime($frames[$i-1]['utc'])===30, 'Paso de 30 segundos');
    $at=new DateTimeImmutable($config['identity']['maximum_utc']);
    $g=(new AstronomyEngine\SolarEclipseShadowGeometry())->calculate($at);
    $moon=$g['moon_position_earth_fixed_km'];
    // Independent topocentric engine: check signs and altitudes at diverse locations,
    // including near-polar observers and both sides of the date line.
    foreach ([[-34.6,-58.4],[40,-3],[0,179],[0,-179],[80,30],[-80,-150]] as [$lat,$lon]) {
        $phi=deg2rad($lat);$lambda=deg2rad($lon);$e2=.00669438;
        $normal=[cos($phi)*cos($lambda),cos($phi)*sin($lambda),sin($phi)];
        $n=6378.14/sqrt(1-$e2*sin($phi)**2);
        $ray=[$moon['x']-$n*$normal[0],$moon['y']-$n*$normal[1],$moon['z']-$n*(1-$e2)*$normal[2]];
        $alt=rad2deg(asin(($ray[0]*$normal[0]+$ray[1]*$normal[1]+$ray[2]*$normal[2])/sqrt(array_sum(array_map(static fn($v)=>$v*$v,$ray)))));
        $reference=(new AstronomyEngine\EclipseTopocentricGeometry())->calculate($at,new AstronomyEngine\EclipseObserver($lat,$lon,'UTC',0));
        lunarSimulationAssert(abs($alt-$reference['moon']['altitude_degrees'])<.02,'Coherencia de horizonte topocéntrico');
    }
    $entry=lunarSimulationEntryForEvent(['subtype'=>'lunar_eclipse','datetime'=>$at->format(DateTimeInterface::ATOM),'details'=>['eclipse_local'=>['visible'=>false]]]);
    lunarSimulationAssert($entry['id']==='lunar-'.$day,'Acceso independiente de visibilidad local');
    lunarSimulationAssert(str_contains(solarSimulationReturnUrl($entry,'https://example.com/'),'type_filter=lunar'),'Regreso lunar seguro');
    echo "$day $type: OK\n";
}
foreach (['2026-02-30','1899-12-31','2051-01-01'] as $date) {
    try { lunarSimulationConfig($date); throw new RuntimeException('Se aceptó fecha inválida'); }
    catch (InvalidArgumentException) {}
}
try { lunarSimulationConfig('2026-03-10'); throw new RuntimeException('Se aceptó un día sin eclipse'); }
catch (OutOfBoundsException) {}
echo "Validaciones y horizonte: OK\n";
