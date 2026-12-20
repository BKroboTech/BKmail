<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Folder;
use App\Models\MessagePage;
use App\Models\MessageSummary;
use App\Models\SearchQuery;
use App\Services\MailStore;
use App\Services\MailStoreException;

/**
 * In-memory mailbox for screen tests: folders, messages, flags and moves behave
 * like an IMAP server, without a network. Set $failWith to simulate errors.
 */
final class FakeMailStore implements MailStore
{
    /** @var array<string, array<int, MessageSummary>> folder → uid → message */
    public array $messages = [];
    /** @var array<string, array<int, string>> folder → uid → raw source (optional) */
    public array $raws = [];
    /** @var array<string, int> */
    public array $uidnext = [];
    /** @var list<Folder> */
    public array $folderList;
    /** @var list<string> every call, for assertions */
    public array $calls = [];
    public ?string $failWith = null;
    public int $closed = 0;
    /** @var array{used: int, limit: int}|null */
    public ?array $quota = null;

    public function quota(): ?array
    {
        $this->hit('quota');

        return $this->quota;
    }

    /** @param list<Folder>|null $folders */
    public function __construct(?array $folders = null)
    {
        $this->folderList = $folders ?? [
            new Folder('INBOX', 'INBOX', 'inbox'),
            new Folder('INBOX.Drafts', 'Drafts', 'drafts'),
            new Folder('INBOX.Sent', 'Sent', 'sent'),
            new Folder('INBOX.Junk', 'Junk', 'junk'),
            new Folder('INBOX.Trash', 'Trash', 'trash'),
            new Folder('INBOX.Projeler', 'Projeler', null),
            new Folder('INBOX.Projeler.Robotik', 'Robotik', null, 1),
        ];
        foreach ($this->folderList as $folder) {
            $this->messages[$folder->path] = [];
            $this->uidnext[$folder->path] = 1;
        }
    }

    public function add(string $folder, string $fromName, string $fromEmail, string $subject, int $date, bool $seen = false, bool $flagged = false, string $preview = '', bool $attachment = false, string $to = '', string $cc = ''): int
    {
        $uid = $this->uidnext[$folder]++;
        $this->messages[$folder][$uid] = new MessageSummary($uid, $fromName, $fromEmail, $subject, $preview, $date, $seen, $flagged, $attachment, 0, $to, $cc);

        return $uid;
    }

    /** Adds a message from its raw source; the list summary comes from its headers. */
    public function addRaw(string $folder, string $raw, bool $seen = false, bool $flagged = false, ?int $date = null): int
    {
        $message = \App\Models\Message::fromRaw(0, $raw, $seen, $flagged, $date ?? time());
        $uid = $this->add($folder, $message->from['name'], $message->from['email'], $message->subject, $date ?? $message->date, $seen, $flagged, '', $message->attachments !== []);
        $this->raws[$folder][$uid] = $raw;

        return $uid;
    }

    public function raw(string $folder, int $uid): ?array
    {
        $this->hit('raw ' . $folder . ' ' . $uid);
        $message = $this->folder($folder)[$uid] ?? null;
        if ($message === null) {
            return null;
        }
        $raw = $this->raws[$folder][$uid] ?? "From: \"{$message->fromName}\" <{$message->fromEmail}>\r\nTo: info@ornek.com\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($message->subject) . "?=\r\nDate: " . date(DATE_RFC2822, $message->date)
            . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$message->preview}\r\n";

