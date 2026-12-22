<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use App\Models\MessageSummary;
use App\Models\UserPrefs;

/**
 * The work that runs without an open page (SPEC §9B): for every mailbox whose owner
 * allowed it, send the mail that is due and notify the user's devices about new mail.
 * Started by the hosting cron job, the optional external ping, or an open page.
 */
final class Background
{
    private const MAX_NOTIFICATIONS = 3;
    private const INBOX_PAGE = 20;

    private PushStore $store;
    private Outbox $outbox;
    private ?WebPush $push;

    public function __construct(private Database $db, ?WebPush $push = null)
    {
        $this->store = new PushStore($db);
        $this->outbox = new Outbox($db);
        $this->push = $push;
    }

    /**
     * One pass over every mailbox; stops starting new mailboxes after $deadline (unix time).
     *
     * @return array{accounts: int, notified: int, sent: int, failed: int}
     */
    public function run(int $deadline): array
    {
        $result = ['accounts' => 0, 'notified' => 0, 'sent' => 0, 'failed' => 0];
        foreach ($this->store->activeAccounts() as $email) {
            if (Clock::now() >= $deadline) {
                break;
            }
            $result['accounts']++;
            try {
                $one = $this->runAccount($email);
                $result['notified'] += $one['notified'];
                $result['sent'] += $one['sent'];
            } catch (MailStoreException $e) {
                $result['failed']++;
                $off = $this->store->recordFailure($email, $e->kind === MailStoreException::AUTH);
                Logger::warning('Background check failed', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind, 'disabled' => $off]);
            }
        }
        $this->outbox->purge();
        (new CalendarSync($this->db))->runAll($deadline);

        return $result;
    }

    /** @return array{notified: int, sent: int} */
    public function runAccount(string $email): array
    {
        $password = $this->store->password($email);
        if ($password === null) {
            $this->store->disableAccount($email);

            return ['notified' => 0, 'sent' => 0];
        }
        $mail = App::mailFor($email, $password);
        try {
            $sent = $this->outbox->sendDue($email, $mail, App::senderFor($email, $password));
            (new RuleRunner($this->db))->runNew($email, $mail);
            (new Snooze($this->db))->wake($email, $mail);
            $notified = $this->checkInbox($email, $mail, App::senderFor($email, $password));

            return ['notified' => $notified, 'sent' => $sent];
        } finally {
            $mail->close();
        }
    }

    /** New unread mail in the inbox since the last check → one push per mail (a summary above three). */
    private function checkInbox(string $email, MailStore $mail, MailSender $sender): int
    {
        $inbox = 'INBOX';
        foreach ($mail->folders() as $folder) {
            if ($folder->role === 'inbox') {
                $inbox = $folder->path;
            }
        }
        $status = $mail->status($inbox);
        $account = $this->store->account($email);
        $last = $account['last_uidnext'] ?? null;
        $this->store->recordCheck($email, $status['uidnext']);
        if ($last === null || $status['uidnext'] <= $last) {
            return 0; // nothing new (a smaller UIDNEXT after a mailbox rebuild just resets the mark)
        }
        $fresh = array_values(array_filter(
            $mail->messages($inbox, 1, self::INBOX_PAGE, 'unread')->messages,
            static fn (MessageSummary $m): bool => $m->uid >= $last
        ));
        if ($fresh === []) {
            return 0;
        }
        (new AutoReply($this->db))->process($email, $inbox, $mail, $sender, $fresh);
        $subscriptions = $this->store->subscriptions($email);
        if ($subscriptions === []) {
            return 0;
        }
        $privacy = (new UserPrefs($this->db))->pushPrivacy($email);
        $lang = (new UserPrefs($this->db))->get($email)['lang'] ?? App::i18n()->locale();
        $previous = App::i18n()->locale();
        App::i18n()->setLocale($lang);
        try {
            $payloads = self::payloads($fresh, $inbox, $privacy);
        } finally {
            App::i18n()->setLocale($previous);
        }
        foreach ($payloads as $payload) {
            $this->deliver($email, $subscriptions, $payload);
        }

        return count($fresh);
    }

    /** A test notification for the user's devices; returns how many accepted it. */
    public function test(string $email): int
    {
        $payload = (string) json_encode(['title' => t('push.test.title'), 'body' => t('push.test.body'), 'url' => '/', 'tag' => 'bkmail-test'], JSON_UNESCAPED_UNICODE);

        return $this->deliver($email, $this->store->subscriptions($email), $payload);
    }

    /**
     * @param list<MessageSummary> $fresh newest first
     * @return list<string> JSON payloads
     */
    public static function payloads(array $fresh, string $inbox, bool $privacy): array
    {
        $url = static fn (MessageSummary $m): string => '/message?' . http_build_query(['folder' => $inbox, 'uid' => $m->uid]);
        $make = static fn (string $title, string $body, string $link, string $tag): string => (string) json_encode(
            ['title' => $title, 'body' => $body, 'url' => $link, 'tag' => $tag],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($privacy || count($fresh) > self::MAX_NOTIFICATIONS) {
            $body = count($fresh) === 1 ? t('push.new_one') : t('push.new_many', ['count' => count($fresh)]);

            return [$make('BKmail', $body, count($fresh) === 1 && !$privacy ? $url($fresh[0]) : '/', 'bkmail-new')];
        }
        $list = [];
        foreach (array_reverse($fresh) as $message) {
            $list[] = $make(
                mb_substr($message->sender() !== '' ? $message->sender() : t('mail.unknown_sender'), 0, 80),
                mb_substr($message->subject !== '' ? $message->subject : t('mail.no_subject'), 0, 140),
                $url($message),
                'bkmail-' . $message->uid
            );
        }

        return $list;
    }

    /**
     * @param list<array{id: int, endpoint: string, p256dh: string, auth: string, label: string, created: string}> $subscriptions
     * @return int how many devices accepted it
     */
    private function deliver(string $email, array $subscriptions, string $payload): int
    {
        $accepted = 0;
        foreach ($subscriptions as $subscription) {
            try {
                $status = $this->pusher()->send($subscription, $payload);
            } catch (\Throwable $e) {
                Logger::warning('Push failed', ['error' => mb_substr($e->getMessage(), 0, 120)]);
                continue;
            }
            if ($status >= 200 && $status < 300) {
                $accepted++;
                $this->store->markDelivered($subscription['id']);
            } elseif ($status === 404 || $status === 410) {
                $this->store->removeSubscription($email, $subscription['id']); // the device unsubscribed
            }
        }

        return $accepted;
    }

    private function pusher(): WebPush
    {
        if ($this->push === null) {
            $keys = $this->store->vapid();
            $this->push = new WebPush($keys['public'], $keys['private'], rtrim(App::config()->string('app.url', 'https://localhost'), '/'));
        }

        return $this->push;
    }
}
