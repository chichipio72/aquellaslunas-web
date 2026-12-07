<?php
declare(strict_types=1);

require_once __DIR__.'/api-config.php';
require_once __DIR__.'/store-photo-sync.php';
require_once __DIR__.'/store-photo-upload.php';
require_once __DIR__.'/store-preview-generator.php';

const WIDGET_PHOTO_WIDTH = 1080;
const WIDGET_PHOTO_HEIGHT = 1920;
const WIDGET_PHOTO_THUMB_WIDTH = 270;
const WIDGET_PHOTO_THUMB_HEIGHT = 480;
const WIDGET_PHOTO_QUALITY = 88;
const WIDGET_PHOTO_MAX_PIXELS = 40000000;
const WIDGET_PHOTO_PAGE_SIZE = 24;

final class WidgetPhotoException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}

function widgetPhotoDimensions(int $width, int $height, int $maxWidth = WIDGET_PHOTO_WIDTH, int $maxHeight = WIDGET_PHOTO_HEIGHT): array
{
    if (min($width, $height, $maxWidth, $maxHeight) < 1) throw new InvalidArgumentException('Dimensiones inválidas.');
    $scale = min(1, $maxWidth / $width, $maxHeight / $height);
    return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
}

function widgetPhotoIniBytes(string $value): int
{
    $value = trim($value);
    if ($value === '-1' || $value === '0' || $value === '') return PHP_INT_MAX;
    if (!preg_match('/\A([0-9]+)\s*([KMG]?)\z/i', $value, $m)) return 0;
    return (int) $m[1] * (1024 ** (array_search(strtoupper($m[2]), ['', 'K', 'M', 'G'], true)));
}

function widgetPhotoUploadLimit(): int
{
    return max(0, min(STORE_PHOTO_UPLOAD_MAX_BYTES, widgetPhotoIniBytes((string) ini_get('upload_max_filesize')),
        widgetPhotoIniBytes((string) ini_get('post_max_size')) - 65536));
}

function widgetPhotoProcessorAvailable(): bool
{
    foreach (['imagecreatefromjpeg', 'imagecreatefrompng', 'imagecreatefromwebp', 'imagewebp', 'exif_read_data'] as $function) {
        if (!function_exists($function)) return false;
    }
    return true;
}

/** Reject even a symlink into a public tree; no HTTP parameter can choose this directory. */
function widgetPhotoPrivateDirectory(string $path, bool $create = false): string
{
    $path = rtrim($path, '/');
    if ($path === '' || $path[0] !== '/' || str_contains($path, "\0") || in_array('..', explode('/', $path), true) || is_link($path)) {
        throw new RuntimeException('El almacenamiento privado no está configurado.');
    }
    $parent = realpath(dirname($path));
    $resolved = realpath($path);
    if ($resolved === false) {
        if ($parent === false || in_array(basename($path), ['.', '..'], true)) throw new RuntimeException('El almacenamiento privado no está configurado.');
        $resolved = $parent.'/'.basename($path);
    }
    foreach ([realpath(dirname(__DIR__)), realpath($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__))] as $publicRoot) {
        if ($publicRoot !== false && ($resolved === $publicRoot || str_starts_with($resolved, $publicRoot.'/'))) {
            throw new RuntimeException('Las fotografías deben guardarse fuera del directorio web.');
        }
        // Docker can bind the same web tree at two paths; realpath alone does not detect that alias.
        $publicStat = $publicRoot === false ? false : stat($publicRoot);
        for ($ancestor = $resolved; $publicStat !== false && $ancestor !== '/'; $ancestor = dirname($ancestor)) {
            $ancestorStat = @stat($ancestor);
            if ($ancestorStat !== false && $ancestorStat['dev'] === $publicStat['dev'] && $ancestorStat['ino'] === $publicStat['ino']) {
                throw new RuntimeException('Las fotografías deben guardarse fuera del directorio web.');
            }
        }
    }
    if ($create && !is_dir($resolved) && !@mkdir($resolved, 0700) && !is_dir($resolved)) throw new RuntimeException('No se pudo preparar el almacenamiento privado.');
    if (file_exists($resolved) && !is_dir($resolved)) throw new RuntimeException('El almacenamiento privado debe ser una carpeta.');
    if (is_dir($resolved) && (fileperms($resolved) & 0002) !== 0) throw new RuntimeException('La carpeta privada no debe permitir escritura a otros usuarios.');
    if ((is_dir($resolved) && (!is_readable($resolved) || ($create && !is_writable($resolved))))
        || (!is_dir($resolved) && !is_writable(dirname($resolved)))) throw new RuntimeException('El almacenamiento privado no está disponible.');
    return $resolved;
}

