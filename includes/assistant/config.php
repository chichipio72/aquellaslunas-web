<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/api-config.php';

const ASSISTANT_DEFAULT_MODEL = 'gpt-6-luna';
const ASSISTANT_PRIVATE_CONFIG = '/home/aquellaslunascom/config/asistente-astronomico.php';
const ASSISTANT_BUDGET_MICRO_USD = 5000000;
const ASSISTANT_MAX_OUTPUT_TOKENS = 2048;
const ASSISTANT_RESERVED_INPUT_TOKENS = 65536;
const ASSISTANT_MAX_REQUEST_BYTES = 32768;

/** Private configuration only; never accept a path, credential or enabling flag from HTTP. */
function assistantPrivateConfig(?string $path = null): array
{
    $path ??= getenv('ASSISTANT_PRIVATE_CONFIG_FILE') ?: ASSISTANT_PRIVATE_CONFIG;
    $real = realpath($path);
    $root = realpath(dirname(__DIR__, 2));
    if ($real !== false && $root !== false && ($real === $root || str_starts_with($real, $root . '/'))) {
        throw new RuntimeException('La configuración del asistente debe estar fuera de la web.');
    }
    try { $private = loadAstronomyProductionConfig($path); }
    catch (Throwable) {
        // Do not chain a parser exception which could contain part of a private literal.
        throw new RuntimeException('assistant_private_config_invalid');
    }
    return [
        'model' => assistantConfiguredModel($private['model'] ?? ASSISTANT_DEFAULT_MODEL),
        'enabled' => ($private['enabled'] ?? false) === true,
        'generation_enabled' => ($private['generation_enabled'] ?? false) === true,
        'openai_api_key' => is_string($private['openai_api_key'] ?? null) ? trim($private['openai_api_key']) : '',
        'approved_prices' => is_array($private['approved_prices'] ?? null) ? $private['approved_prices'] : [],
    ];
}

function assistantPriceReferences(): array
{
    return json_decode(file_get_contents(__DIR__ . '/model-prices.json'), true, 16, JSON_THROW_ON_ERROR);
}

function assistantJson(array $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function assistantKeys(array $value, array $keys): void
{
    if (array_diff(array_keys($value), $keys) || array_diff($keys, array_keys($value))) {
        throw new InvalidArgumentException('Campos incompletos o desconocidos.');
    }
}

function assistantText(mixed $value, int $characters, bool $empty = false): string
{
    if (!is_string($value) || !preg_match('//u', $value) || strlen($value) > $characters * 4
        || !preg_match('/\A.{0,' . $characters . '}\z/us', $value) || (!$empty && trim($value) === '')
        || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) {
        throw new InvalidArgumentException('Texto inválido o demasiado extenso.');
    }
    return trim($value);
}

function assistantConfiguredModel(mixed $model): string
{
    if (!is_string($model)||!preg_match('/\A[a-zA-Z0-9._:-]{1,160}\z/',$model)) throw new InvalidArgumentException('invalid_configured_model');
    return $model;
}
