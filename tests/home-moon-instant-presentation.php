<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/home-sky.php';

function homeMoonInstantAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$base = ['phase_name' => 'gibosa creciente', 'illumination_percent' => 50.0];
homeMoonInstantAssert(homeMoonInstantPhaseLabel(array_replace($base, ['illumination_percent' => 99.0])) === 'Luna llena', 'El umbral de Luna llena no es 99 %.');
homeMoonInstantAssert(homeMoonInstantPhaseLabel(array_replace($base, ['illumination_percent' => 1.0])) === 'Luna nueva', 'El umbral de Luna nueva no es 1 %.');
homeMoonInstantAssert(homeMoonInstantPhaseLabel(array_replace($base, ['illumination_percent' => 98.99])) === 'Gibosa creciente', 'La fase intermedia no conservó el nombre instantáneo.');
homeMoonInstantAssert(homeMoonInstantPhaseLabel(['phase_name' => 'luna llena', 'illumination_percent' => 97.0, 'cycle_angle_degrees' => 160.0]) === 'Gibosa creciente', 'El nombre amplio del motor presentó Luna llena por debajo de 99 %.');
homeMoonInstantAssert(homeMoonInstantPhaseLabel(['phase_name' => 'luna llena', 'illumination_percent' => 97.0, 'cycle_angle_degrees' => 200.0]) === 'Gibosa menguante', 'El nombre amplio del motor perdió el sentido menguante por debajo de 99 %.');
homeMoonInstantAssert(homeMoonInstantPhaseLabel(['phase_name' => 'luna nueva', 'illumination_percent' => 3.0, 'cycle_angle_degrees' => 20.0]) === 'Creciente', 'El nombre amplio del motor presentó Luna nueva por encima de 1 %.');

$validated = homeValidateMoonInstant([
    'datetime' => ['local' => '2026-10-25T20:00:00-03:00'],
    'observer' => ['altitude_degrees' => 30.0, 'azimuth_degrees' => 90.0, 'above_horizon' => false],
    'phase' => ['name' => 'gibosa creciente', 'age_days' => 14.0, 'cycle_angle_degrees' => 170.0, 'illumination_percent' => 99.6],
    'distance' => ['topocentric_kilometers' => 380000.0],
]);
homeMoonInstantAssert(is_array($validated) && $validated['illumination_percent'] === 99.6, 'La presentación perdió la iluminación instantánea.');
homeMoonInstantAssert(is_numeric($validated['apparent_size_percent']) && $validated['apparent_size_percent'] > 100.0, 'El tamaño aparente no se derivó de la distancia instantánea.');

homeMoonInstantAssert($validated['above_horizon'] === true, 'La altura positiva debe corregir el flag contradictorio del proveedor.');

echo "Presentación lunar instantánea de Inicio: OK\n";
