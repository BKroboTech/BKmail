<?php

declare(strict_types=1);

namespace App\Models;

/**
 * A mail rule of one mailbox (SPEC §9C): conditions on a new message and the actions
 * to take. Rules run in their position order; "stop" ends the chain for a message.
 *
 * @phpstan-type Condition array{field: string, op: string, value: string}
 * @phpstan-type Action array{type: string, target?: string}
 */
final class Rule
{
    public const FIELDS = ['from', 'to', 'cc', 'subject', 'attachment'];
    public const OPS = ['contains', 'not_contains', 'equals', 'starts', 'ends', 'exists'];
    public const ACTIONS = ['move', 'read', 'star', 'delete'];
    public const MAX_CONDITIONS = 10;
    public const MAX_NAME = 80;
    public const MAX_VALUE = 200;
    public const MAX_PER_MAILBOX = 50;

    /**
     * @param list<Condition> $conditions
     * @param list<Action> $actions
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $enabled,
        public readonly int $position,
        public readonly string $match,
        public readonly array $conditions,
        public readonly array $actions,
        public readonly bool $stop,
    ) {
    }

    /** True when the message satisfies the rule's conditions. */
    public function matches(MessageSummary $message): bool
    {
        if ($this->conditions === []) {
            return false;
        }
        $any = $this->match === 'any';
        foreach ($this->conditions as $condition) {
            $hit = self::test($condition, $message);
            if ($any && $hit) {
                return true;
            }
            if (!$any && !$hit) {
                return false;
            }
        }

        return !$any;
    }

    /** @param Condition $c */
    private static function test(array $c, MessageSummary $m): bool
    {
        if ($c['field'] === 'attachment') {
            return $m->attachment;
        }
        $haystack = mb_strtolower(match ($c['field']) {
            'from' => trim($m->fromName . ' ' . $m->fromEmail),
            'to' => $m->to,
            'cc' => $m->cc,
            default => $m->subject,
        });
        $needle = mb_strtolower($c['value']);
        if ($needle === '') {
            return false;
        }

        return match ($c['op']) {
            'contains' => str_contains($haystack, $needle),
            'not_contains' => !str_contains($haystack, $needle),
            'equals' => $haystack === $needle || ($c['field'] === 'from' && mb_strtolower($m->fromEmail) === $needle),
            'starts' => str_starts_with($haystack, $needle),
            'ends' => str_ends_with($haystack, $needle),
            default => false,
        };
    }
}
