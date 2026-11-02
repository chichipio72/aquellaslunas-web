<?php

declare(strict_types=1);

require_once __DIR__ . '/contracts.php';

/** Estado efímero local al hosting, nunca parte del despliegue ni de la web pública. */
final class AndroidRuntime
{
    private readonly string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? sys_get_temp_dir() . '/aquellas-lunas-android-' . substr(hash('sha256', dirname(__DIR__, 2)), 0, 16);
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new AndroidServiceError(503, 'storage_unavailable', 'Servicio temporalmente no disponible', true, 60);
        }
        if (is_link($this->directory)) throw new RuntimeException('Directorio temporal no válido.');
    }

    public function locked(string $key, callable $operation): mixed
    {
        $path = $this->directory . '/' . hash('sha256', $key) . '.lock';
        $handle = @fopen($path, 'c+');
        if ($handle === false) throw new AndroidServiceError(503, 'storage_unavailable', 'Servicio temporalmente no disponible', true, 60);
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new AndroidServiceError(503, 'request_in_progress', 'Actualización en curso', true, 5);
        }
        try { return $operation(); }
        finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    public function read(string $key): ?array
    {
        $path = $this->directory . '/' . hash('sha256', $key) . '.json';
        if (!is_file($path) || filesize($path) > 524288) return null;
        $raw = @file_get_contents($path);
        if (!is_string($raw)) return null;
        try { $value = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (JsonException) { return null; }
        return is_array($value) ? $value : null;
    }

    public function write(string $key, array $value): void
    {
        $json = androidJson($value);
        if (strlen($json) > 524288) throw new RuntimeException('Estado temporal demasiado grande.');
        $path = $this->directory . '/' . hash('sha256', $key) . '.json';
        $temporary = @tempnam($this->directory, 'write-');
        if ($temporary === false) throw new RuntimeException('No se pudo escribir el estado temporal.');
        try {
            if (file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
                throw new RuntimeException('No se pudo guardar el estado temporal.');
            }
        } finally { if (is_file($temporary)) unlink($temporary); }
    }

    /** Ventanas fijas, contadores globales y por cliente. No guarda IP en claro. */
    public function limit(array $rules, int $now): void
    {
        $this->locked('limits', function () use ($rules, $now): void {
            $state = $this->read('limits') ?? [];
            foreach ($state as $key => $counter) {
                if (!is_array($counter) || ($counter['until'] ?? 0) <= $now) unset($state[$key]);
            }
            foreach ($rules as [$name, $maximum, $period]) {
                $key = hash('sha256', $name . ':' . intdiv($now, $period));
                if (($state[$key]['count'] ?? 0) >= $maximum || (!isset($state[$key]) && count($state) >= 2048)) {
                    throw new AndroidServiceError(429, 'rate_limited', 'Demasiadas solicitudes', true, $period - $now % $period);
                }
            }
            foreach ($rules as [$name, $maximum, $period]) {
                $key = hash('sha256', $name . ':' . intdiv($now, $period));
                $state[$key] = ['count' => ($state[$key]['count'] ?? 0) + 1, 'until' => (intdiv($now, $period) + 1) * $period];
            }
            $this->write('limits', $state);
        });
    }

    public function clientLimit(string $route, string $remoteAddress, int $now): void
    {
        // No confía en X-Forwarded-For/CF-Connecting-IP enviados sin validar el proxy.
        $client = hash('sha256', $remoteAddress);
        $this->limit([['public-global', 600, 60], ['public-' . $client, 60, 60],
            [$route . '-' . $client, $route === 'weather' ? 10 : 30, 60]], $now);
    }

    public function upstreamLimit(int $now): void
    {
        $this->locked('upstream-budget', function () use ($now): void {
            $state = $this->read('upstream-budget');
            $attempts = array_values(array_filter(is_array($state['attempts'] ?? null) ? $state['attempts'] : [],
                static fn(mixed $time): bool => is_int($time) && $time > $now - 86400));
            if (count($attempts) >= 9000) {
                throw new AndroidServiceError(429, 'rate_limited', 'Límite meteorológico alcanzado', true,
                    max(1, min($attempts) + 86400 - $now));
            }
            $this->limit([['upstream-minute', 60, 60], ['upstream-hour', 4500, 3600]], $now);
            $attempts[] = $now;
            $this->write('upstream-budget', ['attempts' => $attempts]);
        });
    }

    public function weatherLock(string $key, callable $operation): mixed
    {
        // Pool fijo: una ubicación arbitraria nunca crea un lock nuevo sin límite.
        return $this->locked('weather-slot-' . (hexdec(substr(hash('sha256', $key), 0, 4)) % 32), $operation);
    }

    public function weatherSlot(string $key): string
    {
        // Pool fijo: una colisión sólo pierde caché y nunca mezcla ubicaciones.
        return 'weather-' . (hexdec(substr(hash('sha256', $key), 0, 4)) % 256);
    }
}
