<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/accounting.php';

/** Single-host private prototype. Exact nano-USD with preserved legacy micro-USD receipts; locks never span network calls. */
final class AssistantLedger
{
    public function __construct(private readonly string $directory,
        private readonly int $budgetMicro = ASSISTANT_BUDGET_MICRO_USD, private readonly int $priorNano = 0)
    {
        if (PHP_INT_SIZE < 8) throw new RuntimeException('accounting_requires_64_bit_integers');
        if ($budgetMicro < 0 || $budgetMicro > ASSISTANT_BUDGET_MICRO_USD || $priorNano < 0 || $priorNano > ASSISTANT_BUDGET_MICRO_USD * 1000) {
            throw new InvalidArgumentException('invalid_experimental_budget');
        }
    }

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
                $encoded=assistantJson($state);$handle=fopen($temp,'wb');
                if ($handle===false) throw new RuntimeException('ledger_unavailable');
                try {
                    if (fwrite($handle,$encoded)!==strlen($encoded)||!fflush($handle)||(function_exists('fsync')&&!fsync($handle))) throw new RuntimeException('ledger_unavailable');
                } finally {fclose($handle);}
                if (!rename($temp,$path)) throw new RuntimeException('ledger_unavailable');
            } finally { if (is_file($temp)) unlink($temp); }
            return $result;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public static function cost(int $input, int $output, array $price): int
    {
        // Compatibility API: this is a preventive reservation, rounded upwards for v1 callers.
        return intdiv(assistantReservationNano($input,$output,$price)+999,1000);
    }

    private static function committed(array $r): int
    {
        foreach (['cost_micro_usd','reserved_micro_usd','cost_nano_usd','exact_cost_nano_usd','reserved_nano_usd'] as $key) {
            if (isset($r[$key])&&(!is_int($r[$key])||$r[$key]<0||$r[$key]>1000000000000000)) throw new RuntimeException('ledger_corrupt');
        }
        if (!isset($r['reserved_micro_usd'])||!in_array($r['state']??null,['dispatching','uncertain','completed'],true)) throw new RuntimeException('ledger_corrupt');
        if ($r['state']==='completed'&&!isset($r['cost_micro_usd'])&&!isset($r['cost_nano_usd'])&&!isset($r['exact_cost_nano_usd'])) throw new RuntimeException('ledger_corrupt');
        $known=$r['cost_nano_usd']??$r['exact_cost_nano_usd']??(($r['cost_micro_usd']??0)*1000);
        // Preserve historical micro-USD rounding as conservative budget commitment.
        $known=max($known,($r['cost_micro_usd']??0)*1000);
        if ($r['state']!=='completed') return max($known,$r['reserved_nano_usd']??$r['reserved_micro_usd']*1000);
        return $known;
    }

    public function reserve(string $id, string $hash, string $model, int $reservation,?int $exactReservationNano=null,?int $promptVersion=null): array
    {
        if (!preg_match('/\A[0-9a-f]{32}\z/', $id) || !preg_match('/\A[0-9a-f]{64}\z/', $hash) || $reservation < 1 || ($exactReservationNano!==null&&($exactReservationNano<1||$exactReservationNano>$reservation*1000))) {
            throw new InvalidArgumentException('invalid_request_identity');
        }
        $budgetNano = $this->budgetMicro * 1000;
        $priorNano = $this->priorNano;
        return $this->transaction(static function (&$state) use ($id, $hash, $model, $reservation,$exactReservationNano,$budgetNano,$priorNano,$promptVersion): array {
            if (isset($state['requests'][$id])) {
                if (!hash_equals($state['requests'][$id]['hash'], $hash)) throw new InvalidArgumentException('idempotency_conflict');
                return ['dispatch' => false, 'receipt' => $state['requests'][$id]];
            }
            $committed = $priorNano; $active = false;
            foreach ($state['requests'] as $r) {
                $committed += self::committed($r);
                if (in_array($r['state'],['dispatching','uncertain'],true)) $active=true;
            }
            if ($committed + ($exactReservationNano??$reservation*1000) > $budgetNano) throw new RuntimeException('experimental_budget_exhausted');
            if ($active) throw new RuntimeException('request_already_in_progress');
            $state['requests'][$id] = ['hash' => $hash, 'model' => $model, 'state' => 'dispatching',
                'reserved_micro_usd' => $reservation,'reserved_nano_usd'=>$exactReservationNano??$reservation*1000, 'created_at' => gmdate('c')];
            if ($promptVersion!==null) $state['requests'][$id]['prompt_version']=$promptVersion;
            return ['dispatch' => true, 'receipt' => $state['requests'][$id]];
        });
    }

    public function finish(string $id, ?array $usage, array $price, string $status): array
    {
        return $this->transaction(static function (&$state) use ($id, $usage, $price, $status): array {
            if (!isset($state['requests'][$id])) throw new RuntimeException('unknown_request');
            $r = &$state['requests'][$id];
            if ($r['state'] !== 'dispatching') return $r;
            $r['state']='uncertain';$r['status']=$status;
            if ($usage!==null) {
                try {
                    $normalized=assistantNormalizeUsage($usage);$cost=assistantUsageCostNano($normalized,$price);
                    $r['usage']=$normalized;$r['cost_nano_usd']=$cost;$r['cost_micro_usd']=intdiv($cost+999,1000);
                    $r['pricing_revision']=$price['revision']??null;
                    if ($normalized['input_tokens']>ASSISTANT_RESERVED_INPUT_TOKENS||$normalized['output_tokens']>ASSISTANT_MAX_OUTPUT_TOKENS
                        ||$cost>($r['reserved_nano_usd']??$r['reserved_micro_usd']*1000)) {
                        $r['accounting_error']='usage_bound_exceeded';
                    } else $r['state']='completed';
                } catch (Throwable) {$r['accounting_error']='usage_or_price_unknown';}
            }
            $r['finished_at'] = gmdate('c');
            return $r;
        });
    }

    public function summary(): array
    {
        return $this->transaction(function (&$state): array {
            $cost=intdiv($this->priorNano+999,1000);
            $nano=$committed=$this->priorNano;
            $reserved=$uncertain=$inflight=0;
            foreach ($state['requests'] as $r) {
                $commit=self::committed($r);$committed+=$commit;
                $exact=$r['cost_nano_usd']??$r['exact_cost_nano_usd']??(($r['cost_micro_usd']??0)*1000);
                if (isset($r['cost_micro_usd'])) {$cost+=$r['cost_micro_usd'];$nano+=$exact;}
                if ($r['state']!=='completed') $reserved+=intdiv(max(0,$commit-($r['cost_micro_usd']??0)*1000)+999,1000);
                if ($r['state']==='uncertain') $uncertain++;
                if ($r['state']==='dispatching') $inflight++;
            }
            return ['budget_micro_usd'=>$this->budgetMicro,'estimated_cost_micro_usd'=>$cost,
                'estimated_cost_nano_usd'=>$nano,'committed_nano_usd'=>$committed,'uncertain_calls'=>$uncertain,'inflight_calls'=>$inflight,
                'reserved_or_uncertain_micro_usd'=>$reserved,'remaining_micro_usd'=>max(0,intdiv($this->budgetMicro*1000-$committed,1000)),
                'calls'=>count($state['requests'])];
        });
    }
}
