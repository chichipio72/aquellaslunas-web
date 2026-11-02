<?php

declare(strict_types=1);

final class AndroidServiceError extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode,
        string $message, public readonly bool $retryable = false, public readonly ?int $retryAfter = null)
    { parent::__construct($message); }
}

function androidJson(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function androidUtc(int $timestamp): string { return gmdate('Y-m-d\TH:i:s\Z', $timestamp); }

function androidUtcTimestamp(mixed $value): int
{
    if (!is_string($value)) throw new InvalidArgumentException('El instante UTC no es válido.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
    if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $value) {
        throw new InvalidArgumentException('El instante UTC no es válido.');
    }
    return $date->getTimestamp();
}

function androidText(mixed $value, int $maximum, bool $required = true): string
{
    if (!is_string($value) || !preg_match('//u', $value)
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException('El texto no es válido.');
    }
    $value = trim($value);
    $length = preg_match_all('/./us', $value);
    if (($required && $value === '') || $length === false || $length > $maximum) {
        throw new InvalidArgumentException('El texto está vacío o supera el largo permitido.');
    }
    return $value;
}

function androidPositiveInt(mixed $value, bool $zero = false): int
{
    $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $zero ? 0 : 1, 'max_range' => 2147483647]]);
    if ($result === false || is_bool($value) || is_float($value)) throw new InvalidArgumentException('El número entero no es válido.');
    return $result;
}

function androidConfigSettings(array $input): array
{
    $comments = array_key_exists('comments', $input) ? ($input['comments']['enabled'] ?? null) : true;
    if (!is_bool($comments)) throw new InvalidArgumentException('El estado de comentarios no es válido.');
    $mode = $input['weather']['mode'] ?? null;
    $fallback = $input['weather']['automatic_proxy_fallback'] ?? null;
    $review = $input['play_review']['enabled'] ?? null;
    $minimum = $input['compatibility']['min_version_code'] ?? null;
    if (!in_array($mode, ['direct', 'proxy'], true) || !is_bool($fallback) || !is_bool($review) || !is_int($minimum)) {
        throw new InvalidArgumentException('La configuración Android no es válida.');
    }
    return ['compatibility' => ['min_version_code' => androidPositiveInt($minimum)],
        'weather' => ['mode' => $mode, 'automatic_proxy_fallback' => $fallback],
        'play_review' => ['enabled' => $review], 'comments' => ['enabled' => $comments]];
}

function androidConfigDocument(array $settings, int $revision, int $issued): array
{
    return ['schema_version' => 1, 'revision' => androidPositiveInt($revision),
        'issued_at' => androidUtc($issued), 'expires_at' => androidUtc($issued + 3600)] + androidConfigSettings($settings);
}

function androidAdminDate(mixed $value): string
{
    if (!is_string($value)) throw new InvalidArgumentException('La fecha no es válida.');
    $zone = new DateTimeZone('America/Argentina/Buenos_Aires');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone);
    if ($date === false || $date->format('Y-m-d\TH:i') !== $value) throw new InvalidArgumentException('La fecha no es válida.');
    return androidUtc($date->getTimestamp());
}

function androidNoticeInput(array $input): array
{
    $audience = $input['audience'] ?? 'debug';
    if (!in_array($audience, ['debug', 'all'], true) || !is_bool($input['active'] ?? null)) {
        throw new InvalidArgumentException('El estado o la audiencia no son válidos.');
    }
    $start = androidUtcTimestamp($input['starts_at'] ?? null);
    $end = androidUtcTimestamp($input['ends_at'] ?? null);
    if ($end <= $start) throw new InvalidArgumentException('El fin debe ser posterior al inicio.');
    $link = $input['link'] ?? null;
    if ($link !== null) {
        if (!is_array($link)) throw new InvalidArgumentException('El enlace no es válido.');
        $url = androidText($link['url'] ?? null, 2048);
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('El enlace debe ser HTTPS y no incluir credenciales.');
        }
        $link = ['label' => androidText($link['label'] ?? null, 80), 'url' => $url];
    }
    return ['audience' => $audience, 'active' => $input['active'], 'starts_at' => androidUtc($start),
        'ends_at' => androidUtc($end), 'title' => androidText($input['title'] ?? null, 120),
        'text' => androidText($input['text'] ?? null, 2000), 'link' => $link];
}

function androidNoticesDocument(array $rows, int $revision, string $channel, int $now): array
{
    if (!in_array($channel, ['debug', 'all'], true)) throw new InvalidArgumentException('El canal no es válido.');
    $notices = [];
    foreach ($rows as $row) {
        $notice = androidNoticeInput($row);
        if (!$notice['active'] || ($channel === 'all' && $notice['audience'] !== 'all')
            || androidUtcTimestamp($notice['starts_at']) > $now || androidUtcTimestamp($notice['ends_at']) <= $now) continue;
        $id = androidText($row['id'] ?? null, 64);
        $notices[] = ['id' => $id] + $notice;
    }
    return ['schema_version' => 1, 'revision' => androidPositiveInt($revision, true), 'notices' => $notices];
}
