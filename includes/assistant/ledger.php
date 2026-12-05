<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** Single-host private prototype. Integer micro-USD; locks never span network calls. */
final class AssistantLedger
{
    public function __construct(private readonly string $directory) {}

    public function transaction(Closure $change): array
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('ledger_unavailable');
        }
        $lock = fopen($this->directory . '/ledger.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('ledger_unavailable');
        chmod($this->directory . '/ledger.lock', 0600);
        try {
            $path = $this->directory . '/ledger.json';
            $state = is_file($path) ? json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR)
                : ['version' => 1, 'budget_micro_usd' => ASSISTANT_BUDGET_MICRO_USD, 'requests' => []];
            if (!is_array($state) || ($state['version'] ?? null) !== 1
                || ($state['budget_micro_usd'] ?? null) !== ASSISTANT_BUDGET_MICRO_USD || !is_array($state['requests'] ?? null)) {
                throw new RuntimeException('ledger_corrupt');
            }
            $before = $state;
            $result = $change($state);
            if ($state === $before && is_file($path)) return $result;
            $temp = tempnam($this->directory, '.ledger-');
            if ($temp === false) throw new RuntimeException('ledger_unavailable');
            try {
                chmod($temp, 0600);
                if (file_put_contents($temp, assistantJson($state)) === false || !rename($temp, $path)) {
                    throw new RuntimeException('ledger_unavailable');
                }
            } finally { if (is_file($temp)) unlink($temp); }
            return $result;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public static function cost(int $input, int $output, array $price): int
    {
        foreach (['input_micro_usd_per_million', 'output_micro_usd_per_million'] as $key) {
            if (!is_int($price[$key] ?? null) || $price[$key] < 1 || $price[$key] > 1000000000) {
                throw new InvalidArgumentException('price_not_approved');
            }
        }
        if ($input < 0 || $input > 10000000 || $output < 0 || $output > 10000000) {
            throw new InvalidArgumentException('invalid_usage');
        }
        return intdiv($input * $price['input_micro_usd_per_million'] + $output * $price['output_micro_usd_per_million'] + 999999, 1000000);
    }

    public function reserve(string $id, string $hash, string $model, int $reservation): array
    {
        if (!preg_match('/\A[0-9a-f]{32}\z/', $id) || !preg_match('/\A[0-9a-f]{64}\z/', $hash) || $reservation < 1) {
            throw new InvalidArgumentException('invalid_request_identity');
        }
        return $this->transaction(static function (&$state) use ($id, $hash, $model, $reservation): array {
            if (isset($state['requests'][$id])) {
                if (!hash_equals($state['requests'][$id]['hash'], $hash)) throw new InvalidArgumentException('idempotency_conflict');
                return ['dispatch' => false, 'receipt' => $state['requests'][$id]];
            }
            $committed = 0; $active = false;
            foreach ($state['requests'] as $r) {
                $committed += $r['cost_micro_usd'] ?? $r['reserved_micro_usd'];
                if ($r['state'] === 'dispatching') $active = true;
            }
            if ($committed + $reservation > ASSISTANT_BUDGET_MICRO_USD) throw new RuntimeException('experimental_budget_exhausted');
            if ($active) throw new RuntimeException('request_already_in_progress');
            $state['requests'][$id] = ['hash' => $hash, 'model' => $model, 'state' => 'dispatching',
                'reserved_micro_usd' => $reservation, 'created_at' => gmdate('c')];
            return ['dispatch' => true, 'receipt' => $state['requests'][$id]];
        });
    }

    public function finish(string $id, ?array $usage, array $price, string $status): array
    {
        return $this->transaction(static function (&$state) use ($id, $usage, $price, $status): array {
            if (!isset($state['requests'][$id])) throw new RuntimeException('unknown_request');
            $r = &$state['requests'][$id];
            if ($r['state'] !== 'dispatching') return $r;
            $r['state'] = $usage === null ? 'uncertain' : 'completed';
            $r['status'] = $status;
            if ($usage !== null) {
                $r['usage'] = $usage;
                $r['cost_micro_usd'] = self::cost($usage['input_tokens'], $usage['output_tokens'], $price);
            }
            $r['finished_at'] = gmdate('c');
            return $r;
        });
    }

    public function summary(): array
    {
        return $this->transaction(static function (&$state): array {
            $cost = $reserved = 0;
            foreach ($state['requests'] as $r) {
                if (isset($r['cost_micro_usd'])) $cost += $r['cost_micro_usd']; else $reserved += $r['reserved_micro_usd'];
            }
            return ['budget_micro_usd' => ASSISTANT_BUDGET_MICRO_USD, 'estimated_cost_micro_usd' => $cost,
                'reserved_or_uncertain_micro_usd' => $reserved, 'remaining_micro_usd' => max(0, ASSISTANT_BUDGET_MICRO_USD - $cost - $reserved),
                'calls' => count($state['requests'])];
        });
    }
}
