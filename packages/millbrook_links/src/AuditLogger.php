<?php

namespace Concrete\Package\MillbrookLinks;

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\User\User;
use Concrete\Core\User\UserInfo;
use DateTimeImmutable;

class AuditLogger
{
    private Connection $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public function log(?array $link, User $actor, string $action, array $changes = []): void
    {
        $info = UserInfo::getByID($actor->getUserID());
        $email = $info ? (string) $info->getUserEmail() : '';
        $name = $info ? trim((string) $info->getUserDisplayName()) : '';
        if ($name === '' && $info) {
            $name = (string) $info->getUserName();
        }

        $this->db->insert('MillbrookLinkAuditLog', [
            'link_id' => $link['id'] ?? null,
            'slug_snapshot' => $link['slug'] ?? ($changes['slug']['to'] ?? $changes['slug']['from'] ?? ''),
            'actor_uID' => (int) $actor->getUserID(),
            'actor_email' => $email,
            'actor_name' => $name,
            'action' => $action,
            'changes_json' => $changes ? json_encode($changes, JSON_UNESCAPED_SLASHES) : null,
            'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
    }

    public function forLink(int $linkId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM MillbrookLinkAuditLog WHERE link_id = ? ORDER BY id DESC',
            [$linkId]
        );

        return array_map(static function (array $row) {
            $row['changes'] = $row['changes_json']
                ? (json_decode($row['changes_json'], true) ?: [])
                : [];

            return $row;
        }, $rows);
    }
}
