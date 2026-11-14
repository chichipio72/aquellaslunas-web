<?php

require_once __DIR__ . '/editorial-configuration.php';

/** Complete the normalized lunar instant with solar coordinates at that same instant. */
function astronomyMoonObservabilityContext(array $instant, array $location): array
{
    try {
        $observer = new AstronomyEngine\Facade\AstronomyObserver(
            (float) $location['latitude'], (float) $location['longitude'], $location['timezone'],
            (float) ($location['elevation_meters'] ?? 0)
        );
        $search = new AstronomyEngine\MoonVisibilitySearch(new AstronomyEngine\MoonVisibilityProvider($observer));
        $instant['observability_evaluation'] = $search->evaluate(AstronomyEngine\MoonVisibilityTime::fromDate($instant['instant']));
    } catch (Throwable $exception) {
        // Missing geometry must never become a positive visibility claim.
    }
    return $instant;
}

/** Qualitative assessment, not a forecast of detection, weather or local obstructions. */
function astronomyMoonObservability(array $instant): array
{
    $altitude = $instant['altitude_degrees'] ?? null;
    $state = 'unknown';
    $separation = null;
    if (is_numeric($altitude) && is_finite((float) $altitude) && abs((float) $altitude) <= 90) {
        $state = (float) $altitude > 0 ? 'above_unknown' : 'below';
        $evaluation = $instant['observability_evaluation'] ?? null;
        if ($state !== 'below' && is_array($evaluation)) {
            $separation = $evaluation['sunMoonSeparationDegrees'];
            if ($evaluation['visibility'] === AstronomyEngine\MoonVisibilityContrast::NO_VISIBLE) $state = 'difficult';
            elseif ($evaluation['visibility'] === AstronomyEngine\MoonVisibilityContrast::VISIBLE_EXPERIMENTADOS) $state = 'difficult';
            else $state = $evaluation['sunAltitudeDegrees'] >= 0 ? 'day' : ($evaluation['sunAltitudeDegrees'] > -6 ? 'twilight' : 'night');
        }
    }
    return [
        'state' => $state,
        'above_horizon' => $state === 'unknown' ? null : $state !== 'below',
        'separation_degrees' => $separation,
        'text' => astronomyEditorialText($state === 'below' ? 'home.moon.below' : 'moon.observation.' . $state),
    ];
}

/** Shared page entry point: computation failures remain distinct from an absent opportunity. */
function astronomyMoonVisibilityReading(DateTimeImmutable $now, array $location, ?string $cachePath = null): ?array
{
    require_once __DIR__ . '/moon-visibility-presentation.php';
    try {
        $reading = moonVisibilityReading($now, $location, $cachePath);
        astronomyRecordDiagnostic([
            'label' => 'Próxima visibilidad lunar', 'requested_source' => 'php', 'used_source' => 'php',
            'total_ms' => $reading['cost']['milliseconds'], 'cache_status' => $reading['cost']['cache'],
            'result_count' => $reading['cost']['positions'], 'outcome' => 'success',
        ]);
        return $reading;
    } catch (Throwable $exception) {
        error_log('Aquellas Lunas lunar visibility calculation unavailable [' . get_class($exception) . ']');
        return null;
    }
}
