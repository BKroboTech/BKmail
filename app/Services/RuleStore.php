<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Models\Rule;

/**
 * Rules of one mailbox in the database (SPEC §9C).
 *
 * @phpstan-import-type Condition from Rule
 * @phpstan-import-type Action from Rule
 */
final class RuleStore
{
    public function __construct(private Database $db)
    {
    }

    /** @return list<Rule> in running order */
    public function all(string $email, bool $onlyEnabled = false): array
    {
        $rows = $this->db->all(
            'SELECT * FROM ' . $this->db->table('rules') . ' WHERE email = ?' . ($onlyEnabled ? ' AND enabled = 1' : '') . ' ORDER BY position, id',
            [$email]
        );

        return array_map(self::rule(...), $rows);
    }

    public function find(string $email, int $id): ?Rule
    {
        $row = $this->db->first('SELECT * FROM ' . $this->db->table('rules') . ' WHERE email = ? AND id = ?', [$email, $id]);

        return $row === null ? null : self::rule($row);
    }

    public function count(string $email, bool $onlyEnabled = false): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $this->db->table('rules') . ' WHERE email = ?' . ($onlyEnabled ? ' AND enabled = 1' : ''), [$email]);
    }

    /**
     * Creates ($id = 0) or updates a rule; returns its id, or null when the mailbox is at the limit or the rule is not its own.
     *
     * @param list<Condition> $conditions
     * @param list<Action> $actions
     */
    public function save(string $email, int $id, string $name, string $match, array $conditions, array $actions, bool $stop): ?int
    {
        $table = $this->db->table('rules');
        $now = Clock::sql();
        $json = [(string) json_encode($conditions, JSON_UNESCAPED_UNICODE), (string) json_encode($actions, JSON_UNESCAPED_UNICODE)];
        if ($id > 0) {
            $this->db->execute(
                "UPDATE {$table} SET name = ?, match_mode = ?, conditions = ?, actions = ?, stop = ?, updated_at = ? WHERE id = ? AND email = ?",
                [$name, $match, $json[0], $json[1], $stop ? 1 : 0, $now, $id, $email]
            );

            return $this->find($email, $id) !== null ? $id : null;
        }
        if ($this->count($email) >= Rule::MAX_PER_MAILBOX) {
            return null;
        }
        $position = (int) $this->db->scalar("SELECT COALESCE(MAX(position), 0) + 1 FROM {$table} WHERE email = ?", [$email]);
        $this->db->execute(
            "INSERT INTO {$table} (email, name, enabled, position, match_mode, conditions, actions, stop, created_at, updated_at) VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?)",
            [$email, $name, $position, $match, $json[0], $json[1], $stop ? 1 : 0, $now, $now]
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** Runs the rule before all others of the mailbox. */
    public function moveToTop(string $email, int $id): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('rules') . ' SET position = 0 WHERE id = ? AND email = ?', [$id, $email]);
    }

    public function setEnabled(string $email, int $id, bool $on): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('rules') . ' SET enabled = ?, updated_at = ? WHERE id = ? AND email = ?', [$on ? 1 : 0, Clock::sql(), $id, $email]);
    }

    public function delete(string $email, int $id): bool
    {
        return $this->db->execute('DELETE FROM ' . $this->db->table('rules') . ' WHERE id = ? AND email = ?', [$id, $email]) > 0;
    }

    /** Moves a rule one place up (-1) or down (+1) in the running order. */
    public function move(string $email, int $id, int $direction): void
    {
        $rules = $this->all($email);
        $index = null;
        foreach ($rules as $i => $rule) {
            if ($rule->id === $id) {
                $index = $i;
            }
        }
        if ($index === null) {
            return;
        }
        $swap = $index + ($direction < 0 ? -1 : 1);
        if (!isset($rules[$swap])) {
            return;
        }
        $order = array_map(static fn (Rule $r): int => $r->id, $rules);
        [$order[$index], $order[$swap]] = [$order[$swap], $order[$index]];
        $table = $this->db->table('rules');
        foreach ($order as $position => $ruleId) {
            $this->db->execute("UPDATE {$table} SET position = ? WHERE id = ? AND email = ?", [$position + 1, $ruleId, $email]);
        }
    }

    // ---------- running position ----------

    /** The first inbox UID the automatic run has not seen yet. */
    public function nextUid(string $email): ?int
    {
        $value = $this->db->scalar('SELECT next_uid FROM ' . $this->db->table('rule_state') . ' WHERE email = ?', [$email]);

        return $value === false || $value === null ? null : (int) $value;
    }

    public function setNextUid(string $email, int $uid): void
    {
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('rule_state') . ' (email, next_uid, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE next_uid = ?, updated_at = ?',
            [$email, $uid, $now, $uid, $now]
        );
    }

    /** @param array<string, mixed> $row */
    private static function rule(array $row): Rule
    {
        $conditions = json_decode((string) $row['conditions'], true);
        $actions = json_decode((string) $row['actions'], true);

        return new Rule(
            (int) $row['id'], (string) $row['name'], (int) $row['enabled'] === 1, (int) $row['position'],
            $row['match_mode'] === 'any' ? 'any' : 'all',
            self::conditions(is_array($conditions) ? $conditions : []),
            self::actions(is_array($actions) ? $actions : []),
            (int) $row['stop'] === 1,
        );
    }

    /**
     * @param array<mixed> $list
     * @return list<Condition>
     */
    private static function conditions(array $list): array
    {
        $out = [];
        foreach ($list as $c) {
            if (is_array($c) && in_array($c['field'] ?? null, Rule::FIELDS, true) && in_array($c['op'] ?? null, Rule::OPS, true)) {
                $out[] = ['field' => (string) $c['field'], 'op' => (string) $c['op'], 'value' => (string) ($c['value'] ?? '')];
            }
        }

        return $out;
    }

    /**
     * @param array<mixed> $list
     * @return list<Action>
     */
    private static function actions(array $list): array
    {
        $out = [];
        foreach ($list as $a) {
            if (is_array($a) && in_array($a['type'] ?? null, Rule::ACTIONS, true)) {
                $out[] = $a['type'] === 'move' ? ['type' => 'move', 'target' => (string) ($a['target'] ?? '')] : ['type' => (string) $a['type']];
            }
        }

        return $out;
    }
}
