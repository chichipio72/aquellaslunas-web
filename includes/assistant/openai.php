<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** No automatic retry, redirects, SDK, provider tools or configurable remote URL. */
final class AssistantOpenAI
{
    public function __construct(private readonly string $key, private readonly ?Closure $transport = null) {}

    public function request(string $method, string $resource, ?array $body = null): array
    {
        if (!in_array([$method, $resource], [['GET', 'models'], ['POST', 'responses']], true)) {
            throw new InvalidArgumentException('Operación OpenAI no permitida.');
        }
        if ($this->transport !== null) return ($this->transport)($method, $resource, $body);
        if ($this->key === '') throw new RuntimeException('No hay credencial privada disponible en este entorno.');
        if (!function_exists('curl_init')) throw new RuntimeException('cURL no está disponible.');
        $curl = curl_init('https://api.openai.com/v1/' . $resource);
        $response = '';
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 18,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Content-Type: application/json'],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 1048576) return 0;
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($body !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, assistantJson($body));
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($ok === false) throw new RuntimeException('openai_transport_failed');
        // Do not expose provider error messages, request headers or response bodies on failure.
        if ($status !== 200) throw new RuntimeException('openai_http_' . $status);
        try { $decoded = json_decode($response, true, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable) { throw new RuntimeException('openai_invalid_json'); }
        if (!is_array($decoded)) throw new RuntimeException('openai_invalid_json');
        return $decoded;
    }

    public function models(): array
    {
        $reply = $this->request('GET', 'models');
        if (($reply['object'] ?? null) !== 'list' || !is_array($reply['data'] ?? null)) {
            throw new RuntimeException('openai_invalid_models');
        }
        $ids = [];
        foreach ($reply['data'] as $model) {
            $id = $model['id'] ?? null;
            if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9._:\/-]{1,160}\z/', $id)) {
                throw new RuntimeException('openai_invalid_models');
            }
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids)); sort($ids, SORT_STRING);
        return ['checked_at' => gmdate('Y-m-d\TH:i:s\Z'), 'endpoint' => 'GET /v1/models', 'models' => $ids,
            'generation_tested' => false, 'project_spend_limit_verified' => false];
    }
}
