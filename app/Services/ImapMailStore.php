<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Models\Folder;
use App\Models\MessagePage;
use App\Models\MessageSummary;
use App\Models\SearchQuery;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Exceptions\ConnectionFailedException;

/**
 * MailStore over IMAP with webklex/php-imap's own socket protocol (no ext-imap).
 * One connection per request, opened on first use (SPEC §5). Lists fetch only
 * headers and the first bytes of the body with BODY.PEEK, so flags do not change.
 *
 * @phpstan-type Server array{host: string, port: int, encryption: string, verify_tls: bool}
 */
final class ImapMailStore implements MailStore
{
    private const TIMEOUT = 15;
    private const PREVIEW_BYTES = 2048;

    private ?ImapProtocol $imap = null;
    /** Kept alive on purpose: webklex logs out when its Client object is destroyed. */
    private ?Client $client = null;
    private ?string $selected = null;
    private ?string $delimiter = null;

    /** @param Server $server */
    public function __construct(private array $server, private string $email, private string $password)
    {
    }

    public function folders(): array
    {
        $list = $this->run(fn (ImapProtocol $imap): mixed => $imap->folders('', '*')->validatedData(), 'LIST');
        $folders = [];
        $taken = [];
        $entries = is_array($list) ? $list : [];
        // Pass 1: SPECIAL-USE attributes; pass 2: names, for roles still free.
        $roles = [];
        foreach ($entries as $path => $info) {
            $flags = array_map('strval', (array) ($info['flags'] ?? []));
            $role = strtoupper((string) $path) === 'INBOX' ? 'inbox' : FolderRoles::fromFlags($flags);
            if ($role !== null && !isset($taken[$role])) {
                $roles[(string) $path] = $role;
                $taken[$role] = true;
            }
        }
        foreach ($entries as $path => $info) {
            $path = (string) $path;
            $delimiter = (string) ($info['delimiter'] ?? '/');
            if ($this->delimiter === null && $delimiter !== '' && $delimiter !== 'NIL') {
                $this->delimiter = $delimiter;
            }
            $flags = array_map('strtolower', array_map('strval', (array) ($info['flags'] ?? [])));
            $segments = $delimiter !== '' && $delimiter !== 'NIL' ? explode($delimiter, $path) : [$path];
            if (count($segments) > 1 && strtoupper($segments[0]) === 'INBOX') {
                array_shift($segments); // "INBOX.Sent" is shown as a top-level folder
            }
            $name = self::decodeName((string) end($segments));
            if (!isset($roles[$path]) && count($segments) === 1) {
                $role = FolderRoles::fromName($name);
                if ($role !== null && !isset($taken[$role])) {
                    $roles[$path] = $role;
                    $taken[$role] = true;
                }
            }
            $folders[] = new Folder(
                $path,
                $name,
                $roles[$path] ?? null,
                min(count($segments) - 1, 4),
                !in_array('\\noselect', $flags, true) && !in_array('\\nonexistent', $flags, true),
            );
        }
        usort($folders, static fn (Folder $a, Folder $b): int => [FolderRoles::rank($a->role), mb_strtolower($a->path)]
            <=> [FolderRoles::rank($b->role), mb_strtolower($b->path)]);

        return $folders;
    }

    public function status(string $folder): array
    {
        $data = $this->run(
            fn (ImapProtocol $imap): mixed => $imap->folderStatus($folder, ['MESSAGES', 'UNSEEN', 'UIDNEXT'])->data(),
            'STATUS',
            MailStoreException::FOLDER,
        );
        $data = is_array($data) ? $data : [];

        return [
            'unread' => (int) ($data['unseen'] ?? 0),
            'total' => (int) ($data['messages'] ?? 0),
            'uidnext' => (int) ($data['uidnext'] ?? 0),
        ];
    }

    public function messages(string $folder, int $page, int $size, string $filter = 'all'): MessagePage
    {
        $this->select($folder);
        $criteria = self::filterCriteria($filter);
        return $this->page($criteria, $page, $size);
    }

    public function search(string $folder, SearchQuery $query, int $page, int $size): MessagePage
    {
        $this->select($folder);
        $result = $this->page(self::criteria($query), $page, $size);

        return $result;
    }

