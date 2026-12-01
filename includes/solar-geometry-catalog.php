<?php
declare(strict_types=1);

/** Read-only ALSG repository shared by web and Android; no ephemerides or SQL. */
final class SolarGeometryCatalog
{
    public readonly array $catalog;
    public readonly string $revision;
    private array $byId = [];
    private array $byKey = [];
    private string $root;

    public function __construct(?string $root = null, ?string $registry = null)
    {
        $this->root = realpath($root ?? dirname(__DIR__) . '/storage/solar-eclipses') ?: throw new RuntimeException('Geometry storage unavailable');
        $sums = @file_get_contents($this->root . '/SHA256SUMS');
        if (!is_string($sums) || !preg_match('/^([a-f0-9]{64})  catalog-manifest\.json\r?$/m', $sums, $match)) throw new RuntimeException('Catalog checksum missing');
        $raw = @file_get_contents($this->root . '/catalog-manifest.json');
        if (!is_string($raw) || strlen($raw) > 2097152 || !hash_equals($match[1], hash('sha256', $raw))) throw new RuntimeException('Catalog checksum mismatch');
        $this->revision = $match[1];
        $c = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (($c['schema'] ?? null) !== 'aquellas-lunas.solar-geometry.catalog.v1' || ($c['format'] ?? null) !== 'aquellas-lunas.solar-geometry'
            || ($c['version'] ?? null) !== [1,0] || ($c['status'] ?? null) !== 'complete' || ($c['pending'] ?? null) !== [] || ($c['errors'] ?? null) !== []
            || ($c['period'] ?? null) !== [1900,2050] || count($c['events'] ?? []) !== 340
            || ($c['profile']['id'] ?? null) !== 'p500-c20-a005-q5q7-delta30-v1') throw new RuntimeException('Invalid geometry catalog');
        $registryRaw = @file_get_contents($registry ?? dirname(__DIR__) . '/content-data/android-events-catalog.json');
        if (!is_string($registryRaw)) throw new RuntimeException('Identity registry unavailable');
        $identities = json_decode($registryRaw, true, 512, JSON_THROW_ON_ERROR)['records'];
        $counts = array_fill_keys(['total','annular','partial','hybrid'], 0);
        foreach ($c['events'] as $entry) {
            $id = $entry['id'] ?? ''; $date = $entry['date'] ?? ''; $key = $entry['event_key'] ?? '';
            if (!is_string($id) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $id)
                || isset($this->byId[$id]) || !is_string($date) || !preg_match('/^(?:19|20)\d{2}-\d{2}-\d{2}$/D', $date)
                || !isset($counts[$entry['type'] ?? '']) || ($entry['status'] ?? null) !== 'validated'
                || ($identities[$entry['source_id'] ?? ''][0] ?? null) !== $id
                || ($entry['catalog_id'] ?? null) !== sprintf('NASA-SE5K-%05d', $entry['cat_no'] ?? 0)
                || $key !== 'solar-eclipse:catalog:' . strtolower($entry['catalog_id']) || isset($this->byKey[$key])
                || ($entry['directory'] ?? null) !== 'eclipses/solar-eclipse-' . $date) throw new RuntimeException('Invalid geometry identity');
            $instant = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $entry['maximum_utc'] ?? '', new DateTimeZone('UTC'));
            if (!$instant || $instant->format('Y-m-d\TH:i:s\Z') !== $entry['maximum_utc'] || substr($entry['maximum_utc'],0,10) !== $date
                || $date < '1900-01-01' || $date >= '2051-01-01') throw new RuntimeException('Invalid catalog time');
            foreach (['manifest.json'=>'manifest','geometry.alsg.gz'=>'geometry'] as $file=>$field) {
                $info = $entry['files'][$file] ?? [];
                if (($entry[$field] ?? null) !== $entry['directory'].'/'.$file || !is_int($info['bytes'] ?? null) || $info['bytes'] < 1
                    || !preg_match('/^[a-f0-9]{64}$/D', $info['sha256'] ?? '')) throw new RuntimeException('Invalid resource descriptor');
            }
            if (!preg_match('/^[a-f0-9]{64}$/D', $entry['decoded_fingerprint_sha256'] ?? '')) throw new RuntimeException('Invalid fingerprint');
            $counts[$entry['type']]++; $this->byId[$id] = $entry; $this->byKey[$key] = $id;
        }
        if ($counts !== ['total'=>104,'annular'=>111,'partial'=>113,'hybrid'=>12]) throw new RuntimeException('Incomplete catalog');
        usort($c['events'], static fn(array $a,array $b):int=>strcmp($a['maximum_utc'],$b['maximum_utc']));
        $this->catalog = $c;
    }

    public function find(?string $id, ?string $key = null): ?array
    {
        if ($id !== null && $key !== null) throw new InvalidArgumentException('Use id or event_key');
        return $id !== null ? ($this->byId[$id] ?? null) : ($this->byId[$this->byKey[$key ?? ''] ?? ''] ?? null);
    }

    public function identity(array $entry): array
    {
        return array_intersect_key($entry, array_flip(['id','event_key','source_id','catalog_id','cat_no','date','type','maximum_utc','source_row_hash']));
    }

    private function path(array $entry, string $file): string
    {
        if (!in_array($file,['manifest.json','geometry.alsg.gz'],true)) throw new InvalidArgumentException('Resource');
        $path = realpath($this->root.'/'.$entry['directory'].'/'.$file);
        if ($path === false || !str_starts_with($path,$this->root.'/') || !is_file($path) || !is_readable($path)) throw new RuntimeException('Resource unavailable');
        return $path;
    }

    public function available(array $entry): bool
    {
        try { foreach (['manifest.json','geometry.alsg.gz'] as $file) if (@filesize($this->path($entry,$file)) !== $entry['files'][$file]['bytes']) return false; return true; }
        catch (Throwable) { return false; }
    }

    /** Verified open handle: response bytes and ETag refer to this exact inode. */
    public function open(array $entry, string $file)
    {
        $stream = @fopen($this->path($entry,$file),'rb');
        if (!$stream) throw new RuntimeException('Resource unavailable');
        try {
            $hash = hash_init('sha256'); hash_update_stream($hash,$stream);
            if (fstat($stream)['size'] !== $entry['files'][$file]['bytes'] || !hash_equals($entry['files'][$file]['sha256'],hash_final($hash))) throw new RuntimeException('Resource checksum mismatch');
            rewind($stream); return $stream;
        } catch (Throwable $error) { fclose($stream); throw $error; }
    }

    public function manifest(array $entry): array
    {
        $stream = $this->open($entry,'manifest.json');
        try { $raw = stream_get_contents($stream); } finally { fclose($stream); }
        $m = json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        $identity = $this->identity($entry); $actual = $m['identity'] ?? []; ksort($identity); ksort($actual);
        if ($actual !== $identity || ($m['version'] ?? null) !== [1,0] || ($m['format'] ?? null) !== $this->catalog['format']
            || ($m['profile'] ?? null) !== $this->catalog['profile'] || ($m['manifest_schema'] ?? null) !== 'aquellas-lunas.solar-geometry.manifest.v1'
            || ($m['data']['compressed_sha256'] ?? null) !== $entry['files']['geometry.alsg.gz']['sha256']
            || ($m['data']['compressed_bytes'] ?? null) !== $entry['files']['geometry.alsg.gz']['bytes']
            || ($m['decoded_fingerprint']['sha256'] ?? null) !== $entry['decoded_fingerprint_sha256']) throw new RuntimeException('Manifest identity mismatch');
        return [$raw,$m];
    }

    public function next(string $after): ?array
    {
        foreach ($this->catalog['events'] as $entry) if ($entry['maximum_utc'] > $after) return $entry;
        return null;
    }
}
