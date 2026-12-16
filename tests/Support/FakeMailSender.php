<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\OutgoingMessage;
use App\Services\MailSender;
use App\Services\MailSendException;

/**
 * Records messages instead of sending them; set $failWith to simulate an SMTP error.
 */
final class FakeMailSender implements MailSender
{
    /** @var list<OutgoingMessage> */
    public array $sent = [];
    /** @var list<array{name: string, type: string, bytes: string}> attachments as they were at send time */
    public array $files = [];
    public ?string $failWith = null;

    public function send(OutgoingMessage $message): string
    {
        if ($this->failWith !== null) {
            throw new MailSendException($this->failWith);
        }
        $this->sent[] = $message;
        foreach ($message->attachments as $file) {
            $this->files[] = [
                'name' => $file['name'],
                'type' => $file['type'],
                'bytes' => isset($file['path']) ? (string) file_get_contents($file['path']) : ($file['bytes'] ?? ''),
            ];
        }
        $to = implode(', ', array_map(static fn (array $a): string => $a['email'], $message->to));

        return "From: {$message->from}\r\nTo: {$to}\r\nSubject: =?UTF-8?B?" . base64_encode($message->subject)
            . "?=\r\nDate: Fri, 12 Jun 2026 12:00:00 +0000\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$message->text}\r\n";
    }
}