    /**
     * IMAP SEARCH keys of a query; keys are combined with AND by the server.
     *
     * @return list<string|array{0: string, 1: string}>
     */
    public static function criteria(SearchQuery $query): array
    {
        $keys = ['CHARSET', 'UTF-8'];
        if ($query->text !== '') {
            $text = self::literal($query->text);
            array_push($keys, 'OR', 'OR', 'FROM', $text, 'SUBJECT', $text, 'BODY', $text);
        }
        foreach (['FROM' => $query->from, 'SUBJECT' => $query->subject, 'BODY' => $query->body] as $key => $value) {
            if ($value !== '') {
                array_push($keys, $key, self::literal($value));
            }
        }
        if ($query->since !== null) {
            array_push($keys, 'SINCE', $query->since->format('j-M-Y'));
        }
        if ($query->until !== null) {
            array_push($keys, 'BEFORE', $query->until->modify('+1 day')->format('j-M-Y'));
        }
        if ($query->attachment) {
            array_push($keys, 'HEADER', 'Content-Type', '"multipart/mixed"');
        }

        return count($keys) > 2 ? $keys : ['ALL'];
    }

    /** @param list<string|array{0: string, 1: string}> $criteria of the selected folder */
    private function page(array $criteria, int $page, int $size): MessagePage
    {
        $found = $this->run(fn (ImapProtocol $imap): mixed => $imap->search($criteria)->validatedData(), 'SEARCH');
        $uids = self::parseUids($found);
        rsort($uids);
        $total = count($uids);
        $pageUids = array_slice($uids, max(0, ($page - 1) * $size), $size);
        if ($pageUids === []) {
            return new MessagePage([], $total, $page, $size);
        }

        $items = ['UID', 'FLAGS', 'INTERNALDATE', 'RFC822.SIZE', 'RFC822.HEADER', 'BODY.PEEK[TEXT]<0.' . self::PREVIEW_BYTES . '>'];
        $rows = $this->run(fn (ImapProtocol $imap): mixed => $imap->fetch($items, $pageUids)->data(), 'FETCH');
        $rows = is_array($rows) ? $rows : [];
        $messages = [];
        foreach ($pageUids as $uid) {
            $row = $rows[$uid] ?? $rows[(string) $uid] ?? null;
            if (is_array($row)) {
                $messages[] = self::summary($uid, $row);
            }
        }

        return new MessagePage($messages, $total, $page, $size);
    }

    public function raw(string $folder, int $uid): ?array
    {
        $this->select($folder);
        $rows = $this->run(fn (ImapProtocol $imap): mixed => $imap->fetch(['UID', 'FLAGS', 'INTERNALDATE', 'BODY.PEEK[]'], [$uid])->data(), 'FETCH');
        $row = is_array($rows) ? ($rows[$uid] ?? $rows[(string) $uid] ?? null) : null;
        if (!is_array($row)) {
            return null;
        }
        $raw = null;
        foreach ($row as $key => $value) {
            if (strtoupper((string) $key) === 'BODY[]' || strtoupper((string) $key) === 'RFC822') {
                $raw = (string) $value;
            }
        }
        if ($raw === null) {
            return null;
        }
        $flags = array_map('strtolower', array_map('strval', (array) ($row['FLAGS'] ?? [])));

        return [
            'raw' => $raw,
            'seen' => in_array('\\seen', $flags, true),
            'flagged' => in_array('\\flagged', $flags, true),
            'date' => (int) (strtotime((string) ($row['INTERNALDATE'] ?? '')) ?: 0),
        ];
    }

    /** @return list<string> */
    private static function filterCriteria(string $filter): array
    {
        if (preg_match('/^label:(\d+)$/', $filter, $m) === 1) {
            return ['KEYWORD', LabelStore::keyword((int) $m[1])];
        }

        return match ($filter) {
            'unread' => ['UNSEEN'],
            'flagged' => ['FLAGGED'],
            'attachment' => ['OR', 'HEADER', 'Content-Type', '"multipart/mixed"', 'HEADER', 'Content-Type', '"application/"'],
            default => ['ALL'],
        };
    }

    public function setKeyword(string $folder, array $uids, string $keyword, bool $on): void
    {
        if ($uids === [] || preg_match('/^BKL\d+$/', $keyword) !== 1) {
            return;
        }
        $this->select($folder);
        $this->uidCommand('STORE', [self::set($uids), ($on ? '+' : '-') . 'FLAGS.SILENT', '(' . $keyword . ')']);
    }

