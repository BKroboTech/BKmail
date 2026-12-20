<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** The address book of one mailbox (SPEC §9E). */
final class ContactStore
{
    public const MAX_NAME = 80;
    public const MAX_NOTE = 200;
    public const MAX_PER_MAILBOX = 500;

    public function __construct(private Database $db)
    {
    }

    /** @return list<array{id: int, name: string, address: string, note: string}> */
    public function all(string $email): array
    {
        $rows = $this->db->all('SELECT id, name, address, note FROM ' . $this->db->table('contacts') . ' WHERE email = ? ORDER BY name, address', [$email]);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'address' => (string) $r['address'], 'note' => (string) $r['note']], $rows);
    }

    /** @return array{id: int, name: string, address: string, note: string}|null */
    public function find(string $email, int $id): ?array
    {
        foreach ($this->all($email) as $contact) {
            if ($contact['id'] === $id) {
                return $contact;
            }
        }

        return null;
    }

    /** Creates ($id = 0) or updates a contact; null at the limit, or when it is not this mailbox's. */
    public function save(string $email, int $id, string $name, string $address, string $note): ?int
    {
        $table = $this->db->table('contacts');
        if ($id > 0) {
            if ($this->find($email, $id) === null) {
                return null;
            }
            $this->db->execute("UPDATE {$table} SET name = ?, address = ?, note = ? WHERE id = ? AND email = ?", [$name, $address, $note, $id, $email]);

            return $id;
        }
        if (count($this->all($email)) >= self::MAX_PER_MAILBOX) {
            return null;
        }
        $this->db->execute("INSERT INTO {$table} (email, name, address, note) VALUES (?, ?, ?, ?)", [$email, $name, $address, $note]);

        return (int) $this->db->pdo()->lastInsertId();
    }

    public function delete(string $email, int $id): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('contacts') . ' WHERE id = ? AND email = ?', [$id, $email]);
    }

    /** @return list<array{name: string, email: string}> in the shape of the compose suggestions */
    public function suggestions(string $email): array
    {
        return array_map(static fn (array $c): array => ['name' => $c['name'], 'email' => $c['address']], $this->all($email));
    }
}
