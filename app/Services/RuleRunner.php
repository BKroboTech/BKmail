<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Models\MessageSummary;
use App\Models\Rule;

/**
 * Runs a mailbox's rules on its inbox (SPEC §9C): automatically on mail that arrived
 * since the last run, or once over existing mail on request.
 */
final class RuleRunner
{
    private const PAGE = 100;
    private const MAX_PAGES = 5;
    private const MAX_EXISTING = 2000;

    private RuleStore $rules;

    public function __construct(Database $db)
    {
        $this->rules = new RuleStore($db);
    }

    /** Marks the current end of the inbox as the start of automatic runs, unless a run already began. */
    public function begin(string $email, MailStore $store): void
    {
        if ($this->rules->nextUid($email) === null) {
            $this->rules->setNextUid($email, $store->status(self::inbox($store))['uidnext']);
        }
    }

    /** Automatic run on new inbox mail. Returns how many messages a rule acted on. */
    public function runNew(string $email, MailStore $store): int
    {
        if ($this->rules->count($email, true) === 0) {
            return 0;
        }
        $inbox = self::inbox($store);
        $status = $store->status($inbox);
        $next = $this->rules->nextUid($email);
        if ($next === null || $status['uidnext'] < $next) {
            $this->rules->setNextUid($email, $status['uidnext']); // first run, or the mailbox was rebuilt
            return 0;
        }
        if ($status['uidnext'] === $next) {
            return 0;
        }
        $fresh = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $batch = $store->messages($inbox, $page, self::PAGE)->messages;
            $new = array_values(array_filter($batch, static fn (MessageSummary $m): bool => $m->uid >= $next));
            $fresh = [...$fresh, ...$new];
            if (count($new) < self::PAGE || count($batch) < self::PAGE) {
                break;
            }
        }
        $acted = $this->apply($store, $inbox, $this->rules->all($email, true), $fresh);
        $this->rules->setNextUid($email, $status['uidnext']);

        return $acted;
    }

    /** One rule over the existing inbox, newest first, up to a limit. Returns how many messages it acted on. */
    public function runExisting(Rule $rule, MailStore $store): int
    {
        $inbox = self::inbox($store);
        $messages = [];
        for ($page = 1; count($messages) < self::MAX_EXISTING; $page++) {
            $batch = $store->messages($inbox, $page, self::PAGE)->messages;
            $messages = [...$messages, ...$batch];
            if (count($batch) < self::PAGE) {
                break;
            }
        }

        return $this->apply($store, $inbox, [$rule], $messages);
    }

    /**
     * Applies the rules to the messages and returns how many were acted on.
     *
     * @param list<Rule> $rules
     * @param list<MessageSummary> $messages
     */
    public function apply(MailStore $store, string $inbox, array $rules, array $messages): int
    {
        $plan = ['read' => [], 'star' => [], 'delete' => [], 'move' => []];
        $acted = 0;
        foreach ($messages as $message) {
            $actions = [];
            foreach ($rules as $rule) {
                if (!$rule->matches($message)) {
                    continue;
                }
                foreach ($rule->actions as $action) {
                    $actions[] = $action;
                }
                if ($rule->stop) {
                    break;
                }
            }
            if ($actions === []) {
                continue;
            }
            $acted++;
            $terminal = false;
            foreach ($actions as $action) {
                if ($action['type'] === 'read') {
                    $plan['read'][$message->uid] = true;
                } elseif ($action['type'] === 'star') {
                    $plan['star'][$message->uid] = true;
                } elseif (!$terminal && $action['type'] === 'delete') {
                    $plan['delete'][$message->uid] = true;
                    $terminal = true;
                } elseif (!$terminal && $action['type'] === 'move' && ($action['target'] ?? '') !== '') {
                    $plan['move'][$action['target']][$message->uid] = true;
                    $terminal = true;
                }
            }
        }
        $this->execute($store, $inbox, $plan);

        return $acted;
    }

    /** @param array{read: array<int, true>, star: array<int, true>, delete: array<int, true>, move: array<string, array<int, true>>} $plan */
    private function execute(MailStore $store, string $inbox, array $plan): void
    {
        $paths = [];
        foreach ($store->folders() as $folder) {
            $paths[$folder->path] = $folder;
            if ($folder->role === 'trash') {
                $trash = $folder->path;
            }
        }
        $steps = [
            fn () => $plan['read'] !== [] ? $store->setFlag($inbox, array_keys($plan['read']), 'seen', true) : null,
            fn () => $plan['star'] !== [] ? $store->setFlag($inbox, array_keys($plan['star']), 'flagged', true) : null,
        ];
        foreach ($plan['move'] as $target => $uids) {
            if (isset($paths[$target]) && $paths[$target]->selectable && $target !== $inbox) {
                $steps[] = fn () => $store->move($inbox, array_keys($uids), $target);
            } else {
                Logger::warning('Rule target folder is gone');
            }
        }
        if ($plan['delete'] !== [] && isset($trash)) {
            $steps[] = fn () => $store->move($inbox, array_keys($plan['delete']), $trash);
        }
        foreach ($steps as $step) {
            $step();
        }
    }

    private static function inbox(MailStore $store): string
    {
        foreach ($store->folders() as $folder) {
            if ($folder->role === 'inbox') {
                return $folder->path;
            }
        }

        return 'INBOX';
    }
}