        return ['raw' => $raw, 'seen' => $message->seen, 'flagged' => $message->flagged, 'date' => $message->date];
    }

    public function folders(): array
    {
        $this->hit('folders');

        return array_map(static fn (Folder $f): Folder => Folder::fromArray($f->toArray()), $this->folderList);
    }

    /** Set to make STATUS fail, like a server that refuses the password. */
    public ?string $failStatusWith = null;

    public function status(string $folder): array
    {
        $this->hit('status ' . $folder);
        if ($this->failStatusWith !== null) {
            throw new MailStoreException($this->failStatusWith);
        }
        $list = $this->folder($folder);

        return [
            'unread' => count(array_filter($list, static fn (MessageSummary $m): bool => !$m->seen)),
            'total' => count($list),
            'uidnext' => $this->uidnext[$folder],
        ];
    }

    public function messages(string $folder, int $page, int $size, string $filter = 'all'): MessagePage
    {
        $this->hit('messages ' . $folder . ' ' . $filter . ' ' . $page);
        $list = array_filter($this->folder($folder), static fn (MessageSummary $m): bool => match ($filter) {
            'unread' => !$m->seen,
            'flagged' => $m->flagged,
            'attachment' => $m->attachment,
            default => preg_match('/^label:(\d+)$/', $filter, $l) === 1 ? in_array((int) $l[1], $m->labels, true) : true,
        });
        krsort($list);
        $list = array_values($list);

        return new MessagePage(array_slice($list, ($page - 1) * $size, $size), count($list), $page, $size);
    }

    public function search(string $folder, SearchQuery $query, int $page, int $size): MessagePage
    {
        $this->hit('search ' . $folder);
        $has = static fn (string $haystack, string $needle): bool => $needle === '' || mb_stripos($haystack, $needle) !== false;
        $list = array_filter($this->folder($folder), static fn (MessageSummary $m): bool => ($query->text === ''
                || $has($m->fromName . ' ' . $m->fromEmail, $query->text) || $has($m->subject, $query->text) || $has($m->preview, $query->text))
            && $has($m->fromName . ' ' . $m->fromEmail, $query->from)
            && $has($m->subject, $query->subject)
            && $has($m->preview, $query->body)
            && ($query->since === null || $m->date >= $query->since->getTimestamp())
            && ($query->until === null || $m->date < $query->until->modify('+1 day')->getTimestamp())
            && (!$query->attachment || $m->attachment));
        krsort($list);
        $list = array_values($list);

        return new MessagePage(array_slice($list, ($page - 1) * $size, $size), count($list), $page, $size);
    }

    public function setFlag(string $folder, array $uids, string $flag, bool $on): void
    {
        $this->hit('flag ' . $folder . ' ' . $flag . ' ' . ($on ? '+' : '-') . ' ' . implode(',', $uids));
        foreach ($uids as $uid) {
            $message = $this->folder($folder)[$uid] ?? null;
            if ($message !== null) {
                if ($flag === 'seen') {
                    $message->seen = $on;
                } elseif ($flag === 'flagged') {
                    $message->flagged = $on;
                }
            }
        }
    }

    public function uids(string $folder, string $filter = 'all'): array
    {
        $this->hit('uids ' . $folder . ' ' . $filter);
        $list = array_filter($this->folder($folder), static fn (MessageSummary $m): bool => match ($filter) {
            'unread' => !$m->seen,
            'flagged' => $m->flagged,
            'attachment' => $m->attachment,
            default => preg_match('/^label:(\d+)$/', $filter, $l) === 1 ? in_array((int) $l[1], $m->labels, true) : true,
        });
        $uids = array_keys($list);
        rsort($uids);

        return $uids;
    }

    public function emptyFolder(string $folder): int
    {
        $this->hit('empty ' . $folder);
        $count = count($this->folder($folder));
        $this->messages[$folder] = [];
        $this->raws[$folder] = [];

        return $count;
    }

    public function delimiter(): string
    {
        return '.';
    }

    public function createFolder(string $path): void
    {
        $this->hit('create ' . $path);
        if (isset($this->messages[$path])) {
            throw new MailStoreException(MailStoreException::FOLDER);
        }
        $this->folderList[] = new Folder($path, self::lastSegment($path), null, max(0, substr_count($path, '.') - 1));
        $this->messages[$path] = [];
        $this->uidnext[$path] = 1;
    }

    public function renameFolder(string $from, string $to): void
    {
        $this->hit('rename ' . $from . ' ' . $to);
        $this->folder($from);
        if (isset($this->messages[$to])) {
            throw new MailStoreException(MailStoreException::FOLDER);
        }
        $list = [];
        foreach ($this->folderList as $folder) {
            if ($folder->path === $from || str_starts_with($folder->path, $from . '.')) {
                $new = $to . substr($folder->path, strlen($from));
                $this->messages[$new] = $this->messages[$folder->path];
                $this->raws[$new] = $this->raws[$folder->path] ?? [];
                $this->uidnext[$new] = $this->uidnext[$folder->path];
                unset($this->messages[$folder->path], $this->raws[$folder->path], $this->uidnext[$folder->path]);
                $list[] = new Folder($new, self::lastSegment($new), $folder->role, max(0, substr_count($new, '.') - 1));
            } else {
                $list[] = $folder;
            }
        }
        $this->folderList = $list;
    }

    public function deleteFolder(string $path): void
    {
        $this->hit('delete-folder ' . $path);
        $this->folder($path);
        $this->folderList = array_values(array_filter($this->folderList, static fn (Folder $f): bool => $f->path !== $path && !str_starts_with($f->path, $path . '.')));
        foreach (array_keys($this->messages) as $key) {
            if ($key === $path || str_starts_with($key, $path . '.')) {
                unset($this->messages[$key], $this->raws[$key], $this->uidnext[$key]);
            }
        }
    }

    private static function lastSegment(string $path): string
    {
        $pos = strrpos($path, '.');

        return $pos === false ? $path : substr($path, $pos + 1);
    }

    public function markAllSeen(string $folder): int
    {
        $unread = array_keys(array_filter($this->folder($folder), static fn (MessageSummary $m): bool => !$m->seen));
        $this->setFlag($folder, $unread, 'seen', true);

        return count($unread);
    }

    public function move(string $folder, array $uids, string $target): void
    {
        $this->hit('move ' . $folder . ' ' . implode(',', $uids) . ' ' . $target);
        $this->folder($target);
        foreach ($uids as $uid) {
            $message = $this->messages[$folder][$uid] ?? null;
            if ($message === null) {
                continue;
            }
            unset($this->messages[$folder][$uid]);
            $new = $this->uidnext[$target]++;
            if (isset($this->raws[$folder][$uid])) {
                $this->raws[$target][$new] = $this->raws[$folder][$uid];
                unset($this->raws[$folder][$uid]);
            }
            $this->messages[$target][$new] = new MessageSummary($new, $message->fromName, $message->fromEmail, $message->subject, $message->preview, $message->date, $message->seen, $message->flagged, $message->attachment, $message->size, $message->to, $message->cc, $message->labels);
        }
    }

    public function setKeyword(string $folder, array $uids, string $keyword, bool $on): void
    {
        $this->hit('keyword ' . $folder . ' ' . $keyword . ' ' . ($on ? '+' : '-') . ' ' . implode(',', $uids));
        $id = (int) substr($keyword, 3);
        foreach ($uids as $uid) {
            $m = $this->messages[$folder][$uid] ?? null;
            if ($m === null) {
                continue;
            }
            $labels = array_values(array_filter($m->labels, static fn (int $l): bool => $l !== $id));
            if ($on) {
                $labels[] = $id;
            }
            $this->messages[$folder][$uid] = new MessageSummary($m->uid, $m->fromName, $m->fromEmail, $m->subject, $m->preview, $m->date, $m->seen, $m->flagged, $m->attachment, $m->size, $m->to, $m->cc, $labels);
        }
    }

    public function expunge(string $folder, array $uids): void
    {
        $this->hit('expunge ' . $folder . ' ' . implode(',', $uids));
        foreach ($uids as $uid) {
            unset($this->messages[$folder][$uid]);
        }
    }

    public function findByHeader(string $folder, string $header, string $value): array
    {
        $this->hit('find ' . $folder . ' ' . $header);
        $uids = [];
        foreach (array_keys($this->folder($folder)) as $uid) {
            $headers = \App\Services\MailHeader::parse(explode("\n\n", str_replace("\r\n", "\n", $this->raws[$folder][$uid] ?? ''), 2)[0]);
            if (str_contains($headers[strtolower($header)] ?? "\0", $value)) {
                $uids[] = $uid;
            }
        }
        sort($uids);

        return $uids;
    }

    public function append(string $folder, string $raw, bool $seen = true, bool $draft = false): void
    {
        $this->hit('append ' . $folder . ($draft ? ' draft' : ''));
        $this->folder($folder);
        $this->addRaw($folder, $raw, $seen);
    }

    public function recipients(string $folder, int $limit): array
    {
        $this->hit('recipients ' . $folder);
        $list = [];
        $uids = array_keys($this->folder($folder));
        rsort($uids);
        foreach (array_slice($uids, 0, $limit) as $uid) {
            $raw = $this->raws[$folder][$uid] ?? null;
            if ($raw === null) {
                continue;
            }
            $message = \App\Models\Message::fromRaw($uid, $raw, true, false, 0);
            foreach ([...$message->to, ...$message->cc] as $address) {
                $list[$address['email']] ??= $address;
            }
        }

        return array_values($list);
    }

    public function close(): void
    {
        $this->closed++;
    }

    private function hit(string $call): void
    {
        $this->calls[] = $call;
        if ($this->failWith !== null) {
            throw new MailStoreException($this->failWith);
        }
    }

    /** @return array<int, MessageSummary> */
    private function folder(string $folder): array
    {
        if (!isset($this->messages[$folder])) {
            throw new MailStoreException(MailStoreException::FOLDER);
        }

        return $this->messages[$folder];
    }
}
