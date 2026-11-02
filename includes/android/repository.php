<?php

declare(strict_types=1);

require_once __DIR__ . '/contracts.php';

final class AndroidRepository
{
    public function __construct(private readonly PDO $db) {}

    public function state(bool $lock = false): array
    {
        $sql = 'SELECT config_revision, notices_revision FROM android_service_state WHERE id=1';
        if ($lock && $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' FOR UPDATE';
        $state = $this->db->query($sql)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($state)) throw new RuntimeException('Servicios Android sin inicializar.');
        return array_map('intval', $state);
    }

    public function config(?int $revision = null): array
    {
        $revision ??= $this->state()['config_revision'];
        $statement = $this->db->prepare('SELECT * FROM android_config_revisions WHERE revision=?');
        $statement->execute([$revision]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new AndroidServiceError(503, 'config_unavailable', 'Configuración temporalmente no disponible', true, 60);
        return androidConfigDocument(json_decode($row['settings_json'], true, 16, JSON_THROW_ON_ERROR),
            (int) $row['revision'], androidUtcTimestamp($row['issued_at_utc']));
    }

    public function history(): array
    {
        return $this->db->query('SELECT revision, issued_at_utc, restored_from FROM android_config_revisions ORDER BY revision DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
    }

    private function transaction(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try { $result = $operation($this->state(true)); $this->db->commit(); return $result; }
        catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
    }

    public function publishConfig(array $settings, int $expected, ?int $restore = null): int
    {
        $settings = androidConfigSettings($settings);
        return $this->transaction(function (array $state) use ($settings, $expected, $restore): int {
            if ($state['config_revision'] !== $expected) throw new InvalidArgumentException('La configuración cambió. Recargá antes de guardar.');
            if ($restore !== null) $settings = androidConfigSettings($this->config($restore));
            $revision = androidPositiveInt($expected + 1);
            $this->db->prepare('INSERT INTO android_config_revisions (revision,issued_at_utc,settings_json,restored_from) VALUES (?,?,?,?)')
                ->execute([$revision, androidUtc(time()), androidJson($settings), $restore]);
            $this->db->prepare('UPDATE android_service_state SET config_revision=? WHERE id=1')->execute([$revision]);
            return $revision;
        });
    }

    public function notices(): array
    {
        $rows = $this->db->query('SELECT id, notice_json FROM android_notices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn(array $row): array => ['id' => $row['id']]
            + androidNoticeInput(json_decode($row['notice_json'], true, 16, JSON_THROW_ON_ERROR)), $rows);
    }

    public function publicNotices(string $channel, int $now): array
    {
        $snapshot = $this->noticesSnapshot();
        return androidNoticesDocument($snapshot['notices'], $snapshot['revision'], $channel, $now);
    }

    public function noticesSnapshot(): array
    {
        // Una sola lectura: coherente incluso con aislamiento READ COMMITTED.
        $rows = $this->db->query('SELECT s.notices_revision,n.id,n.notice_json FROM android_service_state s '
            . 'LEFT JOIN android_notices n ON 1=1 WHERE s.id=1 ORDER BY n.id')->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) throw new RuntimeException('Servicios Android sin inicializar.');
        $notices = [];
        foreach ($rows as $row) if ($row['id'] !== null) {
            $notices[] = ['id' => $row['id']] + androidNoticeInput(json_decode($row['notice_json'], true, 16, JSON_THROW_ON_ERROR));
        }
        return ['revision' => (int) $rows[0]['notices_revision'], 'notices' => $notices];
    }

    public function saveNotice(?string $id, array $input, int $expected): string
    {
        $notice = androidNoticeInput($input);
        return $this->transaction(function (array $state) use ($notice, $id, $expected): string {
            if ($state['notices_revision'] !== $expected) throw new InvalidArgumentException('Los avisos cambiaron. Recargá antes de guardar.');
            $rows = $this->notices();
            $creating = $id === null;
            if ($id === null) {
                if (count($rows) >= 100) throw new InvalidArgumentException('Hay un máximo de 100 avisos. Eliminá los que ya no se necesiten.');
                $id = 'aviso-' . bin2hex(random_bytes(8));
                $rows[] = ['id' => $id] + $notice;
            } else {
                if (!in_array($id, array_column($rows, 'id'), true)) throw new InvalidArgumentException('El aviso no existe.');
                foreach ($rows as &$row) if ($row['id'] === $id) $row = ['id' => $id] + $notice;
                unset($row);
            }
            if (strlen(androidJson($rows)) > 500000) throw new InvalidArgumentException('El conjunto de avisos supera el tamaño permitido. Reducí texto o eliminá avisos antiguos.');
            if ($creating) {
                $this->db->prepare('INSERT INTO android_notices (id,notice_json) VALUES (?,?)')->execute([$id, androidJson($notice)]);
            } else {
                $this->db->prepare('UPDATE android_notices SET notice_json=? WHERE id=?')->execute([androidJson($notice), $id]);
            }
            $this->db->prepare('UPDATE android_service_state SET notices_revision=? WHERE id=1')->execute([$expected + 1]);
            return $id;
        });
    }

    public function deleteNotice(string $id, int $expected): void
    {
        $this->transaction(function (array $state) use ($id, $expected): void {
            if ($state['notices_revision'] !== $expected) throw new InvalidArgumentException('Los avisos cambiaron. Recargá antes de eliminar.');
            $query = $this->db->prepare('DELETE FROM android_notices WHERE id=?');
            $query->execute([$id]);
            if ($query->rowCount() !== 1) throw new InvalidArgumentException('El aviso no existe.');
            $this->db->prepare('UPDATE android_service_state SET notices_revision=? WHERE id=1')->execute([$expected + 1]);
        });
    }
}