function widgetPhotoStoragePath(): string
{
    $configured = getenv('WIDGET_PHOTOS_PATH');
    if (!is_string($configured) || trim($configured) === '') {
        $configured = isLocalEnvironment() ? sys_get_temp_dir().'/aquellas-lunas-widget-photos'
            : (loadAstronomyProductionConfig()['widget_photos_path'] ?? '');
    }
    if (!is_string($configured)) throw new RuntimeException('El almacenamiento privado no está configurado.');
    return widgetPhotoPrivateDirectory(trim($configured));
}

function widgetPhotoId(mixed $id): string
{
    if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new WidgetPhotoException('invalid_id', 'La fotografía no es válida.');
    return $id;
}

function widgetPhotoName(mixed $name): string
{
    if (!is_string($name) || !preg_match('/\A[^\x00-\x1f\x7f\/\\\\]{1,200}\z/u', $name) || trim($name) === '') {
        throw new WidgetPhotoException('invalid_name', 'El nombre del archivo no es válido.');
    }
    return trim($name);
}

function widgetPhotoSizeText(int $bytes): string
{
    if ($bytes < 1024) return $bytes.' B';
    return $bytes < 1048576 ? number_format($bytes / 1024, 1, ',', '.').' KiB' : number_format($bytes / 1048576, 2, ',', '.').' MiB';
}

function widgetPhotoValidate(array $upload): array
{
    $upload['name'] = widgetPhotoName($upload['name'] ?? null);
    if (($upload['error'] ?? null) !== UPLOAD_ERR_OK) {
        throw new WidgetPhotoException('upload_failed', 'La transferencia no se completó o supera el límite del servidor.');
    }
    try { $details = storePhotoUploadValidate($upload); }
    catch (Throwable) { throw new WidgetPhotoException('invalid_image', 'Usá una imagen JPEG, PNG o WebP válida de hasta 25 MiB.'); }
    $pixels = $details['width'] * $details['height'];
    $required = $pixels * 12 + WIDGET_PHOTO_WIDTH * WIDGET_PHOTO_HEIGHT * 8 + 16777216;
    $available = widgetPhotoIniBytes((string) ini_get('memory_limit')) - memory_get_usage(true);
    if ($pixels < 1 || $pixels > WIDGET_PHOTO_MAX_PIXELS || $required > $available * .9) {
        throw new WidgetPhotoException('image_too_large', 'Las dimensiones de esta imagen superan la capacidad de procesamiento del servidor.');
    }
    return $details + ['original_name' => $upload['name']];
}

/** Preserve all pixels and alpha; only a uniform reduction is allowed. */
function widgetPhotoResize(GdImage $source, int $maxWidth, int $maxHeight): GdImage
{
    [$width, $height] = widgetPhotoDimensions(imagesx($source), imagesy($source), $maxWidth, $maxHeight);
    $target = imagecreatetruecolor($width, $height);
    if (!$target instanceof GdImage) throw new RuntimeException('No se pudo preparar la imagen.');
    try {
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        if (!imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source))) {
            throw new RuntimeException('No se pudo redimensionar la imagen.');
        }
        return $target;
    } catch (Throwable $error) { unset($target); throw $error; }
}

function widgetPhotoOptimize(string $sourcePath, string $extension, string $directory): array
{
    if (!widgetPhotoProcessorAvailable()) throw new WidgetPhotoException('processor_unavailable', 'El procesador de imágenes no está disponible.', 503);
    $source = $full = $thumb = null; $paths = [];
    try {
        $source = match ($extension) {
            'jpg' => @imagecreatefromjpeg($sourcePath), 'png' => @imagecreatefrompng($sourcePath), 'webp' => @imagecreatefromwebp($sourcePath),
            default => false,
        };
        if (!$source instanceof GdImage) throw new WidgetPhotoException('invalid_image', 'No se pudo decodificar la fotografía.');
        if ($extension === 'jpg') $source = storePreviewApplyOrientation($source, storePreviewExifOrientation($sourcePath));
        $full = widgetPhotoResize($source, WIDGET_PHOTO_WIDTH, WIDGET_PHOTO_HEIGHT);
        unset($source);
        $thumb = widgetPhotoResize($full, WIDGET_PHOTO_THUMB_WIDTH, WIDGET_PHOTO_THUMB_HEIGHT);
        foreach (['full' => $full, 'thumb' => $thumb] as $variant => $image) {
            $path = tempnam($directory, '.optimized-');
            if ($path === false) throw new RuntimeException('No se pudo preparar el archivo optimizado.');
            $paths[$variant] = $path;
            if (!imagewebp($image, $path, WIDGET_PHOTO_QUALITY) || filesize($path) < 1
                || (@getimagesize($path)[2] ?? null) !== IMAGETYPE_WEBP) throw new RuntimeException('No se pudo guardar el WebP.');
        }
        return ['paths' => $paths, 'width' => imagesx($full), 'height' => imagesy($full), 'thumb_width' => imagesx($thumb), 'thumb_height' => imagesy($thumb),
            'bytes' => filesize($paths['full']), 'thumb_bytes' => filesize($paths['thumb']), 'optimized_sha256' => hash_file('sha256', $paths['full'])];
    } catch (Throwable $error) {
        foreach ($paths as $path) if (is_file($path)) unlink($path);
        throw $error;
    } finally {
        unset($source, $full, $thumb, $image);
    }
}

