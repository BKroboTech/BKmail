<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Labels of one mailbox (SPEC §9E). On the server a label is the IMAP keyword "BKL<id>". */
final class LabelStore
{
    public const MAX_NAME = 40;
    public const MAX_PER_MAILBOX = 20;
    public const COLORS = 6;

    public function __construct(private Database $db)
    {
    }

    /** @return array<int, array{id: int, name: string, color: int}> keyed by id, in name order */
    public function all(string $email): array
    {
        $rows = $this->db->all('SELECT id, name, color FROM ' . $this->db->table('labels') . ' WHERE email = ? ORDER BY name, id', [$email]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'color' => (int) $row['color']];
        }

        return $out;
    }

    /** Creates ($id = 0) or updates a label; null at the limit, or when it is not this mailbox's. */
    public function save(string $email, int $id, string $name, int $color): ?int
    {
        $color = max(1, min(self::COLORS, $color));
        $table = $this->db->table('labels');
        if ($id > 0) {
            if (!isset($this->all($email)[$id])) {
                return null;
            }
            $this->db->execute("UPDATE {$table} SET name = ?, color = ? WHERE id = ? AND email = ?", [$name, $color, $id, $email]);

            return $id;
        }
        if (count($this->all($email)) >= self::MAX_PER_MAILBOX) {
            return null;
        }
        $this->db->execute("INSERT INTO {$table} (email, name, color) VALUES (?, ?, ?)", [$email, $name, $color]);

        return (int) $this->db->pdo()->lastInsertId();
    }

    public function delete(string $email, int $id): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('labels') . ' WHERE id = ? AND email = ?', [$id, $email]);
    }

    public static function keyword(int $id): string
    {
        return 'BKL' . $id;
    }
}