    public function setFlag(string $folder, array $uids, string $flag, bool $on): void
    {
        if ($uids === []) {
            return;
        }
        $this->select($folder);
        $name = match ($flag) {
            'flagged' => '\\Flagged',
            'answered' => '\\Answered',
            default => '\\Seen',
        };
        $this->uidCommand('STORE', [self::set($uids), ($on ? '+' : '-') . 'FLAGS.SILENT', '(' . $name . ')']);
    }

    public function uids(string $folder, string $filter = 'all'): array
    {
        $this->select($folder);
        $criteria = self::filterCriteria($filter);
        $found = $this->run(fn (ImapProtocol $imap): mixed => $imap->search($criteria)->validatedData(), 'SEARCH');
        $uids = self::parseUids($found);
        rsort($uids);

        return $uids;
    }

    public function emptyFolder(string $folder): int
    {
        $uids = $this->uids($folder);
        if ($uids === []) {
            return 0;
        }
        foreach (array_chunk($uids, 500) as $chunk) {
            $this->uidCommand('STORE', [self::set($chunk), '+FLAGS.SILENT', '(\\Deleted)']);
        }
        $this->run(fn (ImapProtocol $imap): mixed => $imap->expunge()->validatedData(), 'EXPUNGE');

        return count($uids);
    }

    public function createFolder(string $path): void
    {
        $ok = $this->run(fn (ImapProtocol $imap): mixed => $imap->createFolder($path)->boolean(), 'CREATE', MailStoreException::FOLDER);
        if ($ok !== true) {
            throw new MailStoreException(MailStoreException::FOLDER, 'CREATE failed');
        }
    }

    public function renameFolder(string $from, string $to): void
    {
        $this->selected = null;
        $ok = $this->run(fn (ImapProtocol $imap): mixed => $imap->renameFolder($from, $to)->boolean(), 'RENAME', MailStoreException::FOLDER);
        if ($ok !== true) {
            throw new MailStoreException(MailStoreException::FOLDER, 'RENAME failed');
        }
    }

    public function deleteFolder(string $path): void
    {
        $this->selected = null;
        $ok = $this->run(fn (ImapProtocol $imap): mixed => $imap->deleteFolder($path)->boolean(), 'DELETE', MailStoreException::FOLDER);
        if ($ok !== true) {
            throw new MailStoreException(MailStoreException::FOLDER, 'DELETE failed');
        }
    }

    public function delimiter(): string
    {
        if ($this->delimiter === null) {
            $this->folders();
        }

        return $this->delimiter ?? '/';
    }

    public function markAllSeen(string $folder): int
    {
        $this->select($folder);
        $found = $this->run(fn (ImapProtocol $imap): mixed => $imap->search(['UNSEEN'])->data(), 'SEARCH');
        $uids = array_values(array_map('intval', is_array($found) ? $found : []));
        $this->setFlag($folder, $uids, 'seen', true);

        return count($uids);
    }

    public function move(string $folder, array $uids, string $target): void
    {
        if ($uids === []) {
            return;
        }
        $this->select($folder);
        $ok = $this->run(fn (ImapProtocol $imap): mixed => $imap->moveManyMessages(array_map('strval', $uids), $target)->boolean(), 'MOVE');
        if ($ok !== true) {
            throw new MailStoreException(MailStoreException::OPERATION, 'MOVE failed');
        }
    }

    public function expunge(string $folder, array $uids): void
    {
        if ($uids === []) {
            return;
        }
        $this->select($folder);
        $set = self::set($uids);
        $this->uidCommand('STORE', [$set, '+FLAGS.SILENT', '(\\Deleted)']);
        // UID EXPUNGE (UIDPLUS) removes only these messages; plain EXPUNGE otherwise.
        $ok = $this->run(fn (ImapProtocol $imap): mixed => $imap->requestAndResponse('UID EXPUNGE', [$set], true)->boolean(), 'EXPUNGE');
        if ($ok !== true) {
            $this->run(fn (ImapProtocol $imap): mixed => $imap->expunge()->validatedData(), 'EXPUNGE');
        }
    }

