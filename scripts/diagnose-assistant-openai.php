<?php
declare(strict_types=1);

// Standalone CLI / reviewed temporary guarded probe. Only GET /v1/models.
if (PHP_SAPI !== 'cli' && !defined('ASSISTANT_TEMPORARY_PROBE')) { http_response_code(404); exit; }
ini_set('display_errors', '0');
$started = hrtime(true);
$report = ['diagnostic_version' => 1, 'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'endpoint' => 'GET /v1/models', 'generation_requests' => 0, 'project_spend_limit_verified' => false];
try {
    $path = '/home/aquellaslunascom/config/asistente-astronomico.php';
    if (!is_file($path) || !is_readable($path)) throw new RuntimeException('private_config_unavailable');
    $config = require $path;
    if (!is_array($config) || !is_string($config['openai_api_key'] ?? null) || trim($config['openai_api_key']) === '') {
        throw new RuntimeException('private_key_unavailable');
    }
    if (!function_exists('curl_init')) throw new RuntimeException('curl_unavailable');
    $body = '';
    $curl = curl_init('https://api.openai.com/v1/models');
    curl_setopt_array($curl, [CURLOPT_HTTPGET => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 18, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . trim($config['openai_api_key'])],
        CURLOPT_WRITEFUNCTION => static function ($h, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 1048576) return 0;
            $body .= $chunk; return strlen($chunk);
        }]);
    unset($config);
    $ok = curl_exec($curl); $report['http_status'] = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $report['tls_verify_result'] = (int) curl_getinfo($curl, CURLINFO_SSL_VERIFYRESULT);
    if ($ok === false) throw new RuntimeException('openai_transport_failed');
    if ($report['http_status'] !== 200) throw new RuntimeException('openai_http_error');
    $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (($decoded['object'] ?? null) !== 'list' || !is_array($decoded['data'] ?? null)) throw new RuntimeException('invalid_models_response');
    $ids = [];
    foreach ($decoded['data'] as $entry) {
        if (!is_string($entry['id'] ?? null) || !preg_match('/\A[a-zA-Z0-9._:\/-]{1,160}\z/', $entry['id'])) throw new RuntimeException('invalid_model_id');
        $ids[] = $entry['id'];
    }
    $ids = array_values(array_unique($ids)); sort($ids, SORT_STRING);
    $report['models'] = $ids; $report['model_count'] = count($ids); $report['status'] = 'ok';
} catch (Throwable $e) {
    $allowed = ['private_config_unavailable','private_key_unavailable','curl_unavailable','openai_transport_failed','openai_http_error','invalid_models_response','invalid_model_id'];
    $report['status'] = 'error'; $report['error_code'] = in_array($e->getMessage(), $allowed, true) ? $e->getMessage() : 'diagnostic_failed';
}
$report['duration_ms'] = round((hrtime(true) - $started) / 1000000, 1);
echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
