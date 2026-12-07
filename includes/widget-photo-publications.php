<?php
declare(strict_types=1);
require_once __DIR__.'/widget-photos.php';
const WIDGET_PUBLICATION_ZONE = 'America/Argentina/Buenos_Aires';

function widgetPublicationUtc(DateTimeImmutable $time): string
{
    return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
}
function widgetPublicationTime(string $value): DateTimeImmutable
{
    return new DateTimeImmutable($value, new DateTimeZone('UTC'));
}
function widgetPublicationNextDay(DateTimeImmutable $time): DateTimeImmutable
{
    return $time->setTimezone(new DateTimeZone(WIDGET_PUBLICATION_ZONE))->modify('tomorrow')->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'));
}
/** Admin datetime-local is always Buenos Aires, never the browser/server timezone. */
function widgetPublicationLocalInput(mixed $value): DateTimeImmutable
{
    if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/', $value)) {
        throw new WidgetPhotoException('invalid_date', 'Ingresá fecha y hora válidas de Buenos Aires.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone(WIDGET_PUBLICATION_ZONE));
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) throw new WidgetPhotoException('invalid_date', 'La fecha y hora no son válidas.');
    return $date->setTimezone(new DateTimeZone('UTC'));
}
function widgetPublicationsReady(PDO $db): bool
{
    try { return $db->query('SELECT id FROM widget_photo_publication_state WHERE id=1')->fetchColumn() !== false; }
    catch (PDOException $e) { if ($e->getCode() === '42S02') return false; throw $e; }
}
/** Oldest real publication timestamp, with random choice only among equally prioritized photos. */
function widgetPublicationChoose(array $photos, ?string $previous, ?Closure $random = null): ?array
{
    if ($photos === []) return null;
    if (count($photos) > 1) $photos = array_values(array_filter($photos, static fn(array $p): bool => $p['id'] !== $previous));
    $never = array_values(array_filter($photos, static fn(array $p): bool => $p['last_published'] === null));
    if ($never !== []) $group = $never;
    else {
        $oldest = min(array_column($photos, 'last_published'));
        $group = array_values(array_filter($photos, static fn(array $p): bool => $p['last_published'] === $oldest));
    }
    $index = $random ? $random(count($group)) : random_int(0, count($group) - 1);
    return $group[$index];
}

