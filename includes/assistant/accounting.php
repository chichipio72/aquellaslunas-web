<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
/** Integer nano-USD. Approved rates in micro-USD/million must be exactly representable. */
function assistantPriceRates(array $price): array
{
    if (PHP_INT_SIZE<8) throw new RuntimeException('accounting_requires_64_bit_integers');
    $rates=[];
    foreach (['input','cached_input','cache_write_30m','cache_write_12h','output'] as $name) {
        $v=$price[$name.'_micro_usd_per_million']??null;
        if (!is_int($v)||$v<0||$v>1000000000||$v%1000!==0) throw new InvalidArgumentException('price_not_approved');
        $rates[$name]=intdiv($v,1000);
    }
    if ($rates['input']===0||$rates['output']===0) throw new InvalidArgumentException('price_not_approved');
    return $rates;
}
function assistantNormalizeUsage(array $u): array
{
    $details=$u['input_tokens_details']??null;$out=$u['output_tokens_details']??null;
    if (!is_array($details)||!is_array($out)) throw new InvalidArgumentException('invalid_usage');
    foreach (['input_tokens'=>$u['input_tokens']??null,'output_tokens'=>$u['output_tokens']??null,
        'cached'=>$details['cached_tokens']??null,'written'=>$details['cache_write_tokens']??null,'reasoning'=>$out['reasoning_tokens']??null] as $v)
        if (!is_int($v)||$v<0||$v>10000000) throw new InvalidArgumentException('invalid_usage');
    $cached=$details['cached_tokens'];$written=$details['cache_write_tokens'];
    $w=$details['cache_write_tokens_details']??($written===0?['ttl_30m_tokens'=>0,'ttl_12h_tokens'=>0]:null);
    if (!is_array($w)) throw new InvalidArgumentException('unknown_cache_write_lifetime');
    assistantKeys($w,['ttl_30m_tokens','ttl_12h_tokens']);
    foreach (['ttl_30m_tokens','ttl_12h_tokens'] as $key) if (!is_int($w[$key]??null)||$w[$key]<0||$w[$key]>10000000) throw new InvalidArgumentException('invalid_usage');
    if ($w['ttl_30m_tokens']+$w['ttl_12h_tokens']!==$written||$cached+$written>$u['input_tokens']||$out['reasoning_tokens']>$u['output_tokens']) throw new InvalidArgumentException('invalid_usage');
    return ['input_tokens'=>$u['input_tokens'],'output_tokens'=>$u['output_tokens'],
        'input_tokens_details'=>['cached_tokens'=>$cached,'cache_write_tokens'=>$written,'cache_write_tokens_details'=>$w],
        'output_tokens_details'=>['reasoning_tokens'=>$out['reasoning_tokens']],
        'cached_input_tokens'=>$cached,'cache_write_tokens'=>$written,'reasoning_tokens'=>$out['reasoning_tokens']];
}
function assistantUsageCostNano(array $usage,array $price): int
{
    $u=assistantNormalizeUsage($usage);$p=assistantPriceRates($price);$d=$u['input_tokens_details'];$w=$d['cache_write_tokens_details'];
    return ($u['input_tokens']-$d['cached_tokens']-$d['cache_write_tokens'])*$p['input']+$d['cached_tokens']*$p['cached_input']
        +$w['ttl_30m_tokens']*$p['cache_write_30m']+$w['ttl_12h_tokens']*$p['cache_write_12h']+$u['output_tokens']*$p['output'];
}
function assistantReservationNano(int $input,int $output,array $price): int
{
    if ($input<0||$input>10000000||$output<0||$output>10000000) throw new InvalidArgumentException('invalid_usage');
    $p=assistantPriceRates($price);
    return $input*max($p['input'],$p['cached_input'],$p['cache_write_30m'],$p['cache_write_12h'])+$output*$p['output'];
}