final class WidgetPhotoLibrary
{
    private readonly string $directory;
    public function __construct(private readonly PDO $db, string $directory)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') throw new RuntimeException('Se requiere MariaDB/InnoDB.');
        $this->directory = widgetPhotoPrivateDirectory($directory);
    }
    private function locked(Closure $operation): mixed
    {
        widgetPhotoPrivateDirectory($this->directory, true);
        $path = $this->directory.'/.library.lock';
        if (is_link($path)) throw new RuntimeException('El almacenamiento privado no es seguro.');
        $lock = fopen($path, 'c');
        if ($lock === false) throw new RuntimeException('El almacenamiento privado no está disponible.');
        try {
            chmod($path, 0600);
            if (!flock($lock, LOCK_EX)) throw new RuntimeException('La biblioteca está ocupada.');
            return $operation();
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
    public function find(string $id, bool $includeDeleted = false): ?array
    {
        $q = $this->db->prepare('SELECT * FROM widget_photos WHERE id=?'.($includeDeleted ? '' : ' AND deleted_at_utc IS NULL'));
        $q->execute([widgetPhotoId($id)]); $row = $q->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
    private function duplicate(string $sourceHash, ?string $optimizedHash = null): ?array
    {
        $q = $this->db->prepare('SELECT * FROM widget_photos WHERE deleted_at_utc IS NULL AND (source_sha256=? OR optimized_sha256=?) LIMIT 1');
        $q->execute([$sourceHash, $optimizedHash]); $r = $q->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }
    public function ingest(array $upload): array
    {
        $details = widgetPhotoValidate($upload);
        $existing = $this->duplicate($details['photo_id']);
        if ($existing !== null) return ['status' => 'duplicate', 'photo' => $existing];
        widgetPhotoPrivateDirectory($this->directory, true);
        $optimized = widgetPhotoOptimize($upload['tmp_name'], $details['extension'], $this->directory);
        try {
            return $this->locked(function () use ($details, $optimized): array {
                $existing = $this->duplicate($details['photo_id'], $optimized['optimized_sha256']);
                if ($existing !== null) return ['status' => 'duplicate', 'photo' => $existing];
                $id = bin2hex(random_bytes(16)); $published = []; $committing = false;
                $this->db->beginTransaction();
                try {
                    foreach ($optimized['paths'] as $variant => $temporary) {
                        $path = $this->directory.'/'.$id.($variant === 'thumb' ? '.thumb' : '').'.webp';
                        if (file_exists($path) || is_link($path) || !rename($temporary, $path)) throw new RuntimeException('No se pudo incorporar la fotografía.');
                        $published[] = $path;
                    }
                    $this->db->prepare('INSERT INTO widget_photos (id,original_name,source_sha256,optimized_sha256,width,height,thumb_width,thumb_height,bytes,thumb_bytes,is_active,processing_version,created_at_utc,updated_at_utc) VALUES (?,?,?,?,?,?,?,?,?,?,1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))')
                        ->execute([$id, $details['original_name'], $details['photo_id'], $optimized['optimized_sha256'], $optimized['width'], $optimized['height'], $optimized['thumb_width'], $optimized['thumb_height'], $optimized['bytes'], $optimized['thumb_bytes']]);
                    $committing = true; $this->db->commit();
                } catch (Throwable $error) {
                    if ($this->db->inTransaction()) { $this->db->rollBack(); $committing = false; }
                    // An uncertain COMMIT must not remove files which may already belong to a durable row.
                    if (!$committing) foreach ($published as $path) if (is_file($path)) unlink($path);
                    throw $error;
                }
                return ['status' => 'success', 'photo' => $this->find($id)];
            });
        } finally { foreach ($optimized['paths'] as $path) if (is_file($path)) unlink($path); }
    }
    private function eligibilityChange(Closure $change): void
    {
        require_once __DIR__.'/widget-photo-publications.php';
        if (widgetPublicationsReady($this->db)) (new WidgetPhotoPublications($this->db))->photoChange($change);
        else $change(); // Stage-one gallery remains usable before the explicit publication migration.
    }
    public function setActive(string $id, bool $active): void
    {
        $this->eligibilityChange(function () use ($id, $active): void {
            $q = $this->db->prepare('UPDATE widget_photos SET is_active=?,updated_at_utc=UTC_TIMESTAMP(6) WHERE id=? AND deleted_at_utc IS NULL');
            $q->execute([$active ? 1 : 0, widgetPhotoId($id)]);
            if ($q->rowCount() === 0 && $this->find($id) === null) throw new WidgetPhotoException('not_found', 'La fotografía ya no está disponible.', 404);
        });
    }
    public function delete(string $id): void
    {
        $id = widgetPhotoId($id);
        $this->locked(function () use ($id): void {
            $row = $this->find($id, true);
            if ($row === null) throw new WidgetPhotoException('not_found', 'La fotografía ya no está disponible.', 404);
            if ($row['purged_at_utc'] !== null) return;
            // First make the asset unavailable. A failed unlink remains private and can be retried.
            $this->eligibilityChange(function () use ($id): void {
                $this->db->prepare('UPDATE widget_photos SET is_active=0,source_sha256=NULL,optimized_sha256=NULL,deleted_at_utc=COALESCE(deleted_at_utc,UTC_TIMESTAMP(6)),updated_at_utc=UTC_TIMESTAMP(6) WHERE id=?')->execute([$id]);
            });
            foreach (['.webp', '.thumb.webp'] as $suffix) {
                $path = $this->directory.'/'.$id.$suffix;
                if (is_link($path) || (is_file($path) && !unlink($path))) {
                    throw new WidgetPhotoException('cleanup_pending', 'La fotografía quedó deshabilitada; falta completar su eliminación del almacenamiento.', 202);
                }
            }
            $this->db->prepare("UPDATE widget_photos SET original_name='',purged_at_utc=UTC_TIMESTAMP(6),updated_at_utc=UTC_TIMESTAMP(6) WHERE id=?")->execute([$id]);
        });
    }
    public function image(string $id, string $variant): array
    {
        if (!in_array($variant, ['full', 'thumb'], true)) throw new WidgetPhotoException('invalid_variant', 'Variante inválida.');
        $row = $this->find($id);
        if ($row === null) throw new WidgetPhotoException('not_found', 'La fotografía ya no está disponible.', 404);
        widgetPhotoPrivateDirectory($this->directory);
        $path = $this->directory.'/'.$id.($variant === 'thumb' ? '.thumb' : '').'.webp';
        if (is_link($path) || !is_file($path) || !is_readable($path)) throw new WidgetPhotoException('not_found', 'La imagen no está disponible.', 404);
        return ['path' => $path, 'bytes' => filesize($path)];
    }
    public function overview(int $page = 1): array
    {
        $stats = $this->db->query('SELECT COUNT(*) AS total,COALESCE(SUM(is_active),0) AS active FROM widget_photos WHERE deleted_at_utc IS NULL')->fetch(PDO::FETCH_ASSOC);
        $total = (int) $stats['total']; $pages = max(1, (int) ceil($total / WIDGET_PHOTO_PAGE_SIZE)); $page = max(1, min($page, $pages));
        $offset = ($page - 1) * WIDGET_PHOTO_PAGE_SIZE;
        $photos = $this->db->query('SELECT * FROM widget_photos WHERE deleted_at_utc IS NULL ORDER BY created_at_utc DESC,id DESC LIMIT '.WIDGET_PHOTO_PAGE_SIZE.' OFFSET '.$offset)->fetchAll(PDO::FETCH_ASSOC);
        $pending = $this->db->query('SELECT id,original_name FROM widget_photos WHERE deleted_at_utc IS NOT NULL AND purged_at_utc IS NULL ORDER BY deleted_at_utc LIMIT 24')->fetchAll(PDO::FETCH_ASSOC);
        $bytes = 0;
        if (is_dir($this->directory)) foreach (new DirectoryIterator($this->directory) as $file) {
            if ($file->isFile() && !$file->isLink() && $file->getFilename() !== '.library.lock') $bytes += $file->getSize();
        }
        return ['photos' => array_map('widgetPhotoPresentation', $photos), 'pending_deletions' => $pending,
            'stats' => ['total' => $total, 'active' => (int) $stats['active'], 'inactive' => $total - (int) $stats['active'], 'bytes' => $bytes, 'size_text' => widgetPhotoSizeText($bytes)], 'page' => $page, 'pages' => $pages];
    }
}

function widgetPhotoPresentation(array $row): array
{
    return ['id' => $row['id'], 'name' => $row['original_name'], 'width' => (int) $row['width'], 'height' => (int) $row['height'],
        'active' => (bool) $row['is_active'], 'bytes' => (int) $row['bytes'], 'size_text' => widgetPhotoSizeText((int) $row['bytes']), 'created_at_utc' => $row['created_at_utc']];
}

function widgetPhotoLibrary(): WidgetPhotoLibrary
{
    require_once __DIR__.'/web-database.php';
    return new WidgetPhotoLibrary(getWebDatabaseConnection(), widgetPhotoStoragePath());
}