final class WidgetPhotoPublications
{
    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') throw new RuntimeException('Se requiere MariaDB/InnoDB.');
    }
    /** The singleton row serializes cron, admin commands and library eligibility changes. */
    private function locked(Closure $operation, ?DateTimeImmutable $clock = null): mixed
    {
        $this->db->beginTransaction();
        try {
            $state = $this->db->query('SELECT * FROM widget_photo_publication_state WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
            if (!$state) throw new RuntimeException('Prepará la migración de publicaciones.');
            $now = $clock ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
            if ($state['last_reconciled_utc'] !== null && widgetPublicationUtc($now) < $state['last_reconciled_utc']) $now = widgetPublicationTime($state['last_reconciled_utc']);
            $result = $operation($now, $state);
            $this->db->prepare('UPDATE widget_photo_publication_state SET last_reconciled_utc=? WHERE id=1')->execute([widgetPublicationUtc($now)]);
            $this->db->commit();
            return $result;
        } catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
    }
    private function open(): ?array
    {
        $row = $this->db->query('SELECT h.*,p.is_active,p.deleted_at_utc,s.ends_at_utc AS planned_end_utc FROM widget_photo_publication_history h JOIN widget_photos p ON p.id=h.photo_id LEFT JOIN widget_photo_publications s ON s.id=h.publication_id WHERE h.open_slot=1')->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
    private function close(array $row, DateTimeImmutable $when, string $reason): void
    {
        $end = max($row['started_at_utc'], widgetPublicationUtc($when));
        $this->db->prepare('UPDATE widget_photo_publication_history SET ended_at_utc=?,end_reason=? WHERE id=? AND ended_at_utc IS NULL')->execute([$end, $reason, $row['id']]);
    }
    private function plan(string $id): ?array
    {
        $q = $this->db->prepare('SELECT * FROM widget_photo_publications WHERE id=?'); $q->execute([widgetPhotoId($id)]);
        $row = $q->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : null;
    }
    private function reconcile(DateTimeImmutable $now, array $state): ?array
    {
        $at = widgetPublicationUtc($now);
        $this->db->prepare("UPDATE widget_photo_publications s JOIN widget_photos p ON p.id=s.photo_id SET s.status='invalid',s.reason='photo_unavailable',s.revision=s.revision+1,s.updated_at_utc=? WHERE s.status='ready' AND (p.is_active=0 OR p.deleted_at_utc IS NOT NULL)")->execute([$at]);
        $current = $this->open();
        if ($current !== null) {
            $expiry = $current['mode'] === 'automatic' ? widgetPublicationNextDay(widgetPublicationTime($current['started_at_utc'])) : null;
            if ($current['publication_id'] !== null) {
                $plan = $this->plan($current['publication_id']);
                if ($plan['ends_at_utc'] !== null) $expiry = widgetPublicationTime($plan['ends_at_utc']);
                if ($plan['status'] !== 'ready') { $this->close($current, $expiry !== null && $expiry < $now ? $expiry : $now, $plan['reason'] ?? 'finished'); $current = null; }
            }
            if ($current !== null && (!$current['is_active'] || $current['deleted_at_utc'] !== null)) { $this->close($current, $now, 'photo_unavailable'); $current = null; }
            if ($current !== null && $expiry !== null && $expiry <= $now) { $this->close($current, $expiry, 'expired'); $current = null; }
        }
        // Missed reservations remain auditable but never fabricate actual publication history.
        $this->db->prepare("UPDATE widget_photo_publications s SET s.status=IF(EXISTS(SELECT 1 FROM widget_photo_publication_history h WHERE h.publication_id=s.id),'finished','missed'),s.reason='expired',s.revision=s.revision+1,s.updated_at_utc=? WHERE s.status='ready' AND s.ends_at_utc<=?")->execute([$at, $at]);
        $q = $this->db->prepare("SELECT * FROM widget_photo_publications WHERE status='ready' AND starts_at_utc<=? AND (ends_at_utc IS NULL OR ends_at_utc>?) ORDER BY starts_at_utc,id LIMIT 2"); $q->execute([$at, $at]);
        $specials = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($specials) > 1) throw new RuntimeException('Conflicto de publicaciones: se requiere revisión administrativa.');
        $special = $specials[0] ?? null;
        if ($special !== null && $current !== null && $current['publication_id'] === $special['id']) return $current;
        $day = $now->setTimezone(new DateTimeZone(WIDGET_PUBLICATION_ZONE))->format('Y-m-d');
        if ($special === null && $current !== null && $current['mode'] === 'automatic') return $current;
        if ($current !== null) $this->close($current, $now, 'special_started');
        if ($special !== null) {
            $q = $this->db->prepare('SELECT id,original_name FROM widget_photos WHERE id=? AND is_active=1 AND deleted_at_utc IS NULL'); $q->execute([$special['photo_id']]); $photo = $q->fetch(PDO::FETCH_ASSOC);
            $mode = $special['mode']; $publicationId = $special['id'];
        } else {
            $photos = $this->db->query('SELECT p.id,p.original_name,MAX(h.started_at_utc) AS last_published FROM widget_photos p LEFT JOIN widget_photo_publication_history h ON h.photo_id=p.id WHERE p.is_active=1 AND p.deleted_at_utc IS NULL GROUP BY p.id,p.original_name ORDER BY p.id')->fetchAll(PDO::FETCH_ASSOC);
            $previous = $this->db->query('SELECT photo_id FROM widget_photo_publication_history ORDER BY id DESC LIMIT 1')->fetchColumn();
            $photo = null;
            if ($state['auto_day'] === $day) foreach ($photos as $candidate) {
                if ($candidate['id'] === $state['auto_photo_id'] && (count($photos) === 1 || $candidate['id'] !== $previous)) $photo = $candidate;
            }
            $photo ??= widgetPublicationChoose($photos, is_string($previous) ? $previous : null);
            $this->db->prepare('UPDATE widget_photo_publication_state SET auto_day=?,auto_photo_id=? WHERE id=1')->execute([$day, $photo['id'] ?? null]);
            $mode = 'automatic'; $publicationId = null;
        }
        if (!$photo) return null;
        $this->db->prepare('INSERT INTO widget_photo_publication_history (photo_id,photo_name,mode,publication_id,started_at_utc) VALUES (?,?,?,?,?)')->execute([$photo['id'], $photo['original_name'], $mode, $publicationId, $at]);
        return $this->open();
    }
    public function tick(?DateTimeImmutable $clock = null): ?array
    {
        return $this->locked(fn(DateTimeImmutable $now, array $state): ?array => $this->reconcile($now, $state), $clock);
    }
    /** Indexed public snapshot. Reconcile only a due transition or invalid selection, never return the catalog. */
    public function currentSnapshot(?DateTimeImmutable $clock = null): ?array
    {
        $now = $clock ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $read = function (): ?array {
            $row = $this->db->query("SELECT h.id,h.photo_id,h.mode,h.publication_id,h.started_at_utc,p.is_active,p.deleted_at_utc,p.optimized_sha256,p.width,p.height,p.bytes,s.status AS plan_status,s.ends_at_utc AS planned_end_utc FROM widget_photo_publication_history h JOIN widget_photos p ON p.id=h.photo_id LEFT JOIN widget_photo_publications s ON s.id=h.publication_id WHERE h.open_slot=1")->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        };
        $row = $read();
        $due = $this->db->prepare("SELECT id FROM widget_photo_publications WHERE status='ready' AND starts_at_utc<=? AND (ends_at_utc IS NULL OR ends_at_utc>?) LIMIT 1");
        $at = widgetPublicationUtc($now); $due->execute([$at,$at]); $special = $due->fetchColumn();
        if ($row !== null && $row['started_at_utc'] > $at) throw new RuntimeException('Publication clock is ahead of the server');
        $end = $row === null ? null : ($row['mode'] === 'automatic' ? widgetPublicationNextDay(widgetPublicationTime($row['started_at_utc'])) : ($row['planned_end_utc'] === null ? null : widgetPublicationTime($row['planned_end_utc'])));
        $invalid = $row !== null && (!(bool)$row['is_active'] || $row['deleted_at_utc'] !== null || ($row['publication_id'] !== null && $row['plan_status'] !== 'ready') || ($end !== null && $end <= $now) || ($special !== false && $row['publication_id'] !== $special));
        $active = $row === null && $this->db->query('SELECT id FROM widget_photos WHERE is_active=1 AND deleted_at_utc IS NULL LIMIT 1')->fetchColumn() !== false;
        if ($invalid || $active) { $this->tick($now); $row = $read(); }
        if ($row === null) return null;
        $end = $row['mode'] === 'automatic' ? widgetPublicationNextDay(widgetPublicationTime($row['started_at_utc'])) : ($row['planned_end_utc'] === null ? null : widgetPublicationTime($row['planned_end_utc']));
        $next = $this->db->prepare("SELECT starts_at_utc FROM widget_photo_publications WHERE status='ready' AND starts_at_utc>? ORDER BY starts_at_utc LIMIT 1"); $next->execute([$at]); $next = $next->fetchColumn();
        if (is_string($next) && ($end === null || widgetPublicationTime($next) < $end)) $end = widgetPublicationTime($next);
        $row['effective_end_utc'] = $end === null ? null : widgetPublicationUtc($end);
        return $row;
    }
    public function photoChange(Closure $change, ?DateTimeImmutable $clock = null): void
    {
        $this->locked(function (DateTimeImmutable $now, array $state) use ($change): void { $change(); $this->reconcile($now, $state); }, $clock);
    }
    private function activePhoto(string $id): void
    {
        $q = $this->db->prepare('SELECT id FROM widget_photos WHERE id=? AND is_active=1 AND deleted_at_utc IS NULL'); $q->execute([widgetPhotoId($id)]);
        if (!$q->fetchColumn()) throw new WidgetPhotoException('inactive_photo', 'Elegí una fotografía activa que no esté eliminada.');
    }
    private function conflict(DateTimeImmutable $start, ?DateTimeImmutable $end, ?string $except = null): void
    {
        $sql = "SELECT id,starts_at_utc,ends_at_utc FROM widget_photo_publications WHERE status='ready' AND (ends_at_utc IS NULL OR ends_at_utc>?)";
        $args = [widgetPublicationUtc($start)];
        if ($end !== null) { $sql .= ' AND starts_at_utc<?'; $args[] = widgetPublicationUtc($end); }
        if ($except !== null) { $sql .= ' AND id<>?'; $args[] = $except; }
        $q = $this->db->prepare($sql.' ORDER BY starts_at_utc LIMIT 1'); $q->execute($args); $row = $q->fetch(PDO::FETCH_ASSOC);
        if ($row) throw new WidgetPhotoException('publication_conflict', 'El período se superpone con otra publicación especial. Ajustá las fechas o finalizá/cancelá la otra publicación antes de guardar.', 409);
    }
    public function save(string $id, string $photoId, string $mode, ?DateTimeImmutable $start, ?DateTimeImmutable $end, string $duration = 'fixed', ?int $revision = null, ?DateTimeImmutable $clock = null): array
    {
        widgetPhotoId($id); widgetPhotoId($photoId);
        if (!in_array($mode, ['manual', 'scheduled'], true) || !in_array($duration, ['daily','fixed','indefinite'], true)) throw new WidgetPhotoException('invalid_mode', 'La modalidad no es válida.');
        $requestHash = hash('sha256', json_encode([$photoId,$mode,$start ? widgetPublicationUtc($start) : null,$end ? widgetPublicationUtc($end) : null,$duration], JSON_THROW_ON_ERROR));
        return $this->locked(function (DateTimeImmutable $now, array $state) use ($id, $photoId, $mode, $start, $end, $duration, $revision, $requestHash): array {
            $existing = $this->plan($id);
            if ($existing !== null && $revision === null) {
                if (!hash_equals($existing['request_sha256'], $requestHash)) throw new WidgetPhotoException('request_reused', 'Este formulario ya fue utilizado con otros datos. Recargá la página.', 409);
                return $existing;
            }
            $this->activePhoto($photoId);
            if ($existing !== null && ($mode !== 'scheduled' || $existing['mode'] !== 'scheduled' || $existing['status'] !== 'ready' || $existing['starts_at_utc'] <= widgetPublicationUtc($now) || (int)$existing['revision'] !== $revision)) throw new WidgetPhotoException('stale_publication', 'La programación cambió o ya comenzó. Recargá antes de modificarla.', 409);
            if ($existing === null && $revision !== null) throw new WidgetPhotoException('not_found', 'La programación ya no existe.', 404);
            $from = $mode === 'manual' ? $now : $start;
            $until = $mode === 'manual' ? match($duration) { 'daily' => widgetPublicationNextDay($now), 'indefinite' => null, default => $end } : $end;
            if ($from === null || ($mode === 'scheduled' && ($from <= $now || $until === null)) || ($mode === 'manual' && $duration === 'fixed' && $until === null) || ($until !== null && $until <= $from)) throw new WidgetPhotoException('invalid_period', 'El inicio debe ser futuro y el final posterior al inicio; la publicación manual empieza ahora.');
            $this->conflict($from, $until, $existing ? $id : null);
            if ($existing) $this->db->prepare('UPDATE widget_photo_publications SET photo_id=?,starts_at_utc=?,ends_at_utc=?,request_sha256=?,revision=revision+1,updated_at_utc=? WHERE id=?')->execute([$photoId,widgetPublicationUtc($from),$until ? widgetPublicationUtc($until) : null,$requestHash,widgetPublicationUtc($now),$id]);
            else $this->db->prepare('INSERT INTO widget_photo_publications (id,request_sha256,photo_id,mode,starts_at_utc,ends_at_utc,created_at_utc,updated_at_utc) VALUES (?,?,?,?,?,?,?,?)')->execute([$id,$requestHash,$photoId,$mode,widgetPublicationUtc($from),$until ? widgetPublicationUtc($until) : null,widgetPublicationUtc($now),widgetPublicationUtc($now)]);
            $this->reconcile($now, $state);
            return $this->plan($id);
        }, $clock);
    }
    public function cancel(string $id, int $revision, ?DateTimeImmutable $clock = null): void
    {
        $this->locked(function (DateTimeImmutable $now, array $state) use ($id, $revision): void {
            $row = $this->plan($id);
            if (!$row) throw new WidgetPhotoException('not_found', 'La programación ya no existe.', 404);
            if ($row['status'] === 'cancelled') return;
            if ($row['mode'] !== 'scheduled' || $row['status'] !== 'ready' || $row['starts_at_utc'] <= widgetPublicationUtc($now) || (int)$row['revision'] !== $revision) throw new WidgetPhotoException('stale_publication', 'La programación cambió o ya comenzó.', 409);
            $this->db->prepare("UPDATE widget_photo_publications SET status='cancelled',reason='admin_cancelled',revision=revision+1,updated_at_utc=? WHERE id=?")->execute([widgetPublicationUtc($now),$id]);
            $this->reconcile($now, $state);
        }, $clock);
    }
    public function finish(string $id, ?DateTimeImmutable $clock = null): void
    {
        $this->locked(function (DateTimeImmutable $now, array $state) use ($id): void {
            $row = $this->plan($id);
            if (!$row) throw new WidgetPhotoException('not_found', 'La publicación ya no existe.', 404);
            if (in_array($row['status'], ['finished','cancelled','invalid','missed'], true)) return;
            if ($row['starts_at_utc'] > widgetPublicationUtc($now)) throw new WidgetPhotoException('not_started', 'La publicación todavía no comenzó. Usá Cancelar.');
            $this->db->prepare("UPDATE widget_photo_publications SET status='finished',reason='admin_finished',revision=revision+1,updated_at_utc=? WHERE id=?")->execute([widgetPublicationUtc($now),$id]);
            $this->reconcile($now, $state);
        }, $clock);
    }
    public function overview(int $page = 1, ?DateTimeImmutable $clock = null, int $planPage = 1): array
    {
        return $this->locked(function (DateTimeImmutable $now, array $state) use ($page, $planPage): array {
            $current = $this->reconcile($now, $state); $at = widgetPublicationUtc($now);
            $total = (int)$this->db->query('SELECT COUNT(*) FROM widget_photo_publication_history')->fetchColumn();
            $pages = max(1, (int)ceil($total / 20)); $page = max(1, min($page, $pages));
            $history = $this->db->query('SELECT h.*,p.deleted_at_utc FROM widget_photo_publication_history h JOIN widget_photos p ON p.id=h.photo_id ORDER BY h.id DESC LIMIT 20 OFFSET '.(($page-1)*20))->fetchAll(PDO::FETCH_ASSOC);
            $q = $this->db->prepare("SELECT COUNT(*) FROM widget_photo_publications WHERE status='ready' AND starts_at_utc>?"); $q->execute([$at]);
            $planPages = max(1, (int)ceil((int)$q->fetchColumn() / 25)); $planPage = max(1, min($planPage, $planPages));
            $q = $this->db->prepare("SELECT s.*,p.original_name AS photo_name FROM widget_photo_publications s JOIN widget_photos p ON p.id=s.photo_id WHERE s.status='ready' AND s.starts_at_utc>? ORDER BY s.starts_at_utc LIMIT 25 OFFSET ".(($planPage-1)*25)); $q->execute([$at]);
            $upcoming = $q->fetchAll(PDO::FETCH_ASSOC);
            $recent = $this->db->query("SELECT s.*,p.original_name AS photo_name FROM widget_photo_publications s JOIN widget_photos p ON p.id=s.photo_id WHERE s.status<>'ready' ORDER BY s.updated_at_utc DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
            return ['current'=>$current,'upcoming'=>$upcoming,'plan_page'=>$planPage,'plan_pages'=>$planPages,'recent'=>$recent,'history'=>$history,'page'=>$page,'pages'=>$pages,'now'=>$at,
                'active'=>$this->db->query('SELECT id,original_name FROM widget_photos WHERE is_active=1 AND deleted_at_utc IS NULL ORDER BY original_name,id')->fetchAll(PDO::FETCH_ASSOC)];
        }, $clock);
    }
}

function widgetPhotoPublications(): WidgetPhotoPublications
{
    require_once __DIR__.'/web-database.php';
    return new WidgetPhotoPublications(getWebDatabaseConnection());
}
