<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;

/** Reply templates of one mailbox (SPEC §9D): a name and a plain text body. */
final class TemplateStore
{
    public const MAX_NAME = 80;
    public const MAX_BODY = 5000;
    public const MAX_PER_MAILBOX = 30;

    public function __construct(private Database $db)
    {
    }

    /** @return list<array{id: int, name: string, body: string}> */
    public function all(string $email): array
    {
        $rows = $this->db->all('SELECT id, name, body FROM ' . $this->db->table('templates') . ' WHERE email = ? ORDER BY name, id', [$email]);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'body' => (string) $r['body']], $rows);
    }

    /** @return array{id: int, name: string, body: string}|null */
    public function find(string $email, int $id): ?array
    {
        foreach ($this->all($email) as $template) {
            if ($template['id'] === $id) {
                return $template;
            }
        }

        return null;
    }

    /** Creates ($id = 0) or updates a template; null when the mailbox is at the limit or the template is not its own. */
    public function save(string $email, int $id, string $name, string $body): ?int
    {
        $table = $this->db->table('templates');
        $now = Clock::sql();
        if ($id > 0) {
            if ($this->find($email, $id) === null) {
                return null;
            }
            $this->db->execute("UPDATE {$table} SET name = ?, body = ?, updated_at = ? WHERE id = ? AND email = ?", [$name, $body, $now, $id, $email]);

            return $id;
        }
        if (count($this->all($email)) >= self::MAX_PER_MAILBOX) {
            return null;
        }
        $this->db->execute("INSERT INTO {$table} (email, name, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?)", [$email, $name, $body, $now, $now]);

        return (int) $this->db->pdo()->lastInsertId();
    }

    public function delete(string $email, int $id): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('templates') . ' WHERE id = ? AND email = ?', [$id, $email]);
    }
}
