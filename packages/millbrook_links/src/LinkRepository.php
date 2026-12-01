<?php

namespace Concrete\Package\MillbrookLinks;

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Support\Facade\Application;
use Concrete\Core\User\User;
use Concrete\Core\User\UserInfo;
use DateTimeImmutable;

class LinkRepository
{
    private Connection $db;

    public function __construct(?Connection $db = null)
    {
        $this->db = $db ?: Application::getFacadeApplication()->make(Connection::class);
    }

    public function all(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM MillbrookLinks ORDER BY updated_at DESC, id DESC'
        );

        return array_map([$this, 'hydrate'], $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM MillbrookLinks WHERE id = ?', [$id]);

        return $row ? $this->hydrate($row) : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM MillbrookLinks WHERE slug = ?', [$slug]);

        return $row ? $this->hydrate($row) : null;
    }

    public function findByLegacyPath(string $path): ?array
    {
        $path = '/' . ltrim($path, '/');
        $row = $this->db->fetchAssociative('SELECT * FROM MillbrookLinks WHERE legacy_path = ?', [$path]);

        return $row ? $this->hydrate($row) : null;
    }

    public function findActiveBySlug(string $slug): ?array
    {
        $link = $this->findBySlug($slug);

        return ($link && !empty($link['is_active'])) ? $link : null;
    }

    public function findActiveByLegacyPath(string $path): ?array
    {
        $link = $this->findByLegacyPath($path);

        return ($link && !empty($link['is_active'])) ? $link : null;
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM MillbrookLinks WHERE slug = ?';
        $params = [$slug];
        if ($exceptId) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return (bool) $this->db->fetchOne($sql, $params);
    }

    public function create(array $data, User $actor): array
    {
        $now = $this->now();
        $this->db->insert('MillbrookLinks', [
            'slug' => $data['slug'],
            'title' => $data['title'],
            'destination_url' => $data['destination_url'],
            'legacy_path' => $data['legacy_path'] ?? null,
            'qr_foreground' => $data['qr_foreground'],
            'qr_background' => $data['qr_background'],
            'qr_include_logo' => !empty($data['qr_include_logo']) ? 1 : 0,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'hit_count' => 0,
            'last_hit_at' => null,
            'created_by' => (int) $actor->getUserID(),
            'updated_by' => (int) $actor->getUserID(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = (int) $this->db->lastInsertId();
        $link = $this->find($id);
        (new AuditLogger($this->db))->log($link, $actor, 'created', $this->snapshotFields($link));

        return $link;
    }

    public function update(array $existing, array $data, User $actor): array
    {
        $before = $this->snapshotFields($existing);
        $afterValues = [
            'slug' => $data['slug'],
            'title' => $data['title'],
            'destination_url' => $data['destination_url'],
            'legacy_path' => $data['legacy_path'] ?? $existing['legacy_path'],
            'qr_foreground' => $data['qr_foreground'],
            'qr_background' => $data['qr_background'],
            'qr_include_logo' => !empty($data['qr_include_logo']),
            'is_active' => !empty($data['is_active']),
        ];

        $this->db->update('MillbrookLinks', [
            'slug' => $afterValues['slug'],
            'title' => $afterValues['title'],
            'destination_url' => $afterValues['destination_url'],
            'legacy_path' => $afterValues['legacy_path'],
            'qr_foreground' => $afterValues['qr_foreground'],
            'qr_background' => $afterValues['qr_background'],
            'qr_include_logo' => $afterValues['qr_include_logo'] ? 1 : 0,
            'is_active' => $afterValues['is_active'] ? 1 : 0,
            'updated_by' => (int) $actor->getUserID(),
            'updated_at' => $this->now(),
        ], ['id' => (int) $existing['id']]);

        $link = $this->find((int) $existing['id']);
        $changes = $this->diff($before, $this->snapshotFields($link));

        $action = 'updated';
        if (isset($changes['is_active'])) {
            $action = !empty($link['is_active']) ? 'activated' : 'deactivated';
            if (count($changes) > 1) {
                $action = 'updated';
            }
        }

        if ($changes) {
            (new AuditLogger($this->db))->log($link, $actor, $action, $changes);
        }

        return $link;
    }

    public function delete(array $link, User $actor): void
    {
        (new AuditLogger($this->db))->log($link, $actor, 'deleted', $this->snapshotFields($link));
        $this->db->delete('MillbrookLinks', ['id' => (int) $link['id']]);
    }

    public function recordHit(array $link): void
    {
        $this->db->executeStatement(
            'UPDATE MillbrookLinks SET hit_count = hit_count + 1, last_hit_at = ? WHERE id = ?',
            [$this->now(), (int) $link['id']]
        );
    }

    public function creatorName(?int $uID): string
    {
        if (!$uID) {
            return 'System';
        }

        $info = UserInfo::getByID($uID);
        if (!$info) {
            return 'User #' . $uID;
        }

        $name = trim((string) $info->getUserDisplayName());

        return $name !== '' ? $name : (string) $info->getUserName();
    }

    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['hit_count'] = (int) $row['hit_count'];
        $row['created_by'] = $row['created_by'] !== null ? (int) $row['created_by'] : null;
        $row['updated_by'] = $row['updated_by'] !== null ? (int) $row['updated_by'] : null;
        $row['qr_include_logo'] = (bool) $row['qr_include_logo'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['creator_name'] = $this->creatorName($row['created_by']);

        return $row;
    }

    private function snapshotFields(array $link): array
    {
        return [
            'slug' => $link['slug'],
            'title' => $link['title'],
            'destination_url' => $link['destination_url'],
            'legacy_path' => $link['legacy_path'],
            'qr_foreground' => $link['qr_foreground'],
            'qr_background' => $link['qr_background'],
            'qr_include_logo' => !empty($link['qr_include_logo']),
            'is_active' => !empty($link['is_active']),
        ];
    }

    private function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            $previous = $before[$key] ?? null;
            if ($previous !== $value) {
                $changes[$key] = ['from' => $previous, 'to' => $value];
            }
        }

        return $changes;
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    }
}