    public function append(string $folder, string $raw, bool $seen = true, bool $draft = false): void
    {
        $raw = (string) preg_replace("/\r?\n/", "\r\n", $raw);
        $flags = [...($seen ? ['\\Seen'] : []), ...($draft ? ['\\Draft'] : [])];
        $this->run(
            fn (ImapProtocol $imap): mixed => $imap->appendMessage($folder, $raw, $flags, null)->validatedData(),
            'APPEND',
            MailStoreException::FOLDER
        );
        $this->selected = null; // the next command re-selects and sees the new message
    }

    public function findByHeader(string $folder, string $header, string $value): array
    {
        $this->select($folder);
        $tokens = ['HEADER', $header, self::literal($value)];
        $found = $this->run(fn (ImapProtocol $imap): mixed => $imap->search($tokens)->data(), 'SEARCH');
        $uids = self::parseUids($found);
        sort($uids);

        return $uids;
    }

    /**
     * A search string sent as an IMAP literal: any bytes, nothing to escape.
     *
     * @return array{0: string, 1: string}
     */
    private static function literal(string $value): array
    {
        return ['{' . strlen($value) . '}', $value];
    }

    /** @return list<int> */
    private static function parseUids(mixed $found): array
    {
        return array_values(array_filter(array_map('intval', is_array($found) ? $found : []), static fn (int $u): bool => $u > 0));
    }

    public function recipients(string $folder, int $limit): array
    {
        $this->select($folder);
        $found = $this->run(fn (ImapProtocol $imap): mixed => $imap->search(['ALL'])->data(), 'SEARCH');
        $uids = array_values(array_filter(array_map('intval', is_array($found) ? $found : []), static fn (int $u): bool => $u > 0));
        rsort($uids);
        $uids = array_slice($uids, 0, $limit);
        if ($uids === []) {
            return [];
        }
        $rows = $this->run(fn (ImapProtocol $imap): mixed => $imap->fetch(['UID', 'RFC822.HEADER'], $uids)->data(), 'FETCH');
        $seen = [];
        $list = [];
        foreach ($uids as $uid) {
            $row = is_array($rows) ? ($rows[$uid] ?? $rows[(string) $uid] ?? null) : null;
            if (!is_array($row)) {
                continue;
            }
            $header = '';
            foreach ($row as $key => $value) {
                if (in_array(strtoupper((string) $key), ['RFC822.HEADER', 'BODY[HEADER]'], true)) {
                    $header = (string) $value;
                }
            }
            $headers = MailHeader::parse($header);
            foreach ([...MailHeader::addresses($headers['to'] ?? ''), ...MailHeader::addresses($headers['cc'] ?? '')] as $address) {
                if ($address['email'] !== '' && !isset($seen[$address['email']])) {
                    $seen[$address['email']] = true;
                    $list[] = $address;
                }
            }
        }

        return $list;
    }

    public function quota(): ?array
    {
        try {
            $lines = $this->connection()->requestAndResponse('GETQUOTAROOT', ['INBOX'], true)->data();
        } catch (\Throwable) {
            return null; // no QUOTA extension
        }

        return self::parseQuota($lines);
    }

    /**
     * @param mixed $lines raw response lines of GETQUOTAROOT
     * @return array{used: int, limit: int}|null
     */
    public static function parseQuota(mixed $lines): ?array
    {
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (is_string($line) && preg_match('/^QUOTA\b.*\bSTORAGE (\d+) (\d+)/i', $line, $m) === 1 && (int) $m[2] > 0) {
                return ['used' => (int) $m[1], 'limit' => (int) $m[2]];
            }
        }

        return null;
    }

    public function close(): void
    {
        if ($this->client !== null) {
            try {
                $this->client->disconnect();
            } catch (Throwable) {
                // Connection already gone.
            }
        }
        $this->imap = null;
        $this->client = null;
        $this->selected = null;
    }

    /** @param array<string, mixed> $row */
    private static function summary(int $uid, array $row): MessageSummary
    {
        $header = '';
        $body = '';
        foreach ($row as $key => $value) {
            $key = strtoupper((string) $key);
            if (in_array($key, ['RFC822.HEADER', 'BODY[HEADER]'], true)) {
                $header = (string) $value;
            } elseif (str_starts_with($key, 'BODY[TEXT]')) {
                $body = (string) $value;
            }
        }
        $headers = MailHeader::parse($header);
        $from = MailHeader::address($headers['from'] ?? '');
        $flags = array_map('strtolower', array_map('strval', (array) ($row['FLAGS'] ?? [])));
        $date = strtotime((string) ($row['INTERNALDATE'] ?? ''));
        if ($date === false) {
            $date = strtotime((string) ($headers['date'] ?? '')) ?: 0;
        }

        return new MessageSummary(
            $uid,
            $from['name'],
            $from['email'],
            trim(MailHeader::decode($headers['subject'] ?? '')),
            MessagePreview::from($headers, $body),
            $date,
            in_array('\\seen', $flags, true),
            in_array('\\flagged', $flags, true),
            MessagePreview::hasAttachment($headers),
            (int) ($row['RFC822.SIZE'] ?? 0),
            trim(MailHeader::decode($headers['to'] ?? '')),
            trim(MailHeader::decode($headers['cc'] ?? '')),
            self::labelIds((array) ($row['FLAGS'] ?? [])),
        );
    }

    /**
     * @param array<mixed> $flags
     * @return list<int>
     */
    private static function labelIds(array $flags): array
    {
        $ids = [];
        foreach ($flags as $flag) {
            if (preg_match('/^BKL(\d+)$/i', (string) $flag, $m) === 1) {
                $ids[] = (int) $m[1];
            }
        }

        return $ids;
    }

    /** Modified UTF-7 (RFC 3501 §5.1.3) → UTF-8. */
    public static function decodeName(string $name): string
    {
        if (!str_contains($name, '&')) {
            return $name;
        }
        $decoded = @mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP');

        return $decoded !== '' ? $decoded : $name;
    }

    /** @param list<int> $uids */
    private static function set(array $uids): string
    {
        return implode(',', array_map('intval', $uids));
    }

    private function select(string $folder): void
    {
        if ($this->selected === $folder) {
            return;
        }
        $this->run(fn (ImapProtocol $imap): mixed => $imap->selectFolder($folder)->validatedData(), 'SELECT', MailStoreException::FOLDER);
        $this->selected = $folder;
    }

    /** @param list<string> $tokens */
    private function uidCommand(string $command, array $tokens): void
    {
        $ok = $this->run(fn (ImapProtocol $imap): mixed => $imap->requestAndResponse('UID ' . $command, $tokens, true)->boolean(), $command);
        if ($ok !== true) {
            throw new MailStoreException(MailStoreException::OPERATION, $command . ' failed');
        }
    }

    /**
     * @param callable(ImapProtocol): mixed $operation
     */
    private function run(callable $operation, string $what, string $kind = MailStoreException::OPERATION): mixed
    {
        $imap = $this->connection();
        try {
            return $operation($imap);
        } catch (MailStoreException $e) {
            throw $e;
        } catch (Throwable $e) {
            Logger::warning('IMAP ' . $what . ' failed', ['error' => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 300)]);

            throw new MailStoreException($kind, $what . ' failed', $e);
        }
    }

    private function connection(): ImapProtocol
    {
        if ($this->imap !== null) {
            return $this->imap;
        }
        try {
            $client = (new ClientManager())->make([
                'host' => $this->server['host'],
                'port' => $this->server['port'],
                'encryption' => $this->server['encryption'] === 'starttls' ? 'starttls' : 'ssl',
                'validate_cert' => $this->server['verify_tls'],
                'username' => $this->email,
                'password' => $this->password,
                'protocol' => 'imap',
                'timeout' => self::TIMEOUT,
            ]);
            // The socket warning of an unreachable server becomes the exception below.
            @$client->connect();
            $connection = $client->getConnection();
            if (!$connection instanceof ImapProtocol) {
                throw new MailStoreException(MailStoreException::CONNECT, 'unexpected protocol');
            }

            $this->client = $client;

            return $this->imap = $connection;
        } catch (MailStoreException $e) {
            throw $e;
        } catch (ConnectionFailedException $e) {
            Logger::warning('IMAP connection failed', ['error' => mb_substr($e->getMessage() . ' / ' . ($e->getPrevious()?->getMessage() ?? ''), 0, 300)]);

            throw new MailStoreException(MailStoreException::CONNECT, 'connect failed', $e);
        } catch (Throwable $e) {
            Logger::warning('IMAP login failed', ['error' => mb_substr(get_class($e), 0, 200)]);

            throw new MailStoreException(MailStoreException::AUTH, 'login failed', $e);
        }
    }
}
